# EXTBOARD_PLAN1.md — 在籍ボード 外部公開URL 設計書 v1

作成: 2026-12-11 / 対象: サン・ブレーンの在籍ボード（イルカボード）

---

## 1. 目的

サン・ブレーンのメンバー以外（親会社 = suna.co.jp の営業など）が、在籍状況と各自のコメント欄（社用携帯・連絡先など）を
**ちょっと確認する**ための外部URLを用意する。社内ログイン（`users`）は作らない。

## 2. 絶対原則

> **既存の社内ボード・認証・権限には一切触れない。** 外部用は完全に別系統（別ルート・別テーブル・別コントローラー・別 Vue）。

- 外部用ルートは `auth` ミドルウェアの**外**に置く。社内ルート（`/presence` 等）は変更しない
- 外部の人は `users` に作らない（社内機能に入る経路を作らない）
- 外部URLは**読み取り専用**。ステータス更新・カレンダー連動の自動同期（`syncCalendarStatus`）は呼ばない

## 3. 確定仕様（2026-12-11 ユーザー確定）

| 項目 | 内容 |
|---|---|
| 対象会社 | **サン・ブレーンのみ**（`companies.company_type = 'sunbrain'`）。URLは1本 |
| 表示項目 | 既存ボードと同じ: 氏名・部署・ステータス・コメント・最終更新。**コメント欄の内容（連絡先等）はそのまま表示**（外部に見える前提で各自が書く） |
| 認証 | **メール認証（6桁コード）**。許可は **`suna.co.jp` ドメイン一括**（個別登録なし） |
| 記憶 | 初回のみ認証。以降はブラウザ記憶（長期クッキー）。**有効期限は使うたびに延びる 90 日** |
| 失効 | SuperAdmin 管理画面から**全端末一括失効**ができる。許可ドメイン・有効日数も設定可 |
| 閲覧者の記録 | メールアドレス・最終利用日時・IP を保存（誰がいつ見たか分かる） |

## 4. 認証フロー

```
[GET /external/presence]
   ├ 有効なクッキーあり → ボード表示（last_used_at 更新・期限を延長）
   └ なし → メール入力画面
[POST /external/presence/code]  メール入力
   ├ ドメインが許可リスト外 → 同じ「送信しました」表示（存在有無を推測させない）。メールは送らない
   └ 許可ドメイン → 6桁コードを生成・ハッシュ保存・メール送信（10分有効）
[POST /external/presence/verify]  コード入力
   ├ 一致・未期限・試行5回以内 → セッショントークン発行 → HttpOnly クッキーに保存 → ボードへ
   └ 不一致 → 試行回数 +1（5回で当該コード無効）
```

## 5. DB 設計

テーブル名は `external_board_` 接頭辞（SunA 専用ではないので `suna_` は付けない）。

**`external_board_codes`**（ワンタイムコード）

| カラム | 型 | 内容 |
|---|---|---|
| id | bigint PK | |
| email | varchar(255) index | 小文字正規化 |
| code_hash | varchar(255) | `Hash::make` したコード |
| attempts | tinyint default 0 | 失敗回数（5で無効） |
| expires_at | timestamp | 発行から10分 |
| consumed_at | timestamp null | 使用済み |
| ip | varchar(45) null | |
| created_at / updated_at | | |

**`external_board_sessions`**（記憶端末）

| カラム | 型 | 内容 |
|---|---|---|
| id | bigint PK | |
| email | varchar(255) index | |
| token_hash | char(64) unique | `hash('sha256', token)`。平文トークンはクッキーのみ |
| expires_at | timestamp | 使うたびに `now()+有効日数` へ延長 |
| last_used_at | timestamp | |
| revoked_at | timestamp null | 失効済み |
| ip / user_agent | | |
| created_at / updated_at | | |

**`external_board_settings`**（1行のみ）

| カラム | 型 | 内容 |
|---|---|---|
| id | PK | 常に1行 |
| is_enabled | boolean default true | 外部公開の ON/OFF（緊急停止用） |
| allowed_domains | json | 既定 `["suna.co.jp"]` |
| session_days | smallint default 90 | |
| revoked_before | timestamp null | **これより前に作られたセッションは全て無効**（一括失効はこの値を now() にする） |

## 6. 実装方針

