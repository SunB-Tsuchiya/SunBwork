# カレンダー・JobBox・イベント（統合）
最終更新: 2026-11-15

## 情報出版の部署閲覧・標準マイジョブ入力（2026-11-15 本番反映・依頼画面確認済み）

- サン・ブレーン情報出版の実所属者は、User画面の「部署の作業」で部署予定と直近の作業記録を閲覧する。`PersonalWorkSchedule::canViewDepartmentWork()` が本人の所属会社/INFO部署と会社コンテキスト一致を確認する。管理用試用分析の `available()` は拡張せず、一般向け記録APIは氏名・時間・区分だけを投影し、点数/順位/他人の不足案内を返さない。非公開内容の伏字も維持する。
- 情報出版の個人カレンダーでは、ドラッグ後の「マイジョブ登録」から `QuickWorkEntryModal(entryPoint=myjob)` を開く。旧形式は入力画面内の「旧形式で作成」から選ぶ。以前の「簡単な作業予定を追加」との二重入口はなくす。通常予定・進行表/管理表の入口は維持する。新形式は `personal_work_entries`、旧形式は従来の自己割当を保存し、統合BOXは双方を投影するだけでコピー/一括変換しない。
- INFO以外、製版、オンデマンド、サンエーの入力公開範囲は変えない。Clerk専用カレンダーのINFO所属者には個人カレンダーと部署作業への既存リンクを同じ閲覧guardで表示する。2026-11-15のPHP関連35件177断言、Vue入力テスト、Viteビルド成功。本番 `d579a6f99` へ固定差分で反映済み。一般Userの部署表示/新入力/旧形式日時引継ぎの3点と、カレンダー起点の実保存/カレンダー1件/統合BOX同一1件の3点は利用者画面確認済み。詳細状態は `INFO_DEPARTMENT_MYJOB_MANAGER1.md`。

## 情報出版の一般ユーザー向け仕事・案件（2026-11-14 作業ブランチ、未配備）

- `feature/info-user-work-rollout-20261114` では、本人の簡易入力・統合マイジョブBOX・詳細/続き/完了・日報取込・カレンダーからの作成を `PersonalWorkSchedule::personalAvailable()` で判定する。実所属会社がサン・ブレーン、実所属部署コードが `INFO` の一般UserとUser画面兼用者が対象。製版・オンデマンド・サンエーは対象外。
- `PersonalWorkSchedule::available()` は引き続きINFO Super Admin限定の部署予定・作業量分析・試用評価用。本人入力を開いても部署全体の分析や点数を一般Userへ開かない。
- 大まかな案件はINFO対象者が同部署の一覧・検索・お気に入り・追加を行える。`BroadProjectTree::canManage()` による編集・移動・並べ替え・休止は進行管理/Leader/Super Adminに限定する。本人追加では有効状態に固定し、休止中の大グループ内へは追加できない。
- 旧形式のマイジョブと既存URLは保持する。`userWorkHub.enabled` と会社コンテキストで新しいBOX入口を出す。2026-11-14時点でこの差分は合成テストとビルドまでで、本番配備・一般User画面確認は未実施。直下の2026-10-30節は配備済みSuper Admin試用時点の履歴。

## ユーザーの仕事・案件ハブ限定試用（2026-10-30）

- 情報出版SuperAdmin限定で、UserNavigationTabsの案件確認・マイジョブBOX・依頼されたジョブ・校正状況を上段「仕事・案件」へまとめる。初期リンクは既存 `user.myjobbox.index`。内側はマイジョブ／依頼されたジョブ／大まかな案件／案件確認／校正状況の順で、校正は従来の会社条件を維持する。通常Userと一般会社のメニューは従来の条件に従う。
- `UserWorkHub` が既存 `PersonalWorkSchedule.available()` と実所属会社を確認し、共有prop `userWorkHub` を返す。未登録件数は全期間の本人受信依頼を割当単位で数え、DBの登録済み値、自己割当の `supersedes_assignment_id`、最新受信メッセージと割当の完了状態を照合する。登録済み・完了済みは除外し、検索条件やページ数とは独立した件数としてツールチップで示す。
- 新規 `user.work.broad_projects.index/store/clients` は全てサーバ側で試用権限を確認し、会社・部署は実所属へ固定する。一般Userにはまだ開かない。取引先は同社の有効候補だけ。追加はactive固定、同部署・同名・同取引先・同年度の既存候補（休止中を含む）があれば検証エラーで案内する。既存の編集・休止はSuperAdmin管理画面へのリンクを用いる。
- この段階で `personal_work_entries` とMyJobBoxの保存/一覧統合、一般Userの追加権限、重複候補の統合は実装していない。一般公開後の追加/整理権限方針と未完了事項は `USER_WORK_HUB_PLAN1.md` / MANAGER / PROMPTを参照する。配備と利用者画面確認の証拠はMANAGERで管理する。

## 情報出版の「部署の作業」（2026-10-08 追加）

- ヘッダー「予定表」内の「部署の作業」タブは、同じ会社・同じ `INFO` 部署の利用者だけに表示する。取得・保存 API は `schedule.department_work.*`。他部署・グループ会社のデータは返さない。
- 本番試用中は `PersonalWorkSchedule::available()` を Super Admin かつ `INFO` 所属に限定する。カレンダーの簡易入力、予定表の「部署の作業」「作業実績の内訳」、関連 API、本人の日報での記録不足案内と簡易予定のタイムテーブル表示に同じ判定を適用する。一般公開時にはこの判定を見直す。
- 情報出版の本人は User の個人「カレンダー」で日付・時間帯をドラッグし、操作メニューの「簡単な作業予定を追加」を選ぶ。選択した時刻を簡単入力モーダルへ渡し、大区分と任意の案件を登録する。既存の「会議などの予定を追加」などの詳細入力は同じメニューに残る。カレンダー上部「今日の作業・部署一覧」は閲覧用の部署一覧へ進む。SuperAdmin など情報出版部署に属さないアカウントには入口を出さない。
- 個人カレンダーは既に `schedule.events.range` と `calendar.events.range` を重複排除して統合している。新しい部署タブも既存 `events` を参照し、会議の `visibility=public/company/group` は同社の既存公開規則に合わせて件名を表示する。`private` と個人予定は本人・招待者以外には伏せる。会議を実績化したコピーは招待元との二重表示を避ける。
- 部署一覧はオペレーター・校正カレンダーと同じ「担当者を縦、時刻を横」の日別タイムラインを基調にし、本人の予定と結果の詳細も選択できる。上部の重複した案内枠は置かず、日付と日報入口をタイムライン見出しに置く。予定表のタブから個人カレンダーへ移動できる。既存の予約・校正管理操作は持ち込まない。
- 部署一覧の人別行は予定バーの本数に応じてコンパクトに表示する。「予定あり」の曖昧な表示は省き、今日のタイムラインには現在時刻の縦線と時刻ラベルを表示して1分ごとに更新する。
- 部署一覧の簡易予定は個人カレンダーと同じ淡いピンク、件名は「案件名／作業名」で表示する。既存ジョブ予定も個人カレンダーの割当種別による色を使い、非公開の予定は灰色で伏せる。
- 部署一覧の下段とタイムラインのツールチップでは、保存元を「簡易予定／マイジョブ／依頼ジョブ／その他の予定」と分ける。マイジョブは `project_job_assignments.sender_id = events.user_id` で判定し、案件を選んだだけの簡易予定はマイジョブとは呼ばない。ツールチップは表示権限内の件名・時間・区分・結果を示す。
- Coordinator の割当画面から本人へ送った依頼は依頼ジョブ。`project_job_assignments.sender_id` を NULL にして自己登録のマイジョブと区別し、依頼メッセージの `sender_id` には本人IDを残す。本人の「依頼されたジョブ」一覧でもこの依頼を表示する。
- 簡易予定の新規登録ではカレンダーで選んだ開始・終了を初期値にし、両時刻を必須とする。午前／午後／終日の旧形式は既存記録の編集時だけ扱う。本人の個人カレンダーは `schedule.department_work.mine` から簡易予定を再表示し、クリック編集・ドラッグ移動を受け付ける。既存ジョブ予定は `events` のまま表示し、簡易予定をそこへ複製しない。`personal_work_entries` は既存 JobBox の状態や旧作業量分析を更新しない。
- 簡単入力の案件候補は「案件を探す」モーダルに表示する。本人のチーム案件を優先し、簡易予定・過去のマイジョブで使った案件を続ける。キーワード検索は同社の案件名・番号・取引先名を対象とする。完了案件は初期状態で隠し、必要時に表示できる。選択済みの完了案件は編集時に残す。`show_on_department_schedule=false` の案件は本人が関係者の場合だけ候補・保存を許す。
- 2026-10-13 の試用追加: `broad_projects` は ProjectJob とは別の大まかな案件。情報出版 Super Admin の「大まかな案件」メニューで名前必須・取引先と年度任意で登録し、休止できる。簡易予定では大まかな案件、ProjectJob、仮名から一つを選ぶ。`personal_work_entries.broad_project_id` を使い、休止済みでも既存記録の表示と編集は維持する。部署表示では同じ会社・部署の名前を見せ、明示的 private は伏せる。既存 ProjectJob との紐づけ・ProjectJob 登録時選択・Coordinator メニューは後工程で、詳細は `BROAD_PROJECT_PLAN1.md`。
- 人別の埋まり具合は本人の勤務時間・日別休憩と予定時間の和集合から算出する。未登録は「不明」とし、仕事量や評価点とは見なさない。既存ジョブの校正イベントは `CalculatesEventTime::resolveJstCarbon()` で JST に変換する。
- 「作業実績の内訳」の人名から個人詳細を開く。日表示では集計説明文の下に表示専用のコンパクトな当日タイムテーブル、その下に時刻順の予定内容を示す。週・月表示では期間内の日別集計を示す。日別の予定バーは `TimelineDiary` の `compact` 表示を使い、重複は別段、日またぎは当日の範囲に収める。予定の長さは昼休憩・重複・未来時刻等を除いた集計時間と一致しない場合がある。本人以外の非公開内容は出さない。
- 週・月の個人詳細にある「日ごとの集計」は日付を押すと同じ人の当日詳細を表示する。戻る操作で元の週・月集計へ復帰し、画面側の期間と基準日は変えない。個人分析と予定は既存の権限・公開範囲の API で再取得する。
- 案件の `show_on_department_schedule` は初期値 true。false の案件と、行単位で private とした簡易予定は、関係者以外に件名・案件名・結果・数量を返さない。対象は新タブのみで、既存カレンダー・案件・日報の権限は変えない。公開前に稼働中の極秘案件を非公開に設定する。
- 2026-10-13 の試用修正: 同じ会社・部署の利用者を表示する部署作業一覧では、紐づく案件の `company_id` が NULL でも `show_on_department_schedule=true` ならジョブ予定と簡易予定の件名・案件名を表示する。別会社IDの案件、部署表示フラグが false の案件、明示的 private の個人・共有予定と簡易予定は従来どおり伏せる。試用分析は部署一覧と同じ公開判定を使う。ジョブ予定の表示用タイトルから先頭の「【完了】」を省くが、保存済みの予定名・完了状態は変更しない。10/09 の非公開46件のうち42件は案件会社IDが NULL と確認済みで、修正 `fad411bb8` はさくら試用画面へ反映済み。利用者は件名表示・接頭辞削除・private 4件維持を画面確認済み。
- 日報の作成・編集にあった「予定を反映する」作業結果入力欄は試用時の方針変更で撤去した。日報本文は本人が書き、簡易予定から本文・結果行を自動生成しない。以前取り込んだ `personal_work_entries` は保持し、編集フォームから `work_entries` を送らないことで日報保存時に既存行を解除・削除しない。過去の結果行は日報の閲覧画面に読み取り専用で残す。
- `jimu`（事務）を大区分に加え、兼務者も区分を切り替えられる。簡易予定の時間はカレンダーの開始・終了から計算する。作業実績の内訳は `schedule.department_work.results` で日・月曜始まりの週・暦月を切り替える。結果文が空欄でも時刻のある簡易予定は試用分析へ計上し、結果未入力を不備として別欄に出さない。
- 情報出版に所属する Clerk の専用カレンダーには、共通の個人カレンダー（簡易作業入力）と部署の作業・実績へのリンクを表示する。大区分の初期値は本人が最近使った種類を優先し、履歴がない Clerk は事務を初期値にする。権限・担当で選択肢を制限しない。
- 関連実装: `app/Services/PersonalWorkSchedule.php`、`app/Services/DiaryWorkEntries.php`、`app/Support/PersonalWorkActivities.php`、`app/Http/Controllers/Schedule/DepartmentWorkController.php`、`app/Models/PersonalWorkEntry.php`、`resources/js/Components/Schedule/DepartmentWorkBoard.vue`。本番適用時は3件の migration を実行する。
- 試験分析では `WorkloadTrialAnalysis` が過去のジョブ予定・仕事の会議と時刻のある簡易予定を時間で統合し、重複と昼休憩を除く。登録者・作成方法の2件の migration も必要。試験点の算式は `CONSOLIDATED_07_workload_and_handover.md` を参照。

