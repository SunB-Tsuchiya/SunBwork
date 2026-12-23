# CLAUDE.md - SunBWork プロジェクト ルール

このファイルはすべての会話の開始時に必ず参照すること。

---

## 応答言語ルール

Claude はユーザーへのチャット返信・説明・作業サマリーを必ず日本語で書くこと（英語で書かない）。
コード中のコメントも日本語で統一する。

---

## Windows パス → WSL2 パス 自動変換ルール

ユーザーが `C:\...` 形式の Windows パスを貼り付けた場合、Claude は自動的に WSL2 パスに変換して読み取ること。

| Windows パス例 | WSL2 パス |
|---|---|
| `C:\Users\foo\Pictures\screenshot.png` | `/mnt/c/Users/foo/Pictures/screenshot.png` |
| `C:\temp\image.jpg` | `/mnt/c/temp/image.jpg` |

**変換ルール:** `C:\` → `/mnt/c/`、以降の `\` はすべて `/` に置換する。D ドライブなら `D:\` → `/mnt/d/`。

---

## Codex にレビューさせる手順

ユーザーが「codexにレビューさせて」「codexでレビューして」等と言ったとき、Claude は以下の手順で Codex CLI（非対話モード）を実行してレビューを取得すること。

```bash
export PATH="$HOME/.npm-global/bin:$PATH"   # WSL には sudo なしでこのパスにインストール済み
cd /home/w229/SunBwork
codex exec review --uncommitted --title "<変更内容の簡潔な説明>"
```

**注意点:**
- `--uncommitted` は staged / unstaged / untracked のすべての差分をレビュー対象にする。特定コミットをレビューしたい場合は `--commit <SHA>`、ブランチ差分なら `--base <branch>` を使う。
- （旧系統のブランチのみ）`public/build/assets/` 配下の大量の削除/追加ファイル（Vite のコンテンツハッシュ変更によるもの）が `git diff` に混ざり、出力が非常に大きくなる（1MB超）。追跡解除後のブランチでは混ざらない。ツール側で自動的にファイル保存されるので、末尾（`tail`）や `grep -n "Review comment\|\[P[0-9]\]"` で指摘部分だけを抽出して確認すること。
- 指摘内容は `[P1]`〜`[P3]` のような優先度付きで返る。**指摘を鵜呑みにせず、実際にコードを確認してから対応要否を判断すること**（過去に `updated_at` の誤用を正しく指摘した実績あり）。
- レビュー後に修正した場合は、Vue/JS ファイルを変更していれば `npm run build` を忘れずに実行する。
- Codex 実行には OpenAI API（ChatGPT ログイン経由）への通信が発生する点に留意。

---

## 作業ルール（最重要）

1. **作業前に必ず関連コードを読む。** 既存の実装を確認してから変更・追加する
2. **設計（方針・影響範囲・ファイル一覧）を先に示し、確認を取ってから実装する**
3. **不明点・仕様の曖昧さがあれば必ず質問してから作業を開始する。質問は必ず1つずつ行うこと（複数同時に質問しない）**
4. Vue / JS ファイルを変更したら必ず最後に `npm run build` を実行（許可済み）
5. `npm run build` はプロジェクトルート（`/home/tchirosb/SunBWork`）で実行
6. Artisan は必ずコンテナ内: `docker compose exec laravel bash -lc "php artisan ..."`
7. 設定変更後: `php artisan config:clear && php artisan cache:clear`
8. EACCES エラー時: `sudo chown -R $USER:$USER public/build/ && sudo chmod -R 755 public/build/assets`
9. **新規ページ・コンポーネントを作成する前に `z_instructions/CONSOLIDATED_01_layout_and_ui.md` を必ず確認する。** AppLayout の使い方・スロット・戻るボタン配置・NG パターンを守ること
10. **⚠️ 日付・時刻・カレンダー周りの実装は必ず「UTC / JST 混在ルール」セクションを確認してから着手すること。** このプロジェクトは JST（Asia/Tokyo）環境で稼働しており、UTC との変換ミスが繰り返し発生している。
11. **ブラウザでの動作確認はユーザー自身が行う。** Claude は実装・`npm run build`・migrate までを行い、ブラウザを操作した動作確認はユーザーから明示的に依頼された場合のみ行うこと（Playwright起動などを勝手に行わない）。

**「git pull」「環境を合わせて」「最新にして」を求められたとき（ローカルをリモートに同期する場合）:**
以下の順番を必ず守ること。`git status` の「up to date」表示は fetch 前の古い情報なので信用しない。

```
1. git fetch origin
2. git log --oneline HEAD..origin/main   # コミット差を必ず確認してからユーザーに報告
3. git pull origin main
4. docker compose exec laravel bash -lc "composer install --no-interaction"
5. docker compose exec laravel bash -lc "php artisan migrate --force"
6. docker compose exec laravel bash -lc "php artisan config:clear && php artisan cache:clear && php artisan route:clear && php artisan view:clear"
7. npm install   # package.json が変わっている可能性があるので必ず実行
8. npm run build
```

⚠️ **pull 前に `npm run build` を実行してはいけない。** 古いソースでビルドすると、手元の画面が古くなる。（旧系統のブランチでは、その後に push すると、さくらの最新ビルドを上書きして機能が消える危険もあった。追跡解除後は、ビルド結果は Git に載らないので、この事故は起きない）

**「git にアップ」「さくらにデプロイ」を求められたとき:**
→ `z_instructions/DEPLOY_SAKURA.md` の手順に従う。**急ぎの場合でも手順を省略してはいけない。**

> ### 🚨 さくらデプロイ最重要ルール — ビルド済みファイル（public/build）は Git に載せない（2026-12-23〜）
>
> **Vue/JS ファイルを変更してさくらへ反映する場合は、手元で本番用ビルドを作り、`rsync` で送る。ビルド結果を Git にコミットしない。**
> （設計: `z_instructions/archived/BUILD_PLAN1.md`。さくらは追跡解除済み。さくらには Node.js がないので、ビルドは必ず手元）
>
> ```
> ① git push                              # ソースだけ（public/build は含めない）
> ② scripts/deploy-assets.sh --dry-run    # 本番用ビルド（/members 付き → dist-sakura/build）を作り、送る内容を確認
> ③ scripts/deploy-assets.sh              # 追加のみで rsync（先に assets、最後に manifest.json）
> ④ ssh でさくらに反映（ガード付き。手順は DEPLOY_SAKURA.md）
> ```
>
> - **`.env` の `VITE_APP_BASE_PATH` は書き換えない。** スクリプトがコマンド単位で `/members` を指定する（切り替え忘れ・戻し忘れによる全画面 404 は起きなくなった）。スクリプトは、`/members` なしの参照（手元用ビルド）や `manifest.json` の欠落を検出すると送信前に止まる。
> - **`rsync` に `--delete` を付けない**（開いたままの画面が古い部品を読んで 404 になるため）。古いファイルの整理は `scripts/deploy-assets.sh --prune`（一覧確認→`--apply`。30 日超・最新 manifest に載っていないものだけ）。
> - PHP/Blade のみの変更なら ②③ は不要。
> - **移行中の注意:** 手元のブランチがまだ `public/build` を追跡している間（旧系統）は、`git add -A` / `git commit -a` を使わず、`public/build` をコミットしない。追跡解除のコミット（`feature/build-untrack-20261223`）を取り込んだブランチでは、`public/build` は Git の管理外。
> - さくらの `git merge` はメモリ不足で強制終了されることがある。ガードと代替の取り込み手順は `DEPLOY_SAKURA.md`（「さくらの git 取り込み」）を使う。

**さくら SSH 接続について:**
- SSH 接続先情報は `z_instructions/DEPLOY_SAKURA.md` に記載されている。
- ユーザーが「SSH で〜」「さくらで〜実行して」と言ったとき → DEPLOY_SAKURA.md から接続情報を取得し、Bash ツールで `ssh silverlamb759@silverlamb759.sakura.ne.jp "..."` を実行してよい。
- 状況的に SSH 実行が必要と判断した場合（例: migrate 忘れの可能性、本番キャッシュクリアが必要など）→ ユーザーに確認を取れば実行してよい。
- SSH 経由で実行するコマンドは必ず事前にユーザーに提示し、確認を取ってから実行すること。
- **⚠️ SSH ワンライナーで `php artisan migrate` を実行する場合は必ず `--force` を付ける。** 付けないと本番環境保護の対話確認が発生してワンライナーが止まる。`php artisan db:seed` も同様に `--force` を付けること。

**大規模な新機能・修繕作業に入るとき（複数フェーズ・5ファイル以上の変更を伴う場合）:**
→ 実装前に必ず以下の3ファイルを `z_instructions/` に作成し、ユーザーの確認を取ること:

| ファイル名の例 | 役割 |
|---|---|
| `{PREFIX}_PLAN{N}.md` | 詳細仕様・DB設計・フェーズ別タスク・変更ファイル一覧 |
| `{PREFIX}_MANAGER{N}.md` | 進捗管理・作業フロー・進捗一覧テーブル・作業ログ |
| `{PREFIX}{N}_PROMPT.md` | 新セッション開始用のプロンプト・設計サマリー |

命名例: `GHOST_PLAN1.md` / `GHOST_MANAGER1.md` / `GHOST1_PROMPT.md`  
既存の例: `REPAIR_PLAN4.md` / `REPAIR_MANAGER4.md` / `REPAIR4_PROMPT.md`

**作業完了後（3ファイルを作成した規模の作業が終わったとき）は以下を必ず行うこと:**
1. **`ChangelogSeeder` に修正ログを追記する** — `updateOrCreate(['version' => ...], $entry)` 形式で追加し、`php artisan db:seed --class=ChangelogSeeder` を実行して反映する
2. **関連する `CONSOLIDATED_*.md` を更新する** — 新機能・変更仕様を該当ファイルに追記・修正する（特に UI 変更は CONSOLIDATED_01、カレンダー系は CONSOLIDATED_05、ドメインルール追加は CONSOLIDATED_09）
3. 完了した PLAN/MANAGER/PROMPT ファイルは `z_instructions/archived/` に移動する

---

## プロジェクト基本情報

**業種・目的:** 印刷・組版会社向けの社内メンバー管理サイト。案件（ProjectJob）の割り当て・進行管理・日報・工数分析が主な機能。

**ロール別の役割:**
- SuperAdmin / Admin — システム・ユーザー管理
- Coordinator — 案件オーナー、メンバーへのジョブ割り当て担当
- Leader — 部署リーダー、案件の読み取り・部署ユーザー管理
- Clerk — 事務・経理（Coordinator 相当の権限）
- User — 実作業者（ジョブ受信・日報入力・工数登録）

- **スタック:** Laravel 11 / Vue 3 / Inertia.js / Vite / Tailwind CSS（SPA構成）
- **本番環境:** さくらレンタルサーバー（`https://sun-brain.co.jp/members`）
- **APP_NAME:** `SB` / **DB:** MySQL / Sanctum + Cookie SPA 認証 / Laravel Echo (WebSocket)

