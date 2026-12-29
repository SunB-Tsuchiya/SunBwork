# CONSOLIDATED_09 - ドメインルール詳細リファレンス

CLAUDE.md から移した詳細ルール。機能追加・修正時に必ず参照すること。

---

## 校正予約

- 校正予約は、通常校正依頼の `proof_requests` ではなく `proof_reservations` に保存する。
- 予約を作成しただけでは校正依頼受信箱・校正ジョブ管理へ追加しない。
- `requested_at_mode` / `deadline_mode` がともに `datetime` で開始 < 終了の場合のみ、校正カレンダー登録を許可する。
- 自由記述の予定を日時へ推測変換しない。
- 同一案件の予約は、タイトル一致、または依頼予定日・締め切り日の組み合わせ一致（JSTの日付単位、時間無視）で重複候補とする。
- 重複候補は自動削除せず、ユーザーが確認ダイアログで承認した場合のみ保存する。
- 校正予約の「削除」は物理削除ではなく `status=deleted` とし、監査可能な履歴を残す。

---

## 権限・ロール設計ルール

**ロール階層:** SuperAdmin > Admin > Leader / Coordinator > **Clerk** > User

**Clerk ロール（2026-04-02 追加）:**
- `user_role = 'clerk'` / バッジカラー: 紫（`bg-purple-100 text-purple-800`）/ 表示名: 「事務・経理」
- Coordinator と同等以上の権限
- `AdminUserController` バリデーション: `in:admin,leader,coordinator,clerk,user`
- `UserTable.vue` / `Admin/Users/Index.vue` の `getAssignmentText()` / `getAssignmentBadgeClass()` 両方に定義が必要

**Clerk カレンダー（2026-08-20 追加）:**
- Clerk のタブメニュー「カレンダー」（route: `clerk.calendar`）。TeamRoom のスケジュール機能（`TeamScheduleCalendar.vue` /
  `TeamWeekPlanner.vue`）を移設したもの。
- Clerk にはチームの概念が無いため、`team_id` ではなく **`company_id` でデータをスコープ**する
  （新テーブル `clerk_events` / `clerk_week_posts`、モデル `ClerkEvent` / `ClerkWeekPost`）。
- アクセス制御は既存の `clerk` ミドルウェア（`ClerkMiddleware`）をそのまま使用。許可ロール（clerk / admin /
  superadmin / 部署リーダー）が、そのままカレンダーを共有するメンバーの範囲になる。
- 会社IDの解決は `Clerk\AnnouncementController` と同じパターン:
  `$user->isSuperAdmin() ? session('superadmin_context.company_id') : $user->company_id`
- **予定の編集・削除に所有者チェックは無い。** TeamEvent（team_events）は「作成者本人 or SuperAdmin のみ編集可」
  だが、Clerk は少人数（2〜3名）で予定を共同管理する運用のため、`ClerkEventController` /
  `ClerkWeekPostController` では意図的に所有者チェックを外している（company_id が一致してミドルウェアを
  通過していれば誰でも編集・削除できる）。他ロールへの機能展開時にこの権限モデルをそのまま流用しないこと。
- コントローラ: `app/Http/Controllers/Clerk/ClerkCalendarController.php`（画面表示）/
  `ClerkEventController.php`（予定CRUD・CSV入出力・完了トグル）/ `ClerkWeekPostController.php`（週の掲示板）/
  `ClerkCalendarColorController.php`（色設定）
- フロント: `Pages/Clerk/Calendar/Index.vue` / `Components/Clerk/ClerkScheduleCalendar.vue` /
  `Components/Clerk/ClerkWeekPlanner.vue` / `Components/Clerk/ClerkCalendarColorPanel.vue`

**Clerk カレンダーの色分け・完了機能（2026-08-20 追加）:**
- 予定に `color_key`（`clerk_events.color_key`）を設定できる。パレットは `Prepress/Board.vue` の
  `CARD_COLORS` と同じ11色（indigo/blue/cyan/teal/green/yellow/orange/red/pink/purple/gray）。
  フロントの定義は `resources/js/Components/Clerk/clerkEventColors.js`（`CLERK_EVENT_COLORS`）。
- 各色のラベルは **会社ごとに自由記入**（`clerk_calendar_colors` テーブル、`company_id` + `color_key` で
  ユニーク）。Prepress/Operator の色設定（`PrepressColorAssignment` / `OperatorCalendarColorAssignment`）は
  `user_id` を選ぶ全社共通1セットだが、Clerk はそれと違い自由記入・会社ごとに独立している点に注意。
  会社は後から増えるため、マイグレーションでの一括seedはできない。
  **`ClerkCalendarColorController::index()` が未作成の color_key を `firstOrCreate` で都度補完**してから返す
  （初回アクセス時に11行が自動生成される）。
- FullCalendar はイベント背景色を Tailwind クラスではなく inline style で塗る実装のため、`CLERK_EVENT_COLORS`
  は hex 値を持つ（Tailwind の 400番台、teal/green のみ 500番台で Board.vue と統一）。
- 完了は `clerk_events.completed_at`（真偽値カラムではなく日時）で管理。トグルは
  `PATCH clerk.calendar.events.complete`。**完了表示は「グレーアウト」ではなく「その色のまま opacity を
  下げてタイトルに取り消し線」**（色分けの意味を保つため意図的にグレーアウトを避けている）。
  カレンダー・週間プランナー・スケジュール一覧パネルの3箇所で統一。

**Admin 権限フラグ（`admin_permissions`）:** `company_management` / `user_management` / `team_management` / `diary_management` / `client_management` / `workload_analysis` / `worktype_setting` / `work_record_management`

**Leader 権限フラグ（`leader_permissions`）:** `client_management` / `diary_management` / `workload_analysis` / `workload_setting` / `work_record_management` / `dispatch_management` / `project_job_overview`

**権限チェック Trait:** `ChecksAdminPermission` / `ChecksLeaderPermission`。レコードなしは全権限 ON。

**Leader スコープ:** 部署リーダー（`team_type='department'`）→ 自部署全体 / ユニットリーダー → 自チームのみ / サブリーダー（`team_sub_leaders` ピボット）→ 担当チームのみ

**タブ表示制御:** `HandleInertiaRequests` で `auth.adminPermissions` / `auth.leaderPermissions` を共有。`perm === null` は全フラグ ON。チーム管理・権限管理ページはフラグ制御対象外。

**SuperAdmin が Admin 権限設定ページにアクセスする場合は `'admin'` プレフィックスを返す（`'superadmin'` ではない）。**

---

## ロール共有ページのルーティングルール

AppLayout.vue の `currentRouteContext` computed はルート名プレフィックスでタブを決定:
- `superadmin.*` → superadmin / `admin.*` → admin
- `leader.*` or `workload_setting.*` → leader
- `coordinator.*` or `project_jobs.*` → coordinator
- それ以外 → 必ず `'user'` を返す（user_role にフォールバックしてはいけない）

複数ロール共有ページでは `routePrefix` computed（Vue）と `routePrefix()` メソッド（PHP）でロール別にルートを解決する。

**Clients テーブルの注意:** DBカラムは `notes`。フォームフィールド名 `detail` との乖離に注意。

---

## project_job_assignments 統合テーブル設計（重要）

`project_job_assignments` が **JobBox・MyJobBox 両方の唯一のテーブル**。`project_job_assignment_by_myself` テーブルは migration 500001 で統合・削除済み。

**区別ルール:**
- `sender_id = user_id` → **自己割当**（旧 project_job_assignment_by_myself）
- `sender_id ≠ user_id` or NULL → **Coordinator 割当**

2026-10-16 の本人宛て依頼: Coordinator の割当画面から自分を担当者にして依頼する場合も依頼ジョブ。割当レコードの `sender_id` は NULL にし、実際の送信者IDは `job_assignment_messages.sender_id` と通知に保持する。JobBox の本人受信一覧は、割当が `sender_id IS NULL` の場合には本人が送った依頼メッセージも表示する。自分で作るマイジョブの `sender_id = user_id`、他人宛て依頼の区分は従来どおり。既存8649は条件付きで1件だけ修正する計画で、他の既存データには自動適用しない。

**スコープ（ProjectJobAssignment モデル）:**
```php
scopeSelfAssigned()        // whereColumn('sender_id', 'user_id')
scopeCoordinatorAssigned() // sender_id != user_id OR sender_id IS NULL
```

**統合時に追加されたカラム:** `completed` / `scheduled` / `scheduled_at` / `read_at` / `start_time`

**`desired_start_date` は存在しない（意図的に除外）。** 期間フィルターは `desired_end_date` を使うこと。

**`ProjectJobAssignmentByMyself` モデル:** `ProjectJobAssignment` を継承したエイリアス（後方互換）。新コードでは `ProjectJobAssignment::selfAssigned()` スコープを使うこと。

**JobBox vs MyJobBox:**
| 機能 | データソース | 完了ルート |
|------|-------------|-----------|
| JobBox | `job_assignment_messages` JOIN | `jobbox.assignments.complete` |
| MyJobBox | 直接（`selfAssigned()` スコープ） | `myjobbox.assignments.complete` |

**MyJobBox インデックス仕様:**
- Inertia props ローカルコピー: `const toPlain = (arr) => arr.map(item => ({...item}))`
- 完了後の更新: `localAssignments.value.splice(idx, 1, {...obj, completed: true})`
- 期間フィルター: `COALESCE(desired_end_date, created_at)` でデフォルト当月

**ステータス値とバッジカラー:**
| ステータス | バッジ |
|-----------|-------|
| 完了 | `bg-yellow-100 text-yellow-800` |
| セット済み | `bg-blue-100 text-blue-800` |
| 確認済み | `bg-green-100 text-green-800` |
| 進行中/受信済み | `bg-indigo-100 text-indigo-800` |
| その他 | `bg-gray-100 text-gray-700` |

---

## セキュリティ・認証ルール

- SPA 向けエンドポイントは必ず `web` ミドルウェア（`routes/web.php`）に置く
- HTML/Markdown は `HTMLPurifier`（サーバ）/ `DOMPurify`（フロント）でサニタイズ。`App\Services\HtmlSanitizer` を経由すること
- ファイルメタは最小情報のみ返す（`original_name`, `mime`, `size`, `path`, `url`）

---

## 添付ファイルルール