---

## 個人カレンダー日表示の重複予定（P14、2026-10-18）

個人カレンダーの日表示 `UserDayView.vue` は、各予定バーを同じ横位置に絶対配置していたため、同時刻の簡易予定などが重なる。2026-10-18 の P14 試用修正では、`UserCalendar.vue` の `departmentWorkEnabled` が真の情報出版 Super Admin だけ、`calendarOverlapLayout.js` で時間が重なる連続グループを横列に分ける。非重複は全幅。元イベントを保ち、クリック・移動・リサイズの保存経路は変えない。週・月表示、一般利用者、時間集計は今回の修正対象外。反映・画面確認の状態は `JOB_INPUT_REVIEW_MANAGER1.md` を参照する。

---

## 依頼ジョブ新規画面の試用（2026-10-17）

2026-10-17 の依頼ジョブ新規画面の試用実装: 情報出版 Super Admin の通常新規割当だけ、クライアント・案件→ジョブ名・担当者・締め切り→概要・ファイル→作業詳細・難易度・見積時間の順に全欄を表示する。`ProjectJobAssignmentsController::create()` が `PersonalWorkSchedule::available()` の試用判定を渡し、`JobAssign/Edit.vue` から共通 `AssignmentForm.vue` に渡す。試用対象の送信時は担当者を明示的に選ぶ。画面の未指定エラーに加え、`store()` も本人判定により各ブロックの `user_id` を必須とする。本人を選べば本人宛て依頼も可能。非試用、既存編集、マイジョブ、送信しない下書きの経路は従来どおり。実装・ビルド済みであり、さくら反映と利用者画面確認は別途管理する。

2026-10-18 の補強: 複数ブロックの試用送信は全件の担当者・日時・直近の既送信重複を保存前に検証し、ジョブ・依頼メッセージ・進行表リンクを一括DBトランザクションで確定する。失敗時は全件を取り消し、`JobMessageCreated` 放送は確定後に行う。同一送信内の同名2ブロックは別件として保存する。非試用の保存経路は従来どおり。反映・画面確認の状態は `REQUEST_JOB_FORM_MANAGER1.md` を参照。

---

## UTC / JST 混在ルール（重要）

`events.starts_at / ends_at` の保存形式が2種類ある:

| イベント種別 | 保存形式 | 読み出し時の注意 |
|---|---|---|
| 通常イベント（社内予定・外出・client-event・internal-event 等） | **JST 文字列**をそのまま保存 | `Carbon::parse($v)` で JST として扱える |
| 校正ジョブイベント（`job_type='proof'`） | **UTC 文字列**で保存 | そのまま parse すると 9 時間ずれる |

**必ずこのルールに従うこと:**

```php
// NG: proof イベントで 9 時間ずれる
$start = Carbon::parse($event->starts_at);

// OK: JST Carbon を返す
$event->load('projectJobAssignment:id,job_type');
$start = $this->resolveJstCarbon($event, 'starts_at');
```

**`CalculatesEventTime` Trait:**
- パス: `app/Http/Controllers/Concerns/CalculatesEventTime.php`
- メソッド: `resolveJstCarbon($event, 'starts_at')` — JST の Carbon を返す
- メソッド: `computeLunchMinutes($start, $end, $userId, $cache)` — 昼休憩分計算（UserMonthlyBreak → UserSetting → デフォルト 12:00–13:00 優先順）
- 使い方: コントローラで `use CalculatesEventTime;` を宣言し、`projectJobAssignment:id,job_type` を eager load してから呼ぶ

### 書き込み・期間フィルタ・Vue の日付（2026-08-13 追加）

読み出しだけルールを守っても意味がない。**書き込み側・期間フィルタ側も同じ規則に従うこと。**

| 場面 | 使うもの |
|---|---|
| **書き込み**（JST 日時 → 保存値） | `toEventStorageString($event, $jstDateTime)` |
| 読み出し（保存値 → JST） | `resolveJstCarbon($event, $field)` |
| 生値（退避した旧値など）→ JST | `rawToJstCarbon($event, $raw)` |
| 保存 TZ の判定 | `eventStorageTimezone($event)` |
| 重複時間の再計算 | `recalcInterruptionMinutes($event, $oldStart, $oldEnd)` |

- **書き込み**: `$event->start = $date.' '.$h.':'.$m` のような直接代入は proof で 9 時間ずれ、保存のたびに累積する。
  新規作成時は `project_job_assignment_id` をセットしてから変換すること（未保存モデルは `setRelation()` で渡す）
- **期間フィルタ**: DB の文字列比較だけで絞らない。**±9 時間のバッファで取得 → `resolveJstCarbon()` で JST 判定**。
  日境界は JST のまま持つこと（UTC 化して比較すると通常イベントの JST 15:00 以降が当日から消える）。
  模範実装は `CalendarEventsController::range()`
- **カレンダーのドラッグ**: `events` だけ更新するとジョブ修正ページで古い時刻が復元される。
  `project_job_assignments.start_time`（開始）も同期する。`desired_time`（＝自己割当では作業終了時刻、
  Coordinator 割当では締め切り時刻）の同期は**自己割当のときのみ**
- **Vue の日付**: 「今日」や日付移動は `toLocaleDateString('sv-SE')` を使う。
  ただし allDay の ±1 日計算（日付のみ入力で UTC 一貫）と、`+09:00` を明示した `toISOString()` は**正しいので変更しない**。
  一括置換は禁止、1 箇所ずつ用途を確認すること

詳細と NG/OK 例は `CLAUDE.md`「UTC / JST 混在ルール ④〜⑦」を参照。

---

## FullCalendar 注意点

- Vue の reactive Proxy をそのまま渡すと空になる等の問題が発生する → `structuredClone` などで plain オブジェクトを渡す
- `JobBox 側の "予定を編集" からカレンダーを開く際は URL に `?date=YYYY-MM-DD&user_id=...` を付与し、Calendar 側はそのパラメータを受け取って `gotoDate` を呼ぶ

---

## TimelineDiary コンポーネント（R5-14 / R5-16, 2026-05-23）

**パス:** `resources/js/Components/TimelineDiary.vue`

**Props:**
- `:date` — 表示日（YYYY-MM-DD）
- `:events` — イベント配列
- `:editable` — 編集可否（true でドラッグ/リサイズ有効）

**編集モード（`:editable="true"`）のイベント:**

| emit | 発火タイミング | ペイロード |
|------|-------------|-----------|
| `@update:events` | ドラッグ/リサイズ完了 | `{ id, start, end, date }` |
| `@open-edit` | イベントクリック | `{ id, date }` |
| `@open-create` | 空スペースクリック | `{ date, hour }` |

**`@update:events` の処理パターン:**

```js
async function onTimelineUpdate(payload) {
  await axios.put(`/events/${payload.id}/calendar`, {
    starts_at: payload.start,
    ends_at: payload.end,
  });
  await fetchDayEvents(payload.date);
}
```

**ルート:** `PUT /events/{event}/calendar` → `events.update_from_calendar`

**Edit.vue での日付変更対応（`watch`）:**

```js
watch(() => form.date, (newDate) => {
  if (newDate) fetchDayEvents(newDate);
});
```

**その他:**
- `ResizeObserver` でラッパー幅をリアクティブ取得。`minWidth` をピクセルで強制しない（水平スクロールが発生する）
- 夜勤モード: `defaultWorktype.start_time >= 16:00` の場合 `slotMaxTime: '30:00:00'`（翌6時）

---

## イベント種別（event_item_types）

| 種別 | job_type 相当 | 保存形式 |
|------|-------------|---------|
| 通常予定・外出等 | `internal-event` / `client-event` 等 | JST |
| 校正ジョブ | `proof` | UTC |

---

## JobBox / MyJobBox

- JobBox 側の完了ルート: `jobbox.assignments.complete`
- MyJobBox 側の完了ルート: `myjobbox.assignments.complete`
- `JobBox 側データソース: `job_assignment_messages` JOIN
- MyJobBox データソース: `project_job_assignments` の `selfAssigned()` スコープ