**主要フォルダ:**
```
app/Http/Controllers/   Admin/ Coordinator/ Leader/ ProjectJobs/ User/ Bot/ Chat/ Diaries/
app/Models/
resources/js/
  Pages/                Inertia ページ（ロール別サブディレクトリ）
  Components/           大文字始まり = プロジェクト固有
  components/ui/        小文字始まり = shadcn/ui 系
  layouts/AppLayout.vue メインレイアウト（全ページ共通）
routes/web.php          SPA ルート（api.php には置かない）
z_instructions/         詳細ドキュメント（backups/ は読み飛ばす）
```

---

## UI / レイアウト クイックリファレンス

AppLayout は `py-12 > max-w-7xl` を内部に提供済み。ページ側はデフォルトスロットに直接カードを置く:

```vue
<AppLayout title="ページタイトル">
  <template #header><h2>見出し</h2></template>
  <div class="rounded bg-white p-6 shadow">
    <!-- コンテンツ -->
  </div>
</AppLayout>
```

**NG:** `<main>` タグ、`py-2/py-12` の重複ラップ、`mx-auto max-w-7xl` の重複ラップ

**AppLayout スロット:** `#header` / `#headerExtras` / `#tabs` / デフォルト

**AppLayout が provide する値:** `authUser`（ログインユーザー）/ `user`（ページの user prop）

