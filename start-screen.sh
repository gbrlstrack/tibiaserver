#!/usr/bin/env bash
set -Eeuo pipefail

server_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
session_name=tibia
cd -- "$server_dir"

for required_command in screen flock pgrep; do
    command -v "$required_command" >/dev/null || {
        echo "Strack, comando necessário não encontrado: $required_command" >&2
        exit 1
    }
done

if [[ ! -x ./crystalserver || ! -f ./config.lua ]]; then
    echo 'Strack, confira o executável ./crystalserver e o arquivo config.lua.' >&2
    exit 1
fi

if command -v systemctl >/dev/null; then
    service_state=$(systemctl show crystalserver.service --property=ActiveState --value 2>/dev/null || true)
    case "$service_state" in
        active|activating|reloading)
            echo 'Strack, o serviço crystalserver está ativo. Pare o serviço antes de iniciar pelo screen.' >&2
            exit 1
            ;;
    esac
fi

if pgrep -x crystalserver >/dev/null; then
    echo 'Strack, já existe um processo crystalserver em execução.' >&2
    pgrep -a -x crystalserver >&2 || true
    exit 1
fi

screen_sessions=$(screen -ls 2>/dev/null || true)
if [[ $screen_sessions =~ [[:space:]][0-9]+\.tibia[[:space:]] ]]; then
    echo 'Strack, a sessão tibia já existe. Para acessá-la: screen -r tibia' >&2
    exit 1
fi

mkdir -p logs
# Keep the lock for the server's lifetime, including simultaneous launcher calls.
# Run the binary directly so a normal shutdown does not trigger an automatic restart.
screen -L -Logfile "$server_dir/logs/screen-server.log" -dmS "$session_name" \
    flock -n -F "$server_dir/logs/server-screen.lock" "$server_dir/crystalserver"

echo 'Strack, inicialização enviada para o screen tibia.'
echo 'Acompanhar: screen -r tibia'
echo 'Sair mantendo o servidor: Ctrl+A, depois D'
echo "Log: $server_dir/logs/screen-server.log"
