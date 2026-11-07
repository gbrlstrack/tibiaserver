#!/usr/bin/env bash
set -Eeuo pipefail

# systemd supplies the tracked main process. Never stop unrelated game instances.
if [[ ! ${MAINPID:-} =~ ^[1-9][0-9]*$ ]]; then
    echo 'Strack, este script deve ser chamado pelo serviço, com MAINPID definido.' >&2
    exit 1
fi

if [[ ! -r /proc/$MAINPID/comm ]]; then
    exit 0
fi
read -r process_name < "/proc/$MAINPID/comm"
case "$process_name" in
    crystalserver)
        # Also allow a graceful transition from the previous direct-binary unit.
        server_pids=("$MAINPID")
        ;;
    screen|SCREEN)
        mapfile -t server_pids < <(pgrep -P "$MAINPID" -x crystalserver || true)
        ;;
    *)
        echo "Strack, processo principal inesperado: $process_name" >&2
        exit 1
        ;;
esac

if [[ ${#server_pids[@]} -eq 0 ]]; then
    exit 0
fi

for server_pid in "${server_pids[@]}"; do
    kill -TERM "$server_pid" 2>/dev/null || true
done

# Keep screen and its terminal alive until the game's SIGTERM save has completed.
# TimeoutStopSec in the unit bounds this wait.
while kill -0 "$MAINPID" 2>/dev/null; do
    sleep 0.2
done
