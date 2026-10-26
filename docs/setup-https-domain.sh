#!/usr/bin/env bash
# Add a hostname without replacing existing virtual hosts.
set -Eeuo pipefail
umask 077
domain=${1:-eclipsaot.duckdns.org}
if [[ $# -gt 1 || ! "$domain" =~ ^[a-z0-9]([a-z0-9.-]*[a-z0-9])?\.[a-z]{2,}$ || "$domain" == *..* ]]; then
    echo 'Uso: sudo bash docs/setup-https-domain.sh [dominio]' >&2
    exit 1
fi
ip=45.146.81.173
source_site=/etc/nginx/sites-available/crystalserver
site_name=crystalserver-domain
if [[ "$domain" != eclipsaot.duckdns.org ]]; then
    site_name="crystalserver-$domain"
fi
domain_site="/etc/nginx/sites-available/$site_name"
enabled="/etc/nginx/sites-enabled/$site_name"
payments=/home/tibiaserver/payments.php
certbot=/snap/bin/certbot
webroot=/var/lib/letsencrypt
if [[ $EUID -ne 0 ]]; then
    echo 'Execute com sudo no servidor.' >&2
    exit 1
fi
[[ -x "$certbot" && -f "$source_site" && -f "$payments" ]]
[[ ! -e "$domain_site" && ! -L "$domain_site" && ! -e "$enabled" && ! -L "$enabled" ]]
[[ -x /etc/letsencrypt/renewal-hooks/deploy/crystalserver-nginx ]]
nginx -t
systemctl is-active --quiet nginx
systemctl is-active --quiet php8.1-fpm
python3 - "$domain" "$ip" <<'PY'
import socket, sys
addresses = {item[4][0] for item in socket.getaddrinfo(sys.argv[1], 80, type=socket.SOCK_STREAM)}
if addresses != {sys.argv[2]}:
    raise SystemExit('DNS inesperado: revisar os registros A/AAAA do dominio.')
print('DNS confirmado: ' + sys.argv[1] + ' -> ' + sys.argv[2])
PY

backup=$(mktemp -d /root/crystalserver-domain.XXXXXXXX)
cp -a "$source_site" "$backup/nginx-ip.conf"
cp -a "$payments" "$backup/payments.php"
printf 'Backup privado: %s\n' "$backup"
changed=false
restore_on_failure() {
    result=$?
    if [[ $result -ne 0 && $changed == true ]]; then
        echo 'Falha: desabilitando o novo virtual host e restaurando payments.' >&2
        if [[ -L "$enabled" ]]; then mv "$enabled" "$backup/disabled-domain-link"; fi
        if [[ -f "$domain_site" ]]; then mv "$domain_site" "$backup/failed-domain.conf"; fi
        cp -a "$backup/payments.php" "$payments"
        nginx -t && systemctl reload nginx
        systemctl reload php8.1-fpm
    fi
    return "$result"
}
trap restore_on_failure EXIT

# The existing HTTP virtual host already serves this ACME directory for any Host.
acme_args=(certonly --non-interactive --agree-tos --register-unsafely-without-email
    --webroot --webroot-path "$webroot" -d "$domain" --cert-name "$domain")
"$certbot" "${acme_args[@]}" --dry-run
"$certbot" "${acme_args[@]}"

changed=true
python3 - "$source_site" "$domain_site" "$domain" "$ip" "$webroot" <<'PY'
import pathlib, re, sys
source, destination, domain, ip, webroot = sys.argv[1:]
blocks = re.split(r'(?m)^server\s*\{', pathlib.Path(source).read_text())
if len(blocks) != 3 or 'listen 443 ssl;' not in blocks[2]:
    raise SystemExit('Configuracao de origem mudou; revisar antes de continuar.')
tls = 'server {' + blocks[2]
expected = [f'server_name {ip};',
            f'/etc/letsencrypt/live/{ip}/fullchain.pem',
            f'/etc/letsencrypt/live/{ip}/privkey.pem']
if any(tls.count(value) != 1 for value in expected):
    raise SystemExit('Diretivas TLS inesperadas; nenhuma configuracao gerada.')
tls = tls.replace(f'server_name {ip};', f'server_name {domain};')
tls = tls.replace(f'/etc/letsencrypt/live/{ip}/', f'/etc/letsencrypt/live/{domain}/')
http = f'''server {{
    listen 80;
    listen [::]:80;
    server_name {domain};
    location ^~ /.well-known/acme-challenge/ {{
        root {webroot};
        default_type text/plain;
        try_files $uri =404;
    }}
    location / {{
        return 308 https://{domain}$request_uri;
    }}
}}

'''
path = pathlib.Path(destination)
with path.open('x') as output:
    output.write(http + tls)
path.chmod(0o644)
PY
ln -s "$domain_site" "$enabled"
nginx -t
systemctl reload nginx
curl --noproxy '*' --fail --silent --show-error --head --max-time 20 "https://$domain/"
# Keep the old IP endpoint usable for existing URLs.
curl --noproxy '*' --fail --silent --show-error --head --max-time 20 "https://$ip/"
systemctl enable --now snap.certbot.renew.timer
systemctl is-active --quiet snap.certbot.renew.timer
"$certbot" renew --cert-name "$domain" --dry-run --run-deploy-hooks

status=$(curl --noproxy '*' --silent --show-error --max-time 20 \
    --output "$backup/unsigned-webhook-response.json" --write-out '%{http_code}' \
    -X POST -H 'Content-Type: application/json' \
    --data '{"type":"payment","data":{"id":"123456"}}' \
    "https://$domain/payments/webhook.php?data.id=123456&type=payment")
printf 'Webhook sem assinatura: HTTP %s (esperado: 401)\n' "$status"
[[ "$status" == 401 ]]
python3 - "$payments" "$domain" <<'PY'
import pathlib, re, sys
p = pathlib.Path(sys.argv[1])
pattern = r'''(['"]public_base_url['"]\s*=>\s*)(['"])(?:\\.|(?!\2).)*\2'''
s, count = re.subn(pattern, lambda m: m[1] + "'https://" + sys.argv[2] + "'", p.read_text())
if count != 1:
    raise SystemExit('Campo public_base_url inesperado.')
p.write_text(s)
PY
php -l "$payments"
systemctl reload php8.1-fpm
printf '\nHTTPS configurado: https://%s\npublic_base_url atualizado.\n' "$domain"
printf 'No Mercado Pago, salvar e testar: https://%s/payments/webhook.php\n' "$domain"