---

## 校正予約（2026-06-30）

- Coordinator 案件一覧から案件に紐づく校正予約を送信する。
- 通常校正依頼の `proof_requests` とは分離し、`proof_reservations` を正規データとする。
- 依頼予定と締め切りは、それぞれ `datetime` または自由記述 `text` を選択できる。
- 日時入力はJSTとして受け取り、`requested_at` / `deadline_at` にUTC文字列で保存する。
- 両方が日時入力かつ依頼予定 < 締め切りの場合のみ、予約詳細から校正カレンダーへ登録できる。
- 登録状態は `calendar_registered_at` で管理する。`proof_schedules` は校正員別の日次作業枠なので予約期間の保存には流用しない。
- 校正カレンダー月表示では、依頼予定日を開始、締め切り日を終了とする1本の期間ストリップを表示する。
- FullCalendar の all-day `end` は排他的なので、締め切り日の翌日を描画用 `end` として渡す。
- 期間ストリップをクリックすると `proof_coordinator.reservations.show` へ遷移する。
- 予約モーダルの「送信予約一覧」は、同じ案件に送信済みの予約を依頼予定・締め切り・カレンダー登録状態とともに表示する。
- 同じ案件で「タイトルが一致」または「依頼予定日と締め切り日の両方が一致（時間は無視）」する予約を重複候補とする。
- 重複確認は事前確認APIだけでなく保存処理でも再判定し、`duplicate_confirmed=true` の場合のみ重複候補を送信できる。
- 予約ステータスは `reserved`（予約受付）/ `in_progress`（校正中）/ `completed`（完了）/ `deleted`（削除）の4状態。
- 削除は履歴を保つ論理状態であり、レコードを物理削除しない。削除状態の予約は校正カレンダーに表示しない。
- 予約一覧の「完了を表示しない」はデフォルトONで、`sbw_proof_reservations_hide_completed` としてlocalStorageへ保存する。
- proof-admin の受信箱・校正予約一覧・ジョブ管理は、`created_at` を基準に新しい順/古い順を切り替える。指定がない場合は新しい順（`desc`）。
- 検索・年月・タブ切替時も `sort_order` をクエリへ引き継ぐ。

---

## 管理シートテンプレート（2026-06-30）

- 管理シート用テンプレートの正規データは `progress_templates` の `sheet_type = management`
- 専用画面: `/coordinator/management-templates`
- Controller: `Coordinator/ManagementTemplateController`
- Inertiaページ: `Coordinator/ManagementTemplates/Index.vue`, `Edit.vue`
- 一覧には共有テンプレート、またはログインユーザー自身が作成したテンプレートを表示
- 編集・削除は作成者、Admin、SuperAdminのみ可能
- 管理シート作成時は `column_config` をコピーし、`workflow_sheets.template_id` には保存しない
  - `workflow_sheets.template_id` は旧 `workflow_templates` への外部キーであり、`progress_templates.id` を保存してはいけない
- 旧 `WorkflowTemplate` / `workflow_templates` は `stage_config` 形式の別系統。互換性維持のため残すが、新しい管理シートテンプレート機能には接続しない
- `sheet_type = null` または `progress` は進行管理表側、`management` は管理シート側として一覧と作成モーダルを分離する

---

## CSV インポート（NormalizesCsvEncoding Trait）

**全 CSV インポートは Shift-JIS + CRLF + BOM に対応すること。**

- Trait パス: `app/Http/Controllers/Concerns/NormalizesCsvEncoding.php`
- 各コントローラで `use NormalizesCsvEncoding;` を宣言

| メソッド | 用途 |
|---------|------|
| `$this->normalizeCsvStoredFile($storagePath)` | store() で保存済みファイルを正規化（上書き） |
| `$this->normalizeCsvToTemp($file)` | UploadedFile を正規化した一時ファイルパスを返す（使用後 `@unlink` 必須） |
| `$this->normalizeCsvContent($raw)` | バイト列を UTF-8 文字列として返す |

---

## EventController

- `EventController::complete()`: `project_job_assignments.completed` のみ更新
- `EventController::store()`: `job_id` の有無に応じて `ProjectJobAssignment` を参照し、必要なら通知 Message を作成
- パンくず: `Events/Show.vue` の `events.project_job_assignment_id` は `project_job_assignments` への FK

---

## ルーティング

SPA ルートは必ず `routes/web.php` に置く（`routes/api.php` は StartSession が通らず SPA 認証が失敗する）。


## Clerkの連続カレンダー・祝日設定（2026-09-15）

- 対象は`clerk.calendar`。日曜〜土曜の7列で年間＋前後5週を連続表示する。FullCalendar基本dayGridのカスタム`visibleRange`を使い、`duration`は指定しない。
- FullCalendar内部の日付スクロール領域を5週分の実測高に合わせる。曜日見出し固定、年月選択で月の1日を含む日曜の週へ移動。初期値はJSTの現在年月。
- 土曜は青、日曜と登録祝日は赤。土曜祝日は赤優先。今日の枠は休日背景と共存。祝日名を日付セル内に表示する。
- `clerkCalendarDates.js`は日付キーの演算をUTCで一貫処理し、JSTの今日のみ明示的にAsia/Tokyoから得る。既存予定の保存形式・終日endの排他変換は変更しない。
- 別タブの週間プランナーはISO週のまま。`clerk_week_posts`のyear/weekを変更しない。
- 「カレンダー設定」→「祝日設定」で年別に追加・修正・削除。会社ごとの共有設定。将来の締め日設定はこのメニューに追加できるが未実装。
- `clerk_calendar_holidays`: company_id/date/name、会社＋日付を一意制約。dateは`date:Y-m-d`キャスト。
- `clerk_calendar_years`: company_id/year/initialized_at、会社＋年を一意制約。初回参照時のみ初期データ投入、トランザクションと行ロックで制御。全件削除しても初期化済みマーカーを残す。
- 初期データは`resources/data/clerk_holidays.json`（内閣府、2026-09-15確認、2026/2027年）。2026/9/22と振替休日を含む。他の年は空の一覧から手動追加。既に初期化した年へJSON更新を自動で上書きしない。
- 翌年の運用: 設定画面の年を選び、内閣府で確定日を確認して登録する。春分・秋分を推測しない。変更は会社のカレンダーへ反映される。共通useJapaneseHolidaysは別機能のため変更なし。
- 権限は既存Clerkミドルウェアと同一。SuperAdminは会社コンテキスト優先、未選択時は所属会社。別会社の祝日IDは404。
- 必要なmigration: `2026_09_15_100000_create_clerk_calendar_holidays_tables.php`。本番配備時にも適用が必要。
- テスト: `node --test tests/js/clerkCalendarDates.test.mjs`、`docker compose exec laravel php vendor/bin/phpunit tests/Unit/ClerkCalendarHolidayTest.php`。PHPテストは専用インメモリSQLiteを使用し、Tests\TestCaseとRefreshDatabaseを使用しない。
- 予定APIは選択年の年間ストリップ範囲（前年側35日、翌年側35日を含む）だけを返す。年変更時に再取得し、範囲をまたぐ予定は開始・終了の重なりで含める。CSV出力は全期間のまま。検索には`clerk_events(company_id, starts_at)`の複合インデックスを使う。

## Clerk予定の複製・予定日設定（2026-09-15）

- 予定詳細の「複製」はタイトル・内容・色・終日属性・期間を新規フォームへコピーする。開始日変更時は期間日数を保って終了日も移動する。元の完了状態と予定日設定の紐づけはコピーしない。
- カレンダー設定の「予定日設定」で、`monthly_day`（毎月1〜31日）、`month_end`、`monthly_weekday`（第1〜5または最終＋曜日）、`custom_dates`を会社単位で登録する。
- 第N曜日はその月のN回目。存在しない31日・第5曜日は生成しない。月末は実際の末日。休日による前後営業日への移動は行わない。
- 定義は`clerk_schedule_rules`、各生成回は`clerk_schedule_occurrences`。`rule_id + nominal_date`を一意にして、画面表示と日次処理が並行しても二重登録しない。
- 予定は通常の`clerk_events`として作成するため、連続カレンダー・週間プランナー・一覧・CSVへ表示される。
- 自動予定を個別更新・ドラッグ・完了すると生成回を`customized`、個別削除すると`cancelled`にする。ルール変更や再生成で戻さない。
- ルール変更・停止・削除は、今日以降の未完了・`generated`の予定だけに反映。過去、完了済み、個別変更済みは保持する。条件から外れた自動予定は`retired`とし、停止解除や再設定で必要なら将来分だけ再生成する。
- 保存時に今後18か月を生成。カレンダー表示年の読込時はその年の前後余白も補充する。`clerk:generate-schedules`をAsia/Tokyoの毎日0:15、`withoutOverlapping`で実行する。
- 作成者ユーザーが削除された場合はルール・生成履歴・そのユーザーのClerk予定をDBのcascadeで整理する。ルールの通常削除はSoftDeletesを使い、残した過去予定の由来を保持する。
- 必須migration: `2026_09_15_110000_create_clerk_schedule_rules_tables.php`と`2026_09_15_110001_update_clerk_schedule_rule_creator_delete.php`。
- 自動テストは専用インメモリSQLiteを使う`ClerkScheduleGeneratorTest`と、複製・日付の`tests/js/clerkCalendarDates.test.mjs`。

## Clerkカレンダー・リマインダー（2026-09-15）

