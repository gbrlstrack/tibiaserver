#!/usr/bin/env bash
set -Eeuo pipefail

# Preview by default. The manifest is the source of truth for the release to keep.
apply=false
for argument in "$@"; do
    case "$argument" in
        --apply) apply=true ;;
        --help|-h)
            echo 'Strack, uso: sudo bash docs/remove-old-client-releases.sh [--apply]'
            echo 'Sem --apply, lista as versões antigas sem apagar arquivos.'
            echo 'Com --apply, remove as releases versionadas, preservando a indicada pelo manifesto.'
            exit 0 ;;
        *) echo "Strack, opção desconhecida: $argument" >&2; exit 1 ;;
    esac
done

updates=/srv/strackot-updates
release_root="$updates/releases/client"
manifest="$updates/client-latest.json"

for path in "$updates" "$updates/releases" "$release_root"; do
    if [[ -L "$path" || ! -d "$path" ]]; then
        echo "Strack, caminho inesperado ou ausente: $path. Limpeza cancelada." >&2
        exit 1
    fi
done
if [[ -L "$manifest" || ! -f "$manifest" ]]; then
    echo "Strack, manifesto ausente ou link simbólico: $manifest. Limpeza cancelada." >&2
    exit 1
fi

# Accept only a manifest that points to a direct, versioned client release.
keep_release=$(python3 - "$manifest" <<'PY'
import json
import re
import sys
from urllib.parse import urlparse

with open(sys.argv[1], encoding="utf-8") as manifest_file:
    data = json.load(manifest_file)

release_id = data.get("releaseId")
version = data.get("displayVersion")
url = data.get("package", {}).get("url")
if not isinstance(release_id, int) or release_id < 1:
    raise SystemExit("Strack, releaseId inválido no manifesto.")
if not isinstance(version, str) or not re.fullmatch(r"[0-9]+(?:\.[0-9]+){1,3}", version):
    raise SystemExit("Strack, displayVersion inválida no manifesto.")
expected = f"/updates/releases/client/{release_id}-{version}/StrackOT-client.zip"
parsed = urlparse(url or "")
if parsed.scheme != "https" or parsed.netloc != "strackot.com.br" or parsed.path != expected or parsed.query or parsed.fragment:
    raise SystemExit("Strack, URL do pacote não corresponde a uma release válida no manifesto.")
print(f"{release_id}-{version}")
PY
)
keep_path="$release_root/$keep_release"
if [[ -L "$keep_path" || ! -d "$keep_path" || ! -f "$keep_path/StrackOT-client.zip" ]]; then
    echo "Strack, a release do manifesto não está íntegra: $keep_path. Limpeza cancelada." >&2
    exit 1
fi

targets=()
shopt -s nullglob
for candidate in "$release_root"/*; do
    [[ -d "$candidate" ]] || continue
    name=${candidate##*/}
    # Leave unrelated directories untouched; only handle ID-semver release folders.
    [[ "$name" =~ ^[0-9]+-[0-9]+(\.[0-9]+){1,3}$ ]] || continue
    if [[ -L "$candidate" ]]; then
        echo "Strack, release com link simbólico encontrada: $candidate. Limpeza cancelada." >&2
        exit 1
    fi
    [[ "$name" == "$keep_release" ]] && continue
    targets+=("$candidate")
done

if (( ${#targets[@]} == 0 )); then
    echo "Strack, nenhuma versão antiga para remover. Release preservada: $keep_release."
    exit 0
fi
echo "Strack, a release preservada pelo manifesto: $keep_release"
echo 'Strack, versões que seriam removidas:'
printf '  %s\n' "${targets[@]}"
if [[ "$apply" == false ]]; then
    echo 'Strack, esta foi apenas uma prévia. Acrescente --apply para remover.'
    exit 0
fi
if (( EUID != 0 )); then
    echo 'Strack, execute com sudo para remover as releases do servidor.' >&2
    exit 1
fi

rm -rf --one-file-system -- "${targets[@]}"
echo "Strack, versões antigas removidas. A release $keep_release foi preservada."
