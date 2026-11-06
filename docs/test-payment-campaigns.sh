#!/usr/bin/env bash
# Run outside the Codex sandbox when local Unix sockets are restricted.
set -Eeuo pipefail
umask 077

repo=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
fixture=/tmp/crystal-payments-test
if [[ $EUID -eq 0 ]]; then
    exec runuser -u tibiaserver -- bash "$repo/docs/test-payment-campaigns.sh"
fi
if [[ $(realpath -- "$fixture/db") != "$fixture/db" || $(stat -c %u "$fixture/db") != "$EUID" ]]; then
    echo 'Execute como tibiaserver usando a fixture existente /tmp/crystal-payments-test/db.' >&2
    exit 1
fi
for executable in php mariadbd flock; do
    command -v "$executable" >/dev/null
done
exec 9>"$fixture/campaign-tests.lock"
flock -n 9 || { echo 'Outro ensaio de campanhas está em execução.' >&2; exit 1; }

# Validate before making any connection; never load the production config.
php -r '
$path="/tmp/crystal-payments-test/config.php";
if (realpath($path)!==$path) exit(2);
$c=require $path;
$dsn=$c["db_dsn"]??"";
if (!is_string($dsn) || !str_starts_with($dsn,"mysql:")) exit(2);
$seen=[];
foreach(explode(";",substr($dsn,6)) as $segment) {
    if ($segment==="") continue;
    $p=explode("=",$segment,2);
    if (count($p)!==2 || isset($seen[$p[0]]) || !in_array($p[0],["unix_socket","dbname","charset"],true)) exit(2);
    $seen[$p[0]]=$p[1];
}
if (($seen["unix_socket"]??"")!=="/tmp/crystal-payments-test/mysql.sock" || ($seen["dbname"]??"")!=="payments_test") exit(2);
' || { echo 'Configuração recusada: é obrigatório usar exclusivamente a fixture isolada.' >&2; exit 1; }

probe() {
    php -r '
    $c=require "/tmp/crystal-payments-test/config.php";
    try {
        $db=new PDO($c["db_dsn"],$c["db_user"],$c["db_password"],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $row=$db->query("SELECT @@datadir AS datadir,@@skip_networking AS isolated")->fetch(PDO::FETCH_ASSOC);
        if (rtrim($row["datadir"],"/")!=="/tmp/crystal-payments-test/db" || (int)$row["isolated"]!==1) exit(2);
    } catch (Throwable $e) { exit(1); }
    '
}

owned_pid=''
cleanup() {
    if [[ -n $owned_pid ]] && kill -0 "$owned_pid" 2>/dev/null; then
        kill -TERM "$owned_pid"
        wait "$owned_pid" || true
    fi
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

if probe; then
    echo 'MariaDB isolado já disponível; será mantido em execução.'
else
    probe_status=$?
    if [[ $probe_status -eq 2 ]]; then
        echo 'Socket recusado: datadir ou isolamento de rede divergente.' >&2
        exit 1
    fi
    echo 'Iniciando MariaDB de testes, sem rede TCP...'
    mariadbd --no-defaults --datadir="$fixture/db" \
        --socket="$fixture/mysql.sock" --pid-file="$fixture/mysql.pid" \
        --log-error="$fixture/campaign-mysql.log" --skip-networking 9>&- &
    owned_pid=$!
    ready=false
    for ((attempt=0; attempt<30; attempt++)); do
        if ! kill -0 "$owned_pid" 2>/dev/null; then break; fi
        if probe; then ready=true; break; fi
        sleep 1
    done
    if [[ $ready != true ]]; then
        echo 'MariaDB isolado não iniciou. Consulte /tmp/crystal-payments-test/campaign-mysql.log.' >&2
        exit 1
    fi
fi

cd -- "$repo/crystalserver-myacc"
php payments/tests/campaign-schema.php
php payments/tests/schema.php
echo 'F1: ambos os testes de migração passaram.'

# Component and integration suites use disposable databases of their own.
php payments/tests/provider.php
php payments/tests/campaign-ui.php
php payments/tests/campaign-access.php
php payments/tests/campaigns.php
php payments/tests/campaign-admin.php
php payments/tests/campaign-payments.php
php payments/tests/campaign-recovery.php
php payments/tests/campaign-operations.php
php payments/tests/campaign-faults.php
php payments/tests/campaign-archive.php
php payments/tests/campaign-bonus.php
php payments/tests/campaign-activation.php
cd -- "$repo"
if [[ -x build/vcpkg_installed/x64-linux/tools/luajit/luajit ]]; then
    build/vcpkg_installed/x64-linux/tools/luajit/luajit tests/lua/payment_updates_test.lua
else
    echo 'LuaJIT indisponível: execute o teste de atualização online separadamente.' >&2
    exit 1
fi
echo 'Campanhas: componentes e integração SQL passaram.'