**ToastUnified は AppLayout 内にグローバル配置済み。各ページで重複させない。**

**ユーザーを選んで権限を与える画面（「この機能を使える人」のスイッチ、利用許可、対象者の選択）は、必ず申請者管理のメンバー設定と同じ形にする。**
見本: 本番 `https://sun-brain.co.jp/members/admin/applicants/transport`（実装は `Pages/Admin/Applicants/Show.vue`）。部署・区分のチップ、「表示中をすべて ON/OFF」、スイッチを動かして「保存する」でまとめて保存、並びは 雇用区分 → 役職 → 氏名。独自の形を作らない。詳細: `z_instructions/CONSOLIDATED_01_layout_and_ui.md`「ユーザー選択（権限付与）画面の標準形」。

**ロール別カラー:** SuperAdmin=黄 / Admin=赤 / Leader=オレンジ / Coordinator=緑 / Clerk=紫 / User=青

**Ziggy の route() 使用時はパラメータ名をオブジェクトで渡す:**
```js
route('coordinator.project_jobs.show', { projectJob: job.id });
```

---

## さくら本番 必須ルール ⚠️

**本番 .env:** `APP_URL` / `ASSET_URL` = `https://sun-brain.co.jp/members` / `VITE_APP_BASE_PATH=/members`

