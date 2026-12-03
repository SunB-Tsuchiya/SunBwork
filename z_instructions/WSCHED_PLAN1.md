# WSCHED_PLAN1 — 週間スケジュール（情報出版 3チーム）設計

作成: 2026-12-03 / 状態: **設計承認済み（2026-12-03）・実装中**

## 1. 目的
情報出版が Excel（週ごとに1シート・チームごとに1ファイル）で管理していた「週間スケジュール」を SB サイトに組み込む。
Excel の並びはチームの実態と合っていなかったため、**SB の「チーム」（leader/teams）の所属に沿って振り分け直す**。

## 2. 確定した仕様（ヒアリング結果）
| # | 項目 | 決定 |
|---|---|---|
| 1 | 週の扱い | **週ごとに別データ**。「◀前週／今週／翌週▶」で切替。新しい週は「前週からコピー」で引き継ぐ。過去週は履歴として残る |
| 2 | チーム | 既存 `teams`（`team_user`）をそのまま使う。**鈴木チーム(#6) / 矢山チーム(#7) / 土屋チーム(#8)**（本番 ID。3チームに重複メンバーなし） |
| 3 | 編集権限 | メンバー=**自分が担当の行だけ**編集（追加は担当＝自分固定、コピー可）／チームのリーダー・サブリーダー=自チーム全行（担当の付け替え可）／**情報出版のリーダー・サブリーダー（鈴木・土屋・北山）=3チームすべて** |
| 4 | 取り込み | **最新1週分だけ** Excel から取り込み、担当者の所属チームで振り分け直す。事前に「担当者名→SBユーザー」対応表を利用者が確認してから登録 |
| 5 | 案件連携 | 品目に入力すると登録済み案件（ProjectJob）が候補に出る。選ぶとクライアント・品目・営業・頁数が一括入力＋案件に紐づけ。無ければ自由入力（紐づけなし） |
| 6 | 列 | 担当／クライアント／品目／★（新規入稿）／営業／頁数／備考（複数行）。「更新済」は作らず、**最終更新日時・更新者を自動記録して表示** |
| 7 | 行の並び | 担当者は**ユーザー設定の並び順（`users.sort_order`、0 は末尾）**。同一担当者内は**ドラッグで手動並べ替え**。追加行はその担当者の末尾 |
| 8 | 印刷 | **A4縦**。「このチームを印刷」と「全チームを印刷」の両方 |
| 9 | 閲覧 | 情報出版の正社員・契約社員は**3チームすべて閲覧可**（上部タブで切替）。それ以外はタブ非表示 |
| - | 画面モード | **閲覧モード**（Excel 風の罫線表）と**編集モード**を切替 |
| - | タブ位置 | ナビの「ユーザー設定」の**直前**に「週間スケジュール」 |

## 3. 表示対象の条件
- `company_id` = サン・ブレーン、`department_id` = 情報出版、`employment_type` ∈ (`regular`,`contract`)。SuperAdmin は全権。
- **担当の候補**はそのチームのメンバーのうち正社員・契約社員（派遣・外注は候補に出さない）。
- チームから外れた人の既存行は消さず、その週の表の末尾に「（元メンバー）」として残す。

## 4. DB 設計（SB 専用なので `suna_` 接頭辞なし）
**`weekly_schedule_teams`**（対象チームの指定。管理画面は作らず Seeder で 鈴木/矢山/土屋チーム名から登録）
`id, team_id(unique), sort_order, timestamps`

**`weekly_schedule_rows`**
| カラム | 型 | 備考 |
|---|---|---|
| id | bigint | |
| company_id | fk | 会社別分離（必須） |
| team_id | fk | |
| week_start | date | **月曜日**。Model cast は `'date:Y-m-d'`（UTC/JST ルール①） |
| user_id | fk | 担当（nullable 不可） |
| client_name | string | 表示用の文字列（案件選択時は案件のクライアント名をコピー） |
| client_id | fk nullable | |
| item_name | string | 品目 |
| project_job_id | fk nullable | 案件との紐づけ |
| is_new | bool | ★ |
| sales_rep_name | string nullable | 営業 |
| page_count | string nullable | 「36」「一式」「4教科②」など文字列 |
| note | text nullable | 備考（複数行） |
| sort_order | unsigned int | 週×チーム×担当内の並び |
| created_by / updated_by | fk nullable | 最終更新者 |
| timestamps | | `updated_at` を「最終更新」表示に使う（表示は JST） |
index: `(company_id, team_id, week_start)`

## 5. 権限の実装方針
`app/Services/WeeklySchedule/WeeklyScheduleAccess.php` に集約:
- `canView(User)`（情報出版の正社員・契約社員／Admin／SuperAdmin） / `visibleTeams(User)` / `canEditRow(User, Row)` / `canCreateFor(User, Team, assigneeId)` / `isScheduleAdmin(User)`（情報出版 dept チーム #3 の leader＋sub_leaders ＝ 3チーム全編集）
- Controller・FormRequest の両方で必ず通す（画面の出し分けだけに頼らない）。
- 共有 Inertia prop: `auth.canAccessWeeklySchedule`（`HandleInertiaRequests`）。

## 6. 画面
- ルート: `routes/weekly_schedule.php` のクロージャを**ロール別ルートグループ内**で呼ぶ（portfolio と同じ方式。`user.` / `coordinator.` / `leader.` / `clerk.` / `admin.` / `superadmin.weekly_schedule.*`。接頭辞なしだと全員が User ナビになる）。
- ページ: `Pages/WeeklySchedule/Index.vue`（AppLayout `:fluid="true"`）／`Pages/WeeklySchedule/Print.vue`（印刷用。`team=all|{id}`、読み込み後 `window.print()`）。
- **閲覧モード**: Excel 風（罫線・細字・★・備考の改行保持）。担当者ごとに塊で表示し、先頭行のみ担当者名。右端に「最終更新 12/3 10:20 平賀」。
- **編集モード**: 行ごとの入力。品目はオートコンプリート、「＋行を追加」、行コピー、削除、ドラッグ並べ替え（sortablejs。portfolio `Manage.vue` の `revertDom` 方式）。保存は行ごと（変更→フォーカス離脱で保存し toast）。
- 上部: チームタブ（鈴木/矢山/土屋）・週ナビ・[前週からコピー]・[編集モード]・[印刷]・[全チーム印刷]。
- 「前週からコピー」（**確定**: 運用は「前週をコピーして書き換え」）: 直前の既存週から、**その人が編集できる行**のうち未登録のもの（担当＋クライアント＋品目が同じ行は重複させない）をコピー。リーダー・サブリーダーは自チーム（情報出版の管理者は3チーム）の全行を一括コピー。**備考もコピー**。新しい週が空のときは画面に目立つ形でボタンを出す。
- 印刷 CSS: `@page { size: A4 portrait; margin: 10mm }`、フォント 8〜9pt、列幅固定、`tr { break-inside: avoid }`、全チーム印刷はチームごと改ページ。ヘッダーに「情報出版 週間スケジュール ○○チーム 2026/11/30〜12/4」。

## 7. オートコンプリート API
`GET weekly-schedule/api/suggest?kind=item|client|sales&q=`（`company_id` で絞り込み）
- item: `ProjectJob`（title LIKE。完了済みも含めるが未完了を優先）→ `{id,title,client_id,client_name,sales_rep,page_count}`
- client: `Client`（`is_dormant=false`）／sales: 営業担当（`sales_rep` / `PrepresSalesRep`）。実装時に既存の選択肢ソースを確認して合わせる。
- axios の boolean クエリは使わない（過去の 422 事故。メモリ参照）。

## 8. Excel 取り込み（1回限り・最新1週）
1. Python（`zipfile`）で3ファイルの**最新週シート**を JSON 化（ふりがな `<rPh>` を除去して抽出。備考は複数行に跨るため前行にひもづけて結合）。
2. 担当者名→SBユーザーの**対応表を作成して利用者に提示・確認**。
3. 確認後、`php artisan weekly-schedule:import --dry-run` → 内容確認 → 本実行。担当者の**所属チームで振り分け**（Excel のファイル区分は無視）。所属チーム不明の担当者は「未振り分け」として一覧し手動対応。
4. 案件との紐づけは取り込み時は行わない（文字列のみ）。必要なら後で行ごとに選び直す。
- 制作ファイルの最新シートは `2026_1124-1127`だが、**11/30 の週に載せる**（確定）。
- 本番への取り込みは DEPLOY_SAKURA.md の手順＋ユーザー確認後に実施（SSH コマンドは事前提示）。

## 9. 変更ファイル一覧（予定）
新規:
- `database/migrations/2026_12_xx_create_weekly_schedule_tables.php`
- `database/seeders/WeeklyScheduleTeamSeeder.php`
- `app/Models/WeeklySchedule/WeeklyScheduleRow.php`、`WeeklyScheduleTeam.php`
- `app/Services/WeeklySchedule/WeeklyScheduleAccess.php`
- `app/Http/Controllers/WeeklySchedule/ScheduleController.php`（index/print/store/update/destroy/reorder/copy_previous）、`SuggestController.php`
- `app/Http/Requests/WeeklySchedule/RowRequest.php`
- `app/Console/Commands/WeeklyScheduleImport.php`
- `routes/weekly_schedule.php`
- `resources/js/Pages/WeeklySchedule/Index.vue`、`Print.vue`
- `resources/js/Components/WeeklySchedule/ScheduleTable.vue`、`ScheduleEditRow.vue`、`ItemAutocomplete.vue`
- `tests/Feature/WeeklySchedule/*Test.php`
変更:
- `routes/web.php`（クロージャ呼び出しをロール別グループに追加）、`resources/js/ziggy.js`（再生成）
- `app/Http/Middleware/HandleInertiaRequests.php`（`canAccessWeeklySchedule`）
- `resources/js/layouts/AppLayout.vue`（`getTopTabActive` に `.weekly_schedule.` 分岐）
- 各 `Components/Tabs/*NavigationTabs.vue`（「ユーザー設定」の直前にタブ追加）
- `database/seeders/ChangelogSeeder.php`、`CONSOLIDATED_01` / `CONSOLIDATED_09`

## 10. フェーズ
| P | 内容 |
|---|---|
| 1 | migration・Model・Seeder・WeeklyScheduleAccess＋権限テスト |
| 2 | ルート・Controller・タブ・prop（閲覧のみ表示できる状態） |
| 3 | 閲覧モード（Excel 風）・週ナビ・チームタブ |
| 4 | 編集モード（追加/編集/削除/コピー/並べ替え）＋オートコンプリート |
| 5 | 前週からコピー |
| 6 | 印刷（1チーム／全チーム、A4縦） |
| 7 | Excel 取り込み（対応表確認→ dry-run →本実行） |
| 8 | テスト・build・ChangelogSeeder・CONSOLIDATED 更新・archived へ移動・さくらデプロイ（別途確認） |

## 11. 未確定・確認したい点
- ~~D-1~~ **確定**: 閲覧は「情報出版の正社員・契約社員」＋**Admin（閲覧のみ）**＋SuperAdmin（全権）。
- ~~D-2~~ **確定**: 前週コピーは備考もコピー。
- ~~D-3~~ **確定**: 同時編集は行単位の last-write-wins（編集ロックは作らない）。
- ~~取り込みの週~~ **確定**: 3ファイルとも **2026-11-30〜12-04 の週**に載せる（制作は 11/24 週の最新シートを使用）。
- D-4: 対象チームの追加・変更の管理画面は作らない（Seeder／DB 直）。
