# BUILD_PLAN1 — ビルド済みファイル（public/build）を Git から外す

作成: 2026-12-23 / 状態: **設計（利用者の承認待ち。実装は未着手）**
進捗: `BUILD_MANAGER1.md` / 新セッション用: `BUILD1_PROMPT.md`

## 1. 背景と問題
- `public/build` を Git で追跡している（60,252 ファイル。元のファイルは 624 種類で、約 97 世代分が積み重なっている）。本番で使うのは最新 1 世代（約 900 ファイル・19MB）だけ。
- 1 回のビルドで、ソース 10 ファイルの変更でも約 900 ファイル中 472 個の名前が変わる（共有部品が変わると、読み込む側の名前が連鎖して変わる）。反映のたびに約 470 ファイルが積み上がる。
- さくら: `.git` が 1.1GB・pack 76 個（2026-12-23 に 1 個へ統合済み）。`git merge` / `git diff --quiet` が、さくらのメモリ制限で強制終了される（原因: 追跡ファイル約 6 万個のインデックスと pack）。
- 手元: VS Code に約 6 万件の変更が出る（`npm run build` が古いファイルを消すため）。`git add -A` で本番の画面が壊れるリスクがある。
- ビルドは手元用（`/build/`）と本番用（`/members/build/`）で中身が違い、`VITE_APP_BASE_PATH` の切り替えミスで本番が全画面 404 になった実績がある（`DEPLOY_SAKURA.md` の 6 ステップ）。
- 確認済み（2026-12-23）: さくらに `rsync` / `scp` / `find` あり、**Node.js/npm なし**（さくらでのビルドは不可）。手元にも `rsync` あり。ディスク空き 908GB。

## 2. 方針
**ビルド済みファイルは Git に載せず、手元でビルドして `rsync` で送る。**

| 項目 | 内容 |
|---|---|
| 本番用ビルドの出力先 | `dist-sakura/build/`（Git 管理外）。手元用の `public/build`（Git 管理外）と分ける |
| 送り方 | `scripts/deploy-assets.sh`。`rsync -a`（**--delete なし。追加のみ**。開いたままの画面が古い部品を読んでも 404 にならない） |
| 順序 | 先に `assets/` を送り、最後に `manifest.json` を送る（新しい manifest が、まだ無いファイルを指す瞬間を作らない） |
| 古いファイルの整理 | サーバー上で、最新の manifest に載っておらず、更新から 30 日を過ぎたファイルだけを削除（まず一覧表示→件数上限つき） |
| Git | `.gitignore` に `/public/build` と `/dist-sakura` を追加し、追跡を解除（`git rm -r --cached`） |
| さくらの履歴 | 追跡解除のあと、浅い履歴（直近のみ）に整理して `.git` を縮める（任意・P3） |

### 設計上の注意点
- **Inertia のバージョン判定**は `public/build/manifest.json` のハッシュ（`HandleInertiaRequests::version`）。さくらにも `manifest.json` が必要（rsync で送る）。
- **`vite.config.js`**: 出力先を環境変数（例 `VITE_OUT_DIR`）で切り替えられるようにする。`laravel-vite-plugin` が `build.outDir` を上書きしないか、実装時に確認する。
- 手元用ビルド（`VITE_APP_BASE_PATH` が空）は、これまでどおり `public/build` に出力される。Git には載らない。
- 本番用ビルドは `VITE_APP_BASE_PATH=/members` を、スクリプトの中で**コマンド単位で**指定する（`.env` を書き換えない）。取り違えが構造的に起きなくなる。
- ビルドの出力先が `dist-sakura/build` でも、`manifest.json` の中身は `assets/...` の相対パスなので、サーバーの `public/build` にそのまま置ける（実装時に確認）。

## 3. 移行手順（1 回だけ）
**ダウンタイムを出さない**（本番のファイルは触らず、Git の追跡だけを外す）:
1. 追跡解除のコミットを作る（`git rm -r --cached public/build` ＋ `.gitignore`）。本番の系統のブランチで行う。
2. 反映スクリプトで、最新の本番用ビルドを、さくらに rsync する（追加のみ）。
3. さくらで、追跡を外す。`git merge` は使わず、`git rm -r -q --cached public/build`（ファイルは消えない。メモリ不足を避けて分割実行）→ 他の変更ファイルを `git checkout <SHA> -- ` で取り出し、`git update-ref HEAD <SHA>`。
4. 本番の画面が表示されること、`git status` がきれいなことを確認する。
5. （任意・P3）さくらで `git fetch --depth=1` ＋ `git reflog expire --expire=now --all` ＋ `git gc --prune=now`（メモリ抑制設定済み）で履歴を縮める。失敗しても、本番の動作には影響しない。
6. 手元は、追跡解除のコミットを取り込むと、VS Code の変更の山が消える。

## 4. 反映の新しい標準手順（Vue/JS を変更したとき）
1. `git push`（ソースだけ）
2. `scripts/deploy-assets.sh --dry-run` で送る内容を確認 → `scripts/deploy-assets.sh`
3. さくらで、`git` の取り込み（ガード付き）。PHP のみの変更なら、2 は不要。
- `.env` の `VITE_APP_BASE_PATH` の切り替え・戻し・リビルドは**不要**。

## 5. リスクと対策
| リスク | 対策 |
|---|---|
| 追跡解除で、さくらのファイルが消える | 手順 3 は `--cached` のみ（ファイルは消えない）。事前に `public/build` のファイル数と manifest を記録し、事後に比較 |
| 別ブランチ（他のセッションの作業）が、まだビルドを追跡している | 本番の系統に追跡解除を先に入れ、他のブランチは、マージ前に `git rm --cached` を取り込む。移行後に、関係するブランチを洗い出して連絡 |
| manifest だけ新しく、部品が未配置 | 順序（assets → manifest）と、`--delete` なしで防ぐ |
| 整理で、使用中のファイルを消す | 最新 manifest に載っているものは消さない・30 日以内は消さない・件数上限・dry-run 必須 |
| rsync の途中切断 | 何度でもやり直せる（追加のみ・冪等） |
| 手元の `dist-sakura` を誤って Git に載せる | `.gitignore` で除外。スクリプトは `git status` を確認して警告 |
| 将来、さくらに Node.js が入る／別のホスティングに移る | その時点で再設計（ビルド出力先の考え方はそのまま使える） |

## 6. 変更ファイル一覧（予定）
- 新規: `scripts/deploy-assets.sh`、`BUILD_*.md`
- 変更: `vite.config.js`、`.gitignore`、`z_instructions/DEPLOY_SAKURA.md`、`CLAUDE.md`（デプロイの最重要ルール・本番必須ルール）、`CONSOLIDATED_*`（該当があれば）
- Git: `public/build` の追跡解除（約 6 万ファイルの `D`。本番の系統の 1 コミット）
- メモリ: `reference_sakura_git_memory.md`、`feedback_sakura_deploy_isolated_worktree.md` を更新

## 7. 決めてほしいこと
- D-1: 古いファイルの保持日数（案: 30 日）
- D-2: P3（さくらの履歴を浅くする）を行うか（案: 行う。失敗しても影響なし）
- D-3: 追跡解除を入れる系統（案: さくら本番が今使っている系統。別系統は後で取り込み）
- D-4: 移行の実施時間（案: アクセスの少ない夜間）