**ローカル .env:** `APP_URL=http://localhost:8000` / `VITE_APP_BASE_PATH=`（空）

① **ナビゲーションは必ず `route()` を使う** — パスをハードコードすると `/members` ベースパスで 404
```js
// NG: window.location.href = `/events/${id}`;
// OK: router.get(route('events.show', { event: id }));
```

② **CSRF トークンは meta tag から取得する** — さくらでは `XSRF-TOKEN` クッキーが発行されず 419
```js
// NG: document.cookie.match(/XSRF-TOKEN=([^;]+)/)
// OK: document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
```

③ **`php artisan migrate` を忘れると本番が壊れる** — ローカルは正常でも無音で壊れる実績あり

④ **さくら上の `sed -i` は BSD版のため `-i ''` が必要**

---

## UTC / JST 混在ルール ⚠️

### 大前提：このプロジェクトは JST（Asia/Tokyo）で稼働している

```
config/app.php: 'timezone' => env('APP_TIMEZONE', 'Asia/Tokyo')
```

**日付・時刻を扱う実装はすべてこの前提を念頭に置くこと。** UTC との 9 時間差で繰り返しバグが発生している。

---

### ① Eloquent モデルの date キャスト — シリアライズ時の UTC 変換に注意

`'date'` キャストは Inertia/JSON へのシリアライズ時に `toJSON()` でUTC変換される:

| キャスト | JSON シリアライズ結果 | Vue で slice(0,10) すると |
|---|---|---|
| `'date'` | `"2026-06-03T15:00:00.000000Z"` (UTC) | `"2026-06-03"` ← **1日ずれる！** |
| `'date:Y-m-d'` | `"2026-06-04"` | `"2026-06-04"` ✓ |

**ルール: date のみを扱うカラムのキャストは必ず `'date:Y-m-d'` を使う**

```php
// NG — JST環境でUTC変換により1日前の日付がVueに渡される
protected function casts(): array
{
    return ['held_at' => 'date'];
}

// OK
protected function casts(): array
{
    return ['held_at' => 'date:Y-m-d'];
}
```

---

### ② Vue 側の日付表示 — `new Date()` の UTC 問題

`new Date().toISOString()` は UTC 時刻を返すため、JST の日付と1日ずれることがある:

```js
// NG — UTCで "2026-06-03" になることがある（JST 00:00〜08:59 の間）
const today = new Date().toISOString().slice(0, 10);

// OK — ローカル日付を使う
const today = new Date().toLocaleDateString('sv-SE'); // "2026-06-04" (YYYY-MM-DD形式)
```

---

### ③ events テーブルの保存形式混在（既存の注意事項）

`events.starts_at / ends_at` の保存形式が2種類ある:

| イベント種別 | 保存形式 | 読み出し時の注意 |
|---|---|---|
| 通常イベント（社内予定・外出等） | **JST 文字列**をそのまま保存 | `Carbon::parse($v)` で JST として扱える |
| 校正ジョブイベント（`job_type='proof'`） | **UTC 文字列**で保存 | そのまま parse すると 9 時間ずれる |

**必ずこのルールに従うこと:**
- `Carbon::parse($event->starts_at)` を直接使わない — proof イベントで 9 時間ずれる
- **`CalculatesEventTime` トレイトの `resolveJstCarbon($event, 'starts_at')` を使う**
  → `app/Http/Controllers/Concerns/CalculatesEventTime.php` に実装済み
