# WSCHED_MANAGER1 — 週間スケジュール 進捗管理

仕様・設計: `WSCHED_PLAN1.md` / 新セッション用: `WSCHED1_PROMPT.md`

## 作業フロー
1. 関連コードを読む → 2. 設計確認 → 3. フェーズごとに実装 → 4. Vue/JS 変更後 `npm run build` → 5. テスト → 6. 利用者がブラウザ確認（Claude は依頼時のみ）
- Artisan はコンテナ内（`docker compose exec laravel bash -lc "php artisan ..."`、storage 書き込み系は `--user sail`）
- 日付は UTC/JST ルール遵守（`week_start` は `'date:Y-m-d'`、Vue は `toLocaleDateString('sv-SE')`）
- 新規ページ前に `CONSOLIDATED_01_layout_and_ui.md` を確認
- 本番反映・SSH・取り込み実行は**事前に内容を提示して確認**

## 進捗一覧
| P | 内容 | 状態 |
|---|---|---|
| 0 | ヒアリング・設計書作成 | ✅ 2026-12-03 完了（設計承認済み） |
| 1 | DB・Model・権限サービス | ✅ 2026-12-03 |
| 2 | ルート・Controller・タブ | ✅ 2026-12-03 |
| 3 | 閲覧モード | ✅ 2026-12-03 |
| 4 | 編集モード・オートコンプリート | ✅ 2026-12-03 |
| 5 | 前週からコピー | ✅ 2026-12-03 |
| 6 | 印刷 | ✅ 2026-12-03 |
| 7 | Excel 取り込み | 🟡 コマンド・テスト完了。**本番実行は未**（対応表の確認待ち→さくらへデプロイ→dry-run→本実行） |
| 8 | テスト・文書・デプロイ | 🟡 Changelog・CONSOLIDATED_01/09 更新済。さくらデプロイ・本番 migrate・Seeder・取り込みは未（ユーザー確認後） |

## 本番で確認済みの事実（2026-12-03、SSH 読み取りのみ）
- 鈴木チーム #6（リーダー鈴木 和人）／矢山チーム #7（矢山 昌伸）／土屋チーム #8（土屋 裕士）。いずれも dept=情報出版、`team_type=unit`。3チームのメンバーに重複なし
- 情報出版（#3, type=department）のリーダー=鈴木 和人、サブリーダー=土屋 裕士・北山 紅
- 鈴木チームのサブリーダーは未設定（北山さんは #3 のサブリーダー）
- 雇用区分 `users.employment_type`: regular / contract / dispatch / outsource。並び順 `users.sort_order`
- Excel の最新シート: 矢山G=`2026 1130-1204`（最終タブ）／鈴木G=`2026 1130-1204`（先頭タブ）／制作=`2026_1124-1127`（先頭タブ）

## 作業ログ
- 2026-12-03: ヒアリング（9項目）と本番チーム構成の確認、PLAN/MANAGER/PROMPT 作成。
- 2026-12-03: 設計承認。D-1〜D-3・取り込み週を確定（Admin 閲覧可／備考もコピー／last-write-wins／11/30週）。フェーズ1開始。
- 2026-12-03: P1〜P6 実装完了（ローカル）。テスト16件成功・npm run build 済み。ローカル DB は migrate 済み。ブラウザ確認はユーザー。印刷ページは AppLayout を使わない独立レイアウト（Portfolio/View と同じ例外）。
- 2026-12-03: P7 取り込みコマンド `weekly-schedule:import` と抽出結果（113件→空行1除外・112件）を作成。担当者の対応表案を `z_instructions/wsched_import/mapping.json` に作成（ユーザー確認待ち）。Changelog `weekly-schedule-1`、CONSOLIDATED_01/09 追記。

- 2026-12-30 チーム再編（team 7 を矢山→平賀チームに改名・リーダー変更）。旧リーダー矢山さんの team_user が role=owner のまま残り、編集画面から外せず案件が移らなかった → team_user id=70 を削除し realign で 12/28・1/4 週の各25件を鈴木チームへ移動。再発防止を本番反映（55a6760b2、土台 642887aff）: Leader/TeamController でリーダー変更時に旧リーダーを一般メンバーへ戻す／自動コピーで複数チーム所属者を二重にコピーしない／Seeder を平賀チームに。テスト29件成功。さくらの git merge は正常に完了（Killed なし）。

- 2026-12-30 更新ログ weekly-schedule-3 を本番に登録（cf561119c）。
