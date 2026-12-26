#!/usr/bin/env bash
# オンデマンドの作業明細の構造調査（値は表示しない。DB には書き込まない）
# 使い方: scripts/ondemand-survey.sh <xlsx を置いたフォルダ>
set -euo pipefail

dir="${1:?xlsx を置いたフォルダを指定してください}"
dir="$(realpath "$dir")"
cd "$(dirname "$0")/.."

shopt -s nullglob
files=("$dir"/*.xlsx)
if [ "${#files[@]}" -eq 0 ]; then
    echo "xlsx がありません" >&2
    exit 1
fi

# コンテナ内の一時フォルダに写して、終わったら消す
tmp="$(docker compose exec -T laravel mktemp -d)"
trap 'docker compose exec -T laravel rm -rf "$tmp"' EXIT

targets=()
i=0
for f in "${files[@]}"; do
    i=$((i + 1))
    docker compose cp "$f" "laravel:$tmp/$i.xlsx" >/dev/null 2>&1
    targets+=("$tmp/$i.xlsx")
done

docker compose exec -T laravel php artisan ondemand:survey "${targets[@]}"