- トレイトを使えるコントローラーでは `use CalculatesEventTime;` を宣言し、`projectJobAssignment:id,job_type` を eager load してから呼ぶ

```php
// NG
$start = Carbon::parse($event->starts_at); // proof なら 9時間ずれる

// OK
$event->load('projectJobAssignment:id,job_type');
$start = $this->resolveJstCarbon($event, 'starts_at'); // JST Carbon を返す
```

昼休憩計算も同トレイトの `computeLunchMinutes($evStart, $evEnd, $userId, $cache)` を使うこと（UserMonthlyBreak → UserSetting → デフォルト 12:00–13:00 の優先順）。

---

### ④ events への **書き込み** も同じルールに従う ⚠️ 2026-08-13 追加

**読み出しだけルールを守っても意味がない。** 実際に「読み出し側は proof を UTC として解釈するのに、書き込み側は常に JST を書いていた」ため、
校正ジョブの予定が**保存のたびに 9 時間ずつ後ろにずれる**バグが発生した（本番データ 7 件を補正済み）。

**ルール: `events.starts_at / ends_at` に書き込むときは `toEventStorageString()` を通す**

```php
// NG — proof イベントで 9 時間ずれる（保存のたびに累積する）
$event->start = $date . ' ' . $hour . ':' . $minute . ':00';
$event->starts_at = Carbon::parse($datePart . ' ' . $timePart);

// OK
$event->load('projectJobAssignment:id,job_type');   // 保存形式の判定に必要
$event->start = $this->toEventStorageString($event, $jstDateTime);
$event->end   = $this->toEventStorageString($event, $jstDateTime2);
```

| メソッド（CalculatesEventTime） | 用途 |
|---|---|
| `toEventStorageString($event, $jstDateTime)` | **JST 日時 → 保存形式の文字列**（書き込み時に必ず使う） |
| `resolveJstCarbon($event, $field)` | 保存値 → JST Carbon（読み出し時） |
| `rawToJstCarbon($event, $raw)` | 生値（退避した旧値など）→ JST Carbon |
| `eventStorageTimezone($event)` | そのイベントの保存 TZ（proof=UTC / 通常=JST） |

**新規作成時の注意:** `project_job_assignment_id` をセットしてから変換すること。順序を逆にすると job_type を判定できず JST 保存になる。
未保存モデルでは `$event->setRelation('projectJobAssignment', $assignment)` でリレーションを渡す。

**注意点:**
- 判定材料は `$event->projectJobAssignment->job_type` のみ。**assignment が削除されると解釈が UTC→JST に切り替わる**（孤立イベントは JST 扱いになる）
- 重複時間（`interruption_minutes`）の計算を自前で書かない。`recalcInterruptionMinutes($event, $oldStart, $oldEnd)` を使う
  → 独自実装は `starts_at` を全て JST として比較しがちで、proof で誤差が出る
- 対象経路（すべて対応済み）: `EventController::store / update / update_from_calendar`、`User\ProjectJobAssignmentController::update`
  ※ `update_from_calendar` はカレンダーのドラッグ・`Components/Calendar.vue`・校正コーディネーターの割当編集画面が共有する経路

---

### ⑤ カレンダーのドラッグは events と assignment の両方を更新する

`project_job_assignments` が正・`events` はそこから導出、という構造になっている（ジョブ修正ページは assignment 側の時刻を優先表示する）。
そのため **events だけ更新すると、修正ページを開いたときに古い時刻が復元される。**

| カラム | ユーザーモード（自己割当）での意味 | Coordinator 割当での意味 |
|---|---|---|
| `start_time` | 作業開始時刻 | 作業開始時刻 |
| `desired_time` | **作業終了時刻** | **締め切り時刻**（触らないこと） |
| `desired_end_date` | 締め切り日 | 締め切り日 |

- `start_time` は割当種別を問わず同期してよい
- `desired_time` の同期は**自己割当（`sender_id === user_id`）のときのみ**
- `desired_end_date` はユーザーが設定した値なので、時刻変更では**変更しない**
- `project_job_assignments` に `end_time` カラムは存在しない

---

### ⑥ events の **期間フィルタ**を DB の比較だけで書かない ⚠️ 2026-08-13 追加

