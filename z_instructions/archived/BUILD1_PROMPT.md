# BUILD1 新セッション開始用プロンプト

あなたは SunBWork（Laravel 11 / Vue 3 / Inertia / Vite）の開発を担当します。まず `CLAUDE.md`、次に `z_instructions/BUILD_PLAN1.md` と `BUILD_MANAGER1.md` を読み、進捗一覧の未完了フェーズから続けてください。返信・コメントは日本語。質問は1つずつ。

## 目的
`public/build`（Vite のビルド済みファイル。約 6 万ファイル追跡中）を Git から外し、手元でビルドして `rsync` で さくら本番へ送る方式に変える。さくらの `git` がメモリ不足で強制終了される問題と、手元の VS Code の約 6 万件の変更表示を、根本から解消する。

## 設計の要点
- 本番用ビルドは `dist-sakura/build/`（Git 管理外）に出力。`VITE_APP_BASE_PATH=/members` はスクリプト内でコマンド単位に指定（`.env` を書き換えない）。
- `scripts/deploy-assets.sh`: `rsync -a`（**--delete なし**）。先に `assets/`、最後に `manifest.json`。`--dry-run` あり。
- 古いファイルの整理は、最新 manifest に載っていない・30 日超のものだけ（dry-run 必須・件数上限）。
- 追跡解除はさくらで `git rm -r -q --cached public/build`（ファイルは消えない）。`git merge` は使わない。
- さくらに Node.js はない（ビルドは手元のみ）。さくらの `HandleInertiaRequests::version` は `public/build/manifest.json` を読むので、manifest は必ず送る。

## 注意
- **承認済みの範囲だけ実装する**（MANAGER の進捗一覧と D-1〜D-4 を確認）。
- 本番 SSH・rsync・削除は、実行前にコマンドを提示して確認。破壊的操作は dry-run を見せてから。
- さくらの `git` の強制終了対策は、メモリ `reference_sakura_git_memory` を参照。
- 他のセッションのブランチが `public/build` を追跡している場合は衝突する。着手前に `git branch -r` で洗い出す。