- `clerk_calendar_reminders`へ会社単位で内容、表示開始日、表示終了日、有効状態を保存する。日付キャストは`date:Y-m-d`。
- 表示条件は有効かつ`starts_on <= JSTの今日 <= ends_on`。開始日・終了日の両端を含み、サーバーの`Asia/Tokyo`で判定する。
- 一般ユーザーの`/calendar`で、ログインユーザーの所属会社に一致するリマインダーだけを表示する。SuperAdminがUser画面を確認する場合は、選択中の会社コンテキストを優先する。Clerk会社共有カレンダーには表示しない。
- `color_key`はClerk予定と同じ11色。選択色の濃い枠線と薄い背景を持つ一段の帯として表示する。期間外・停止中・削除済みは表示しない。
- 通知受信、`events`、`clerk_events`へレコードを作らないため、通知ランプ、既読状態、個人予定、会社予定の件数に影響しない。
- Clerk管理ルートは`clerk.reminders.*`。別会社のレコードを編集・停止・削除しようとした場合は404。
- 必須migrationは`2026_09_15_120000_create_clerk_calendar_reminders_table.php`と`2026_09_15_120001_add_color_key_to_clerk_calendar_reminders_table.php`。テストは専用インメモリSQLiteの`ClerkCalendarReminderTest`を使う。

## マイジョブ通常新規登録のモーダル試用（2026-10-14）

状態: 通常作成・保存・カレンダー日時引継ぎは試用画面で利用者確認済み。過去流用・依頼引継ぎのモーダル内完結は改修中。GitHub/さくら反映と画面確認の正確な状態は `MYJOB_MODAL_MANAGER1.md` で別に管理する。

- 情報出版所属の Super Admin にだけ、マイジョブBOXとカレンダーの通常新規作成入口からモーダルを表示する。サーバ側も `PersonalWorkSchedule::available()` で候補取得とモーダル保存応答を制限する。一般利用者は従来の `Events/Create_Job.vue` へ進む。正式公開は別判断。
- 入力には旧画面と同じ `AssignmentForm.vue` を使い、クライアント→プロジェクトの選択、作業種別を含む全欄、作業日と開始/終了時刻を開閉なしで表示する。終了は開始より後とする。案件が決まらないときは現行の「その他」を選べる。大まかな案件から ProjectJob への紐づけは後工程。
- 過去データと未対応依頼の一覧をモーダル内で選ぶ。過去の続きは `source_assignment_id`、依頼からの登録は `supersedes_assignment_id` でつなぐ。独立した新規引用は元ジョブの本人・案件一致を保存時に確認するが、関係IDは付けない。一般利用者の旧画面と進行表・管理表経由、既存編集は維持する。
- 本人宛ての新規 Coordinator 依頼は割当側 `sender_id=NULL`、依頼メッセージ側の送信者は本人ID。依頼をマイジョブへ登録したとき、元依頼の `is_registered` 更新は `coordinatorAssigned()` を使い、`sender_id=NULL` と別人発信の両方を含める。未転換候補は `supersededBy` の有無でも判定する。
- 保存は既存 `user.project_jobs.assignments.store` に送り、`project_job_assignments` と `events` の関係を維持する。モーダル試用リクエストだけ JSON で応答し、保存元一覧・カレンダーを再取得する。詳細な計画と進捗は `MYJOB_MODAL_PLAN1.md` / `MYJOB_MODAL_MANAGER1.md`。

## 個人カレンダーの簡易作業予定（2026-10-12試用改修）

- 情報出版の Super Admin 試用者は個人カレンダーの時刻表から「簡単な作業予定を追加」を選び、開始・終了時刻と大区分を登録する。案件・作業名・作業種類・数量・進みは任意。日付だけから開いた場合も開始・終了を入力してから保存する。簡易予定は `personal_work_entries` に保存し、個人カレンダー専用 API で重ねて表示する。`events` には複製しない。
- 簡易予定はドラッグ操作の選択肢と個人カレンダー上で淡いピンクを使い、会議・マイジョブ・進行表ジョブ・日報の色と区別する。カレンダー上の背景は `#fbcfe8`、文字は `#831843`、枠線は `#f472b6`。大区分は予定名で識別する。月表示では先に簡易予定を表示し、表示枠からあふれる予定は残件数を示す。
- 午前・午後・終日の登録者に勤務形態がない場合、カレンダー表示だけ 09:00–18:00、休憩 12:00–13:00 を仮枠に使う。実績時間の初期値は作らない。時間指定の予定は指定時刻を使う。
- 簡易予定を保存・削除したら対象日に移動して再取得する。他の予定 API が失敗しても簡易予定の取得を反映し、簡易予定 API 自体が失敗した場合は画面にエラーを表示する。
- 簡易予定の入力・編集画面ではページ数・数量と単位を任意の常時表示項目とし、後から変更できる。開始・終了を必須にし、独立した作業時間欄は設けない。`actual_minutes` は開始・終了から計算する内部値。以前の午前・午後・終日形式は既存記録の編集時だけ保持し、時刻指定へ変更できる。進み・作業種類は分析の必須条件にしない。日報への取り込みを選ばなくても、時刻のある簡易予定は試用分析へ計上する。
- 2026-10-15、簡易予定の「作業種類（任意）」は詳細を開かなくても選べる位置へ移した。入力の必須条件や `activity_type` の保存先は変えない。進み・結果と部署表示設定は開閉式詳細に残す。
- 日報の作成・編集・本人閲覧、および本人が管理側の閲覧画面を開いた場合には、既存 `events` と簡易予定を画面表示時だけ同じタイムテーブルへ重ねる。簡易予定は本人の試用画面に限って `schedule.department_work.mine` から取得し、表示専用の淡いピンクとする。時刻変更はカレンダーで行う。`events` へ複製せず、他人の非公開の簡易予定を日報 API から出さない。
- 日報作成・編集では試用対象者に、通常勤務枠と記録時間に30分以上の差があれば非強制で案内する。進み・作業種類の未入力件数は不備として表示しない。集計は試験分析と同じ重複・昼休憩除外を使う。勤務形態未設定ならA日程の7時間30分と記録時間合計による概算であることを明示する。案内から日付を保って個人カレンダーの日表示へ移動できる。日報の保存可否は変えない。
- ページ数・数量と単位は作業名の下に常時表示する。単位はページを初期値とし、本人の直近の入力履歴や「ページ・ファイル・件・枚・点・冊」を入力候補として表示し、自由入力も許可する。数量を空欄にした場合は単位も保存しない。進みなどの任意詳細はリンクから開く。集計は単位文字列ごとに分け、ページとファイルを合算しない。保存時は前後の空白だけ取り除く。
- 個人カレンダーの簡易予定タイトルは、案件と作業名が両方あれば「案件名／作業名」と表示する。片方だけならその名前を表示し、両方なければ大区分名に戻す。作業名の入力欄には本人の簡易予定と自己登録マイジョブの過去の作業名を最大15件取得し、フォーカス時に候補を表示する。同じ案件で使った作業名を上位に並べ、自由入力も許可する。

- 2026-10-28の招待見直しでは、未回答の招待予定は灰色で本人カレンダーに示し、承認済みは会議種類の色と「自分の予定に登録済み」の説明に切り替える。承認は元イベントとの参照を保つため主催者の変更に追随し、独立コピーは自動作成しない。「自分用にコピーして編集」は任意で、評価上の実績確定ボタンではない。試用反映・画面確認は別管理。

## チームルーム・案件のカレンダーを Clerk 相当に（2026-10-28）
詳細は `CALSYNC_PLAN1.md` / `CALSYNC_MANAGER1.md`。Clerk のカレンダー（連続ストリップ・祝日・色設定）と同じ使い心地を、チームルームのスケジュールと、案件詳細のスケジュールタブに反映した。

- **共通部品**: ストリップは `useClerkCalendarStrip(calendarRef, { holidaysUrl })`（祝日の取得先は引数。**既定は Clerk の経路**で、Clerk の動きは変わらない）。祝日は `ClerkCalendarHolidays::forCompany($companyId, $year, $seed)`（Clerk は `seed: true` で年ごとの初期投入、チーム・案件は読み取りのみで、未設定の年は元の祝日データで補う）。色設定の窓は `Components/Calendar/ScheduleColorPanel.vue`（URL と変更できるかを props で受け、サーバーが `can_edit` を返せばそれを優先。最後に変更した人・日時を表示）。色の定数は `App\Support\CalendarColors`（Clerk と同じ 11 色）と `clerkEventColors.js`。
- **チームルーム**: `TeamScheduleCalendar.vue` は `ClerkScheduleCalendar.vue` と同じ作り（ストリップ・祝日・色設定・予定の色・完了チェック・複製）。色設定はチームごと（`team_calendar_colors`）で、**チームのメンバー全員**が変更できる（`TeamCalendarController`）。祝日はチームの会社の休日カレンダー。予定は `color_key`（初期 indigo）と `completed_at`。**完了チェックは作成者と SuperAdmin だけ**（`PATCH team-rooms/{team}/events/{event}/complete`）。ドラッグ・編集・削除も、作成者・SuperAdmin だけ（一覧の `can_complete`）。**複製はメンバー全員**。
- **案件**: `ProjectCalendar.vue` は新しい prop `stripStyle`（opt-in）が真のときだけ、ストリップ・祝日・色設定・予定の色の選択を有効にする。適用は案件詳細のスケジュールタブ（`Coordinator/ProjectJobs/Show.vue`、閲覧用 `User/ProjectJobs/Show.vue`）。**別画面 `Coordinator/ProjectSchedules/Calendar.vue` は変更しない**。色設定は案件ごと（`project_calendar_colors`）。変更できるのは、案件を編集できる人（コーディネーター・Clerk・Leader・管理者。同じ会社。SuperAdmin は全社）。案件に関わる人（アサイン・チームメンバー）は見るだけ（`ProjectCalendarController`。経路は `project_jobs.calendar.*`）。
- **案件の予定の色**: **状態色を優先**（完了＝緑・期限超過＝赤・期限が近い＝黄）。**通常のときだけ**、予定に選んだ種類の色（`project_schedules.color_key`）。`scheduleStatusColor()` は `kind`（done/overdue/soon/normal）も返す。`color_key` が空なら、今の青のまま。色を送らない更新（ドラッグ移動など）では、色は変わらない。
- **DB**: `team_calendar_colors` / `project_calendar_colors`（外部キー名は短く明示）、`team_events.color_key` / `completed_at`、`project_schedules.color_key`。
- **テスト**: `tests/Feature/TeamRoom/TeamCalendarTest.php`、`tests/Feature/ProjectCalendarTest.php`。

2026-10-30 管理用作業量分析の移設（配備状態はWORKLOAD_MANAGEMENT_MOVE_MANAGER1.md）: 各roleのworkload_analyzerで新分析を利用。Admin自社/Leader所属ユニット/SuperAdmin会社コンテキストの閲覧権限をWorkloadAnalysisAccessで解決し、PersonalWorkSchedule.availableの入力試用制限は緩めない。一般社員には今回開放しない。旧schedule配下の分析ページはSuperAdmin互換入口からrole管理画面へ案内。作業記録の試用メニューは外すがデータ/厳しいAPI権限は保持。採点式の変更/DB migrationなし。