proof=UTC / 通常=JST が混在しているため、**DB 側の文字列比較では正確に絞れない。**
`whereBetween('starts_at', [$start, $end])` だけで済ませると、**JST 09:00 より前に始まる校正予定が
カレンダーに出ない・工数集計から漏れる**（8 時シフト勤務者で実際に発生する）。

**ルール: ±9 時間のバッファで広く取得し、PHP 側で `resolveJstCarbon()` に通してから期間判定する**

```php
// NG — proof が隣接日に紛れる／落ちる
$events = Event::whereBetween('starts_at', [$start, $end])->get();

// OK
$events = Event::whereBetween('starts_at', [
        $start->copy()->subHours(9), $end->copy()->addHours(9),
    ])
    ->with('projectJobAssignment:id,job_type')   // 判定に必須（N+1 回避）
    ->get()
    ->filter(function ($e) use ($start, $end) {
        $jst = $this->resolveJstCarbon($e, 'starts_at');
        return $jst && $jst->gte($start) && $jst->lte($end);
    });
```

**模範実装:** `CalendarEventsController::range()`

**対応済み（すべてこの方式に統一）:** `EventController::index` / `DashboardController` /
`Leader\WorkloadAnalyzerController`（3 箇所）/ `ProofCoordinator\CalendarController::pickerData`

**注意:** 日境界は **JST のまま持つこと**。`Carbon::parse($date, 'Asia/Tokyo')->utc()` して
`starts_at` と比較すると、**JST 保存の通常イベントが 9 時間ずれて 15:00 以降が当日から消える**
（`ProofCoordinator\CalendarController` で実際に発生していた）。

---

### ⑦ Vue の日付生成は `toLocaleDateString('sv-SE')` を使う ⚠️ 2026-08-13 追加

②の詳細。`toISOString()` は UTC を返すため、**JST 00:00〜08:59 の間だけ日付が前日になる。**

| ケース | 判定 |
|---|---|
| `new Date().toISOString().slice(0,10)`（今日） | **NG** → `new Date().toLocaleDateString('sv-SE')` |
| `new Date(y, m, 1).toISOString()`（月初・月末） | **NG** — JST 月初が UTC で前月末日になる |
| `new Date(str + 'T00:00:00')` を `toISOString()`（日付移動） | **NG** — ローカル解釈した値を UTC 化すると常に 1 日ずれる |
| `dateObj.toISOString()` と `dateObj.getHours()` の併用 | **NG** — 日付が UTC・時刻がローカルで食い違う |
| allDay の ±1 日計算（`new Date('YYYY-MM-DD')` → `setDate(±1)` → `toISOString()`） | **OK・変更しない** — 日付のみ入力で UTC 一貫。直すと逆に壊れる |
| ``new Date(`${date}T${h}:${m}:00+09:00`).toISOString()`` | **OK** — JST を明示して UTC タイムスタンプを作る正しい用法 |

**一括置換は禁止。** 上記のとおり「正しい `toISOString()`」が混在するため、必ず 1 箇所ずつ用途を確認すること。

---

## サンエー印刷専用機能の配置ルール（SunA）⚠️ 2026-10-16 追加

**サンエー印刷（`company_type = 'general'`）専用の機能・要素は、すべて `SunA` ディレクトリ配下に、部署（英語名）ごとのサブディレクトリを作って保存する。**
サン・ブレーン既存コードやサン・ブレーンと共通の機能とは混ぜない（誤ってサン・ブレーンの挙動を変えないため）。

| 部署 | ディレクトリ名 |
|---|---|
| 総務 | `GeneralAffairs` |
| 経理 | `Accounting` |
| 営業 | `Sales`（必要になったとき作成） |

**配置先（種別ごとに同じ構造）:**

| 種別 | 配置先 | namespace / import |
|---|---|---|
| Controller | `app/Http/Controllers/SunA/{Dept}/` | `App\Http\Controllers\SunA\{Dept}` |
| Model | `app/Models/SunA/{Dept}/` | `App\Models\SunA\{Dept}` |
| FormRequest | `app/Http/Requests/SunA/{Dept}/` | `App\Http\Requests\SunA\{Dept}` |
| Service 等 | `app/Services/SunA/{Dept}/` | `App\Services\SunA\{Dept}` |
| Vue ページ | `resources/js/Pages/SunA/{Dept}/` | `Inertia::render('SunA/{Dept}/…')` |
| Vue コンポーネント | `resources/js/Components/SunA/{Dept}/` | `@/Components/SunA/{Dept}/…` |
| ルート | `routes/suna.php`（`routes/web.php` から読み込む） | ルート名は所属エリアの接頭辞を保つ（総務/経理 = `clerk.`） |