**保存先:** `storage/app/public/attachments/`。命名: `<uuid>_<original_name>`（`..`, `/`, `\` は `_` に置換）

**配信:** ストリーミングエンドポイント経由（`/chat/attachments` / `/bot/attachments` / `/attachments/signed`）

**重要ファイル:** `AttachmentService.php`（保存・サムネイル）/ `AttachmentController.php`（配信）/ `Helpers/attachment.js`（フロント URL 正規化）

---

## カレンダー・イベントルール

- FullCalendar には Vue の reactive Proxy をそのまま渡さない → `structuredClone` などで plain オブジェクトを渡す
- 日付: サーバは UTC、フロントは JST で変換に注意
- `EventController::complete()`: `project_job_assignments.completed` のみ更新
- Events/Show.vue パンくずバー: `events.project_job_assignment_id` は `project_job_assignments` への FK

**カレンダー（/calendar）とスケジュール（/schedule）の関係:**
- 両者は同一の `events` テーブルを共有。編集・削除権限は `event.user_id === 自分` のみで判定（`EventPolicy` / `ScheduleEventController::authorizeEdit()`）。`events.organizer_id` カラムは存在するが `store()` で一度もセットされておらず未使用。
- 他人が主催する会議に招待されただけの人は、その予定をカレンダー・スケジュールどちらからも編集・削除できない（意図された挙動）。辞退（`ScheduleAttendeeController::respond`, status=declined）すれば自分の一覧から除外されるが、これは「無かったことにする」だけで実績記録にはならない。
- **実績として自分名義にコピーする機能**（`ScheduleEventController::materialize()`）: 招待された会議の詳細（`EventDetailModal.vue`）で「実績として記録する」を押すと、`events.source_schedule_event_id` で元イベントを参照した自分名義の新規 `events` 行が複製される。以後は通常のカレンダー予定として自由に編集・削除でき、元イベントの変更・削除には一切影響されない（`source_schedule_event_id` は `onDelete('set null')`）。認可条件は「`schedule_attendees` に `status != declined` の行があること」のみ（`authorizeView()` の visibility チェックは使わない — private 会議でも招待されていれば複製できるべきため）。
- 複製イベントは `is_materialized_copy`（bool, 独立カラム）で判定する。`source_schedule_event_id` は元イベント削除時に `null` 化されるため、「複製かどうか」の判定に使ってはいけない。
- `ScheduleEventController::range()` は、自分が既に実績コピー済みの元イベントを「招待イベント」表示から自動的に除外する（二重表示防止）。
- 工数分析（`WorkloadAnalyzerController`）は `Event::where('user_id', ...)` のみ集計するため、招待されただけ（コピー未作成）の会議時間はカウントされない。コピー後は自分名義の通常イベントとして自然にカウントされる。
- スケジュール側の変更・削除をカレンダー画面にリアルタイム反映する仕組み（Echo/WebSocket・ポーリング）は現状無い。日付範囲変更やページ再読み込みで再フェッチされるまでは、別画面で行った変更が反映されないことがある。

**`/calendar` ページの表示重複に注意:** `UserCalendar.vue` の `allEvents` は `companyEvents`（`schedule.events.range`）と `personalEvents`（`calendar.events.range`）を統合するが、`event_item_type_id` を持つ個人イベントは両方の API から返るため、**id ベースで重複除去してから統合する**（`allEvents` computed 内で実施済み）。この2エンドポイントを個別に触る場合は重複表示が再発しないか必ず確認すること。

**`interruption_minutes`（重複時間）再計算のトラップ:** `CalculatesEventTime::recalcInterruptionMinutes()` / `EventController::destroy()` / `ScheduleEventController::destroy()` 内で、重複相手のイベントを取得する際に **`get([...])` へ `user_id` を含めないと、その相手イベントに対する `recalcSingleStoredInterruption()` の再計算が `user_id` 欠如により常に 0 にリセットされる**（2026-07-03 に発見・修正済み）。同様のパターンで候補イベントを取得し `recalcSingleStoredInterruption()` に渡す新規コードを書く場合は、`select` に必ず `user_id` を含めること。

**`room_reservation_id` が紐づくイベントの編集・削除ガード:** 会議室予約に紐づく `events` 行は、`ScheduleEventController::update()/destroy()` だけでなく **`EventController::update()/destroy()/update_from_calendar()` にも同じガード（`room_reservation_id` があれば 422）が必要**。`room_reservations.event_id` には FK 制約が無いため、ガード無しで削除すると `room_reservations` 側に孤立レコードが残る（2026-07-03 に発見・修正済み）。

---

## CSV アップロード実装パターン

ルート定義はリソースルートより前に: `csv/upload` / `csv/preview` / `csv/store` / `csv/sample`

Vue ページ: `CsvUpload.vue`（ファイル選択）→ `CsvPreview.vue`（確認後 store へ POST）

サンプル CSV は BOM 付き UTF-8 で返す（`"\xEF\xBB\xBF"` プレフィックス）。

---

## AI / チャット ルール

- OpenAI キーは環境変数 `OPENAI_API_KEY` で管理
- AI 生成コンテンツは必ず DOMPurify / HTMLPurifier でサニタイズ
- `BotController.php`: `totalCharsIncluded` の初期化漏れに注意

---

## ワークロード解析

**関連ファイル:** `WorkloadAnalyzerController.php` / `AnalysisPanel.vue` / `WorkloadAnalyzer/` 配下の Index / Show / CategoryRank / Settings

**ルーティング:** 静的ルートをパラメータ化ルートより前に配置。

**生スコア計算式:**
```
ステージ/サイズ/種別 = Σ (ページ × 係数 × 難易度係数)
残業(通常, ≤180分/日) = 合計分 × 通常残業係数
残業(超過, >180分/日) = 合計分 × 超過残業係数
```

**パーセンタイル変換（0〜100）:** 同部署内 `assignment_name` グループ。N≥3 → 同職種内、N<3 → 部署全体フォールバック。

**計算変更時の注意:** `$calcAggregates`（index用）と `$computeUserCategoryScores`（show用）の**両方**を変更。残業閾値（180分）は3箇所に存在。

`work_item_types` と `sizes` に `group` カラムあり。コントローラーで取得する際は **`group` カラムを必ず含めること**。

---

## CI（GitHub Actions）ルール

- `.github/workflows/lint.yml`: PHP Pint + Prettier + ESLint
- `.github/workflows/tests.yml`: Pest テスト — **CI は SQLite 使用**（MySQL サービス未設定）

**ローカル（Docker）と CI で DB が異なる:**

| 環境 | DB | 設定 |
|---|---|---|
| ローカル Docker テスト | MySQL `sunbwork_testing` | `phpunit.xml` の `DB_CONNECTION=mysql` |
| GitHub Actions CI | SQLite（インメモリ） | `.env.example` に DB 設定なし → デフォルト動作 |

**MySQL 固有構文を含むマイグレーションには SQLite ガード必須:**
```php
// MySQL専用 JOIN UPDATE など
if (Schema::hasTable('n_publication_entry_exams') && DB::getDriverName() !== 'sqlite') {
    DB::statement('UPDATE ... INNER JOIN ...');
}
```
`MODIFY`・`DROP FOREIGN KEY`・`AUTO_INCREMENT`・`information_schema` 参照・JOIN UPDATE を含むマイグレーションに追加。

---

## Migration / Seeder ルール

- 全本番 Seeder は冪等性必須: `firstOrCreate` / `updateOrCreate` / `upsert`（`insert` は使わない）
- 開発サンプルデータ: `DatabaseSeeder.php` の `$sampleData = true` で有効化
- **「その他」レコード:** `clients` / `project_jobs` / `work_item_types` / `event_item_types` / `assignments` は `OtherClientProjectSeeder` または Migration で事前登録済み

**本番必須 Seeder:** `CompanySeeder` / `DepartmentSeeder` / `AssignmentSeeder` / `TeamSeeder` / `WorkItemTypesSeeder` / `SizesSeeder` / `StagesSeeder` / `DifficultiesSeeder` / `StatusesSeeder` / `OtherClientProjectSeeder`

---

## 日報（Diary）実装ルール

- `DiaryController::store()` で `created_at` / `updated_at` を明示的にセットしない
- 既存日報チェックは `where('date', $date)` を使う（`whereDate('created_at', $date)` は誤り）
- Quill エディタへの外部コンテンツセット: `form.content` への代入と `editorInstance.setContents(delta)` の両方が必要

**TimelineDiary コンポーネント（`resources/js/Components/TimelineDiary.vue`）:**
- `ResizeObserver` でラッパー幅をリアクティブ取得。`minWidth` をピクセルで強制しない（水平スクロールが発生する）
- 夜勤モード: `defaultWorktype.start_time >= 16:00` の場合 `slotMaxTime: '30:00:00'`（翌6時）

**日報の添付ファイル（2026-09-18 改修）:**
- 画像・ファイルは本文（Quillエディタ）に埋め込まない。`resources/js/Composables/useDiaryAttachments.js` でアップロード（`/api/uploads`）→ステージング→保存時に `attachment_ids`（配列）をフォームと一緒に送信する方式に統一。
- サーバー側は `DiaryController::attachUploadedAttachments()` が `attachment_ids` を検証（`user_id === Auth::id()` かつ `status === 'ready'` のみ許可）した上で `AttachmentService::attachPivot()` により `attachmentables` ピボットへ紐付ける。`store()`/`update()` の両方で共通利用。
- 添付ファイル一覧の取得・整形（署名付きURL・サムネイルURL付与）は `DiaryController::formatDiaryAttachments()` に集約。`show()` と `edit()` の両方で使う。
- **旧方式（`[[attachment:id:filename]]` プレースホルダを本文からスキャンして紐付ける処理）は廃止済み。** 過去に保存された日報の本文には、旧方式（同期アップロード時に直接 `<img>` を埋め込んだもの、または非同期フォールバック時のプレースホルダ）がそのまま残っており、データ移行は行っていない。`Diaries/Show.vue` は互換性のため、本文からの抽出・プレースホルダのポーリング置換ロジックをそのまま残してある（新規保存分では使われない）。
- `Create.vue` / `Edit.vue` / `Show.vue` はいずれも `useDiaryAttachments()` を使い、アップロード・削除・プレビューモーダルの実装を共通化している。

---

## ユーザー設定・カレンダー勤務日程ルール

- `user_settings` — デフォルト勤務形態（`worktype_id`）・カレンダー表示設定
- `user_monthly_schedules` — 日ごと上書き（`year_month` + `schedule` JSON）
- 解決優先順: `user_monthly_schedules` > `user_settings.worktype_id` > 一覧の先頭
- `worktype_id` 変更時は `user_monthly_schedules` を全削除（日次設定リセット）

---

## 雇用形態管理（派遣・業務委託）ルール

**テーブル:** `users.employment_type`（regular/contract/dispatch/outsource）/ `user_employment_settings` / `dispatch_profiles`

**日報義務判定:** `user_employment_settings` レコードあり → そのフラグ / なし → regular/contract は必須、dispatch/outsource は任意

**User モデルメソッド:** `isDiaryRequired()` / `employmentTypeLabel()` / `employmentSetting()` / `dispatchProfile()`

**AssignmentForm:** dispatch/outsource ユーザー選択時にオレンジ警告ボックスを表示。コントローラーの members 配列に `employment_type` / `employment_type_label` を含めること。

---

## Coordinator 割当フロー

**案件選択中間ページ:** `coordinator.project_jobs.assignment_select` → `SelectProject.vue` → assignments.create へ遷移

**AssignmentForm.vue:** `mode='coordinator'`（デフォルト）と `mode='user'`（自己登録）で動作切り替え。Coordinator 保存は必ず `router.post()`（`inertiaFetch` では 419 CSRF エラー）。

**AssignmentForm.vue（アサイン編集、2026-04-08 実装）:**
- `isEditMode` computed: `assignments[0].id` があれば既存レコードの編集
- 編集時: 「保存して再送信」（緑）＋「送信せず保存」（グレー）の2ボタン
- `send_immediately: true` の場合: 既存 `JobAssignmentMessage` を全削除 → 再作成 → broadcast

**ProjectJob 登録時の案件名重複チェック:**
- `ProjectJobController::checkDuplicate()` — `normalizeTitle()` 適用後に比較
- ルート: `POST coordinator/project_jobs/check-duplicate` → `coordinator.project_jobs.check_duplicate`
- 警告モーダルは任意登録可（クライアント重複チェックと違い強制ブロックしない）

**ProjectJob 登録時の受注番号（jobcode）重複チェック（2026-05-23 実装）:**
- `store()` および `update()` でバリデーション後に jobcode の重複を確認
- `update()` は自身を除外して判定（`where('id', '!=', $projectJob->id)`）
- 重複時は `withErrors(['jobcode' => 'この受注番号はすでに登録されています。'])` で差し戻し（強制ブロック）
- prepress（PrepressTicket）側は以前から同じ仕組みで実装済み

**Coordinator タブメニュー:** クライアント管理 → 案件一覧 → ジョブ一覧 → 案件カレンダー

**CoordinatorMiddleware:** Leader は `/coordinator/*` にアクセス不可。

---

## ProjectJob 共同管理

**ピボットテーブル:** `project_job_coordinators`（`project_job_id`, `user_id`, UNIQUE）

**候補者条件:** `user_role = 'coordinator'` **または** `assignments.code = 'shinko'`（進行管理）

**ProjectJob モデル:** `coordinators()` → `belongsToMany(User, 'project_job_coordinators')`

`store()/update()` — `sub_coordinator_ids` を受け取り sync（リーダー自身は除外）

---

## Leader 案件総覧

**ルート:** `leader/project-jobs` プレフィックス / コントローラ: `app/Http/Controllers/Leader/ProjectJobController.php`

**タブ表示条件:** `(isDepartmentLeader || isAdminOrAbove) && can('project_job_overview')`

**権限フラグ:** `leader_permissions.project_job_overview`（boolean, default true）

---

## Leader ユーザー管理タブ

- `LeaderNavigationTabs.vue`: 部署リーダーであれば権限フラグ不問でタブ最左端に表示
- `UserManagementController`: `requireLeaderPermission('user_management')` は全メソッドから削除済み

---

## ProjectJob 完了/未完了 機能

- ルート名: `coordinator.project_jobs.complete` / `coordinator.project_jobs.uncomplete`（必ず `coordinator.` プレフィックス。`project_jobs.complete` では 404）
- 完了済み案件ではジョブ作成をブロック: `ProjectJobAssignmentsController::create()` / `store()` の両方でチェック
- `User\ProjectJobController::projectsJson()`: `where('completed', false)` で完了済みを除外

**project_jobs テーブル注意（さくら本番）⚠️**
- `schedule` カラムはさくら本番に存在しない
- `ProjectJobController::update()` では `Arr::pull($data, 'schedule')` を `$projectJob->update($data)` の前に必ず呼ぶ

---

## ProgressSheet（進行管理表）実装ルール

**関連ファイル:**
- `app/Http/Controllers/Coordinator/ProgressSheetController.php`
- `resources/js/Pages/Coordinator/ProgressSheets/Show.vue`
- `resources/js/Components/ProgressTable.vue` / `ProgressCell.vue`

**canEdit() 権限チェック:**
```php
private function canEdit(User $user, ProjectJob $projectJob, ?ProgressSheet $sheet = null): bool
{
    $isOwner   = $projectJob->user_id === $user->id;
    $isSub     = $projectJob->coordinators()->where('users.id', $user->id)->exists();
    $isAdmin   = in_array($user->user_role, ['admin', 'superadmin']);
    $isCreator = $sheet && $sheet->created_by === $user->id;
    return $isOwner || $isSub || $isAdmin || $isCreator;
}
```
`show()` / `update()` / `destroy()` / `registerAsTemplate()` / `linkJob()` 全てに `$sheet` を渡すこと。

**jobLinkOnly パターン:** `canEdit=false` かつ `jobLinkOnly=true` で joblink セルのみ操作可能。

**User側 MyJob 登録フロー:**
ルート: `POST user/project-jobs/{job}/progress-sheets/{sheet}/link-job` → `user.project_jobs.progress_sheets.link_job`

**user型セル × joblinkセルのロック連動:** `ProgressTable.vue` の `lockedUserIdForCell()` が同グループ内 joblink セルの `assignment_user_id` を探し、user 型セルに `:locked-user-id` を渡す。

---

## 依頼ジョブとマイジョブの重複排除（2026-04-10 実装）

**`supersedes_assignment_id` FK:** マイジョブが依頼ジョブを置き換えたことを明示するカラム（自己参照FK）。

**Migration:** `2026_04_10_200001_add_supersedes_assignment_id_to_project_job_assignments.php`

**非表示ロジック:**
- JobBoxController: SQL `whereNotExists` サブクエリ
- Coordinator `show()`: PHP `array_filter` ＋ タイトル一致 fallback

**注意:** `source_assignment_id`（続きジョブチェーン用）とは別カラム。混同しないこと。

---

## 校正ジョブフロー（2026-05-30 統合）

**基本方針:** 校正ジョブ専用タブは廃止。通常の「依頼されたジョブ → マイジョブ」フローに統一。

**pja100（coordinator 割当の proof ジョブ）の特徴:**
- `job_type = 'proof'`
- `sender_id` = 校正管理者ID、`user_id` = 校正担当者ID（sender ≠ user）
- `coordinator_assignment_id = NULL`（旧 pja101 は廃止）

**pja101（廃止）:** 旧フローの中間作業スロット割当は廃止。代わりにカレンダーイベントを pja100 に直接作成。

**JobBox への表示:** `ProofRequestController::assignStore()` で `JobAssignmentMessage` を自動生成。プロが「依頼されたジョブ」タブに pja100 が自然に表示される。

**スケジュール設定:** `SavesProofWorkSlots` trait が pja100 に直接 `Event` を作成（`project_job_assignment_id = pja100.id`）。

**完了の連動（2パターン）:**
1. **PCなし校正者:** 校正管理者が `ProofRequestController::complete()` で完了 → ProofRequest 完了 + 通知
2. **PC有り校正者:** `MyProjectJobController::completeAssignment()` → `maybeCompleteProofRequest()` が ProofRequest を完了させ通知送信。supersedes_assignment_id 経由でも機能する（マイジョブにしたケース）

**進行表工数集計:** pja100 直接の Events + supersededBy な pja101 の Events の両方が集計対象（変更なし）。

**Coordinator 割当一覧の重複排除:**
```php
// job_type='proof' かつ coordinator_assignment_id IS NOT NULL（旧 pja101）を除外
->where(function ($q) {
    $q->where(function ($inner) {
        $inner->where('job_type', '!=', 'proof')->orWhereNull('job_type');
    })->orWhereNull('coordinator_assignment_id');
})
```

---

## マイジョブ 続きジョブ連動機能（2026-04-04 実装）

**`source_assignment_id`:** 日をまたいだジョブをチェーンするカラム（自己参照FK）。

**Migration:** `2026_04_04_200001_add_source_assignment_id_to_project_job_assignments.php`

**完了カスケード:** 続きジョブを完了にすると祖先ジョブも自動完了（深さ最大20）。`MyProjectJobController::completeAssignment()` 内で実装。

**⚠️ sender_id の注意:** `store()` で `sender_id` をフォームから渡さない場合は `$a['sender_id'] ?? $user->id` をデフォルトにすること（`null` になると `selfAssigned()` スコープに一致せず 404）。

---

## ジョブ通知機能（2026-04-07 実装）

**主要ファイル:** `app/Models/JobNotification.php` / `app/Services/JobNotificationService.php` / `app/Http/Controllers/JobNotificationController.php`

**Migration:** `2026_04_07_200001_create_job_notifications_table.php`

**通知タイプ:** `new_job` / `new_job_info` / `completed` / `completed_info` / `progress_registered` / `progress_completed`

**自己割当（`sender_id = user_id`）の完了は `completed` を送らない。**

**⚠️ 完了処理の注意:**
- `completeAssignment()` の引数型は `ProjectJobAssignment`（`ProjectJobAssignmentByMyself` にすると Coordinator 割当ジョブが 404）
- 通知時刻は UTC→JST 変換が必要（`toLocaleString('ja-JP', { timeZone: 'Asia/Tokyo' })`）

**進行管理表アクセス制御:** `User/ProgressSheetController::authorizeView()` の条件: 案件オーナー / サブCo / チームメンバー / Admin / `project_job_assignments` に割り当て済み

---

## Admin/Users/Edit フォーム仕様

Create.vue と同等のフルフォーム。フィールド: name / email / password / company_id / department_id / assignment_id / user_role / employment_type / position_title_id。

company_id → department_id → assignment_id のカスケードリセットあり。`Admin/UserController::edit()` で companies（部署・担当付き）と positionTitles を渡す。

---

## イルカボード（在籍ボード, 2026-05-15）

**テーブル:** `user_presence_statuses`

| カラム | 型 | 内容 |
|-------|-----|------|
| user_id | FK → users | |
| status | enum | `in_office` / `remote` / `out` / `off` |
| status_detail | text (nullable) | 自由記述 |
| updated_at | timestamp | |

**コントローラ:** `app/Http/Controllers/User/UserPresenceController.php`

**Vue:** `resources/js/Pages/User/IrukaBoard/Index.vue`

**ルート:**
- `GET user/iruka-board` → `user.iruka_board.index`
- `PUT user/presence` → `user.presence.update`

**カレンダー連動:** FullCalendar の `eventContent` で在籍状況バッジを表示。`user_presence_statuses` を EventController と同 props に含めて渡す。

---

## ゴーストユーザー（テストユーザー機能, 2026-05-13）

**追加カラム（`users` テーブル）:**
- `is_ghost` — boolean, default false
- `ghost_owner_id` — FK → users.id, nullable（どの管理者が所有するゴーストか）

**用途:** テスト用・仮ユーザー。通常の一覧・割当・ワークロード集計から除外する。

**管理:**
- `Admin/UserController` — `ghost_owner_id` 経由で SuperAdmin が管理
- `Admin/Users/Index.vue` — ゴーストユーザー表示トグル（デフォルト非表示）

**スコープ:** 通常クエリには `whereIsGhost(false)` または `where('is_ghost', false)` を付けること。

---

## 更新ログ（Changelog, 2026-05-23）

**テーブル:** `changelogs`

| カラム | 型 | 内容 |
|-------|-----|------|
| version | varchar(30), unique | バージョンスラッグ（例: `repair-5`） |
| title | varchar(200) | 一覧表示タイトル |
| released_at | date | リリース日 |
| summary | text | 一覧用概要（プレーンテキスト） |
| body | longText | 詳細本文（HTML, DOMPurify でサニタイズ） |
| design_files | JSON, nullable | 関連設計ファイル名の配列 |
| claude_notes | text, nullable | Claude 向けメモ |

**モデル:** `app/Models/Changelog.php`（casts: released_at → date, design_files → array）

**コントローラ:** `app/Http/Controllers/ChangelogController.php`
- `index()` — released_at 降順、id/version/title/released_at/summary のみ取得
- `show(Changelog $changelog)` — 全カラムを Inertia で渡す

**Seeder:** `ChangelogSeeder`（`updateOrCreate(['version' => ...])` で冪等性確保）

**ルート（認証不要）:**
- `GET /changelogs` → `changelogs.index`
- `GET /changelogs/{changelog}` → `changelogs.show`

**Vue:**
- `resources/js/Pages/Changelogs/Index.vue` — カード一覧
- `resources/js/Pages/Changelogs/Show.vue` — 詳細 + 設計ファイル折りたたみ

**SuperAdmin 専用:** `auth.user.isSuperAdmin` が true の場合、`design_files` を折りたたみセクションで表示（`auth.isSuperAdmin` は存在しない — 必ず `auth.user.isSuperAdmin` を参照）

**Claude 参照指示:** 概要・詳細を読み、必要なら `z_instructions/archived/` 内の設計ファイルを参照する。

---

## 管理シート（WorkflowSheets / Process, 2026-05-14）

**テーブル:**
- `workflow_sheets` — シート本体（project_job_id, title 等）
- `workflow_sheet_rows` — 行定義（sheet_id, order 等）
- `workflow_sheet_cells` — セルデータ（row_id, column_key, value 等）

**コントローラ:** `app/Http/Controllers/Coordinator/WorkflowSheetController.php`

**Vue:** `resources/js/Pages/Coordinator/WorkflowSheets/`

---

## スクリプトセクション（Scripts, 2026-05-16）

**アクセス制御:** `auth.canAccessScripts`（`auth.user` 配下ではなく **`auth` 直下**）でアイコン表示制御。

**実装規約:** `z_instructions/SCRIPTS_SECTION_GUIDELINES.md`（新規ツール追加時は必読）

**コンポーネント:** `resources/js/Components/Scripts/` に配置。`Show.vue` の `componentMap` にキーを登録する。

**AppLayout:** スパナアイコンボタンとして AppLayout ヘッダー右に配置済み（auth.canAccessScripts が true のユーザーのみ表示）。

---

## クライアント ID（client_code, 2026-05-21）

**テーブル:** `clients`

| カラム | 型 | 内容 |
|-------|-----|------|
| client_code | varchar(20), nullable, unique | クライアント固有ID（CSV 突合キー） |
| is_registered | boolean, default false | CSV 登録フロー完了フラグ |

**用途:**
- CSV インポート時に `client_code` で既存クライアントを特定・突合する
- `is_registered = false` のクライアントは未確認状態。Coordinator が確認後に `true` にする

**注意:** `client_code` はさくら本番 Migration 済み。新規クライアント作成時に任意入力。

---

## 製版ボード（Prepress Board, 2026-04-28）

**Vue:** `resources/js/Pages/Coordinator/PrepressBoard/`

**ルート プレフィックス:** `coordinator.prepress_board.*`

案件（ProjectJob）の製版工程を Kanban ボード形式で表示・管理する。伝票詳細モーダル・インラインクライアント表示あり。

---

## 製版伝票ボード（Prepress Ticket Board, 2026-07-06 更新）

**上記の「製版ボード」（Coordinator配下・ProjectJob由来）とは別の画面。** こちらは `PrepressTicket`（製版伝票、CSV/OCRで登録される独立レコード）を管理する。

**Vue:** `resources/js/Pages/Prepress/Board.vue`（単一ファイルにモーダルを含む大型コンポーネント）

**ルート プレフィックス:** `prepress.board.*`

**Controller:** `App\Http\Controllers\Prepress\BoardController`

**アクセス範囲:** SuperAdmin全社 / Admin同一会社 / Coordinator・Leader・Clerkは部署問わず / それ以外は製版部署ユーザーのみ（`authorizePrepress()`）

### 作業チェック（工程別、2026-07-06 実装）

伝票詳細モーダルの「作業チェック」は、初校・再校・三校・下版の4工程に分かれており、各工程が以下を持つ:
- 同じ7項目チェックボックス（仕上がりサイズ・トンボ・面付・色数・線数・Nマークのトラップ処理・色調補正）
- 工程ごとの作業者セレクター（製版部署ユーザーから1名選択、`department.name === '製版'` で絞り込み）

**DB:** `prepress_ticket_stage_checks` テーブル（`prepress_ticket_id` + `stage` enum(初校/再校/三校/下版) でユニーク）。旧 `prepress_tickets.check_*` 7カラムは廃止済み（2026-07-06 migrationで初校行へデータ移行後に削除）。`indesign_version` / `illustrator_version` / `check_memo` は工程共通のため `prepress_tickets` に残置。

**Model:** `App\Models\PrepressTicketStageCheck`（`STAGES` 定数配列を持つ）。`PrepressTicket::stageChecks()` で hasMany。

**ルート:**
```
PATCH prepress/board/{ticket}/meta                  prepress.board.updateMeta          (indesign/illustrator/memo)
PATCH prepress/board/{ticket}/stage-checks/{stage}   prepress.board.updateStageCheck    (7チェック + user_id)
```

**実装上の注意:**
- 工程の行は初回チェック時に `firstOrCreate` で遅延作成（全チケットに4行を事前作成しない）。同時保存でのunique制約競合は`QueryException`を捕捉して再取得するリトライで対応済み
- フロント側は保存成功時に `detail.value.stage_checks`（`localTickets` と同一参照）へも反映する。これを怠るとモーダルを閉じて開き直した際に保存前の値へ戻ったように見える（2026-07-06 codexレビューで検出・修正済み）
- CSRFトークン期限切れ（419）を検知した場合は `window.location.reload()` で再取得を促す（`Clients/Create.vue` と同じパターン）

---

## 一括案件登録（BulkCreate, 2026-04-20）

**Vue:** `resources/js/Pages/Coordinator/BulkCreate/Index.vue`

**ルート:** `coordinator.project_jobs.bulk_create`

CSV から複数の ProjectJob を一括登録する機能。`NormalizesCsvEncoding` Trait を使用。

---

## NSystem デモページ アーキテクチャ（2026-06-20 更新）

NSystem の各ページは Blade と Vue/Inertia が混在している。**新規実装は Vue を使うこと。**

| ルート | 画面 | 実装 |
|---|---|---|
| `/n-demo` | 学校一覧 | Blade（`index.blade.php`） |
| `/n-demo/school/{id}` | 問題・解答表示 | **Vue** `Pages/NSystem/School.vue` ★2026-06-20 移行 |
| `/n-demo/search` | 全文検索 | **Vue** `Pages/NSystem/Search.vue` |
| `/guest/login` | ゲストログイン | Blade（`login.blade.php`） |

すべてのページで `NSystemDemoLayout.vue`（Vue）または `layout.blade.php`（Blade）が使われる。  
SunBwork 本体の `AppLayout` は使用しない（社内通知・認証ヘッダーを含むため）。

### School.vue のスクロール連動ナビ

科目タブ（国語/算数/社会/理科）と問題/解答切替ボタンは通常フローで表示（sticky なし）。  
タブが画面外に消えた状態で**上スクロールしたときだけ**、コンパクトな固定バーが上部にスライドイン。  
`window.addEventListener('scroll', ...)` で `navRef.value.getBoundingClientRect().bottom < 0` を検出し、  
`fixedNavVisible` を制御する。`<Transition name="slide-nav">` で `transform: translateY(-100%)` アニメーション。

### 画像パスの扱い（import → DB → 表示）

```
import コマンド:  src="images/xxx.png"  →  src="/n_images/xxx.png"  としてDB保存
                                               ↑ 絶対パス（/始まり）のまま保存
NdemoController::school():
    $assetBase = asset('n_images/');
    // ローカル: http://localhost:8000/n_images/
    // さくら:   https://sun-brain.co.jp/members/n_images/
    str_replace('src="/n_images/', 'src="' . $assetBase, $d->body_html)
    → Inertia props として Vue に渡す
```

**DBのデータ（`/n_images/` パス）を変更してはいけない。** コントローラーで `asset()` を使って環境差を吸収している。  
FULLTEXT 検索の snippets は `body_text` から生成するため、画像パスの影響を受けない。

### さくら本番の静的ファイル配置

`public/n_images/`（4485枚）と `public/n_sample.css` は git 管理外のため git push で届かない。

- `n_images/` → `~/www/members/n_images` → `~/SunBWork/public/n_images` へのシンボリックリンク（設定済み）
- `n_sample.css` → `~/www/members/n_sample.css` に実体ファイルを `scp` で配置（設定済み）

画像追加時は `rsync -az public/n_images/ silverlamb759@silverlamb759.sakura.ne.jp:~/SunBWork/public/n_images/` で差分転送。

---

## テスト規則（2026-06-20 更新）

### テスト環境

- **テスト DB:** `sunbwork_testing`（Docker MySQL 上の専用 DB）
- **設定:** `phpunit.xml` → `DB_CONNECTION=mysql` / `DB_DATABASE=sunbwork_testing`
- **SQLite は使用しない。** 過去に GitHub Copilot が導入したが、MySQL 専用構文（FULLTEXT、JOIN UPDATE 等）と非互換のため完全廃止済み
- テスト DB を再構築する場合: `DB_DATABASE=sunbwork_testing php artisan migrate:fresh --force`

### 通常のテスト（非 NSystem）

`RefreshDatabase` をそのまま使用してよい（トランザクション巻き戻しで各テストが独立）。

### NSystem テスト（全文検索を含む場合）⚠️

**`tests/Feature/NSystem/` 内のテストは `RefreshDatabase` と TRUNCATE を組み合わせた特殊方式を使う。**

#### なぜトランザクション方式が使えないか

MySQL InnoDB の FULLTEXT インデックスはトランザクション内の**未コミットデータを検索できない**。  
通常の `RefreshDatabase`（トランザクション巻き戻し）だと MATCH AGAINST の結果が常に 0 になる。

#### NSystem テストの書き方

```php
class MyNSystemTest extends TestCase
{
    use RefreshDatabase;

    // トランザクションラップを無効化（FULLTEXT に必要）
    protected $connectionsToTransact = [];

    private static array $nSystemTables = [
        'n_exam_daimons', 'n_exam_documents', 'n_source_school_rows',
        'n_import_batches', 'n_publication_entries', 'n_publication_editions',
        'n_exams', 'n_exam_series', 'n_school_years', 'n_schools',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipeNSystemTables(); // TRUNCATE でクリーン状態にする
        // ← ここからテストデータを INSERT（TRUNCATE の暗黙コミット後なので即座にコミット済み）
    }

    protected function tearDown(): void
    {
        $this->wipeNSystemTables(); // 次のテストのためにクリア
        parent::tearDown();
    }

    private function wipeNSystemTables(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (self::$nSystemTables as $table) {
            DB::statement("TRUNCATE TABLE `{$table}`");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }
}
```

#### 注意事項

- **TRUNCATE は DDL → 暗黙コミット発生。** SET FOREIGN_KEY_CHECKS=0 は DDL ではないのでコミットしない
- `n_questions_daimon` / `n_answers_daimon` は normalize マイグレーション（2026_06_19_130001）で `n_legacy_*` にリネームされているため、クリーンアップリストに含めない
- コントローラー（`NdemoController`）は `whereHas('exam.documents')` で絞り込むため、setUp で **`n_exam_documents` にも 1 件以上挿入** しないと学校一覧が空になる
- インポートサービスを呼ぶテストは `NImportBatch::create()` がトランザクション外で実行されるため、RefreshDatabase の rollback では残骸が残る。これも TRUNCATE 方式で対処する

#### 既存テストファイル

| ファイル | 対象 |
|---------|------|
| `tests/Feature/NSystem/NQuestionSearchTest.php` | 全文検索 API・デモ画面の動作確認 |
| `tests/Feature/NSystem/NPublicationCatalogImportTest.php` | 目録 CSV インポートサービスのロジック検証 |
| `tests/Unit/NSystem/NQuestionSearchServiceTest.php` | 検索サービスの単体テスト |
---

## 銀本進行：ProjectJob・担当者連携（2026-09-29）

- 銀本年度は制作進行を始める前にSBWorkのProjectJobへ接続する。年度取込では既存案件の選択または銀本専用案件の作成が必須。
- 担当候補の正本はProjectJobのリーダー・副リーダー・`project_team_members`・`project_job_subcontractors`。案件未所属のユーザー、ghost、外注先を正式担当にしない。
- 担当者系5値一覧は年度別の工程区分として使用し、`linked_user_id` または `linked_subcontractor_id` で案件所属者へリンクする。表示値は実ユーザー名と異なってよい。
- 工程別候補は `MGinbonStageActorOptions` で一元判定する。区分リンクが0件なら案件所属者全員へフォールバックし、1件以上ならリンク済みかつ案件所属中の候補だけを返す。
- LIST、入稿チェック、媒体詳細、出稿表、Coordinatorの仮担当保存、UserのMyJob自己登録は同じ工程別候補判定を使用する。
- 仮担当は依頼ジョブを作らない。対象ユーザーが銀本専用進行表からMyJobへ登録した時点で `project_job_assignments` と正式な作業パッケージを作成する。
- MyJobの開始・完了は銀本工程へ同期し、工程に対応する日付を自動更新する。手入力済みの日付を上書きせず、再開時は自動入力した日付だけを戻す。
- `assigned`、`in_progress`、`completed`、`legacy_completed` の工程は仮担当を変更できない。
- 年度コピーでは、コピー先ProjectJobにも所属する担当リンクだけを維持する。所属外リンクは表示文字列を残して解除し、コピーによって案件所属を増やさない。
- 工程参加者、作業パッケージ、JobBox割当、手入力日付がある年度は、接続案件の変更・解除を禁止する。
- 完了した設計・検証記録は `z_instructions/archived/MGINBON_PROJECT_ACTOR_PLAN1.md` と `z_instructions/archived/MGINBON_PROJECT_ACTOR_MANAGER1.md` を参照。

## 銀本進行：文字校正・ページ数（2026-09-29）

- `text_proof` は新しい工程ではなく、既存の校正工程・milestoneを校正用に再構成する専用ビュー。
- 校正担当・発注日・納品日はLISTと同じ `mginbon_stage_tasks`、`mginbon_stage_task_participants`、`mginbon_work_packages`、`mginbon_milestones` を正本とする。文字校正とLISTの編集結果は相互に反映される。
- 三校・四校の校正発注日・納品日は実運用で使用しないため追加しない。
- ページ数は `mginbon_page_counts` に学校・試験回（production unit）×教科×区分で保存する。区分は `problem`、`answer`、`trend`、`explanation`。
- ページ数入力は媒体レコードの有無から自動判定しない。4区分×4教科の16セルを常に表示し、入力先は利用者が判断する。
- ページ数変更は `mginbon_change_logs` に記録し、保存結果を共通トーストで通知する。
- MyJobの `project_job_assignments.amounts` は1ジョブ1値であり、複数教科へ安全に逆配分できないためページ数とは連動しない。
- 現行FileMaker取込にはページ数が含まれないため、初期実装はLaravel画面からの手入力を正本とする。
- 完了した設計・検証記録は `z_instructions/archived/MGINBON_TEXT_PROOF_PLAN1.md` と `z_instructions/archived/MGINBON_TEXT_PROOF_MANAGER1.md` を参照。

## 銀本進行：FileMaker型コンパクトレイアウト規則（2026-09-30）

- FileMaker帳票を再構成する専用ビューは、ブラウザ幅いっぱいへセルをストレッチしない。表示項目の文字量を基準に固定幅を決め、残りは余白とする。
- 外枠に `1fr` や `w-full` を使って空き幅を工程セルへ配分しない。識別情報欄と工程欄の幅を明示する。
- 4教科の列は同幅とし、担当者名が概ね収まる幅を基準にする。日付セルは `MM/DD` が収まる教科セル1個分を上限とする。
- コード、分類、媒体は内容に応じた短い固定幅、学校名は残りの識別情報幅を使用し、長い学校名だけ省略表示する。
- 左側に学校・媒体の識別情報、右側に補助情報がある帳票は、左側を主表として右側より広くする。
- 補助情報が単一値の場合、4教科幅へ結合・拡張しない。教科別の意味がある作図などだけを4列表示する。
- 画面と印刷で項目の主従関係を変えない。印刷で補助情報を省略する帳票でも、左側のコード・分類・学校名・媒体は必ず残す。
- 色は既存のFileMaker基準に合わせ、識別情報はシアン／薄桃、担当は緑、日付は白または灰色を使う。

### 組版外注・初校発注書

- `composition_outsource` は学校単位の組版工程一覧。既存の初校組・再校組・三校組・四校組と作業パッケージ日時を表示する。
- `composition_initial_order` は媒体単位の初校組発注書。主表はコード・分類・学校名・媒体、4教科の初校組・発注相当日・納品相当日で構成する。
- 初校発注書の右側補助表は、入稿日と文字完了日をそれぞれ日付セル1個分で表示し、作図担当・作図納品日だけを4教科に分ける。

## 銀本進行：FileMaker型検索と便利な検索（2026-10-02）

- 検索条件は同じ検索箱内をAND、追加した検索箱間をORとし、除外箱は一致レコードを除外する。
- FileMaker互換の一致・完全一致・重複・大小比較・範囲・ワイルドカード・エスケープ・フレーズ・ゆらぎ検索演算子を使う。
- 日付はカレンダー選択と直接入力の両方を許可し、相対日付はAsia/Tokyoで検索実行時に評価する。
- 「便利な検索」はよく使う検索、日付・未入力、異常チェック12種、お気に入り保存、個人履歴を提供する。
- お気に入りは保存前に実レコードでシミュレートでき、個人用／共有、年度固有／全年度共通、表示方法を保存する。共有条件の変更はCoordinator・Admin・SuperAdminに限る。
- 検索結果は一致セルと一致理由を表示する。件数preview、画面結果、CSVは同じ `MGinbonLedgerSearch` の条件判定を使う。
- CSVは現在の通常フィルターと詳細検索の両方を引き継ぎ、媒体優先順・学校順で出力して検索条件・実行日時・実行者を付記する。

## 銀本進行：PDFファイル名からの一括工程登録（2026-10-03）

- 固定形式は `NNNNYYYY__MEDIA_SUBJECT.pdf`。先頭4桁をNコード、次の4桁を年度として扱う。
- 媒体記号は `Q=問題`、`A=解答のみ`、`AA=解説解答`、`Y=解答用紙`、`T=傾向と対策`。`AA` は `A` より先に判定する。
- 教科記号は `Ko=国語`、`Sa=算数`、`Sh=社会`、`Ri=理科`。
- フォルダ選択、PDF複数選択、ドラッグ＆ドロップはブラウザー内でファイル名だけを取得し、PDF本体をサーバーへ送信しない。
- 工程・日付・上書き方針は一括入力全体で共通とし、初校出、初校校正入／UP、再校出、校正①・②の校正入／UP、三校出、四校出、五校出、校了を対象とする。
- previewを必須とし、入力変更後は再previewする。重複、年度相違、形式不正、対象なし、同一日付、既存別日付を行単位で表示する。
- commit時もサーバーで再解析・再照合し、対象itemをロックする。登録可能な行だけを既存milestoneへ反映し、`mginbon_change_logs` に記録する。
- 既存日付は初期状態で上書きしない。利用者が上書きを明示した場合だけ別日付を更新する。
- 完了した設計・検証記録は `z_instructions/archived/MGINBON_FILENAME_BULK_PLAN1.md` と `z_instructions/archived/MGINBON_FILENAME_BULK_MANAGER1.md` を参照。

## 銀本進行の2026年テスト版（2026-12-04）

- `mginbon_projects` の `(year, is_test)` で版を識別する。通常URLは `year=2026`、テスト版は `year=2026&trial=1`。同じ年度をファイル名照合にも用いる。
- `mginbon:create-test-edition 2026` は通常版の学校・媒体・教科・工程・ページ数などを専用DB内で複製する。既に作成済みのテスト版は再実行しても保持する。
- テスト版は案件や割当への参照を持たず、仮担当変更は銀本内で完結する。担当選択肢は現在の会社の候補とテスト版の値一覧の設定に従う。
- テスト版の検索・CSV・帳票・集計・値一覧をテスト版のプロジェクトに限定する。通常版の重複検索の集計対象は従来の通常年度とする。



## 年末調整・社員情報（SunA／総務）（2026-10-18）

- 配置は `app/**/SunA/GeneralAffairs`、`resources/js/{Pages,Components}/SunA/GeneralAffairs`、テーブル `suna_ga_*`、ルートは `routes/suna.php`。ルート名は総務 `clerk.general_affairs.*`、従業員 `user.nencho.*`、管理 `admin.general_affairs.*`。DBは分けない。
- 社員情報・年末調整は会社をまたぐ例外。会社ではなく権限（`suna_staff:view_employees / edit_employees / view_my_number / manage_nencho`、`StaffAccess`）で制御する。権限は社員情報権限管理で人ごとに付与する。
- マイナンバーは `encrypted` キャストで保存し `$hidden` に入れる。表示操作は `MyNumberAccessLog` に記録する。提出時スナップショットにはマイナンバーを含めない。
- 年末調整の流れ: 受付（Campaign）→ 対象者（Target。社員・契約社員を自動取り込み、除外可）→ 提出（Submission: 入力中／提出済み／差戻し）。差戻し・管理者メモ・履歴（SubmissionEvent）を残す。
- 編集ロック: `EditLockService`。画面ごとのトークンを保存・提出時に送り、ハートビート60秒、期限180秒。総務代理入力と本人入力は同時に編集できない。
- 社員情報との差異照合は `ProfileDiff`（氏名・生年月日・住所・世帯）。反映は `ProfileSyncService`、確認済みは署名で管理する。
- 国税庁XML定義（`resources/nta/r8_v7`）への適合は `NtaConformance` / `php artisan suna:nencho-check` で確認する。外部データ取込・XML出力は未実装（NENCHO_MANAGER1 D-1, D-2）。
- 案内: `NoticeService`。受付開始のお知らせ（対象者全員）と未提出者への催促（未入力・入力中・差戻し）を既存の `Announcement` で送り、履歴を `suna_ga_nencho_notices` に残す。カレンダーのリマインダーは `campaigns.calendar_reminder_id` で紐づけ、受付の日付・タイトル変更時に同期する。専用の通知機構は作らない。
- 日本語フォームの入力規則（全角テキスト、半角数字、金額の自動カンマ、1欄の日付入力、例の常時表示、郵便番号からの住所補完）は CLAUDE.md と `Components/SunA/GeneralAffairs/Nencho/Fields` を正とする。
- 本番反映時は migrate（`--force`）、権限付与、申請の種類への年末調整登録（`feature_key=nencho`）が必要。


## 交通費（TRAINS）（2026-10-20）

- 配置: 両社共通（SunA には置かない）。`app/**/Billing/Transport`、`transport_*` テーブル。詳細設計は `z_instructions/TRAINS_PLAN2.md`、実績と後回しは `TRAINS_MANAGER2.md`。
- 申請の単位は「ユーザー × 対象月 = 1 申請」（`transport_expenses`、`user_id + billing_month` に一意制約）。発生日は前月初日から対象月末まで（`TransportExpense::occurrenceDateRange()` と `SaveExpenseRequest`）。月末までに出せなかった前月の利用分は、翌月分の申請に実際の発生日で追加できる（2026-12-10 確定）。サーバーでも、全角整形・金額の整数化・往復の「片道×2」の検算を行う。
- 状態: 下書き → 申請済み →（受理／差戻し）→ 請求済み。遷移は `TransportExpenseWorkflow` だけで行う（操作の瞬間に状態を再確認、`transport_expense_events` に履歴、通知）。申請者が編集できるのは下書き・差戻しのみ。
- 期限（月末ルール）: `TransportDeadline`。当月末日（JST の 23:59:59）を過ぎたら、新規の保存・自動保存・申請と、下書きの申請・取り下げは不可。差戻しされたものは期限後も直して再申請できる。総務・経理の受理・差戻し・請求済みは、期限の影響を受けない。期限後の画面は閲覧のみ（PDF/Excel の出力・下書きの削除は可）。
- 期限後の申請: 申請者が依頼 → 総務・経理が許可・却下（`transport_deadline_extensions`: requested / granted / rejected）。許可された人のその月だけ期限が解除される。依頼・許可できるのは先月分まで（`config('transport.request_months_back')`）。総務・経理による依頼なしの直接の許可もできる。許可の記録（誰が・いつ・理由）が残る。
- 設定（`config/transport.php`）: `enforce_deadline`（環境変数 `TRANSPORT_ENFORCE_DEADLINE`。**本番では設定しない＝true**。false にすると期限が効かない）、`request_months_back`、`max_row_amount`（金額の目安の上限）、`recheck_after_days`。
- 通知は「お知らせ」（`Announcement`）で送る（`TransportNotifier`）。申請・再申請・期限後の依頼 → 同じ会社の Clerk・Admin と SuperAdmin（本人は除く）。受理・差戻し・請求済み・期限の許可／見送り → 申請者。
- 会社の分離: `transport_expenses.company_id`（申請時の会社）で絞り込む。総務・経理は自社の申請だけ、SuperAdmin は全社。部門（請求先）は `charge_department_id`（会社に登録された部署。NULL = 共通）。
- 運賃マスタ（`transport_fares`、会社ごと）: 経路（方向を問わない。駅名は「駅」・ヶ/ケ・全角半角のゆれを正規化した `route_key`）ごとに IC・切符の片道運賃。検査済みの運賃だけが照合の対象。申請時に、台帳に無い経路は「未検査」で自動に溜まる（`TransportFareStock`）。
- 検算（`TransportFareChecker`）: 運賃の照合（往復＝片道×2）、台帳での合計の自動計算、重複・休日（会社の休日カレンダーを読み取り専用で利用）・金額の異常・区間の誤り・前回との違い。行ごとの「確認済み」と、一致した行の一括確認。
- 出力: PDF は `expense_pdf.blade.php`（原本 PDF の寸法で絶対配置。30 行/枚）、Excel は `resources/billing/transport_expense_template.xlsx`（原本 Excel から、旧様式シート・印影・サンプル値を除いたもの）に流し込む。部門の ○ は GD で描画する。右上に「from SunBWork 申請No.」を入れる。dompdf の日本語フォントは、サブセット化すると Chrome 等で表示されないため無効にしている（太字用フォントが無いので、PDF では太字を使わない）。
- 旧 SuperAdmin 用の交通費画面・旧「請求データ」は削除済み。DB の `transport_billing_requests` と `transport_expenses.billing_request_id` は、データ保護のため残してある。
- 本番反映: migrate（`--force`）8 本。ChangelogSeeder の反映。本番サーバーで GD が使えるか確認する。



## 大まかな案件と複数クライアント（2026-11-06、限定試用・未配備）

分類は大/中のまとまりを保ち、broad_project_clientsで複数取引先を関連付ける。旧client_idは互換のため保持し、複数候補の先頭を実クライアントへ自動変換しない。client_ids未指定は保持、空配列は解除、旧client_idだけの更新は他の複数関連を消さない。会社関連company_clientsで検証し、休眠は既存保持/解除のみ。親のdisplay_clientsは有効な子の集合を含む表示用で、直接編集するclientsとは別。実案件のclient_idと担当は分類編集では変わらず、新式で取引先指定を必須にしない。取引先を理由に同名同年度分類を増殖させないが、既存重複の強制統合もしない。詳細はBROAD_PROJECT_CLIENTS_PLAN1.md。

初期補完はbroad-projects:import-clientsの確認済みJSON、会社/部署、対象mysql DB名一致、dry-runと--forceで行う追加専用。分類名/親が確認表と異なる場合や会社未関連/新規休眠候補は停止し、既存仕事/分類/担当を一括変更しない。実データの候補表はprivate保存しGitへ追加しない。一般User公開は未承認。

2026-11-06追記: 上記複数クライアント機能は本番e856d0c5aへ限定配備済み。専用migrationと初期関連94組登録、既存分類/参照保持を確認。利用者画面確認待ち、一般公開未承認。

2026-11-06利用者確認: 複数クライアント表示/ほかN社展開、クライアント名検索と親子表示、複数選択追加・解除の保存再表示の3点は「成功」。一般公開・別アカウント・全入力画面の確認まで拡張しない。

## ポートフォリオ（SB専用・2026-11-06）

設計・経緯: `z_instructions/PORTFOLIO_PLAN1.md` / `PORTFOLIO_MANAGER1.md`。デザイナーが客先で作品（画像・PDF・動画）を見せる、個人専用の機能。

**権限（`PortfolioAccess` に集約。判定を他で書かない）**
- 作成・編集・削除は**本人のみ**（`canEdit`）。利用許可（`portfolio_permissions.enabled`）がオンのユーザー。**Admin は、利用メンバー設定のスイッチが未設定（行がない）なら自動で ON**で、自分のポートフォリオを作れる（2026-11-08 変更。客先へ成果物を見せる Admin がいるため。判定は `PortfolioAccess::switchedOn`）。**スイッチを OFF にした Admin だけが閲覧専用**で、書き込めない。試用中の SuperAdmin は、スイッチに関わらず自分の分だけ作れる。他メンバーの分は誰も書き込めない。
- 閲覧（`canView`）は本人に加え、SuperAdmin / SB の Admin が SB メンバー分を閲覧できる（Admin は同じ会社のみ・SuperAdmin は SB 全員）。問題のある作品は本人に修正・削除を依頼する運用。
- サンエー印刷（`company_type = 'general'`）は誰も使えない（`deny_general` ミドルウェア＋ `canUse`）。
- 見えない作品の ID 指定は 404、見えるが編集不可は 403、`owner_id` の不正指定は 403。利用許可のオン/オフ画面は SuperAdmin のみ。一覧には SB の全メンバーと **Admin（部署が未設定でも）**を出し、スイッチで決める（Admin は行がなければ自動で ON。それ以外は行がなければ OFF）。SuperAdmin だけは常に使えるため、会社と部署が設定されていれば名前を出し、スイッチは ON 固定。許可の対象は SB メンバー全ロール。絞り込みは雇用区分・**担当（`users.assignment_id`。制作・営業など）**・部署。
- ルートは `admin.portfolio.*` / `user.portfolio.*`（画面）、`portfolio.api.*`（JSON・配信）、`portfolio.view`（閲覧ページ）。接頭辞の理由は CONSOLIDATED_01。

**ファイルの扱い**
- 保存先は `storage/app` の `portfolio/{user_id}/`（公開ディレクトリ外・`local` ディスク）。**配信は認証付きの `FileController` だけ**（`storage:link` は使わない。Range 対応で動画のシークも可）。テストでは `filesystems.portfolio_disk` を偽ディスクに差し替える。
- 個人の容量上限は **10GB**（`PortfolioStorage::quota()`）。PDF は init で原本の2倍を確認し、**ページ画像化の書き込み前にも実際の増加分で再確認**する（超えたら作品ごと破棄）。削除は実体ファイルも即時に消す（ゴミ箱なし）。
- 画像: JPG/PNG/WebP。ブラウザで長辺 2400px に縮小して送り、サーバー（Imagick）で再度 2400px・JPEG 82 に縮小＋サムネイル 600px。
- PDF: **60 ページ・300MB まで**。2MB 分割アップ → `complete`（中身が `%PDF-` か・申告サイズ・ページ数を検証）→ `process` を繰り返して **4 ページずつ**画像化（150dpi・長辺 2000px。Imagick + Ghostscript）。実行時間上限対策のためキューは使わない。
- 動画: MP4 / MOV。**ブラウザ側（mediabunny / WebCodecs）で MP4 に変換**してから 2MB 分割アップ（さくらに ffmpeg が無い）。軽い H.264（長辺 1280px・4Mbps 以下）は**再エンコードせず詰め替え**（moov を先頭へ）。それ以外は長辺 1280px・H.264 2.5Mbps に再エンコード。変換できなければ原本 300MB 以下のみそのまま送る。圧縮後の上限 1GB。サーバーは先頭の `ftyp` で検証し、ポスター（`poster_path`）とサムネイルを作る。
- **mediabunny の `new Quality(数値)` は「品質レベル」でありビットレートではない。** ビットレートは `new Quality({ bitrate: 2500000 })` と明示する（数値だけを渡すと設定が無効になり、映像が捨てられる）。
- **mediabunny は変換できないトラックを黙って捨てる**ため、変換後に映像が残ったか（`utilizedTracks`）を必ず確認する。
- Web 側のアップロード上限（さくら: upload 5MB / post 8MB）対策として、分割は 2MB 固定。
- 途中で失敗・離脱した作品（`status` が `uploading` / `processing` / `failed`）は、`portfolio:prune-stale` が**毎時**、更新から 24 時間経過分を実体ごと削除する。
- **色の扱い（2026-11-18 修正）**: Imagick の `setImageColorspace()` は**名前を付け替えるだけで色は変換しない**。CMYK の PDF/JPEG に使うと白黒・色がネガポジ反転する。PDF は **読み込み前に `setColorspace(SRGB)`**（Ghostscript が RGB で描画）、画像は読み込み後に **`transformImageColorspace(SRGB)`** で実変換する（`PdfRasterizer` / `ImageProcessor`。テスト `PortfolioColorTest`）。
- **PDF のページ画像化はブラウザ（PDF.js）が行う（2026-11-18 変更）**: さくらの Ghostscript 9.52 は印刷用 PDF（InDesign 書き出し・JPEG2000・透明・CID フォント等）を描画できず、白紙や欠けになる（直接 gs を実行しても同じ。再書き出しでも欠けが残る）。そのため `complete` 後は、ブラウザが `pdfjs-dist`（`lib/portfolio/pdfRender.js`。長辺 2000px・150dpi 相当・JPEG 0.8）で 1 ページずつ画像化し、`POST items/{item}/pages/{n}`（`pdf.page`）で送り、最後に `pages-complete`（`pdf.pages_complete`）でサムネイル・実サイズ・「完了」を確定する。サーバーは JPEG か・寸法（長辺 4000px 以内）・容量を自分で検証し、同じページの再送は上書き。**ブラウザ変換が失敗したときだけ、従来のサーバー変換（`process`）に自動で切り替わる**（送れたページは引き継ぐ）。
- PDF.js の CMap・標準フォント・wasm（JPEG2000 等のデコーダ）は `import.meta.glob` で `public/build/assets` に出力し、自前の `BinaryDataFactory` で取得する（`/members` の基準パスが付く）。ワーカーは `?worker` で `.js` として出力（さくらの Apache が `.mjs` を JavaScript として返さない場合に備える）。**`pdfjs-dist` はプロジェクト共通の依存（お知らせ・ファイル解析と共用。5.6.x）なので、版を勝手に変えない**（4.x へ下げると他機能が壊れる）。
- 修正前に取り込んだ PDF は、原本が残っているため `php artisan portfolio:regenerate-pdf-pages [--item=ID] [--dry-run]` でページ画像・サムネを作り直せる（全ページ成功してから書き込む）。**画像は原本を保存していない**ので、反転していたら本人が再アップロードする。

**未了（本番反映前）**: さくらでの PDF 変換・動画配信の実機確認（MANAGER D-6 / D-7）、HEVC 動画の確認（D-8。社用スマホ刷新後）。本番は `migrate --force` が 2 本必要。

## 2026-11-27 交通費の申請日
交通費入力は「申請日（申請書に記載する日付）」を対象月内の日付から選択する。未来の月末日も選択可。自動保存・通常保存・再申請で保持し、PDF/Excelと管理画面にも同じ日付を使う。送信日時と履歴は実際の操作時刻で別管理。通常保存は進行中の自動保存完了を待つ。最終営業日（土日祝を除く）までと案内するが、TransportDeadlineの暦月末ロックは変更しない。既存データの一括修正、休日の選択禁止、権限追加はしない。

2026-11-27追補: 新規申請日はJST操作日（対象月内）へ自動設定し、手動指定時はbilling_date_manualで保持。「今日に自動設定」で自動に戻せる。既存日付は保護。申請confirmに日付を表示。

2026-11-27 運賃照合表示: match/diff/none・unverified/skipは排他的に表示。via_usedの区間内訳は状態分岐と独立させる。一致した直接経路を未登録と併記しない。計算や運賃DBは変更しない。

## 週間スケジュール（情報出版・2026-12-03）

- **対象チーム**: `weekly_schedule_teams`（鈴木チーム/矢山チーム/土屋チーム。`WeeklyScheduleTeamSeeder` がチーム名で登録）。メンバーは既存の `teams` / `team_user`。担当候補は**正社員・契約社員のみ**（派遣・外注は出さない）。並びは `users.sort_order`（0 は末尾）、同一担当内は `weekly_schedule_rows.sort_order`。
- **権限（`App\Services\WeeklySchedule\WeeklyScheduleAccess` に集約。画面の出し分けだけに頼らず、コントローラーで必ず通す）**
  - 閲覧: 情報出版の正社員・契約社員／SB の Admin／SuperAdmin（サンエー印刷は不可）。3チームすべて閲覧可。
  - 編集: メンバー＝**自分が担当の行だけ**（追加は担当＝自分固定）／チームのリーダー・サブリーダー＝自チーム全行（担当の付け替え可）／情報出版（部署チーム）のリーダー・サブリーダー＝3チーム全行／SuperAdmin＝全て／**Admin は閲覧のみ**。
- **案件との連携**: 品目の候補は `ProjectJob`（会社で絞り込み）。選ぶとクライアント・営業・頁数が入り `project_job_id` / `client_id` を保存。無い場合は自由入力（紐づけなし）。「更新済」列は作らず、行の `updated_at` / `updated_by` を最終更新として表示。
- **前週からコピー**: 直前に行があった週から、その人が編集できる行のうち未登録のもの（担当＋クライアント＋品目が同じ行は重複させない）を、備考ごとコピー。現在の担当候補にいない人の行はコピーしない。
- **週替わりの自動コピー**（2026-12-07）: `weekly-schedule:rollover`（**2026-12-22 以降、定期実行は水曜 0:20 の `--next` のみ。月曜の定期実行は廃止**。`routes/console.php`。さくらの cron `schedule:run` で動く）。担当者ごとに、新しい週にまだ1行もない人の分だけ直前の週からコピー。備考・★もコピーし、最終更新の日時と更新者は元のまま。手動実行は `--week=月曜日` と `--dry-run` が使える。
- **手動の「前週からコピー」**（2026-12-23）: 自動コピーと同じ規則（`ScheduleController::copyPlan`）。開いている週に1行もない担当者の分だけ、全チームを通じて直前にデータがある週からコピーする（入力済みの人は触らない＝上書き・重複・削除した行の復活なし）。押すと確認画面に対象の人と元の週を出す。対象が0人のときはボタンを出さない。
- **水曜夜の翌週分作成・チーム変更への追従**（2026-12-22）: `weekly-schedule:rollover --next` を毎週水曜 0:20（JST）にだけ定期実行し（月曜の自動実行は廃止。書き換えた内容を上書きしないため）、翌週の土台（今週の内容のコピー）を作る（木・金に翌週分を書く運用のため）。コピー元は全チームを通じて直前にデータがある週、コピー先は**その人の現在のチーム**。`WeeklyScheduleRollover::realign()` が**今週以降**の行を担当者の現在のチームへ付け替える（過去の週は元のまま。どのチームにもいない人・複数チームの人は動かさず「元メンバー」として残る）。画面を開いたとき（`authorizeView`）と自動コピーの前に実行される。
- **Excel 取り込み**: `php artisan weekly-schedule:import {rows.json} --map={mapping.json} --week=YYYY-MM-DD [--dry-run]`。Excel のファイル区分は無視し、**担当者の所属チーム**で振り分ける。既に行がある週・チームには取り込まない。抽出スクリプトは `z_instructions/wsched_import/extract.py`。抽出結果の JSON と担当者の対応表（`mapping.json`）は社内情報のため **Git に載せない**（`.gitignore` 済み。さくらへは scp で直接送る）。
- **テスト**: `tests/Feature/WeeklySchedule/*`（権限・行 API・前週コピー・印刷・取り込み）。テスト用 DB（`sunbwork_testing`）に migrate が必要。

---

## オンデマンド（サン・ブレーン）

- 部署の判定は `Department::isOndemand()` / `ondemand()` スコープ（`module = ondemand` か部署名「オンデマンド」）。
- 使える人は `App\Services\Ondemand\Access::level()` で判定（`manage` / `view` / null）。SuperAdmin は常に manage。
  会社ごとの「表示する」が OFF（行がない場合も）なら SuperAdmin 以外は null。ON なら Admin / オンデマンド部署が manage、SuperAdmin が選んだ人が view。
  設定画面は `/ondemand/access`（SuperAdmin だけ）。画面側は共有値 `auth.user.ondemandAccess` を見る。
- 見積・精算の候補（得意先・分類・項目）は、取り込んだ過去の明細だけから作る。SunBwork のクライアント台帳は混ぜない。
- 精算は元の見積を変えずに別に持つ。確定した見積は「見積もり一覧」に出さない。
- view の人はスケジュールボードと見積・精算を見るだけ（金額も見える）。過去の案件・伝票一覧・営業担当管理は不可。
- 伝票は `ondemand_tickets`（製版の伝票とは別）。営業担当の一覧 `prepress_sales_reps` は製版と共用。


---

## サンエー印刷の見積（営業）（2026-12-27 実装）

- **場所:** 営業タブの「見積」（見積もり一覧／見積もり作成／過去の案件）。ルート `suna.sales.estimates.*`（`routes/suna.php`、middleware `suna_estimate`）。
- **使える人:** SuperAdmin が「権限管理 → サンエー見積 表示設定」で ON にした人（`suna_estimate_members`。所属部署は問わない）。SuperAdmin はサンエー印刷に切り替えていれば使える。
- **売上分析:** 「権限管理 → サンエー売上分析 表示設定」は、Admin 側の利用メンバー設定と同じ画面・同じデータ。閲覧できるのは今も営業エリアの部署の人だけ。
- **実績DB:** 接続 `estimates`（`.env` の `ESTIMATES_DB_*`、読み取り専用）。置いていない環境では「未登録」と表示し、エラーにしない。テストは接続名を空にして、実データに触れない。
- 見積書の画面は `resources/estimates`（呼び出し先は相対パス `api/…`）。処理は `app/Services/SunA/Sales/Estimates`。

## 売上レポート（SunA／営業）（2026-11-13）

サンエー印刷（`company_type = 'general'`）専用の売上分析。サン・ブレーンの売上分析とは別物で、**サン・ブレーンの挙動は一切変えない**。詳細設計は `z_instructions/archived/SUNASALES_PLAN1.md`、経緯・判断ログは `SUNASALES_MANAGER1.md`。

- **配置**: `app/**/SunA/Sales`、`resources/js/{Pages,Components}/SunA/Sales`、ルートは `routes/suna.php`（`suna.sales.report.*`、URL `/suna/sales/report/...`）。テーブルは売上DB（`sales` 接続）の `suna_sl_*`。全テーブル `company_id` 必須で、`ScopedToCompany`（global scope）が会社で自動絞り込みする。**会社が決まらないクエリは例外にする（fail-closed）**。`SunaCompanyContext::run($companyId, fn)` の中でだけクエリできる。
- **権限**: 管理者が個別に許可した人だけ（部長クラス）。ミドルウェア `suna_sales_report:view|import|manage`。取込できる人は別スイッチ（`can_import`）。SuperAdmin は常に可。共有プロップ `auth.salesReportAccess` / `auth.salesReportCanImport`。
- **AI は参照しない**: `App\Models\SunA\Sales`・`suna_sl_` を AI の参照対象から外している。実データを Claude/Codex が照会しない。Excel は git にコミットしない。
- **データの持ち方**: 売上の行（`suna_sl_facts`）は「得意先 × 年 × 月」に1行（担当部門 `department_key`/`section_key` は年ごと）。取込は行単位で追加・更新。更新した行は `import_id` が上書きされるため、追加した行は変更ログ（`added`）で特定する。
- **期間の決め方**（`PeriodResolver`）: 年は暦年。当年が途中でも、**登録済みの月だけを前年の同じ月と比べる**。データの最初の年は前年比・新規・終了を出さない。登録のない月は「—」（0円と区別）。
- **部門**: 部（第一〜第三）＋第三部の課（第一課・第二課・直轄）。**「営業第三部（全体）」は課・直轄の合計**で、表では第三部の行に（全体）と開閉の三角を付ける（`DepartmentTree`。配列の結合は `+` ではなく `array_merge`）。
- **名寄せ**（`EffectiveClient::join`）: 得意先のグループ（2社以上）を1社として分析する。実効キー＝`g:<グループID>` か元の `client_key`。**分析は常に名寄せ後**（切り替えなし）。元の売上の行は変えない。グループは2社未満になると自動解除。法人格（株式会社など）を除いた名前の一致を候補に出す。変更は取込できる人のみ、変更ログあり。
- **取込の取り消し**: 直近の完了した取込だけ取り消せる。取込時にスナップショット（`updated`/`deleted`）を保存し、追加した行は変更ログの `added` で削除。取り消した取込は状態 `undone`。
- **分析画面**: 年次分析・同月比較・得意先分析・部門比較（既定は「同じ月まで」、通年に切替可）・左右比較（年と年／月と月）・注目ポイント。月次分析は左右比較で足りるため作らない。
- **注目ポイント**: 増加・減少＝前年との差額の上位10社ずつ（年次分析と同じ集計）。新規＝前年に売上がなく今年ある得意先。**休眠＝直近の登録月から N か月（3/6/12、初期6）売上がなく、その前の12か月には売上があった得意先**（止まっている期間は全部門で判定、部門の絞り込みは前の12か月の計上部門）。登録月が足りないときは「データが足りません」を出す。
- **Excel出力**: 画面と同じ集計サービスの結果をそのまま PhpSpreadsheet で出力（別の集計を書かない）。文字は必ず文字列として書く（`=` で始まる得意先名が数式にならない）。ファイルは保存せずダウンロードのみ。閲覧できる人は全員出力可。監査ログ（`export`）には画面名と行数だけを残す。
- **注意**: 日付だけのカラムは `'date:Y-m-d'`。Vue の今日の日付は `toLocaleDateString('sv-SE')`。Excel 取込は Shift-JIS/CRLF/BOM 対応（`NormalizesCsvEncoding`）。`--database=sales` を付けて migrate しない（マイグレーションの記録が売上DB側に入ってしまう）。
- **未了（別プロジェクト）**: サンエー印刷の権限体系の変更（総務/経理/営業の部署別閲覧・本部長/副本部長の新設）は `COLAYOUT_MANAGER1.md` D-10、サン・ブレーン側の注目ポイントは D-11。


## サンエー印刷の権限体系（部署のエリア方式）（2026-11-14）

サンエー印刷（`company_type = 'general'`）では、サン・ブレーンのような「上位ロールが下位すべてにアクセスできる」仕組みではなく、**所属部署のエリア（総務・経理・営業）**で見える範囲を決める。サン・ブレーンの挙動は変えない（`general` のときだけ効く）。詳細設計は `z_instructions/archived/SUNAROLE_PLAN1.md`。

- **エリア**: `departments.area`（`soumu` 総務／`keiri` 経理／`sales` 営業／NULL なし）。部署管理画面（`admin.departments.area.update`）で設定。既存の部署は、マイグレーションで部署名から自動割り当て（「総務」「経理」「営業」を含む・1つだけ当たる場合）。
- **判定の共通部品**: `App\Support\SunA\Area`（`of` / `canEnter` / `canEnterClerk` / `clerkKind` / `isGeneral`）。**管理者も自分のエリアだけ**、SuperAdmin は全エリア。エリアなしの人は「ユーザー」の画面だけ。
- **ロールの値は書き換えない**: `users.user_role` はそのまま。サンエー印刷では、Clerk・Leader・Coordinator などは「一般」として扱い、見え方はエリアで決まる。ユーザー登録・編集の権限レベルは **「管理者」「一般（user）」の2種類**（旧ロールのユーザーは、選び直さなければ元の値のまま）。**担当（assignment）は使わない**（欄を出さない・必須にしない）。
- **入口**: `ClerkMiddleware`（総務・経理）、`ReportAccess`（営業。営業エリア**かつ**売上レポートの許可が必要）、`StaffAccess`（社員情報・年末調整。エリアが総務・経理の人だけ）、`TransportCompany::isManager`、`ApplicationHubController`、`ClerkCalendarKind::clerkKind`、ログイン直後の振り分け（`DashboardController`）、共有プロップ `auth.sunaCanEnterClerk` / `auth.sunaCanEnterSales` / `auth.clerkKind`、ロール行（`AppLayout.vue`）。
- **営業**: 営業エリアの人に「営業」ボタンを出す。中の売上レポートは、許可された人だけ（許可がない人には「許可が必要です」と案内）。許可があっても営業エリア外の人は入れない（管理者も同じ）。許可設定は、管理者の画面の「売上レポート利用設定」タブ。
- **役職**: `position_titles.company_type`（NULL＝全社共通）。サンエー印刷専用に「本部長」「副本部長」（部長の上。権限は変えない）。`PositionTitle` は既定で**共通のものだけ**に絞る（グローバルスコープ `common_only`）。サンエー印刷用の一覧は `PositionTitle::forCompanyType('general')`。`User::positionTitle()` は絞り込みを外している。
- **反映前の確認**: `php artisan suna:area-report`（読み取り専用）で、新ルールで入れなくなる人と、エリア未設定の部署を一覧にする。
- **注意**: 会社管理の画面から担当・部署を追加するときは `code`（必須・一意）を自動で付ける。エリア未設定の部署の人は、ユーザーの画面しか使えない。


## サン・ブレーン売上分析の「注目ポイント」（2026-11-14）

サンエー印刷の注目ポイント（`SUNASALES_PLAN1.md` §20）の定義を、サン・ブレーンの売上分析（`SalesQueryService`）の上に作ったもの。詳細設計は `z_instructions/archived/SBATTN_PLAN1.md`。サン・ブレーンの既存の画面・集計は変えていない（`SalesQueryService` には公開メソッドを3つ足しただけ）。

- **画面・ルート**: 売上分析の「分析」グループに「注目ポイント」タブ（`SalesAnalysisNavigationTabs.vue`）。`Pages/SalesAnalysis/Attention.vue`、`AttentionController`。ルートは `$registerSalesAnalysisRoutes` の中（`{role}.sales_analysis.attention` / `api.attention` / `attention.export`。`sales_analysis` ミドルウェア）。
- **集計**: `SalesAttentionService`。増加・減少＝年次分析と同じ集計（その年の登録済みの月を前年の同じ月と比較）で、前年との差額の上位10社ずつ（前年も今年も売上がある得意先）。新規＝前年に売上がなく今年ある得意先。「（得意先未設定）」は出さない。
- **休眠**: 基準月から N か月（3/6/12、初期6）売上がなく、その前の12か月には売上があった得意先。**選んだ部署の売上だけで判定**（全部署は3部署のどれにも売上がない得意先）。**基準月**は、部署を選んだらその部署の最新の登録月、全部署なら登録のある部署すべてに登録がある最新の月（`SalesQueryService::registeredRange`）。必要な期間が登録の最初の月より前なら「データが足りません」。
- **得意先統合**: 他の分析画面と同じ切り替え（初期値「しない」）。ON のときはグループを1社として数える。
- **Excel出力**: `SalesExportService::attentionWorkbook`（条件／増えた／減った／新規／休眠。新規・休眠は全件）。得意先名は文字列として書き、先頭が `=+-@` のときは `'` を付ける。監査ログ（`SalesAuditLog`、`export`、`attention`）には行数だけ。
- **テスト**: `tests/Feature/SalesAnalysis/SalesAttentionTest.php`。`RefreshesSalesDatabase` を使い、自前の `setUp` が要るときは `use RefreshesSalesDatabase { RefreshesSalesDatabase::setUp as private setUpSalesDatabase; }` で呼ぶ（そのまま `parent::setUp()` だと、テスト会社が作られない）。