2026-10-31 大まかな案件の階層管理（ローカル検証・未配備）: BroadProjectTreeが本人の会社/INFO部署とSuperAdmin/Coordinator/Leaderを再認可する。最大3段の親子を一つの一覧で開閉し、名前・祖先名・取引先・年度の検索では一致行と祖先を表示。登録/編集は共通BroadProjectFormモーダル、親選択、ロール別ルート/操作色、通常AppLayoutを維持。親の休止も簡易入力の新規候補から除き、既存選択は再編集できる。簡易入力の候補だけに経路ラベルを返し、既存カレンダータイトル/レコードは一括変更しない。分類管理の進行管理/Leader開放と一般Userの仕事ハブ/新入力公開は別権限。承認済み62分類は専用CLIで明示会社部署にdry-run後登録し、import_keyでWeb編集を保護。詳しくはUSER_WORK_HUB_PLAN1/MANAGER1。

2026-10-31追記: 上記階層管理はe6280319fへ本番限定配備済み。承認62分類を追加し旧年度付き1件を保持、合計63件。INFO同部署Coordinator/Leader/SuperAdminの分類管理のみ開放。一般Userの新ハブ/入力の公開と既存ProjectJob紐付けは含まない。新階層の利用者画面確認は未完了（USER_WORK_HUB_MANAGER1）。

2026-10-31 利用者承認による操作整理（ローカル実装/未配備）: 分類を大/中2段とし、通常編集は名前/取引先/年度/休止だけ。大追加と各大内の中追加を分け、中だけ専用「グループ移動」で大の間を移す。大を子へ移す/中の下へ追加しない。共通順は承認Excel順を初期値とし、INFO同部署Coordinator/Leader/SuperAdminのみ、専用モーダルで大同士/同じ大内の中同士を並べ替えて保存する。休止込みの全兄弟を対象に現在順をサーバ照合し、同時変更時は再表示を求める。一般Userの並べ替えは不可。AppLayout/role色/ルート/共通フォームは維持。新sort_order/初期化CLIは設定済み順を保護し、既存ID/所属/名称を初期化で変えない。一般公開/お気に入り/ProjectJob紐付けは後続。進捗はUSER_WORK_HUB_MANAGER1。

2026-10-31追記: 上記大中2段/操作分離/管理者共通順は本番968f164baへ限定配備完了。sort列だけ追加、63件20兄弟集合を承認Excel順へ初期化し、sort以外の全列/ID保持を確認。独立更新履歴/キャッシュ4種/公開manifestと対象JS確認完了。新操作の利用者確認は別管理（USER_WORK_HUB_MANAGER1）。

2026-11-02 ProjectJob分類参照（ローカル検証/未配備）: Coordinatorの通常新規/編集のタイトル付近でBroadProjectPickerを使い、大/中分類を任意選択。検索、共通順、元の休止選択保持、未確定候補の手動選択に対応。権限がない場合は欄と送信項目を出さず、保存時も実所属/案件管理権限を再検証。project_jobs.broad_project_idだけを明示登録し、未送信は既存値保持、NULLで解除。既存案件名/依頼/マイジョブ/添付は一括変更しない。分類経路は許可者のCoordinator詳細で独立表示し、一般Userの新ハブ/簡易入力公開とは分離。詳細はUSER_WORK_HUB_PLAN1/MANAGER1。

2026-11-02追記: 上記ProjectJob分類参照は本番94d42b779へ限定配備完了。新nullable FKのみ追加し、既存の紐付け0/件数保持/分類マスター不変更を検証。公開資産も確認済み。利用者画面での新操作/保存は未確認、USER_WORK_HUB_MANAGER1で別管理。

2026-11-02 利用者指示（ローカル検証/未配備）: Coordinatorの案件作成/編集は「機密案件（部署の作業予定表に案件名を表示しない）」だけチェックする方式に反転。「機密案件以外はチェックを付けないでください。」を常時表示。画面computedのみ反転し、既存のshow_on_department_scheduleと公開範囲の意味は保持。新規は未チェック、既存非表示だけチェック。進捗はUSER_WORK_HUB_MANAGER1。

2026-11-02追記: 機密案件だけチェックするCreate/EditのUI反転は本番614e8ec2dへ限定配備済み。DB値と表示範囲は保持。利用者画面の反転文言/新規未チェックは次の確認（USER_WORK_HUB_MANAGER1）。

2026-11-02 個人お気に入り（コード検証/未配備）: 大まかな案件一覧で大/中を個別に星登録解除し、「お気に入りだけ」で親文脈を保って絞込む。共通順は不変、休止した星は「休止中も表示」で解除可能。簡易入力とCoordinatorの分類pickerは本人の星を別候補群で先に表示し、同じIDの重複なし。通常30件より後ろの星も呼べる。本人/現在会社部署をサーバ固定し既存試用/管理guardを維持、一般User公開なし。星更新はCSRFメタと冪等PUT、失敗時は星を変更せず案内。AppLayout/role色/共通部品を使用。詳細はUSER_WORK_HUB_PLAN1/MANAGER1。

2026-11-02追記: 個人お気に入りは本番4e816e1c6へ限定配備済み。新テーブルは空で追加し、共通分類/順序と既存案件リンクを保持。公開資産/独立履歴/キャッシュ確認済み。利用者の星登録/保持/絞込と入力候補呼出は未確認（USER_WORK_HUB_MANAGER1）。

2026-11-02 利用者指示の休止UI明確化（ローカル検証/未配備）: 共通BroadProjectFormは「休止にする」だけチェックする形へ反転。新規/有効は未チェック、既存休止はチェック済み。is_activeの意味と既存DB状態は変えない。「簡易予定」をラベルから外し、将来のマイジョブ統合でも通じる「新しい作業や案件登録の選択候補」を説明に使う。過去記録保持と、大を休止すると中も候補外になることを表示。詳細進捗はUSER_WORK_HUB_MANAGER1。

2026-11-02追記: 「休止にする」の共通フォーム反転は本番5462a2b09へ限定配備済み。DBの有効/休止値は更新せず保持。公開資産/キャッシュ確認済み、新表示の利用者確認は次（USER_WORK_HUB_MANAGER1）。

## 統合マイジョブBOXの読取試用（2026-11-02）

`user.myjobbox.unified_preview` は実所属INFO・非一般会社のSuperAdmin本人だけ。別会社コンテキストと他roleはサーバ403。現行BOXには認可済み本人だけ「統合BOX（試用）」を表示し、一般Userの通常BOX/入力を維持する。`UnifiedMyJobBox` が本人の独立簡易（other含む、source_event_id=NULL）、従来自分の割当（未予定含む）、本人の予定がある受信/校正/表作業を読み取り専用で統合する。

従来1割当は1行・複数予定、独立簡易は各1行。同名で結合しない。supersedesの一意な同案件本人置換だけ対応し、続き/校正参照は別関係。月はJST作業月、未予定は締切/登録月。検索・完了除外・50件ページは統合後に適用。通常予定とイベント補足を独立行にしない。新DB/migration/保存APIなし、日報/評価計算変更なし。初回実装と配備/利用者確認はMYJOB_UNIFIED_BOX_MANAGER1.mdで別管理。一般公開・通常入力/カレンダー入口の統合は後工程。

2026-11-02 作成接続（コード検証済み、反映/画面確認はMYJOB_UNIFIED_BOX_MANAGER1参照）: 統合BOXにマイジョブ作成を追加。QuickWorkEntryModalのentryPoint=myjobだけタイトル/説明と新規POST先user.myjobbox.unified_storeを変更し、同じ試用guard後に既存DepartmentWorkController::storeへ委譲。日付初期値JST今日、開始/終了は空欄必須。成功時の日付+IDで本人の保存月/該当ページへ戻り「今回登録」を表示。一般カレンダーの旧文言/既存保存先と日報・評価の集計は維持、新migration/assignment/events複製なし。詳細入力/依頼/添付は旧BOX経路を保持。

2026-11-03 試用入力修正（実装/配備/画面確認はMYJOB_UNIFIED_BOX_MANAGER1で区別）: 簡易入力の大まかな案件は30件制限を外し、所属/activePathを満たす全件をExcel順で返す。parent_idと共通treeRowsで大見出し＋/−、検索時親文脈つき展開、根と中どちらも選択可、お気に入り近道を維持。単位はページ/ファイル/件/枚/点/冊と最近値を常時候補ボタンで選択でき、自由入力可。旧「簡易予定は淡いピンク」という表示方針はマイジョブ統合方針で置換し、個人/部署/日報の簡易作業も旧マイジョブ青#4F46E5に統一。作業種類の校正色やproofジョブ色は維持。保存データ/評価式/一般公開権限は変えない。

2026-11-03 共通マイジョブ段階1（反映/確認はMYJOB_UNIFIED_BOX_MANAGER1参照）: strict INFO・非一般会社SuperAdmin本人だけ、独立簡易をBOX/カレンダーの共通詳細user.myjobbox.entries.showから読む。編集/削除は専用の同一guard入口から既存の軽いフォーム/検証へ委譲、日報/子あり削除を保護。通常Userの新詳細許可propは返さない。4nullable完了/継続FKは基盤のみで、完了/続き作成のボタンは次段階。共通WorkMinuteLedgerは既存の休憩/優先/均等配分を挙動保持で抽出し、通常の分析出力は維持、任意record_minutesを詳細の記録時間へ使用。予定枠/昼休憩/休憩後の枠/試用V3記録時間を分け、未来は記録0。データコピー/新評価式/過去再採点/一般公開なし。

### 2026-11-03 簡易マイジョブの継続・完了（SA試用、段階2a）

`WorkJobMutation`はentry→entryの継続元を明示してtransaction内で保存。`work_job_continuations`に本人+UUIDハッシュ/元entry/validated payloadハッシュ/結果entryを保存して同一送信を冪等にする。結果削除後のFKはNULLになり、同送信の再試行を410で拒否する。元・兄弟・出来高をコピーせず、フォームは数量/結果/時刻を空にする。`WorkJobReader::series`は型付き参照の全子孫を最大100件、全ノード認可/循環検知で読み、同日全仕事を対象にしたV3分配を日別再利用する。予定枠合計と分配後の記録合計を区別する。完了はentry本人と祖先のみ、完了時刻既存値を保持し未来の予定を記録に変えない。削除はentry row lock後に日報/子保護を再確認する。旧新相互継続・混在完了・旧専用副作用は段階2bで未接続、既存旧操作を変えない。実装/配備/画面確認の状態はMANAGERを参照。一般公開未承認。