- **共通機能（日報・カレンダー・お知らせ等）は SunA に置かない。** SunA に置くのはサンエー印刷にしか無い機能だけ
- **DB テーブル名には接頭辞 `suna_` を付ける**（例: `suna_ga_application_types`。`ga` = GeneralAffairs, `ac` = Accounting）
- **ルートは `company_type:general` ミドルウェアで保護する**（SuperAdmin は通過）
- ナビ（タブ・ボタン）への追加は、`general` のときだけ表示されるガード方式にする（サン・ブレーンのタブは変えない。詳細は `z_instructions/COLAYOUT_PLAN1.md`）
- 新規ページは通常どおり `AppLayout` を使い、`CONSOLIDATED_01_layout_and_ui.md` のルールに従う

**日本語フォームの入力ルール（2026-10-18 追加。SunA の入力画面は必ず従う）:**
- **氏名・住所・学校名などの日本語テキストは、国の様式に合わせて全角にそろえる**（英数字・ハイフンも全角。例: `3-7-7` → `３－７－７`。ハイフン類・数字間の長音「ー」は全角「－」に）。姓名の間のスペースは全角 1 つ。フリガナは全角カナ（ひらがなも自動変換）
- **郵便番号・マイナンバー・法人番号・社員番号は半角数字（英数字）**。全角・ハイフン・「〒」は取り除く
- **金額は円単位の半角数字の整数**。全角・カンマ・「円」・「450万円」も受け付けて自動で円に直す。**入力中にも自動でカンマ区切り**にする（カーソル位置を保つ。日本語入力の変換中は確定後）
- **日付（生年月日など）は 3 分割や日付ピッカーにせず、1 つのテキスト欄で「19770905」「1977/09/05」「1977年9月5日」「昭和52年9月5日」「S52.9.5」のどれでも入力可**にする（`v-norm="'date'"`・`NenchoRules::date`。欄を離れると `1977-09-05` に直る）
- **記入例は placeholder（入力すると消える）ではなく、入力欄の下に常時表示する**（`Field.vue` の `example`）。氏名の「姓と名の間のスペース」など、迷いやすい点は例とヒントの両方を出す
- **画面（欄を離れたとき）とサーバー（保存前）の両方で同じ整形をする**: 画面は `Components/SunA/GeneralAffairs/Nencho/Fields/normalize.js`（`v-norm`）、サーバーは `NenchoRules`（`zenkakuText` / `kana` / `digits` / `amount`）
- **住所は郵便番号から検索して自動入力**（`AddressFields.vue`、`suna.postal_lookup`。町域まで自動入力し、番地・建物名は手入力。手入力した番地は上書きしない）。入力例（プレースホルダー）とヒントを、氏名・住所・金額で統一する
- 複数の人が開けるフォーム（本人と総務の代理など）は、**同時編集を防ぐ編集ロック**（`EditLockService`。画面ごとのトークンを保存時に検証し、ハートビートで延長、離脱で解除、一定時間で失効）を使う
- 多段階フォームは「いま何工程目か」の表示と、各工程の状態（✓入力済み／⚠不備あり／○これから）を出し、確認画面を開いたあとの修正は**不備のある工程だけをたどる**

**DB 設計判断（2026-10-16 確定）: サンエー印刷とサン・ブレーンで DB は分けない。**
同一 DB・同一 `users` テーブルで、`company_id` により会社を区別する（既存の会社別データ分離・SuperAdmin の会社切り替えと同じ前提）。
理由: 社長と総務・経理が両社を共同管理しており、ユーザー・ログイン・お知らせ・カレンダーが共通のため。DB を分けるとログイン・権限が二重になり、migration・バックアップ・さくらの DB 契約数も倍になる。

