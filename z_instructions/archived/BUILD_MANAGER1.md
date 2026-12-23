# BUILD_MANAGER1 — public/build 増加対策 進捗管理

仕様・設計: `BUILD_PLAN1.md` / 新セッション用: `BUILD1_PROMPT.md`

## 作業フロー
1. 関連コードを読む → 2. 設計確認（承認済みの範囲だけ実装）→ 3. フェーズごとに実装 → 4. 利用者確認
- 本番 SSH・rsync・削除は**事前にコマンドを提示して確認**（CLAUDE.md の SSH ルール）。破壊的な操作（整理・削除）は dry-run を見せてから。
- さくらの `git merge` / `git diff --quiet` はメモリ不足で強制終了される。ガードは `git status --porcelain -uno`、取り込みは `git diff -z --no-renames --name-only BASE NEW | xargs -0 git checkout NEW --` → `git update-ref HEAD NEW`（`public/build` に空白入りの名前があるので `-z` 必須）。
- 一部機能だけを反映する隔離 worktree 方式は、メモリ `feedback_sakura_deploy_isolated_worktree` を参照。

## 進捗一覧
| P | 内容 | 状態 |
|---|---|---|
| 0 | 現状調査・設計書作成 | ✅ 2026-12-23（承認待ち） |
| 1 | `vite.config.js`（出力先の切替）・`scripts/deploy-assets.sh`（--dry-run 付き）・`scripts/prune-assets.php`・`.gitignore`（dist-sakura） | ✅ 2026-12-23（手元で検証済み。さくらへの送信は P2 から） |
| 2 | 配信経路の試運転（追跡解除の前。最新ビルドを rsync し、追加のみで差分がないことを確認） | ✅ 2026-12-23 dry-run で差分0件（今の本番と同一）。実送信は、変更がないため省略（初めて新しいビルドを送るときに実地確認する） |
| 3 | 追跡解除のコミット・さくらへの反映（`--cached`・ダウンタイムなし）・手元の確認 | ✅ 2026-12-23 さくら反映済み（`5d1ed3566`）。手元（本体フォルダー）の確認は、このコミットを取り込んだとき |
| 4 | さくらの履歴を縮める（任意） | ⏭ 2026-12-23 実施しない（利用者承認）。理由: さくらにしかない stash（2026-05-11 付の public/.htaccess・index.php 等の変更）と複数の参照が古い履歴を保持しており、消すと失う恐れがある。一方、`.git` 1.0GB は空き 907GB に対して問題なく、動作の問題は P3 で解消済み |
| 5 | 古いファイルの整理（dry-run→実行） | ✅ 2026-12-23 46,149 件を削除（63,560→17,411 ファイル、`public/build` 317MB） |
| 6 | 文書の更新（`DEPLOY_SAKURA.md`・`CLAUDE.md`・メモリ）・完了処理（archived へ移動） | ✅ 2026-12-23 `CLAUDE.md`・`DEPLOY_SAKURA.md` 更新済み（メモリは更新済み）。完了処理（archived への移動）は P4・P5 のあと |

## 確認済みの事実（2026-12-23）
- 追跡 60,252 ファイル（624 種類 × 約 97 世代）。最新 1 世代は約 900 ファイル・19MB。1 回のビルドで約 470 ファイルが変わる。
- さくら: rsync/scp/find あり、Node.js/npm なし。`.git` 1.0GB（pack 1 個）。pack 設定済み（threads=1・windowMemory=64m・packedGitLimit=128m・packedGitWindowSize=16m）。ディスク空き 908GB。
- `HandleInertiaRequests::version` は `public/build/manifest.json` のハッシュを使う。

## 確定した決定事項（2026-12-23 利用者「案どおり」）
D-1 古いファイルの保持 30 日 / D-2 さくらの履歴を浅くする（P4）/ D-3 追跡解除はさくら本番が使っている系統（ブランチ `feature/build-untrack-20261223`。土台は本番 HEAD `4d04bf534`）/ D-4 移行は夜間

## 作業ログ
- 2026-12-23: 調査・設計書（PLAN/MANAGER/PROMPT）作成。利用者の承認待ち。
- 2026-12-23: 承認（D-1〜D-4 案どおり）。P1 完了: 本番用ビルド（VITE_OUT_DIR=dist-sakura/build）が今の本番ビルドと 898 件すべて同一であることを確認。prune-assets.php は一覧のみ・上限中止・manifest 破損時中止・コピー上での削除を検証（DAYS=0 が既定の30日に戻る不具合を修正）。次は P2（さくらへ dry-run → 実送信の試運転。実行前に利用者へコマンドを提示）。
- 2026-12-23: P2 完了。`scripts/deploy-assets.sh --dry-run`（本番用ビルド→さくらへ rsync の dry-run）で assets 0件・manifest 変更なし＝本番と同一を確認。注意: ビルドには vendor（`resources/js/app.js` が `vendor/tightenco/ziggy` を読む）と node_modules が要る。隔離 worktree では、どちらも手元の本体へのシンボリックリンクで足りる。
- 2026-12-23: P3 完了。コミット `5d1ed3566`（ブランチ feature/build-untrack-20261223。ビルド 63,560 件の削除＋スクリプト・設計書・.gitignore・vite.config.js）。さくらは `git ls-files -z public/build | git update-index --force-remove -z --stdin` でインデックスだけ外し（ファイルは消さない）、`git checkout` ＋ `git update-ref HEAD` で先頭を進めた。事前後でファイル数 63,560・manifest ハッシュが一致、画面・アセットとも 200。効果: インデックス 3,313 件（約400KB）、`git status` 0.015秒、`git diff --quiet` が Killed にならない。残り: P4（さくらの履歴を縮める）・P5（古いファイルの整理）・P6（文書）。注意: `git rm --cached` を手元の WSL で 6.4 万件に実行すると約 8 分かかる。
- 2026-12-23: P6 手順書を更新（利用者承認済み）。`CLAUDE.md`（最重要ルールの枠を4ステップに／Codex・pull 前ビルドの注意を実態に）と `DEPLOY_SAKURA.md`（冒頭の警告・ステップ3〜5・フロー図・ミス1を書き換え、「さくらの git 取り込み」節を追加）。
- 2026-12-23: P5 完了。`scripts/deploy-assets.sh --prune --apply --max 50000`（30日超・manifest 非掲載）で 46,149 件削除。事後: ファイル数 17,411・manifest 同一・欠落 0・画面/アセット 200。`.git` は 1.0GB のまま（履歴の縮小は P4）。
- 2026-12-23: P4 は実施しない（上記）。全フェーズ完了。BUILD_PLAN1/MANAGER1/BUILD1_PROMPT を `z_instructions/archived/` へ移動し、`CLAUDE.md`・`DEPLOY_SAKURA.md` の参照パスを更新。ChangelogSeeder は、利用者向けの変更ではない（開発・配信方式のみ）ため追記しない。