2026-11-03 補足: 簡易形式の明示完了は、本人カレンダーAPI `DepartmentWorkController::mine` で `completed_at` から `completed` と【完了】接頭辞へ投影する。日/週/月の既存完了opacityを使う。`entryCalendarTitle`の既定は接頭辞を付けず、部署タイムテーブルの既存省略を維持。保存title/時刻/評価を変更しない。配備/画面確認状態はMYJOB_UNIFIED_BOX_MANAGER1.md参照。

2026-11-03 段階2b-1: 情報出版SuperAdmin本人の旧MyJob詳細にだけ`workJobContinuation`を付け、旧→簡易の専用POSTと共通WorkJobSeriesを追加。receiptの元IDをentry/assignmentで排他に保持、数値IDが同じでも同じ元と扱わない。旧親の削除は行lock後に子参照を先に確認し、進行表/銀本解除等より前に拒否する。混在系列は全eventをJSTへ解決し日別V3配分と結果補足quickキーを使い、予定と記録を別々に合計。逆方向継続/混在完了の旧副作用は次工程。一般公開未承認。状態はMYJOB_UNIFIED_BOX_MANAGER1.md参照。

2026-11-04: 普段の導線はカレンダーのドラッグ→ジョブ作成→過去データから流用→続き/独立引用。SimpleMyJobHistoryは本人INFO SA/context限定で簡易entryも一覧に加える。同じ数値IDでも型付きkeyで区別し、MyJobHistoryInputから既存QuickWorkEntryModalへ渡す。ドラッグ日時は両入口で維持、数量/結果/状態はコピーしない。続きはentry元FK、独立引用は本人reuse_entry_idの検証後に元FKなしで新規登録。旧形式を選んだ場合の従来入力・依頼と、追加した旧詳細下部の続きボタンは保持。一般公開なし。

2026-11-04 簡易作成自身の入口: QuickWorkEntryModalのINFO SA新規文脈に過去ジョブ引用と依頼登録を追加。過去選択はフォーム内のMyJobSourcePickerで、型付き元のcontinueまたは本人元reuse IDによる独立新規。日付/時刻を維持し数量/結果をリセット。依頼はevents.create_job(open=request)へ日時だけ渡して従来登録、移動中は簡易保存を抑止。既存の旧形式流用/依頼登録/詳細ボタンは維持。混在完了/M11とは別工程。一般公開未承認。


2026-11-05 実装・未配備: INFO SuperAdmin本人試用の混在系列完了を共通WorkJobMutationへ接続。選択+祖先のみ、既定DBの予定/進行表/校正/厳格通知をtransaction化。銀本はwork_job_completion_syncsの永続受付をcommit後に処理、失敗は専用commandと既存scheduler毎分で再試行し詳細に反映待ちを表示。新migrationは2026_11_05_120001のみ。旧のみ/一般Userは従来経路維持。123件1074断言・実Vue/SSR・members build成功。限定配備/画面確認は未実施。最新状態はMYJOB_UNIFIED_BOX_MANAGER1末尾。簡易→旧詳細続き/M11/一般公開は未完。


2026-11-05 実装チェックポイント・未配備: 同じentryの詳細説明/作業ファイル情報を追加する専用PUTと詳細入力部品を作成。旧新両形式のWorkFileInfoHelpは解析情報だけ保存し本体は保存/共有しないことと、旧数量自動反映/新実績維持を説明する。新式はINFO SuperAdmin本人試用のみ。新migration2026_11_05_150001。実Vue/SSRとmembers buildは成功、Docker/WSL起動エラーのためバックエンド合成検証/構文/route/Ziggyは待ち。配備/画面確認なし。最新はMYJOB_UNIFIED_BOX_MANAGER1末尾。旧ユーザー編集のfile_info未保存経路も後続検討として記録。

2026-11-05 後続: Docker復帰後の新詳細保存/旧式ファイル再保存を128件1160断言・PHP7構文・専用route/Ziggy・実Vue/SSRで確認。旧User updateはfile_info送信時に本人/案件/会社部署を検証し、再選択保存/未送信保持/NULL除去を修正。以前の旧編集不整合はこの対象経路で解消。未配備/利用者画面未確認。最新状態はMANAGER末尾。


2026-11-06 実装・未配備: INFO SuperAdmin本人試用の簡易entryから旧形式PJAの続きへ、既存続きフォームの日時を保って進める入口を追加。元entryは保持し、新PJA.source_personal_work_entry_idで同系列化。work_job_continuations.assignment_id nullableを追加するmigration2026_11_06_120001のみ。旧保存のtransaction/排他/本人・会社context/型付き再送受付、機密保持とJST中断計算。新経路だけ空数量NULLを保持。135件1247断言・実Vue/旧フォームPOST・Ziggy・members build成功。利用者画面/配備は未確認、一般公開なし。クライアント補完は工程3。最新はMYJOB_UNIFIED_BOX_MANAGER1末尾。


## 作業区分の新規初期値（2026-11-08、未配備）

新式の通常新規作成は、本人・同じ会社部署の独立PersonalWorkEntryのうちcreated_at/idが最新の有効な区分を初期選択する。未来の作業日やupdated_atで順位を変えない。履歴なしは従来の担当code（operator/seisaku=DTP、shinko/eigyo/kousei）又はClerk=事務、不明ならその他。編集/流用/続きは元の値を維持する。候補応答が遅くても手動で選んだ区分を上書きしない。取消を新しい保存履歴にせず、毎回手動変更可能。DB追加/権限変更/一般公開は含まない。詳細と証拠はMYJOB_UNIFIED_BOX_PLAN1/MANAGER1。

2026-11-08追記: 作業区分の新規初期値改善は本番65df587cdへ限定配備済み。既存データ/DB構造/権限は変更なし。利用者の今回2点の画面確認待ち、一般公開未承認。

2026-11-08利用者「成功」: 作業区分の新規保存後の次回初期値と、保存せず閉じた変更を次回に残さない2点を画面確認済み。担当fallbackや別会社部署の実画面に拡張しない。


## 受信依頼の試用完了連動（2026-11-09、実装・検証段階）

情報出版・非一般会社のSuperAdmin本人に限り、supersedes_assignment_id付きの旧形式のみ系列も共通完了経路へ接続する。本人/同案件/会社部署/一意な取り込みを検証した通常元依頼へ完了を反映し、元依頼の未完了→完了の遷移時だけ依頼主と案件リーダーへ宛先重複なしで通知する。NULL依頼主は推測せず既知リーダーのみ。登録時通知は追加しない。選択+祖先だけが対象で子兄弟は維持。校正専用処理と進行通知を保ち、一般通知との二重送信を避ける。状態とDB通知は同一transaction、銀本は元依頼もoutboxでcommit後同期し、元側の反映待ち表示と取り込み側削除保護を含む。過去の一括補正なし。

具体仕様はREQUEST_JOB_COMPLETION_PLAN1.md、配備/利用者画面/上長確認の状態は同MANAGER1.md。一般公開は未承認。実装成功を実画面成功と扱わない。


## 依頼登録の共通初期値（2026-11-09、実装・検証段階）

情報出版・非一般会社のSuperAdmin本人だけ、ReceivedJobPrefillが元依頼を認可して案件client/固定sizeと作業詳細・数量単位・file_infoを組み立てる。依頼詳細の旧create、Events/Create_Job、旧Create_user内の選択、MyJobCreateModalが同じseedを使用。簡易から依頼へ進んだ作業日時は既存prefillEventを保持する。選択失敗は入力を保持し、閉じる/切替/遅延で古い依頼情報を反映しない。保存時は元依頼/案件をロックしてrevisionと未取り込みを再照合し、セルや校正参照は元データを正本にする。一般role・入口別status・数量算定の方式は維持し、過去データの一括補正や一般公開はしない。

詳細はMYJOB_REQUEST_HANDOFF_PLAN1.md、実装/検証/配備/利用者画面の各状態は同MANAGER1.mdで区別する。


## 従来の依頼取り込み完了通知（2026-11-10、実装検証段階）

既存の担当本人のカレンダー/旧MyJob詳細/JobBox完了は、通常依頼を取り込んだ旧形式系列についてLegacyReceivedJobCompletionを使用する。新式UIの一般公開やUnifiedMyJobBox/WorkJobReaderのguard解除は行わない。明示supersedes元の本人・案件・会社部署・一意な取り込みを検証し、選択と旧祖先だけをロックして完了。元依頼の完了遷移を基準に依頼主とリーダーへ宛先ごと1件、自己通知なし・再操作重複なし。既定DBの状態/元メッセージ/セル/予定表示/通知/outboxを同一transactionで確定し、銀本はcommit後同期。カレンダー由来の工程日はCalculatesEventTimeで解決したJST作業日を保持する。担当本人の既存内部Message抑制を維持し、Toastはcommit後に一度。銀本反映待ちは二重Toastを避けてflash案内する。単独自作・直接依頼・校正・代理操作の旧専用経路は維持し、typed混在は既存試用guard内の共通完了へ委譲する。対応しない親を黙って切り落とさない。

過去に完了済みで通知がないものの自動再送はしない。配備と利用者実受信の状態はLEGACY_RECEIVED_COMPLETION_MANAGER1.md参照。


## 新式マイジョブから校正依頼の限定試用（2026-11-10）

実装範囲: 情報出版・sunbrainの試用SuperAdmin本人の未完了簡易ジョブ詳細から既存校正依頼モーダルを使用する。専用POSTは本人/実会社部署/contextを再検証し、元行lockで再送を抑止。proof_requests.source_personal_work_entry_idを元参照とし、旧割当/セルIDと混在させない。案件は元の実ProjectJob（なければNULL）、依頼者は認証本人に固定。校正窓口は同会社・部署のみ、依頼とDB通知は同じtransaction。窓口未登録/保存失敗は入力を保持して案内する。

