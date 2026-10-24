#!/usr/bin/env bash
# Run with sudo on the web server. See docs/https-ip.md.
set -Eeuo pipefail
umask 077

ip=45.146.81.173
site=/etc/nginx/sites-available/crystalserver
payments=/home/tibiaserver/payments.php
webroot=/var/lib/letsencrypt
certbot=/snap/bin/certbot

if [[ $EUID -ne 0 ]]; then
    echo 'Execute este script com sudo no servidor.' >&2
    exit 1
fi
for executable in python3 nginx php snap curl systemctl; do
    command -v "$executable" >/dev/null
done
[[ -f "$site" && -f "$payments" ]]
nginx -t
systemctl is-active --quiet nginx

# Refuse to overwrite a site that already has TLS or unexpected listeners.
python3 - "$site" <<'PY'
import pathlib, re, sys
s = pathlib.Path(sys.argv[1]).read_text()
listeners = re.findall(r'^\s*listen\s+([^;]+);', s, re.M)
if sorted(listeners) != ['80', '[::]:80'] or len(re.findall(r'^server\s*\{', s, re.M)) != 1:
    raise SystemExit('Configuracao Nginx mudou ou HTTPS ja existe; revisar antes de continuar.')
if 'ssl_certificate' in s or '/.well-known/acme-challenge/' in s:
    raise SystemExit('Configuracao TLS/ACME existente; revisar antes de continuar.')
PY

backup=$(mktemp -d /root/crystalserver-https.XXXXXXXX)
cp -a "$site" "$backup/nginx.conf"
cp -a "$payments" "$backup/payments.php"
printf 'Backup privado: %s\n' "$backup"
changed=false
restore_on_failure() {
    result=$?
    if [[ $result -ne 0 && $changed == true ]]; then
        echo 'Falha: restaurando Nginx e payments do backup.' >&2
        cp -a "$backup/nginx.conf" "$site"
        cp -a "$backup/payments.php" "$payments"
        nginx -t && systemctl reload nginx
    fi
    return "$result"
}
trap restore_on_failure EXIT

if [[ ! -x "$certbot" ]]; then
    snap install certbot --classic
fi
"$certbot" --version
"$certbot" --help all | grep -- '--ip-address' >/dev/null
"$certbot" --help all | grep -- '--preferred-profile' >/dev/null
install -d -m 755 "$webroot/.well-known/acme-challenge"

# Serve ACME challenges without stopping PHP or Nginx.
changed=true
python3 - "$site" "$webroot" <<'PY'
import pathlib, sys
p = pathlib.Path(sys.argv[1])
s = p.read_text()
marker = '    location / {'
if s.count(marker) != 1:
    raise SystemExit('Bloco location inesperado; nenhuma configuracao aplicada.')
challenge = ('    location ^~ /.well-known/acme-challenge/ {\n'
             f'        root {sys.argv[2]};\n'
             '        default_type text/plain;\n'
             '        try_files $uri =404;\n    }\n\n')
p.write_text(s.replace(marker, challenge + marker))
PY
nginx -t
systemctl reload nginx

acme_args=(certonly --non-interactive --agree-tos --register-unsafely-without-email
    --preferred-profile shortlived --webroot --webroot-path "$webroot"
    --ip-address "$ip" --cert-name "$ip")
# Validate with staging before requesting a publicly trusted certificate.
"$certbot" "${acme_args[@]}" --dry-run
"$certbot" "${acme_args[@]}"

python3 - "$site" "$ip" "$webroot" <<'PY'
import pathlib, sys
p = pathlib.Path(sys.argv[1])
ip, webroot = sys.argv[2:]
s = p.read_text().replace('listen 80;', 'listen 443 ssl;').replace('listen [::]:80;', 'listen [::]:443 ssl;')
s = s.replace('    server_name _;', f'''    server_name {ip};
    ssl_certificate /etc/letsencrypt/live/{ip}/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/{ip}/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;''')
http = f'''server {{
    listen 80;
    listen [::]:80;
    server_name {ip};
    location ^~ /.well-known/acme-challenge/ {{
        root {webroot};
        default_type text/plain;
        try_files $uri =404;
    }}
    location / {{
        return 308 https://{ip}$request_uri;
    }}
}}

'''
p.write_text(http + s)
PY
nginx -t
if command -v ufw >/dev/null && ufw status | grep -q '^Status: active'; then
    ufw allow 443/tcp
fi
systemctl reload nginx

# Always test certificate trust; do not use curl -k.
curl --noproxy '*' --fail --silent --show-error --head --max-time 20 "https://$ip/"
install -d -m 700 /etc/letsencrypt/renewal-hooks/deploy
cat > /etc/letsencrypt/renewal-hooks/deploy/crystalserver-nginx <<'HOOK'
#!/bin/sh
set -eu
/usr/sbin/nginx -t
/usr/bin/systemctl reload nginx
HOOK
chmod 700 /etc/letsencrypt/renewal-hooks/deploy/crystalserver-nginx
systemctl enable --now snap.certbot.renew.timer
systemctl is-active --quiet snap.certbot.renew.timer
"$certbot" renew --cert-name "$ip" --dry-run --run-deploy-hooks

# Modify only the public URL, preserving credentials and other settings.
python3 - "$payments" "$ip" <<'PY'
import pathlib, re, sys
p = pathlib.Path(sys.argv[1])
pattern = r'''(['"]public_base_url['"]\s*=>\s*)(['"])(?:\\.|(?!\2).)*\2'''
s, count = re.subn(pattern, lambda m: m[1] + "'https://" + sys.argv[2] + "'", p.read_text())
if count != 1:
    raise SystemExit('Campo public_base_url inesperado; restaurando configuracao.')
p.write_text(s)
PY
php -l "$payments"
printf '\nHTTPS configurado: https://%s\nRenovacao automatica validada. Backup: %s\n' "$ip" "$backup"