- SunA のテーブルは必ず `company_id` を持たせ、Controller は `ResolvesContextCompany` で会社を絞り込む（絞り込み漏れ = 他社データ閲覧になる）
  - **例外（2026-10-17）: 総務の「社員情報」と「年末調整」**は、サンエー印刷の総務がサン・ブレーンの総務業務も兼ねるため、**両社の社員を扱う**（年末調整の受付は会社ごとに作る）。`company_id` は「従業員の所属会社」とし、会社では絞り込まず、**閲覧権限テーブル（管理者が設定）で制御**して、画面で会社ごとに切り分けて表示する。ユーザー情報（`users`、管理者のユーザー管理）と社員情報（マイナンバー・住所・最寄り駅など）は別テーブル
- SunA の Model が増えたら、会社で自動的に絞り込む共通の仕組み（global scope のトレイト）を導入する
- 個人情報（年末調整の扶養家族・マイナンバー等）を扱う申請は、項目の暗号化とアクセス権（担当者のみ閲覧）を設計に含める
- 再検討する条件: 両社が完全に独立する／厳重な個人情報を技術的に分離したい／片方の負荷・障害を隔離したい
- 詳細は `z_instructions/SUNA_MANAGER1.md` の「設計判断」

---

## データ設計 クイックリファレンス

**`project_job_assignments`** が JobBox・MyJobBox 両方の唯一のテーブル:
- `sender_id = user_id` → 自己割当（MyJobBox）
- `sender_id ≠ user_id` or NULL → Coordinator 割当（JobBox）
- `desired_start_date` は存在しない。期間フィルターは `desired_end_date` を使うこと

**続きジョブ FK:** `source_assignment_id`（チェーン）/ `supersedes_assignment_id`（依頼ジョブ置き換え）— 混同しないこと

**ProjectJob 完了ルート名:** 必ず `coordinator.project_jobs.complete`（`project_jobs.complete` では 404）

**`project_jobs.schedule` カラムはさくら本番に存在しない** → `update()` 前に `Arr::pull($data, 'schedule')` 必須

---

## CSV インポート ルール

**すべての CSV インポートは Shift-JIS + CRLF + BOM に対応すること。**

`NormalizesCsvEncoding` トレイトを使う:
- ファイルパス: `app/Http/Controllers/Concerns/NormalizesCsvEncoding.php`
- 各コントローラーで `use NormalizesCsvEncoding;` を宣言して使う

| メソッド | 用途 |
|---------|------|
| `$this->normalizeCsvStoredFile($storagePath)` | `$file->store(...)` で保存済みのファイルをその場で正規化（上書き） |
| `$this->normalizeCsvToTemp($file)` | UploadedFile を正規化した一時ファイルパスを返す（使用後 `@unlink` 必須）|
| `$this->normalizeCsvContent($raw)` | バイト列を正規化した UTF-8 文字列を返す |

```php
// store() 方式のコントローラー（ClientController, Admin/UserController 等）
$path = $file->store('temp_csv', 'local');
$this->normalizeCsvStoredFile($path);   // ← ここを追加するだけ
$handle = fopen(Storage::path($path), 'r');

// getRealPath() 方式のコントローラー（ProjectSchedulesController 等）
$tmpPath = $this->normalizeCsvToTemp($file);
$handle  = fopen($tmpPath, 'r');
// ... 処理後 ...
fclose($handle);
@unlink($tmpPath);
```

---

## 詳細ドキュメント参照先

| ファイル | 内容 |
|---------|------|
| `z_instructions/CONSOLIDATED_01_layout_and_ui.md` | UI ルール詳細 |
| `z_instructions/CONSOLIDATED_02_security_and_sessions.md` | セキュリティ・セッション |
| `z_instructions/CONSOLIDATED_03_auth_and_cors.md` | 認証・CORS |
| `z_instructions/CONSOLIDATED_04_ai_and_chat.md` | AI・チャット |
| `z_instructions/CONSOLIDATED_05_calendar_and_jobbox.md` | カレンダー・JobBox |
| `z_instructions/CONSOLIDATED_06_messages_and_files.md` | メッセージ・ファイル |
| `z_instructions/CONSOLIDATED_07_workload_and_handover.md` | ワークロード解析 |
| `z_instructions/CONSOLIDATED_08_attachment.md` | 添付ファイル詳細 |
| `z_instructions/CONSOLIDATED_09_domain_rules.md` | ドメインルール詳細（権限・JobBox・進行表・通知等） |
| `z_instructions/DEPLOY_SAKURA.md` | さくらデプロイ手順 |
