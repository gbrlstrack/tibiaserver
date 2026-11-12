#!/usr/bin/env bash
set -Eeuo pipefail

# Run without arguments to inspect; deletion requires --apply.
apply=false
for argument in "$@"; do
    case "$argument" in
        --apply) apply=true ;;
        --help|-h)
            echo 'Strack, uso: sudo bash docs/remove-old-client-releases.sh [--apply]'
            echo 'Sem --apply, apenas lista os arquivos das releases 0.2.6 e 0.2.7.'
            echo 'Com --apply, remove todos os arquivos dessas duas pastas.'
            exit 0 ;;
        *) echo "Strack, opção desconhecida: $argument" >&2; exit 1 ;;
    esac
done

updates=/srv/strackot-updates
release_root="$updates/releases/client"
manifest="$updates/client-latest.json"
latest_release="$release_root/1794419343241-0.2.8"
targets=(
    "$release_root/1794238567903-0.2.6"
    "$release_root/1794331645174-0.2.7"
)

for path in "$updates" "$release_root"; do
    if [[ -L "$path" || ! -d "$path" ]]; then
        echo "Strack, caminho inesperado ou ausente: $path. Limpeza cancelada." >&2
        exit 1
    fi
done
if [[ -L "$manifest" || ! -f "$manifest" ]]; then
    echo "Strack, manifesto ausente ou link simbólico: $manifest. Limpeza cancelada." >&2
    exit 1
fi
if [[ -L "$latest_release" || ! -d "$latest_release" || ! -f "$latest_release/StrackOT-client.zip" ]]; then
    echo 'Strack, os arquivos da release 0.2.8 não foram encontrados. Limpeza cancelada.' >&2
    exit 1
fi

# Refuse cleanup if the currently published manifest no longer identifies 0.2.8.
python3 - "$manifest" <<'PY'
import json
import sys

with open(sys.argv[1], encoding="utf-8") as manifest_file:
    manifest = json.load(manifest_file)

expected_url = (
    "https://strackot.com.br/updates/releases/client/"
    "1794419343241-0.2.8/StrackOT-client.zip"
)
if manifest.get("releaseId") != 1794419343241 or manifest.get("displayVersion") != "0.2.8":
    raise SystemExit("Strack, o manifesto não aponta para a release 0.2.8. Limpeza cancelada.")
if manifest.get("package", {}).get("url") != expected_url:
    raise SystemExit("Strack, o endereço do pacote no manifesto mudou. Limpeza cancelada.")
PY

existing=()
for target in "${targets[@]}"; do
    if [[ -L "$target" ]]; then
        echo "Strack, alvo inesperado com link simbólico: $target. Limpeza cancelada." >&2
        exit 1
    fi
    [[ -e "$target" ]] || continue
    if [[ ! -d "$target" ]]; then
        echo "Strack, o alvo não é uma pasta: $target. Limpeza cancelada." >&2
        exit 1
    fi
    existing+=("$target")
done

if (( ${#existing[@]} == 0 )); then
    echo 'Strack, as releases 0.2.6 e 0.2.7 já foram removidas.'
    exit 0
fi

echo 'Strack, arquivos que serão removidos:'
for target in "${existing[@]}"; do
    find "$target" -mindepth 1 -print
done

if [[ "$apply" == false ]]; then
    echo 'Strack, esta foi apenas uma prévia. Acrescente --apply para remover os arquivos.'
    exit 0
fi
if (( EUID != 0 )); then
    echo 'Strack, execute com sudo para remover as releases do servidor.' >&2
    exit 1
fi

rm -rf --one-file-system -- "${existing[@]}"
echo 'Strack, releases 0.2.6 e 0.2.7 removidas. A release 0.2.8 foi preservada.'