依頼者の校正状況と窓口受信/割当画面で元作業の名称・分類を認可範囲だけ表示する。別会社部署/contextではこの新規元付き依頼を取得しない。旧依頼の既存表示条件は変更しない。元の結果文/ファイル/時刻を校正画面へ丸ごと渡さない。依頼が残る元は削除不可（完了後の参照も維持）、pending依頼のキャンセル後は再依頼可能。依頼送信/校正完了で元簡易ジョブを自動完了にしない。進行表・銀本の専用連携は旧マイジョブで対応する方針。

追加migrationは2026_11_10_180001の1件。実装/コード検証と配備/実通知受信はQUICK_JOB_PROOF_MANAGER1.mdで別管理し、一般公開は未承認。


2026-11-10 表示修正（実装/検証済み・未配備）: 簡易WorkDetailは旧ジョブ予定詳細と同じ作業名→日時→操作の上部カードに揃え、詳細/時間内訳/系列はその下に残す。完了確認/詳細編集も上部操作の直後に表示。HandleInertiaRequestsのuserWorkHubとcanManageBroadProjects共有propを復元し、既存サービスのINFO/role/会社判定と、実会社context一致を保持する。営業用clerkCalendarRoutePrefix等の共有は維持。フロントSSRに加え実Middlewareの共有出力を合成検証し、共有項目欠落を再発検知する。一般公開/校正実受信の成功とは別管理。QUICK_JOB_PROOF_MANAGER1末尾参照。

2026-11-10追記: 上記の上部操作配置/共有メニュー復旧は、最新の営業分析・取り込み取消を保持した27b2d9a5dへ固定v3手順で配備成功。manifest488/519資産欠落0。DB操作なし。今回表示3点の利用者画面確認と、校正試用の実受信は未確認。一般公開未承認。

2026-11-10旧BOX追加対応（未配備）: カレンダーのEvents/ShowとBOXのMyJobBox/Showは別画面。旧BOXの既存操作もAssignmentDetailCardの任意actionsスロットに渡しタイトル直下へ置く。続き部品のcompactは操作だけを上に出し、系列一覧は本文に保持する。スロット/compactを指定しない他画面は従来表示。既存権限・保存/完了/校正処理を変更しない。実旧BOX+共有部品を一緒にSSR検証し、下部配置の取り残しを防ぐ。実装/配備/利用者確認はQUICK_JOB_PROOF_MANAGER1末尾で分けて管理。

2026-11-10追記: 旧BOXの上部操作追加は最新営業更新を保持した08e239cfbへ専用固定手順で配備成功。manifest491/522資産欠落0、DB操作なし。旧BOXの今回1点の利用者表示確認は待ち、校正実受信も未確認。


## 校正完了の依頼者通知（2026-11-10 実装・合成検証済み、配備前）

ProofRequestCompletionが校正依頼行をロックし、完了状態・元割当のproof_completed_at・proof_completed通知を同じtransactionで保存する。既存の各入口の認可は維持し、旧カレンダー/本人旧BOX/混在系列/校正専用画面を接続。通知失敗を握り潰して完了だけ確定しない。既に完了した依頼への再操作では過去通知を補正しない。校正元の新式作業は自動完了しない。

旧割当の推定参照は同案件/担当/窓口/会社と作成時刻を照合し、複数候補はlatestで選ばず確認エラーとする。直接proofのsyncは通常依頼supersedesの検証と区別。通常依頼・自己割当通知・新式公開範囲を変更しない。実配備/実受信状態はPROOF_COMPLETION_NOTICE_MANAGER1末尾を参照。

## 新しいマイジョブの競合・再送対策（2026-11-15実装、配備前）

通常編集はWorkJobInputの通常項目ハッシュをedit_versionとして詳細/個人カレンダーへ渡す。更新時は行ロック後に比較し、古い画面は409で拒否。詳細ファイル版や完了の独立更新とは干渉しない。旧会社NULL案件は認可済み既存entryの同じproject ID保持だけ例外を使う。
通常新規/独立引用はrequest_token必須。work_job_creation_receiptsにuser+tokenのキー、検証済みpayload/sourceのhash、作成IDを保存。本人ロックで直列化し再送は同じID、内容違いは422、削除済みは410。別tokenの同名作業は別件。続きの既存receiptは変更しない。新migrationだけを--path指定で配備時に実行し、他の未適用migrationをまとめて実行しない。状態はMYJOB_REVIEW_FIX_MANAGER1.md。

2026-11-15再レビュー追加（実装/合成検証済み、配備前）: PersonalWorkEntry::ownedWorkは本人/現在会社/現在部署/source_event_idなしに固定。詳細Readerと個人カレンダー取得で共用し、カレンダー更新/削除は会社コンテキストと関連案件をReaderで認可、行ロック後も再検証する。異動前の別会社/部署記録をカレンダー経由で扱える不一致を閉じ、データ一括移動は行わない。

## 日報作成・編集時の記録方法の注意（2026-11-15実装、配備前）

情報出版本人の対象日に新形式のマイジョブも旧ジョブ予定もなく、通常予定のother/personal_otherがある場合、本人の作成/編集に注意を表示。DiaryRecordAdviceは他人・キャンセル・日付外を除き、新MyJobのwork_category=otherとは混同しない。会議/外出の併存は可。私用を業務へ変更させず、業務ならマイジョブ、会議/外出は個別予定で記録する案内とする。日報保存は妨げない。GET diaries.work_reminderは認証本人・実所属INFO・会社コンテキスト一致でのみ情報を返し、user_id指定は使わない。日付変更に追随し遅い古い応答は破棄。既存の時間不足はV3/現在まで/勤務設定がある場合だけに揃える。進捗DIARY_RECORD_ALERT_MANAGER1。

2026-11-15日報注意の追加（実装/合成検証済み、追加配備前）: 3時間以上の本人作業枠が会議/外出と重なる場合は、MyJobが登録されていても別の注意を表示。新形式・旧割当・通常のその他/作業予定を対象に、日単位にJSTへ正規化し、取消/接触のみ/短い枠を除外。私用・目印なら変更不要と案内し、評価値は変えない。受諾済会議は既存の本人予定範囲のみ。進捗DIARY_RECORD_ALERT_MANAGER1。

## 情報出版の部署作業・表示対象（2026-11-16実装、配備/画面確認待ち）
Adminの権限管理「部署の作業の表示対象」で、情報出版の人ごとに作業予定/作業記録への掲載を独立設定する。未設定は両方表示。department_work_display_settingsは本人・会社・部署の組で適用し異動前設定を持ち越さない。OFFは共有一覧からの除外のみで、本人入力/閲覧/本人mineと管理分析は維持。サーバ側で絞り込み、非表示者のuser_id直指定も拒否する。まとめ保存は対象者版の照合で古い保存を409拒否し、対象外ID混入は全拒否。設計/検証詳細はDEPARTMENT_DISPLAY_PLAN1/MANAGER1。

2026-11-16新MyJob時間内訳（実装・合成検証済み、配備/画面確認待ち）: WorkMinuteLedgerの既存計算式は変えず、優先会議・外出による除外時間と同順位重複の等分差分を取得。本人WorkDetailだけ、予定枠−昼休憩−未経過−優先配分−等分差分−その他対象外＝記録時間を表示。未経過は分析と同じasOfで分離する。WorkJobReaderの日別キャッシュは分数/根拠/時刻を保持し、旧系列のrecorded値は維持。点数や他人の予定名は追加公開しない。MYJOB_TIME_DETAIL_MANAGER1参照。

2026-11-16追補: 新MyJob時間内訳/ヘッダー修正は本番0fa7dade5へ配備し、利用者が会議優先30分/記録120分の表示と戻る/右上編集削除/編集遷移の2条件を確認済み。今回の保存・削除実行は確認対象外。詳細はarchived/MYJOB_TIME_DETAIL_MANAGER1.md。

2026-11-16案件検索内追加（実装/合成確認済み、未配備）: QuickWorkEntryModalの「案件を探す」からQuickBroadProjectModalを開き、共通BroadProjectFormをinlineCreateで使う。専用JSON quick_options/quick_storeで本人INFOと会社コンテキスト・取得時scopeを再確認し、Treeの一般User追加/重複/有効親/取引先検証と部署ロックを共用。保存行のIDで即選択し日時・作業名・数量等を保持。分類は即共有、MyJobの保存とは別。既存一覧/旧形式入力/管理権限は維持。MYJOB_INLINE_BROAD_MANAGER1参照。

2026-11-16追補: 案件検索内の大まかな案件追加は本番a16fd1e9aへ反映済み。利用者が取消時の検索/本体入力保持と、追加保存→自動選択/本体入力保持の2条件を確認済み。今回MyJob本体の保存は確認対象外。詳細はarchived/MYJOB_INLINE_BROAD_MANAGER1.md。

2026-11-16個人月カレンダー試用（実装/合成検証済み、未配備）: 現行Pages/Calendar.vue→UserCalendarのmonth分岐だけPersonalMonthPlannerへ。INFO実所属SuperAdmin/実会社context一致だけenabled。専用personal_calendar_itemsを本人+会社で隔離、月/期限未定を含むTODO一覧は同一データ。週/日の配列と日報/分析/Clerk DBは維持し、予定登録だけで作業時間に計上しない。作成はkey/hashと本人ロック、更新完了削除はversion照合、削除後の再送は410。date:Y-m-d/JST期限、期間は独自MonthViewへ日別表示。PERSONAL_MONTH_MANAGER1参照。一般公開は別承認。

2026-11-17試用TODOサイドバー（未配備）: usePersonalCalendarStateを個人カレンダー全体で共有し、月の個人予定と月週日共通TODOは同じ取得データ/編集/完了処理を利用。月ビュー切替や既存予定読み込みで一覧状態を失わない。新DB/移行/保存API/一般公開は変更せず、表示・状態管理だけを更新。PERSONAL_MONTH_MANAGER1参照。

2026-11-17日報注意の条件訂正（実装検証中）: 一日まとめ枠の注意は昼休憩を含む予定幅420分以上＋会議/外出との正の重複。旧180分基準を置換し3時間/6時間59分は当該注意の対象外。本人向けのその他登録/時間不足の条件は維持。共通注意欄の先頭に「このままでも日報を保存できます。」を太字表示し、本文を短い箇条書きへ整理。日報保存/作業時間・点数は変更しない。DIARY_RECORD_ALERT_MANAGER1参照。TODO左配置の画面確認は別件で待機中。

