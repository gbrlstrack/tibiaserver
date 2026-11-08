#!/usr/bin/env bash
set -Eeuo pipefail

# Run without arguments to inspect; deletion requires --apply.
apply=false
remove_old_site=false
for argument in "$@"; do
    case "$argument" in
        --apply) apply=true ;;
        --remove-old-site) remove_old_site=true ;;
        --help|-h)
            echo 'Strack, uso: bash docs/cleanup-vps.sh [--apply] [--remove-old-site]'
            echo 'Sem --apply, apenas mostra os caminhos que seriam removidos.'
            echo '--remove-old-site inclui a cópia antiga do site com alterações locais.'
            exit 0 ;;
        *) echo "Strack, opção desconhecida: $argument" >&2; exit 1 ;;
    esac
done

repo=/home/tibiaserver/crystalserver
site="$repo/crystalserver-myacc"
webroot=/var/www/crystalserver-myacc
script_repo=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)
if [[ "$script_repo" != "$repo" || -L "$repo" ]]; then
    echo 'Strack, execute a cópia deste script no repositório /home/tibiaserver/crystalserver.' >&2
    exit 1
fi
if [[ ! -d "$repo/.git" || ! -f "$site/index.php" || ! -x "$repo/crystalserver" ]]; then
    echo 'Strack, não encontrei o repositório, o site atual ou o executável esperado.' >&2
    exit 1
fi

# The public path must remain a link to the versioned site, never a second copy.
# Refuse unexpected layouts instead of deleting or merging live site files.
if [[ ! -L "$webroot" || "$(readlink -f -- "$webroot")" != "$site" ]]; then
    echo "Strack, $webroot não é um link para $site. Limpeza cancelada para revisar o site." >&2
    exit 1
fi
echo "Strack, o site público já aponta para $site; esse link será preservado."

targets=(build crystalserver.old crystalserver.problematico)
if [[ "$remove_old_site" == true ]]; then
    targets+=(crystalserver-myacc-original)
else
    echo 'Strack, a cópia crystalserver-myacc-original será preservada. Para incluí-la, use --remove-old-site.'
fi

# Check every target before making any changes.
existing=()
for relative in "${targets[@]}"; do
    target="$repo/$relative"
    if [[ -L "$target" ]]; then
        echo "Strack, alvo inesperado com link simbólico: $target. Limpeza cancelada." >&2
        exit 1
    fi
    [[ -e "$target" ]] || continue
    if [[ -n "$(git -c safe.directory="$repo" -C "$repo" ls-files -- "$relative")" ]]; then
        echo "Strack, $relative contém arquivos versionados. Limpeza cancelada." >&2
        exit 1
    fi
    existing+=("$target")
done

if (( ${#existing[@]} == 0 )); then
    echo 'Strack, nenhum dos arquivos previstos para limpeza existe.'
    exit 0
fi
echo 'Strack, estes caminhos serão removidos por completo, incluindo backups dentro de build/:'
du -sh -- "${existing[@]}"
if [[ "$apply" == false ]]; then
    echo 'Strack, esta foi apenas uma prévia. Acrescente --apply para executar.'
    exit 0
fi
if (( EUID != 0 )); then
    echo 'Strack, execute com sudo para limpar também arquivos pertencentes a outros usuários.' >&2
    exit 1
fi
if pgrep -x 'cmake|ninja|make|gmake|cc1plus|clang|clang\+\+' >/dev/null; then
    echo 'Strack, existe uma compilação em andamento. Aguarde sua conclusão antes de limpar.' >&2
    exit 1
fi

# Do not remove a mounted tree or descend into one.
mapfile -t mounts < <(findmnt -rn --raw -o TARGET)
for target in "${existing[@]}"; do
    for mounted in "${mounts[@]}"; do
        if [[ "$mounted" == "$target" || "$mounted" == "$target/"* ]]; then
            echo "Strack, há um ponto de montagem em $target. Limpeza cancelada." >&2
            exit 1
        fi
    done
done

echo 'Strack, espaço disponível antes da limpeza:'
df -h -- "$repo"
rm -rf --one-file-system -- "${existing[@]}"
echo 'Strack, limpeza concluída. O executável atual, os dados do jogo, o site e o Git foram preservados.'
df -h -- "$repo"