## サン・ブレーンの独自受注と「合計／経由／独自」の切り替え（売上分析・2026-12-29）

詳細設計は `z_instructions/archived/SBDIRECT_PLAN1.md`。

- **2種類のファイルで1つの売上になる**: A＝作業明細（`企画_2026年_独自.xlsx`。下版日は空欄、金額は約半数の受注で0）、B＝受注の一覧（`SB独自_2026.xlsx`）。受注番号でつなぐ。**金額＝B の受注額、月＝B の出荷日、部署と作業の内訳＝A**。
- **元データを残して作り直す**: A は `sales_direct_lines`、B は `sales_direct_orders`、ファイルの記録は `sales_direct_files`。つないだ結果を `sales_orders`（`order_channel=direct`）に年ごとに作る（`SalesDirectImportService`）。分析は `sales_orders` だけを見る。直接 `sales_orders` を直さないこと（次の取込で作り直される）。
- **部署**（`SalesDirectAllocator`）: A で金額のある部署に全額。複数なら A の金額の比率で分ける。どこも0なら、制作を除いて1部署に決まるときはそこ、決まらなければ**部署未定**（`SalesDepartments::UNASSIGNED`）。部署未定は「全部署」の合計にだけ入り、選択肢・登録状況の判定には出さない（`knownDepartmentKeys()`）。
- **登録済みとする月**は、その年の最新の出荷月まで（今年は今月まで）。
- **「（内訳なし）」の明細**: 受注額と明細の差。分類別・項目別の合計を売上とそろえるために足している。
- **切り替え**: `SalesQueryService::forChannel()`。集計を足すときは `scopedActiveMonths()`・`activeOrdersQuery()`・`detailBreakdownQuery()` を起点にする（経路の絞り込みが自動で効く）。コントローラーでは `forCompany()` のあとに `->forChannel($this->requestedOrderChannel($companyId))`。画面からは素の `axios` ではなく `salesApi`（`useOrderChannel.js`）を使う。
- 従来の「年度別データの読み込み」は `_独自.xlsx` を受け付けず、「独自受注の読み込み」へ案内する。
- **登録状況**: データ登録状況の「独自受注（A・B）」タブ。B は月別、A は部署別（A には日付がない）。`SalesDirectImportService::registrationStatus()`。
- **割合と金額の多い案件**: 年次・期別で「合計」のときだけ出す（`ChannelOverview.vue`、`topOrdersByChannel()`）。案件は受注番号ごとで、部署にまたがるものは足して 1 件。