- **データ取得**: 外部用コントローラーが `User`（`company_id` = サン・ブレーン会社, `is_ghost=false`, `ghost_owner_id` null, `is_hidden` 除外）＋ `presenceStatus` から返す。並び順・整形は `UserPresenceController::index` と同じ（`sort_order` → 役職 → 雇用形態 → 名前）。**返すのは id・name・department・status・comment・updated_at のみ**（メール・電話などの他カラムは絶対に含めない）
- **ステータス定義**: `IrukaStatusOrder::getOrCreateForCompany($companyId)` を流用
- **Vue**: 新規 `Pages/External/PresenceBoard.vue`。既存 `IrukaBoard.vue` は**変更しない**（社内ボードへの影響を避ける）。表示ロジックは必要分をコピー（共通化は後回し D-1）。ステータス表示は `statusConfig.js` を import して流用
- **レイアウト**: 外部の人はログイン状態でないため `AppLayout` は使えない（`auth.user` 前提）。`AuthLayout`（`layouts/auth/AuthSimpleLayout.vue`）系のシンプルな外枠でメール入力・コード入力画面を作り、ボード画面は専用の簡素なヘッダーのみにする。**実装前に CONSOLIDATED_01 の NG パターンを再確認**
- **ポーリング**: 外部用 JSON エンドポイントを 60 秒間隔（社内ボードの間隔に合わせる）
- **クッキー**: 名前 `ext_board`、HttpOnly、Secure（本番）、SameSite=Lax、有効日数 = `session_days`。パスは**ベースパス（`/members`）配下**で有効になるよう設定（さくらの `XSRF-TOKEN` 非発行問題があるため、自前発行クッキーが本番で届くか確認する）
- **CSRF**: POST は meta tag の csrf-token を使う（`XSRF-TOKEN` クッキー非依存）
- **レート制限**: コード送信は同一メール 3回/10分・同一IP 10回/10分。検証は同一IP 20回/10分（`throttle`）
- **ミドルウェア** `EnsureExternalBoardSession`: クッキー→ハッシュ照合→`revoked_at` null・`expires_at` 未来・`created_at >= revoked_before`・`is_enabled`・ドメイン再チェック → OK なら `last_used_at`/`expires_at` 更新。NG は認証画面へ
- **メール**: `App\Mail\ExternalBoardCodeMail`（Laravel Mailable、プレーンテキスト、件名「【サン・ブレーン】在籍ボード 認証コード」）。`.env` の `MAIL_*` は設定済み
- **ルート**: `routes/external_board.php` を新規作成し `routes/web.php` から読み込む。名前 `external.presence.*`。ナビ・タブには**出さない**（URLを直接共有）
- **管理画面**: SuperAdmin 用の設定ページ（許可ドメイン・有効日数・ON/OFF・全端末失効・直近の閲覧者一覧）。配置は SuperAdmin 配下のルート。ナビへのリンク追加は最小限（実装時に既存の SuperAdmin 設定画面の置き場を確認して決める）

## 7. セキュリティ上の注意

- コードは6桁数字・10分有効・5回失敗で無効。ハッシュ保存
- 許可外ドメインでも応答は同一（列挙攻撃対策）。タイミング差もなるべく出さない
- `suna.co.jp` ドメイン一括のため、**退職者のメールが失効すれば新規認証は不可**だが、既に記憶済みの端末は期限（90日・使うと延長）まで有効 → 緊急時は「全端末失効」で対応。この仕様は運用で周知する
- 外部ボードにはコメント欄が見える。**コメント欄には外部に見えて困る情報を書かないよう社内に周知**（初回リリース時のお知らせ）
- 閲覧ログ（`external_board_sessions`）はメール・IP を含む個人情報。管理画面は SuperAdmin のみ
- `is_enabled=false` で即時全停止できる

## 8. フェーズ別タスク

| Phase | 内容 |
|---|---|
| 1 | migration 3本（codes / sessions / settings）＋モデル＋設定の初期行 seed |
| 2 | 認証ロジック（コード発行・検証・セッション・ミドルウェア・Mailable・レート制限） |
| 3 | 外部用コントローラー（ボードデータ JSON）＋ルート `routes/external_board.php` |
| 4 | Vue: メール入力・コード入力・ボード表示（`Pages/External/`）＋ `npm run build` |
| 5 | SuperAdmin 管理画面（設定・全端末失効・閲覧者一覧） |
| 6 | テスト（PHPUnit: 認証フロー・失効・許可外ドメイン・返却項目の限定）、ユーザーによるブラウザ確認 |
| 7 | デプロイ（DEPLOY_SAKURA.md・VITE_APP_BASE_PATH 手順厳守・`migrate --force`・本番 `.env` の MAIL 確認）、ChangelogSeeder、CONSOLIDATED_09 追記、3ファイルを archived/ へ |

## 9. 変更ファイル一覧（予定）

**新規**
- `database/migrations/*_create_external_board_tables.php`
- `app/Models/ExternalBoardCode.php` / `ExternalBoardSession.php` / `ExternalBoardSetting.php`
- `app/Http/Controllers/ExternalBoard/PresenceController.php`（認証 + ボードデータ）
- `app/Http/Controllers/SuperAdmin/ExternalBoardSettingsController.php`
- `app/Http/Middleware/EnsureExternalBoardSession.php`
- `app/Mail/ExternalBoardCodeMail.php`
- `routes/external_board.php`
- `resources/js/Pages/External/PresenceBoard.vue`（認証画面とボード）
- `resources/js/Pages/SuperAdmin/ExternalBoardSettings.vue`
- `tests/Feature/ExternalBoardTest.php`

**既存の変更（最小限）**
- `routes/web.php`（`require` 追加 / 管理画面ルート）
- `bootstrap/app.php`（ミドルウェアエイリアス登録）
- `database/seeders/ChangelogSeeder.php`
- `z_instructions/CONSOLIDATED_09_domain_rules.md`（イルカボード節に追記）

## 10. 後回し・要確認事項

- D-1: `IrukaBoard.vue` と外部用ボードの表示ロジックの共通化（今回は社内への影響を避けるため複製）
- D-2: サンエー印刷ボードの外部公開（今回は対象外）
- 要確認: 本番（さくら）のメール送信が動くか（`MAIL_*` 本番設定・送信元ドメインの迷惑メール判定）
- 要確認: さくら本番で自前クッキーがベースパス配下に正しく届くか

## 追加: 手動承認（2026-12-14）

認証コードのメールが届かない人向け（2026-12-14、6人中2人に届かなかった）。

- SuperAdmin が管理画面でアドレスを登録すると、本人は公開URLでアドレスを入力するだけで入れる
- **登録から24時間以内の1回だけ**。以降のブラウザ記憶は通常と同じ（無期限のアドレスのみ許可にはしない: アドレスは推測しやすく、コメント欄に連絡先があるため）
- 許可ドメインのアドレスのみ登録可。同じアドレスの再登録は古い未使用分を取り消す。「全端末を失効」は未使用の登録も取り消す
- テーブル `external_board_approvals`、ルート `superadmin.external_board.approvals.store / revoke`
