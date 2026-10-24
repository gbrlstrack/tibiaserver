#!/usr/bin/env bash
# Run on the web server with sudo. See docs/payments-operations.md.
set -Eeuo pipefail
umask 077
config=/home/tibiaserver/payments.php
repo=/home/tibiaserver/crystalserver
pool=/etc/php/8.1/fpm/pool.d/zz-crystal-payments.conf
if [[ $EUID -ne 0 ]]; then
    echo 'Execute com sudo no servidor.' >&2
    exit 1
fi
for executable in php php-fpm8.1 mysqldump python3 setfacl getfacl runuser curl; do
    command -v "$executable" >/dev/null
done
[[ -f "$config" && -f "$repo/crystalserver-myacc/payments/bin/migrate.php" ]]
php -l "$config"
backup=$(mktemp -d /root/crystalserver-payments.XXXXXXXX)
printf 'Backup privado: %s\n' "$backup"
getfacl -p /home/tibiaserver "$config" > "$backup/access.acl"
cp -a "$config" "$backup/payments.php"
if [[ -e "$pool" ]]; then cp -a "$pool" "$backup/pool.conf"; fi

# Use a private MySQL options file; never put credentials in argv or output.
php /dev/stdin "$config" "$backup" <<'PHP'
<?php
$config = require $argv[1];
$backup = $argv[2];
$options = tempnam($backup, 'mysql-options-');
$failed = false;
try {
    if (!str_starts_with($config['db_dsn'], 'mysql:')) {
        throw new RuntimeException('unsupported_dsn');
    }
    $dsn = [];
    foreach (explode(';', substr($config['db_dsn'], 6)) as $part) {
        $pair = explode('=', $part, 2);
        if (count($pair) === 2) { $dsn[$pair[0]] = $pair[1]; }
    }
    if (empty($dsn['dbname'])) { throw new RuntimeException('missing_database'); }
    $quote = static fn(string $s): string => '"' . str_replace(
        ["\\", '"', "\n", "\r"], ["\\\\", '\\"', '\\n', '\\r'], $s
    ) . '"';
    $values = ['user' => $config['db_user'], 'password' => $config['db_password']];
    if (isset($dsn['unix_socket'])) { $values['socket'] = $dsn['unix_socket']; }
    else { $values['host'] = $dsn['host'] ?? 'localhost'; }
    if (isset($dsn['port'])) { $values['port'] = $dsn['port']; }
    $contents = "[client]\n";
    foreach ($values as $key => $value) { $contents .= $key . '=' . $quote((string)$value) . "\n"; }
    if (file_put_contents($options, $contents) === false) { throw new RuntimeException('options_write'); }
    $process = proc_open(['mysqldump', '--defaults-extra-file=' . $options,
        '--single-transaction', '--quick', '--no-tablespaces', '--databases', $dsn['dbname']],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', $backup . '/database.sql', 'w'],
         2 => ['file', $backup . '/mysqldump-error.log', 'w']], $pipes);
    if (!is_resource($process) || proc_close($process) !== 0 || filesize($backup . '/database.sql') === 0) {
        throw new RuntimeException('backup_failed');
    }
    echo "Backup do banco concluido.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Backup nao concluido; nenhuma migracao aplicada. Consulte o backup privado.\n");
    $failed = true;
} finally {
    if (is_file($options)) { unlink($options); }
}
if ($failed) { exit(1); }
PHP

# This is the production schema migrator, not the synthetic test suite.
PAYMENT_CONFIG_FILE="$config" php "$repo/crystalserver-myacc/payments/bin/migrate.php" --apply

# Preserve the canonical private config; give only the PHP user traversal/read.
setfacl -m u:www-data:--x /home/tibiaserver
setfacl -m u:www-data:r-- "$config"
runuser -u www-data -- php -r '
$c = require $argv[1];
if (!is_array($c)) { exit(1); }
$db = new PDO($c["db_dsn"], $c["db_user"], $c["db_password"], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->query("SELECT 1 FROM myaac_payment_events LIMIT 0");
echo "Leitura da configuracao e acesso ao banco como www-data: OK\n";
' "$config"
cat > "$pool" <<'POOL'
[www]
env[PAYMENT_CONFIG_FILE] = /home/tibiaserver/payments.php
POOL
if ! php-fpm8.1 -t || ! systemctl reload php8.1-fpm; then
    if [[ -f "$backup/pool.conf" ]]; then
        cp -a "$backup/pool.conf" "$pool"
    else
        # Leave the file in place but disable it, without deleting anything.
        mv "$pool" "$backup/failed-pool.conf"
    fi
    setfacl --restore="$backup/access.acl"
    php-fpm8.1 -t && systemctl reload php8.1-fpm
    echo 'Falha na configuracao PHP-FPM; configuracao anterior restaurada. Schema e backup preservados.' >&2
    exit 1
fi

# An unsigned event must be rejected. This request cannot enqueue a payment.
status=$(curl --noproxy '*' --silent --show-error --max-time 20 \
    --output "$backup/unsigned-webhook-response.json" --write-out '%{http_code}' \
    -X POST -H 'Content-Type: application/json' \
    --data '{"type":"payment","data":{"id":"123456"}}' \
    'https://45.146.81.173/payments/webhook.php?data.id=123456&type=payment')
printf 'Webhook sem assinatura: HTTP %s (esperado: 401)\n' "$status"
[[ "$status" == 401 ]]
echo 'Runtime configurado. Repita o teste no painel do Mercado Pago.'
echo 'Se o painel continuar mostrando 400, conferir se a tentativa chegou ao access.log do Nginx.'
