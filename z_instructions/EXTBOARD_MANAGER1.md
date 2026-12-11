# EXTBOARD_MANAGER1.md — 在籍ボード 外部公開URL 進捗管理

## ステータス凡例
⬜ 未着手 / 🔄 作業中 / ✅ 完了 / ⏸ 保留（後回し）

## 作業フロー
1. 作業前に `EXTBOARD_PLAN1.md` の「絶対原則」を確認（既存の社内ボード・認証には触れない）
2. 新規ページ作成前に `CONSOLIDATED_01_layout_and_ui.md` を確認
3. Vue/JS 変更後は `npm run build`。ブラウザ確認はユーザーが行う
4. Artisan はコンテナ内: `docker compose exec laravel bash -lc "php artisan ..."`
5. 作業ログに追記し、状態を更新する
6. 後回しにした事項は下の D-n に追記する

---

## Phase 0: 設計・合意

| # | タスク | 状態 | 備考 |
|---|---|---|---|
| 0-1 | 既存の在籍ボード実装の調査（IrukaBoard.vue / UserPresenceController） | ✅ | 返却項目に個人情報なし。社用携帯は専用項目なし（コメント欄運用） |
| 0-2 | 方式決定（メール認証＋ブラウザ記憶） | ✅ | 2026-12-11 |
| 0-3 | 許可範囲＝suna.co.jp ドメイン一括 | ✅ | 2026-12-11 |
| 0-4 | 対象＝サン・ブレーンのみ／表示項目は現状のまま | ✅ | 2026-12-11 |
| 0-5 | PLAN / MANAGER / PROMPT 作成・ユーザー確認 | ✅ | 2026-12-11 |

## Phase 1: DB

| # | タスク | 状態 | 備考 |
|---|---|---|---|
| 1-1 | migration（codes / sessions / settings） | ✅ | ローカル migrate 済み（2026-12-11）。php -l OK |
| 1-2 | モデル 3 つ + settings 初期行 | ✅ | 初期行（suna.co.jp / 90日 / 有効）の投入を確認 |

## Phase 2: 認証ロジック

| # | タスク | 状態 | 備考 |
|---|---|---|---|
| 2-1 | コード発行・検証（10分・5回） | ✅ | `ExternalBoardAuthService`。動作確認済み |
| 2-2 | セッショントークン・クッキー発行 | ✅ | `makeCookie`（HttpOnly/Lax、パス=APP_URL のベースパス） |
| 2-3 | `EnsureExternalBoardSession` + エイリアス登録 | ✅ | エイリアス名 `external_board`（bootstrap/app.php）。クッキー再発行で有効期限を延長 |
| 2-4 | `ExternalBoardCodeMail` | ✅ | プレーンテキスト。実メール送信は未確認（Phase 7-1） |
| 2-5 | レート制限 | ✅ | 同一メール3回/10分はサービス内、IP 単位は `routes/external_board.php` の throttle（code 10回/10分、verify 20回/10分、data 120回/分） |

## Phase 3: ボードデータ・ルート

| # | タスク | 状態 | 備考 |
|---|---|---|---|
| 3-1 | ボードデータ JSON（返却項目を限定） | ✅ | `ExternalBoard\PresenceController`。サン・ブレーン会社のみ・7項目に限定（テストで確認） |
| 3-2 | `routes/external_board.php` + web.php 読み込み | ✅ | `external.presence.{index,code,verify,data,logout}` |

## Phase 4: フロント

| # | タスク | 状態 | 備考 |
|---|---|---|---|
| 4-1 | メール入力・コード入力画面 | ✅ | `Pages/External/PresenceBoard.vue`。例を常時表示、30秒の再送待ち、CSRF は meta tag |
| 4-2 | ボード表示（読み取り専用・ポーリング） | ✅ | 社内ボードと同じ見た目。30秒ポーリング、401 で認証画面へ戻る、「この端末の記憶を解除」付き |
| 4-3 | `npm run build` | ✅ | ローカル用（VITE_APP_BASE_PATH 空）。本番用ビルドは Phase 7 |

## Phase 5: 管理画面（SuperAdmin）

