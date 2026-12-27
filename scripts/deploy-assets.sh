#!/usr/bin/env bash
# 本番（さくら）用にビルドし、public/build へ rsync で送る（BUILD_PLAN1.md）。
#   scripts/deploy-assets.sh --dry-run      ビルドして、送る内容を表示するだけ（さくらへは書き込まない）
#   scripts/deploy-assets.sh                ビルドして送る（追加のみ。--delete なし）
#   scripts/deploy-assets.sh --no-build     ビルド済みの dist-sakura/build をそのまま送る
#   scripts/deploy-assets.sh --prune        古いファイルの整理を「一覧表示だけ」で行う
#   scripts/deploy-assets.sh --prune --apply [--max N] [--days D]   整理を実行する
# .env は書き換えない（VITE_APP_BASE_PATH はこのスクリプトの中でコマンド単位に指定する）。
set -euo pipefail

HOST="${SAKURA_HOST:-silverlamb759@silverlamb759.sakura.ne.jp}"
REMOTE_REPO="SunBWork"                     # さくらのホームからの相対パス
OUT="dist-sakura/build"
BASE_PATH="/members"

DRY=0; BUILD=1; PRUNE=0; APPLY=0; MAX=2000; DAYS=30
while [ $# -gt 0 ]; do
  case "$1" in
    --dry-run) DRY=1 ;;
    --no-build) BUILD=0 ;;
    --prune) PRUNE=1 ;;
    --apply) APPLY=1 ;;
    --max) MAX="$2"; shift ;;
    --days) DAYS="$2"; shift ;;
    *) echo "不明な引数: $1"; exit 2 ;;
  esac
  shift
done

cd "$(dirname "$0")/.."

# ---- 古いファイルの整理（サーバー上の最新 manifest に載っていない・D 日超のファイルだけ）----
if [ "$PRUNE" = 1 ]; then
  echo "整理: 最新 manifest に載っておらず、更新から ${DAYS} 日を超えたファイル（上限 ${MAX} 件）"
  ssh "$HOST" "cd ~/${REMOTE_REPO}/public/build && DAYS=${DAYS} MAX=${MAX} APPLY=${APPLY} php" < scripts/prune-assets.php
  [ "$APPLY" = 1 ] || echo "（一覧表示のみ。実行するときは --apply を付ける）"
  exit 0
fi

# ---- ビルド（本番用。手元用の public/build には触らない）----
if [ "$BUILD" = 1 ]; then
  echo "本番用ビルド（VITE_APP_BASE_PATH=${BASE_PATH} → ${OUT}）"
  VITE_APP_BASE_PATH="$BASE_PATH" VITE_OUT_DIR="$OUT" npm run build
fi

# ---- 送る前の安全確認 ----
[ -f "$OUT/manifest.json" ] || { echo "ABORT: $OUT/manifest.json がありません"; exit 1; }
# /members が付いていない絶対パス（/build/assets/…）が混ざっていたら、手元用のビルドを送ろうとしている
if grep -rlE "(\"|'|\()/build/assets/" "$OUT" >/dev/null 2>&1; then
  echo "ABORT: ${BASE_PATH} が付いていない /build/assets/ の参照があります（手元用のビルドを送ろうとしていませんか）"
  grep -rlE "(\"|'|\()/build/assets/" "$OUT" | head -3
  exit 1
fi
# manifest が指すファイルが全部そろっているか
python3 - "$OUT" <<'PY'
import json, os, sys
out = sys.argv[1]
m = json.load(open(os.path.join(out, 'manifest.json')))
files = set()
for v in m.values():
    files.add(v['file']); files.update(v.get('css', [])); files.update(v.get('assets', []))
missing = [f for f in files if not os.path.exists(os.path.join(out, f))]
if missing:
    print('ABORT: manifest が指すファイルが見つかりません:', missing[:5]); sys.exit(1)
print(f'確認OK: manifest {len(m)} 件・ファイル {len(files)} 個')
PY

# ---- 送信（追加のみ。先に assets、最後に manifest.json）----
OPTS=(-a --itemize-changes --chmod=D755,F644)
[ "$DRY" = 1 ] && OPTS+=(--dry-run)
LABEL=""
if [ "$DRY" = 1 ]; then LABEL="（dry-run）"; fi

# rsync の出力は一度受け取る。パイプでつなぐと、送信の失敗が隠れて次へ進んでしまうため。
# 送ったファイルは「<f」（手元同士のコピーなら「>f」）で始まる行
echo "[1/2] assets を送信${LABEL}"
SENT=$(rsync "${OPTS[@]}" --exclude=manifest.json "$OUT/" "$HOST:${REMOTE_REPO}/public/build/")
echo "  新規・更新: $(grep -c '^[<>]f' <<<"$SENT" || true)"
echo "[2/2] manifest.json を送信${LABEL}"
SENT=$(rsync "${OPTS[@]}" "$OUT/manifest.json" "$HOST:${REMOTE_REPO}/public/build/manifest.json")
grep '^[<>]f' <<<"$SENT" || echo "  （manifest.json に変更なし）"
if [ "$DRY" = 1 ]; then echo "dry-run のため、さくらには何も書き込んでいません。"; fi