2026-11-17記録時間表記（未配備）: 新MyJob詳細と旧新共用の続きジョブ系列/合計では、記録分数に時間・分を併記する（92分（1時間32分））。recordedTime共通関数で元の小数1桁分表示と丸めを保ち、値/集計は変更しない。予定枠や差引項目は現行表示を保持。MYJOB_RECORDED_TIME_FORMAT_20261117.md参照。

2026-11-17確認結果追補: 個人TODOの左配置・月週日共通・月の幅拡大、開閉状態保存、狭幅ボタンの3条件は利用者確認成功。個人月予定/TODOは情報出版SuperAdmin限定の試用状態を維持し、一般公開は別承認。PERSONAL_MONTH_MANAGER1参照。

2026-11-17個人TODOワークスペース: 具体設計を利用者承認し、専用整理ページ/今日やると期限の分離/重要/本人リスト/チェック項目/表示設定を実装・合成230件2426断言と実Vue3スクリプト検証。既存カレンダーと同じitemsを本人scopeで共用し旧メタ省略を保持。実装とビルド済み、今回未配備・利用者画面未確認、INFO SuperAdmin限定/一般公開別承認。PERSONAL_TODO_WORKSPACE_MANAGER1.md参照。

2026-11-17個人TODO繰り返し（実装/検証済み、未配備）: INFO SuperAdmin限定のtodo/deadlineで日/平日（月〜金、祝日含む）/週/月/年と終了日を設定。親完了時だけ次の未来1件を同じitemsへ作成し、過去回は増やさず月末/閏年のanchorを保持する。名前/メモ/リスト/重要を継承し、チェックと今日をreset。後続unique/ownerロック/versionで重複生成を防ぎ、未編集後続だけ完了取り消しでsoft-delete、再完了で同一ID復元。手動削除や編集を無言で消さず409。旧hashと省略メタを維持し、通常予定/MyJob/集計/通知/一般公開は変更なし。詳細PERSONAL_TODO_REPEAT_MANAGER1.md。

2026-11-18休暇・遅刻・早退予定（実装・コード検証済み、未配備）: INFO SuperAdmin本人だけActionSheetの日報直上から5種類を専用personal_absence_plansへ任意登録。月/週/日のカレンダーに投影し有休は終日帯、時間指定は不在区間を表示、ドラッグ変更はせず明示編集/削除。GET presenceは同社表示対象の現在予定を本人ログイン不要で投影し、後の手動変更とコメントを保持する。投影で在席DB/日報/勤怠/ジョブ/分析を変更せず、通知しない。一般公開・在席からの逆登録は別工程。詳細CALENDAR_ABSENCE_MANAGER1。TODO繰り返しの依頼済み画面4条件は別件として未確認のまま維持。

2026-11-18休暇予定の画面確認完了: 入口/5区分、未来有休で当日在席不変、当日変更で予定反映とコメント保持、削除で解除の4条件は利用者成功。一般入力公開・日報勤怠連動は未実施。工程資料はarchived/CALENDAR_ABSENCE_PLAN1.md・MANAGER1.md・CALENDAR_ABSENCE1_PROMPT.mdに保管。次は繰り返しTODOの未確認4条件へ戻る。

2026-11-19新マイジョブ深夜完了（実装中・未検証/未配備）: auto-complete:my-jobsへ新形式INFO本人入力のwork_date<今日JST/未完了/source_event_idなしを追加。旧形式0件でも新形式を処理し、当日未来・他社部署・派生記録は除外する。続きの系列をたどらずcompleted_at/updated_atだけ更新し、通知/元依頼・校正/日報/数量時間は変更しない。毎日00:05 JSTを維持、--dry-runは両形式の件数だけ。本番で実更新の手動補正はせず次回定期実行で追いつく。MYJOB_NIGHTLY_MANAGER1参照。

2026-11-19深夜完了検証追補: 修正前の新形式対象漏れを再現、115件1218断言とPHP構文成功。画面資産/DB追加なし。配備待ちで定期実行と利用者確認は未実施。MYJOB_NIGHTLY_MANAGER1参照。

2026-11-19深夜完了本番反映追補: 本番0c20cba6bへ配備。dry-runは旧0/新234件、実更新なし。00:05の登録とmanifest無変更を確認、次回定期実行/利用者表示確認は未実施。MYJOB_NIGHTLY_MANAGER1参照。

2026-11-20深夜完了確認完了: 利用者が過去新マイジョブ完了表示/当日未来の続き未完了の2条件を成功と確認。本番0c20cba6bの修正は確認まで完了。実ログ/実件数は追加調査していない。完了資料はarchived/MYJOB_NIGHTLY_MANAGER1.md。新依頼を優先、TODO繰り返し4条件は保留を維持。


## 2026-11-20 進行表の工程確定（本番3630c79ab反映・利用者3条件確認済み）
日々の作業記録のcompleted旗と、進行表の工程確定を分ける。worker/joblinkはprogress_cells.completed_at、校正型はセル日時または専用proof_completed_atを参照し、汎用completed旗だけで緑や進捗にしない。表示と行/工程/全体/リンク予定で同じ型別基準を使う。深夜のauto-complete:my-jobsは変更せず、工程確定や通知を起こさない。
旧新の本人詳細で、本人・続き元・明示した元依頼に未確定の工程があれば、作業記録が完了済みでも「工程完了を確定」が使える。確認文で進行表/完了通知への反映を案内する。操作時の未確定→確定だけを通知対象とし、再送では通知/確定日時を増やさない。過去セルの推定補正をしない。既存の戻る/編集削除位置と登録公開範囲は変更なし。進捗の見出し行など分母は現行維持。
利用者は完了済みからの本人確定、緑/各集計と未操作の工程維持、実通知の重複なしの3条件を確認済み。設計/検証/配備/利用者画面/実通知の証拠はarchived/PROGRESS_STAGE_CONFIRM_MANAGER1.mdを参照する。


## 2026-11-27 日報閲覧の新マイジョブ反映（本番9640ba707反映・利用者3条件確認済み）
Admin/Leader/SuperAdmin/日報管理者の認可済み日報showは、日報本人・対象日の独立PersonalWorkEntryをDiaryWorkTimelineで読取投影しdiaryWorkEventsへ渡す。本人mineを他人用に緩めない。会社context/既存の日報閲覧許可を確認し、部署一覧の表示対象スイッチを流用しない。非公開・機密はPersonalWorkScheduleの既存の名称投影を使い、他社の名称は伏せる。入力用メタ/本文/添付/数量/記録時間はイベントDTOに載せない。
Interactions/Showは旧eventsと新propsを統合し、型付きID/青系/readOnlyで表示する。日付はdate:Y-m-dをJST日付として使い+9時間を重ねない。対象者・日付の切替では以前の応答で上書きしない。本文/既読/コメント/勤務記録/計算/評価/完了/通知、一般Userの入力画面は変更なし。Admin/Leaderの新旧同日表示、本文/勤務情報の維持と表示専用の3条件は利用者確認済み。状態と証拠はarchived/DIARY_REVIEW_TIMELINE_MANAGER1.mdを参照する。

## 2026-12-01 部署予定の休暇表示
部署の作業予定はPersonalAbsencePlans::departmentItemsから同社同部署のshow_schedule表示対象者の休暇を読取投影する。PersonalAbsencePlanの有休/午前休/午後休/遅刻/早退を表示日との時刻重複で抽出し、soft deleteは除外。休暇名と時間をタイムライン/担当者詳細へ表示し、キー/ハッシュやメモは公開しない。休暇itemsは稼働率・作業時間・結果・評価へ加算しない。個人入力のSuperAdmin限定と在席同期は維持。詳細archived/DEPARTMENT_ABSENCE_PLAN1参照。

2026-12-01 本番1a688a5f0反映・利用者の依頼3項目（有休/半休の行と詳細表示、通常ジョブ維持）を成功確認済み。

## 2026-12-01 イルカの予定終了
/presenceは表示中会社の非ghost・非表示以外の対象者をCalendarPresenceSyncで同期する。対応種別の会議/外出を一括取得しresolveJstCarbonで開始<=現在<終了を判定。予定なしでcalendar状態なら在席へ戻す。予定開始後の手動状態は優先、コメントを保持し不要な更新を避ける。既存休暇投影は最後に適用。PC/モバイルヘッダーは30秒pollと画面復帰時に取得しunmountで解除する。画面を閉じた人も他の閲覧者の更新時に同期する。勤務実績/日報/通知は変更しない。詳細IRUKA_CALENDAR_RETURN_PLAN1。

## User月間カレンダーの予定帳表示（2026-12-07）

- User月表示はカレンダー幅を優先し、ミニカレンダー・TODO欄を開閉できる。一日に5件を表示し、日付・「ほか○件」から選択日の一覧を開く。
- 月間に出す項目は選択日の一覧から切り替える。表示の選択はアカウントと日付ごとにブラウザーへ保存する。複数日の予定は当日分だけを切り替えられる。
- 日付メモは個人カレンダーの `memo` 種別を用いる。時刻・完了・繰り返しを持たない。選択日の締切・TODOは既存の本人試用データを使う。

## 2026-12-09 Userカレンダーの年間連続スクロール

- Userの「月」タブは年の前後に5週の余白を持つ連続週表示。画面上の年月指定と今日へ移動を提供する。年境界では上端の週とその中のスクロール位置を維持する。
- Userの予定取得は表示位置の前後63日以内で、3週ごとの区切りで範囲を更新する。年月や週が動いても個人予定の取得・所有権や非公開の条件は既存のまま。
- 日付・「ほか○件」から当日一覧をモーダルで開く。閉じてもスクロール位置を維持し、日付メモとTODO、項目ごとの月間表示は既存の保存先を使う。

### 個人TODOの一般公開（2026-12-09）

- Userカレンダーを使える所属会社のある本人は、個人予定・日付メモ・TODO・個人リスト・表示設定を使える。本人と所属会社で絞り、他人の項目をIDで指定しても取得・編集できない。
- テストアカウントと所属会社未設定のアカウントは対象外。SuperAdminは会社コンテキストが本人の所属と一致する場合か未選択の場合に利用できる。
- 個人休暇・遅刻・早退の予定には、情報出版SuperAdminの既存試用条件を適用する。

2026-12-10、Userの年間スクロール表示は平日白、土曜淡い青、日曜・祝日淡いピンク、今日の枠は紫とする。右寄せの月/日の下に国民の祝日名を表示し、Userの祝日データは同梱のClerk初期データで補足する。日付の配色は予定チップの色と独立する。