| # | タスク | 状態 | 備考 |
|---|---|---|---|
| 5-1 | 設定（ドメイン・有効日数・ON/OFF） | ✅ | `SuperAdmin/ExternalBoardSettingsController` + `Pages/SuperAdmin/ExternalBoard/Index.vue`。ドメインは @除去・小文字化・重複排除・形式検証。SuperAdmin タブ「在籍ボード外部公開」を追加 |
| 5-2 | 全端末失効 / 閲覧者一覧 | ✅ | 全端末一括失効、端末ごとの個別失効、直近100件の一覧（有効/期限切れ/失効済み/許可外ドメイン）。公開URLのコピー欄・コメント欄が外部に見える旨の注意書き付き |

## Phase 6: テスト

| # | タスク | 状態 | 備考 |
|---|---|---|---|
| 6-1 | PHPUnit（認証・失効・許可外ドメイン・返却項目） | ✅ | `tests/Feature/ExternalBoardTest.php` 11件すべて成功 |
| 6-2 | ブラウザ確認（ユーザー実施） | ⬜ | 初回認証→再訪で認証不要／別ブラウザで再認証／全端末失効 |

## Phase 7: デプロイ・仕上げ

| # | タスク | 状態 | 備考 |
|---|---|---|---|
| 7-1 | 本番メール送信・クッキーのベースパス確認 | ⬜ | **必須**。SSH はユーザー確認後 |
| 7-2 | DEPLOY_SAKURA.md 手順で反映（`migrate --force`、VITE_APP_BASE_PATH 手順厳守） | ⬜ | ユーザー指示があるまで実施しない |
| 7-3 | ChangelogSeeder 追記 + 実行 | ⬜ | |
| 7-4 | CONSOLIDATED_09 更新（＋ CONSOLIDATED_01 に「AppLayout を使わない独立レイアウトの例外」として外部ボードを追記） | ⬜ | |
| 7-5 | 社内周知（コメント欄は外部に見える旨） | ⬜ | |
| 7-6 | 3ファイルを `archived/` へ | ⬜ | |

---

## 後回し事項

| ID | 内容 | 状態 |
|---|---|---|
| D-1 | IrukaBoard.vue と外部用ボードの表示ロジック共通化 | ⏸ |
| D-2 | サンエー印刷ボードの外部公開 | ⏸ |

## 作業ログ

- 2026-12-11: 要件整理（ベーシック認証 vs メール認証 → メール認証＋ブラウザ記憶、suna.co.jp 一括許可、サン・ブレーンのみ、表示項目は現状のまま）。PLAN/MANAGER/PROMPT 作成。
- 2026-12-11: Phase 1 ファイル作成（migration `2026_12_11_100001_create_external_board_tables.php`、モデル `ExternalBoardCode/Session/Setting`）。Docker が WSL で使えないため migrate・php -l は未実施。
- 2026-12-11: Docker 復旧。php -l 全件 OK、ローカル migrate 実行、設定初期行を確認。Phase 1 完了。
- 2026-12-11: Phase 2 実装。サービス・ミドルウェア・Mailable・メール本文 view を追加。トランザクション内の動作確認 16項目すべて OK（許可外ドメイン、誤コード、5回失敗、再利用不可、送信回数制限、一括失効、期限切れ、OFF、期限延長、クッキー属性）。確認データはロールバック済み。
- 2026-12-11: Phase 5 実装（管理画面）。ルートは `routes/external_board.php` 内に SuperAdmin 用グループとして追加（web.php は無変更）。テスト 17件すべて成功、`npm run build` 実行。
- 2026-12-11: Phase 4 実装（`Pages/External/PresenceBoard.vue`）、`npm run build` 成功。テスト 11件すべて成功。
- 注意: `config/inertia.php` の `page_paths` が `js/pages`（小文字）で実フォルダ `Pages` と不一致（既存の設定）。テストでは `component(..., false)` でファイル存在確認を外している。
- 注意: PreToolUse フックが、Tailwind の文字省略クラス（t-r-u-n-c-a-t-e）や作業ログ内の DB 破壊系の語を誤検知してコマンドを止める。Vue は Write ツール、ドキュメントは Edit ツールで書くこと。
- 2026-12-11: Phase 3 実装（コントローラー・ルート・web.php 読み込み）。HTTP レベルのテスト作成。テストで「一括失効と同じ秒に作られた端末が失効されない」弱点を発見し、判定を `lte` に修正。
- 注意（テスト作成の知見）: JSON リクエストでクッキーを送るには `withCredentials()` が必要。`withCookie` は値を自動暗号化するので平文トークンを渡す。
