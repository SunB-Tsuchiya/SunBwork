# SUNASALES_PLAN1.md — サンエー印刷 売上レポート（営業）設計書 v1

作成: 2026-11-10 / ステータス: **設計確認済み・段階1の実装中**（2026-11-10）
関連: `SUNASALES_MANAGER1.md`（進捗・判断ログ）/ `SUNASALES1_PROMPT.md`（新セッション用）/ `SALES_ANALYSIS_PLAN1.md`（サン・ブレーン売上分析。流用元）/ `COLAYOUT_PLAN1.md`（会社別ナビ）/ `CLAUDE.md`「SunA 配置ルール」

---

## 1. 目的

営業部（営業第一部・第二部・第三部）からの要請: 得意先別の売上Excelが見づらいので、見やすい分析画面にしてほしい。
サン・ブレーンの売上分析（`/clerk/sales-analysis`）と同じ作り（AppLayout を使わない左右いっぱいの独立レイアウト、期間ナビ、年次/同月/左右比較/得意先分析 等）を、
**サンエー印刷専用機能（SunA）**として作る。今回のExcelは部分的なデータで、将来はもっと広い情報（商品・分類・受注明細 等）が加わる可能性があるため、**拡張できる設計**にする。

## 2. 確定事項（2026-11-10 ユーザーとの質疑で確定。経緯は MANAGER の判断ログ）

| # | 項目 | 確定内容 |
|---|---|---|
| Q1 | 期 | サンエー印刷は **1月〜12月が1期**（暦年）。Excelの「年度」= 暦年。**期別分析は作らない**（年次分析が期の分析）。4月始まりの変換は不要 |
| Q2 | 閲覧権限 | **管理者が個別に許可した人だけ**（部長クラスのみ）。許可設定画面は **Admin エリアに新設**（ポートフォリオ「利用メンバー設定」と同じ形。部署・区分などで選別）。SuperAdmin の既存「売上分析 利用許可設定」は**変更しない**（サン・ブレーン用のまま） |
| Q3 | データ置き場 | **既存の売上DB（`sales` 接続）に、サンエー印刷専用テーブル `suna_sl_*`** を作る。全テーブルに `company_id` ＋ 会社で自動絞り込みする仕組み（global scope）。混在しないことを自動テストで保証 |
| Q4 | 取込の運用 | 営業部が持つExcelを**そのまま取り込む**（同じ形式）。将来、形式が変わり得るので、読み取り部分は**形式ごとに差し替え可能**にする |
| Q5 | 補完データ | 2023年より前のデータも**同じ形式**のExcelで用意され、補完として取り込む。**一部の得意先だけのファイルが混ざる可能性が高い** → 取込は **得意先×年の行単位で追加・更新**（ファイルに無い行は残す）。年ごと入れ替えは明示オプション（既定OFF）。取込前に差分を確認できる |
| Q6 | 部門 | **部（第一部/第二部/第三部）＋課（第三部のみ: 第一課/第二課/直轄）**の2段。「営業第三部」とだけ書かれた得意先は**第三部の直轄**。担当部門は**年度（行）ごと**に持つ（13社は年度で変わる） |
| Q7 | 画面の範囲 | 3段階（§9）。商品分析・分類別は、データが無いので作らない（将来拡張） |
| — | メニュー | サンエー印刷のロール行に **「営業」ボタンを、経理の後・ユーザーの前**に追加。中に「売上レポート」（まず分析のみ）。許可された人にだけ表示 |
| — | AI | **AIはこのデータを参照しない設計**（§10） |
| — | 実データ | 機能が整ってから、**ユーザー自身が本番に入れる**。開発中はダミーデータのみ。Claude/Codex は本番の売上レコードを照会しない |

## 3. 絶対原則

1. **サン・ブレーンの挙動を一切変えない。** 変更は `company_type = 'general'` のガード内、または `suna_sl_*` / `SunA` 配下の新規ファイルに限る。既存の売上分析コード・`sales_*` テーブルは書き換えない
2. **SunA 配置ルール**（CLAUDE.md）に従う: `app/{Http/Controllers,Models,Services,Http/Requests}/SunA/Sales/`、`resources/js/{Pages,Components}/SunA/Sales/`、ルートは `routes/suna.php`、テーブルは `suna_sl_` 接頭辞（`sl` = Sales）
3. **会社分離は fail-closed**: 会社が解決できないクエリは例外にする（絞り込み漏れ＝他社データ閲覧になるため）
4. **AI は参照しない**（§10）。**実データは扱わない**（§12）
5. 新規ページは `CONSOLIDATED_01_layout_and_ui.md` を確認（ただし売上レポートは売上分析と同じ独立レイアウトで、AppLayout は使わない）。権限付与画面は標準形（申請者管理/ポートフォリオと同形）

## 4. 入力データ分析（`z_instructions/★2023～2026.09_得意先別.xlsx`。中身は削除済みで構造のみ）

**重要: このファイルは得意先名が残っており、git に未追跡・未 ignore。誤コミット防止のため、実装着手の最初に `.gitignore` へ追加する（MANAGER 1-0）。**

| 項目 | 内容 |
|---|---|
| シート | 1枚（`Sheet2`）、889行×31列（A〜AE） |
| ヘッダー | 1行目: タイトル「2023年～2026年9月_得意先別」・単位（円）／2行目: 列見出し（フィルタ・得意先名・年度・1月〜12月・合計・担当部門）／3行目: 月ごとに「売上金額」「受注件数」 |
| 行の単位 | **得意先 × 年度（暦年）**。4行目〜886行目。得意先313社、年度行883行。4年そろい144社／3年44社／2年50社／1年75社（新規・終了が多い） |
| 列 | A=フィルタ用得意先名（**全行に入っている**）／B=得意先名（年度行を縦結合。先頭行のみ値）／C=「2024年度」形式の年（暦年）／D〜AA=1月〜12月×（売上金額, 受注件数）／AB〜AC=合計（売上金額, 受注件数）／AE=担当部門 |
| 総計 | 889行目 `総計`（取込対象外。検算に使う） |
| 担当部門 | 5種: 営業第一部／営業第二部／営業第三部（直轄）／営業第三部第一課／営業第三部第二課。年度行ごとに設定され、13社は年度で変わる |
| 未登録月 | 当年（2026）は9月まで。**空欄の月は「未登録」、0は0円**として区別 |
| 持っていない情報 | 商品・分類・受注明細・担当者・案件。**将来追加される可能性**（形式は不確定） |

### 読み取りルール（形式 v1「得意先別」）
- 得意先名は **A列**から取る（B列は結合で先頭行にしか値が無いため）。年は「(\d{4})年度」→ 暦年
- 金額・件数はどちらも空欄の月 = 未登録（行を作らない）。どちらかに値があれば登録済み（空の側は0）
- 総計行・空行・ヘッダー行は読み飛ばす。**合計列（AB/AC）と月合計の不一致、総計行との不一致は警告**
- 担当部門のラベルは `suna_sl_departments.source_label` で部・課に対応付け。**未登録のラベルは取込を止める**（部門設定に追加してから再取込）
- 同一ファイル内に同じ得意先×年が重複していたらエラー
- 得意先名は `ClientNameNormalizer`（全角半角・空白）で正規化したキーで同一性を判定（表記そのものは表示用に保持）

## 5. データ設計

### 5.1 売上DB（`sales` 接続）— 全テーブル `company_id` 必須・`ScopedToCompany`（global scope, fail-closed）

**`suna_sl_departments`**（部門マスタ。部・課の2段）
`id, company_id, key(部/課のキー), parent_key(null=部, 値=課の親部), label, source_label(Excelの表記。null可), is_direct(部直轄), sort_order, timestamps`／unique(company_id,key)
初期値（会社=サンエー印刷）: 第一部 / 第二部 / 第三部(第一課, 第二課, 直轄)。`source_label` = 「営業第一部」「営業第二部」「営業第三部」(直轄)「営業第三部第一課」「営業第三部第二課」

**`suna_sl_imports`**（取込1回＝ファイル1つ）
`id, company_id, format('client_sales_v1'), original_filename, file_sha256, status(completed/failed), imported_by(通常DB user_id), imported_at, year_min, year_max, row_count(得意先×年), changed_count, added_count, unchanged_count, replace_years(json), warnings(json), timestamps`／index(company_id, imported_at)

**`suna_sl_facts`**（売上の事実。1行=得意先×年×月。登録済みの月だけ行がある）
`id, company_id, client_key(正規化キー), client_name(表示名), sales_year(smallint,暦年), sales_month(tinyint), department_key(部), section_key(課。第三部の課/直轄、それ以外null), amount(decimal(15,2)。円未満の端数を持てるように), order_count(unsigned int), import_id(最後に書いた取込), timestamps`
unique(company_id, client_key, sales_year, sales_month)／index(company_id, sales_year, sales_month)／index(company_id, department_key, section_key)
**拡張**: 将来の次元（商品分類・担当者・案件 等）は、nullable な列の追加、または `suna_sl_facts` と同形の別 fact テーブル（`suna_sl_detail_*`）で足す。形式ごとの取込は reader の差し替えで対応

**`suna_sl_import_changes`**（取込ごとの変更ログ。差分の履歴表示用。変更のあった行だけ）
`id, company_id, import_id, client_key, client_name, sales_year, sales_month(null=担当部門の変更), kind(added/changed), field(amount/order_count/department), old_value, new_value`／index(company_id, import_id)

**`suna_sl_audit_logs`**（`company_id` つきの監査ログ。取込・閲覧許可の変更・Excel出力）
`id, company_id, user_id, action, target_type, target_id, context(json), created_at`

### 5.2 通常DB
**`suna_sl_report_permissions`**: `id, user_id(unique), enabled, can_import, granted_by, granted_at, timestamps`（`portfolio_permissions` と同形。`can_import` = 取込もできる）

### 5.3 会社分離の担保
- 全 Model に `ScopedToCompany` トレイト: 現在の会社（`ResolvesContextCompany` 相当をサービスが `SunaCompanyContext` に設定）が未設定なら**例外**。`withoutGlobalScopes()` はテスト・保守コマンド以外で使用禁止
- 会社は **サンエー印刷（company_type='general' かつ SuperAdmin 会社でない）**のみ許可。サン・ブレーン（`sunbrain`）の会社コンテキストでは 403
- 自動テスト: (a) 2社分のデータを入れ、クエリ・API・集計が他社の行を返さない (b) 会社未設定で Model を使うと例外 (c) サン・ブレーン所属ユーザーは全ルートで 403 (d) 既存の `sales_*` テーブルに触れない（スキーマ・行数不変）

## 6. 取込設計（サン・ブレーン売上取込・経費取込の流用）

流れ: **アップロード → 解析・検証 → 差分プレビュー → 確定**（SB売上取込の preview/confirm と同じ2段階。経費取込の版・差分の考え方を流用）

1. アップロード（.xlsx、サイズ上限。Shift-JIS等のCSVは対象外）。ファイルは private ディスクの一時領域に置き、**確定または破棄で必ず削除**（保存しない）
2. `ClientSalesV1Reader` が解析（§4）。エラー（未登録の部門ラベル・重複・形式不正）は確定不可、警告は確認して進める
3. **差分プレビュー**: 現在のデータと突き合わせ、**追加・更新・変更なし**の件数、金額/件数が変わる行（得意先・年・月の旧→新）、担当部門が変わる行を一覧
4. 確定: **得意先×年の行単位で upsert**。ファイルにある得意先×年の行は、その行の内容で更新（**ファイルで空欄になった月は削除**）。ファイルに無い得意先×年の行は残す。オプション「この年はファイルの内容で入れ替える」（既定OFF。ONの年は、その年のファイルに無い行を削除）。`suna_sl_imports` と `suna_sl_import_changes` を記録（トランザクション）
5. 同一内容（sha256）の再取込は警告（強制で続行可）
6. 取込履歴: 取込ごとの件数・ファイル名・取込者・日時、変更ログから「何が変わったか」を表示（経費取込の差分表示と同じ見せ方）
7. 取込できる人: 閲覧許可とは別の `can_import` スイッチ（許可設定画面に並べる）。SuperAdmin は常に可

## 7. 権限・メニュー設計

- **許可設定画面**（Admin エリア。SuperAdmin も開ける）: ポートフォリオ「利用メンバー設定」（`PortfolioPermissionController` / `Pages/Portfolio/Permissions.vue` / `MemberList`）と同形。
  対象=現在の会社（サンエー印刷）の全ロールのユーザー。部署・区分（雇用区分）・担当のチップに加え、**役職のチップ**（部長クラスを選びやすく）。「表示中をすべて ON/OFF」、スイッチ（閲覧 / 取込）を動かして「保存する」でまとめて保存。並びは 雇用区分 → 役職 → 氏名。変更のない行は触らない
- 既定は**全員OFF（Admin も OFF。自分に許可を付けられる）**。**SuperAdmin は常に利用可**（開発・確認用）
- **ロール行**（`AppLayout.vue` の一般会社ブロック）: 「経理」の後・「ユーザー」の前に「営業」ボタン。表示条件=`auth.salesReportAccess`（許可ON、または SuperAdmin）。スマホメニューにも追加。サン・ブレーンのマークアップは変えない
- 共有プロップ `auth.salesReportAccess` / `auth.salesReportCanImport`（`HandleInertiaRequests`、`general` のときだけ計算）
- ルート保護: ミドルウェア `suna_sales_report`（`company_type:general`＋許可ON。SuperAdmin は通過）。URL直打ちでも許可の無い人は403
- 「営業」ボタンの遷移先: 売上レポートのトップ（データ登録状況）

## 8. 画面・ルート設計

- URL: `/suna/sales/report/...`、ルート名 `suna.sales.report.*`（営業は専用エリア。clerk 接頭辞は使わない）
- レイアウト: 売上分析と同じ独立レイアウト `Components/SunA/Sales/ReportShell.vue`（AppLayout を使わない／`SuperAdminContextSwitcher` 付き／ナビタブ／「通常メニューへ」）。サン・ブレーンの `SalesAnalysisShell` は変更しない
- ナビタブ（段階ごとに追加）: 概要・データ登録状況・年次分析・同月比較・得意先分析・部門比較・左右比較・月次分析・設定・取込（取込は `can_import` のみ）

## 9. 段階別の内容

**段階1 基盤**: 権限（許可設定画面・ミドルウェア・共有プロップ）／ロール行の「営業」／`suna_sl_*` テーブル・Model・`ScopedToCompany`・分離/AI ガードのテスト／部門マスタ初期化／`ClientSalesV1Reader`／取込（プレビュー・確定・行単位 upsert・入れ替えオプション・変更ログ・履歴）／データ登録状況（年×月の登録状況・最終実績月・部門別件数）／ダミーデータ作成コマンド（ローカル専用）
**段階2 中核の分析**: 年次分析（年のKPI・前年比、月別推移、部・課別、得意先ランキング、新規/終了/増減）／同月比較（同じ月を年どうしで。未登録月は除外）／得意先分析（得意先ごとの年別・月別推移、担当部門の履歴）。サン・ブレーンの `PeriodNavigator` / `RankingPanel` / `ShareCompositionBar` / `useSalesChart` 等を流用（コピーではなく、共通部品はそのまま import。変更が要る場合は SunA 側にラッパーを作り、元は変えない）
**段階3 拡張**: 部門比較（部・課・直轄の年推移と構成比）／左右比較／月次分析（平均受注単価=売上÷件数）／得意先の名寄せ設定／Excel出力／注目ポイント（大きく増減した得意先・新規・休眠）

各段階の最後に**ダミーデータで動作確認 → ユーザー確認 → 次へ**。本番デプロイは段階ごと（さくら手順は `DEPLOY_SAKURA.md`。売上DBのマイグレーションは `migrate --force`、サン・ブレーンに影響しないことを確認）。

## 10. AI が参照しない設計

現状: アプリ内AI（`Bot/ChatBot.vue`・`BotController`・`SummarizeConversationJob`）は `ai_*` の会話テーブルだけを読み、売上DB・業務テーブル・画面の内容は渡していない。ファイル解析（`useFileAnalyzer`）はPDFの寸法判定でAI非使用。
追加の防御:
1. **自動テスト（ガード）**: AI関連コード（`Bot`・`AiSetting`・`SummarizeConversationJob`・`AiHistoryConsolidator`・`config/ai_*`）が `App\Models\SunA\Sales` / `suna_sl_` / `connection('sales')` を参照したら失敗する
2. 売上レポートの画面・APIの応答を、AIの入力（会話・要約・プロンプト）に含める経路を作らない（ページ文脈をAIへ渡す仕組みは現状無し。今後も作らない）
3. 取込Excelは**保存しない**（確定/破棄で削除）。`storage/app/public` や添付（`AttachmentService`）の経路には置かない
4. 監査ログ・エラーログに、得意先名・金額などの内容を出さない（件数・IDのみ）
5. 開発では**ダミーデータのみ**。Claude/Codex が本番の売上レコードを照会しない（構造の確認のみ可）。`★…得意先別.xlsx` は `.gitignore` に追加し、AIに読ませない

## 11. 変更ファイル一覧（段階1。段階2・3は着手時に追記）

| 種別 | ファイル | 内容 |
|---|---|---|
| 新規 | `database/migrations/*_create_suna_sl_*`（売上DB 4本＋通常DB 1本） | §5 |
| 新規 | `app/Models/SunA/Sales/{Department,Import,Fact,ImportChange,AuditLog,ReportPermission}.php`、`Concerns/ScopedToCompany.php` | Model・分離トレイト |
| 新規 | `app/Services/SunA/Sales/{ClientSalesV1Reader,ImportService,ImportDiffService,RegistrationStatusService,DepartmentSeeder,SunaCompanyContext}.php` | 取込・差分・登録状況 |
| 新規 | `app/Http/Controllers/SunA/Sales/{ReportPermissionController,ImportController,RegistrationStatusController}.php` | 許可設定・取込・登録状況 |
| 新規 | `app/Http/Middleware/SunASalesReportAccess.php`、`bootstrap/app.php`（エイリアス） | ルート保護 |
| 変更 | `app/Http/Middleware/HandleInertiaRequests.php` | `auth.salesReportAccess` / `salesReportCanImport` |
| 変更 | `routes/suna.php`（＋Admin エリアの許可設定ルート）、`resources/js/ziggy.js` | ルート |
| 変更 | `resources/js/layouts/AppLayout.vue` | ロール行・スマホメニューに「営業」（general ガード内のみ） |
| 新規 | `resources/js/Pages/SunA/Sales/{Permissions,Import,ImportHistory,RegistrationStatus}.vue`、`Components/SunA/Sales/ReportShell.vue` | 画面 |
| 新規 | `tests/Feature/SunA/Sales/*`（分離・権限・取込・AIガード） | §5.3・§10 |
| 変更 | `.gitignore` | `★*得意先別*.xlsx` を追加 |
| 変更 | `database/seeders/ChangelogSeeder.php` | 段階ごとの修正ログ |

## 12. リスクと注意

- **Excelの誤コミット**（得意先名入り）→ `.gitignore` を最初に（MANAGER 1-0）
- **サン・ブレーンへの影響**: AppLayout の変更は general ガード内のみ。許可設定・共有プロップも general 限定。`sales_*` テーブルは触らない
- **会社分離の漏れ**: fail-closed＋テストで担保。Controller は `ResolvesContextCompany` で会社を解決
- **部門ラベルの増減**: 新しい部門名が出たら取込が止まる（設定画面で追加）。意図的な安全策
- **行単位 upsert は削除しない**: ファイルから消した得意先は残る。消したいときは「この年を入れ替える」または個別削除（段階3で検討）
- **形式の変化**: reader を形式ごとに作る。形式の判定はヘッダー行で行い、不明な形式は取込を止める
- **本番反映**: 売上DB（`silverlamb759_sales`）への migrate。事前に `migrate:status` で未適用を確認（構造確認のみ・レコードは読まない）

## 13. 未決事項（着手前に確認）

| ID | 内容 | 既定案 |
|---|---|---|
| U-1 | **取込できる人**（✅ 2026-11-10 確定） | 閲覧許可とは別の `can_import` スイッチ。SuperAdmin は常に可 |
| U-2 | 画面での年の表記 | 「2024年」（期=暦年）。Excel の「2024年度」は取込時に暦年へ |
| U-3 | 担当部門の履歴の見せ方（得意先分析） | 年ごとの所属を時系列表で表示 |
| U-4 | 売上レポート画面のユーザー名・IP等の閲覧ログ | 取込・許可変更・Excel出力のみ記録（閲覧は記録しない）。要望があれば追加 |

---

## 15. 段階2（中核の分析）の設計（2026-11-11 質疑で確定）

### 15.1 確定事項（ユーザーとの質疑）

| # | 項目 | 確定内容 |
|---|---|---|
| S2-Q1 | 部門ごとの閲覧制限 | **しない**。許可された人は全部門を見られる（段階1のまま）。部門を絞る必要が出たら、あとから許可設定に足す |
| S2-Q2 | 当年が途中の年の前年比 | **登録済みの月だけを、前年の同じ月と比べる**。画面には「1〜9月累計」のように期間を明示する。通年との比較は出さない（必要になれば通年の欄を足す） |
| S2-Q3 | 新規・終了の判定 | 前年の**同じ期間**の売上が0円（未登録含む）で今期間が0円超 = **新規**／前年同期間に売上があり今期間が0円（未登録含む）= **終了**。**データの最初の年（いまは2023年）は判定を出さない**（2023年より前を取り込めば、2023年も判定できる） |
| S2-Q4 | 部門の絞り込み | 画面上部に「全部門／第一部／第二部／第三部／第三部 第一課／第二課／直轄」。「第三部」を選ぶと課と直轄をまとめる。**年ごとの担当部門**で集計する（担当が変わった得意先は、その年の部門に計上） |

### 15.2 画面（独立レイアウト `ReportShell`。ナビタブの「分析」グループに追加）

| 画面 | URL | 内容 |
|---|---|---|
| 年次分析 | `/suna/sales/report/annual` | 期間ナビ（部門・年）。KPI（売上・受注件数・平均受注単価・取引社数。それぞれ前年同期間比）／月別売上グラフ（当年と前年。重ねる年数 2/3/5）／部・課別の表と構成比／得意先ランキング（売上順・増加順・減少順・新規・終了。差額と増減率、ページ送り・検索） |
| 同月比較 | `/suna/sales/report/same-month` | 月を選び、同じ月を年どうしで比べる（登録のある年だけ。未登録の月は除外）。棒グラフ＋表、部門で絞り込み |
| 得意先分析 | `/suna/sales/report/client` | 得意先を検索して選ぶ。年別・月別の推移、担当部門の履歴（年ごとの所属を時系列表で表示） |

- 期間ナビ・ランキング・構成比バー・グラフ補助は、サン・ブレーンの `PeriodNavigator` / `RankingPanel` / `ShareCompositionBar` / `useSalesChart` を**そのまま import**（部品は変更しない。合わなければ SunA 側にラッパーを作る）
- 金額は円単位の整数、年の表記は「2024年」（暦年）。「最終実績月」は段階1のデータ登録状況と同じ定義を使う

### 15.3 サーバー側（SunA 配置ルールに従う）

- `app/Services/SunA/Sales/Analysis/`: `PeriodResolver`（最終実績月・比較できる月の決定、途中の年の扱い）／`AnnualAnalysisService`／`SameMonthService`／`ClientAnalysisService`／共通の集計クエリ（`suna_sl_facts` だけを読む。会社の絞り込みは既存の `ScopedToCompany`＝fail-closed）
- `app/Http/Controllers/SunA/Sales/`: `AnnualAnalysisController` / `SameMonthController` / `ClientAnalysisController`（画面の表示と、グラフ・ランキング用のJSON API）
- `routes/suna.php`: 既存の `suna_sales_report:view` グループに追加。ルート名 `suna.sales.report.annual*` など
- AI は参照しない（既存のガードテストの対象に新しいディレクトリが入ること）。取込Excelは保存しない（変更なし）。ログに得意先名・金額を出さない

### 15.4 テスト

- 集計の数値（ダミーデータで手計算と一致）／途中の年の前年同期間比／新規・終了の判定（最初の年は判定なし）／担当部門が年で変わる得意先／部門の絞り込み（第三部＝課＋直轄）
- 会社分離（他社のデータが混ざらない）／許可の無い人は403／AI ガード

---

## 16. 段階3-a「取込の取り消し」の設計（2026-11-11 質疑で確定）

### 16.1 確定事項（ユーザーとの質疑）

| # | 項目 | 確定内容 |
|---|---|---|
| S3a-Q1 | 取り消しの範囲 | **直近の取込だけ**、完全に元に戻せる。さらに前の取込を戻したいときは、新しい方から順に取り消す |
| S3a-Q2 | 個別削除の画面 | **作らない**。「取り消し」と、取込時の「この年を入れ替える」で足りる（必要になればあとから足す） |

### 16.2 設計

- **取り消せる条件**: ①その会社の、取り消されていない取込のうち**最新**であること ②**変更前の行の保存（スナップショット）がある**こと。
  この機能より前の取込（実データの最初の取込など）は、スナップショットが無いので、**変更ログが「追加」だけ**（変更・削除・担当部門の変更が1件も無い）のときに限り取り消せる（追加した行を消すだけで完全に戻るため）
- **スナップショット**: 取込の確定時に、**変更される行・削除される行**の変更前の姿（得意先・年・月・担当部門・金額・受注件数）を `suna_sl_import_snapshots` に保存する（追加される行は不要）。**取り消すまで残す**（新しい方から順に取り消せるようにするため。取り消した取込のぶんは削除する。保存するのは変更・削除された行だけ）。※当初は「最新の取込のぶんだけ持つ」案だったが、「新しい方から順に取り消す」を実現するため、実装時に変更した（2026-11-11）
- **取り消しの処理**（1つのトランザクション。最新であることを再確認してから実行）:
  1. 追加された行 = 変更ログの `kind='added'` の（得意先・年・月）を削除する。**`import_id` では特定しない**（更新された行も `import_id` が新しい取込に書き換わるため）
  2. 変更された行 = スナップショットから元の値（金額・受注件数・担当部門・得意先名）に戻す
  3. 削除された行（空欄にした月・「この年を入れ替える」で消えた行）= スナップショットから復元する
  4. 取込を `status='undone'`（取消済み）にし、取消日時・取消者を記録する。変更ログ・件数は履歴として残す
  5. 監査ログに記録（件数のみ。得意先名・金額は入れない）
- **誰が**: 取込できる人（`suna_sales_report:import`）。SuperAdmin は常に可
- **画面**: 取込履歴の**最新の1件**に「この取込を取り消す」ボタン（確認ダイアログに「追加N行を削除・変更N行を元に戻す・削除N行を復元」）。取消済みの取込は「取消済み」と表示。取り消せない取込には、理由（最新ではない／元の姿が保存されていない）を表示
- **データ登録状況・分析**: 取消済みの取込は、データには反映されない（行が戻るため）。取込履歴の数字は、取り消した記録として残る
- **DB**: 売上DB（`sales` 接続）に `suna_sl_import_snapshots`（company_id 必須・`ScopedToCompany`）を新設。`suna_sl_imports` に `undone_at` / `undone_by`（null可）を追加。**既存の列・データは変更しない**（追加のみ）
- **AI は参照しない**: 既存のガードの対象（`App\Models\SunA\Sales`・`suna_sl_`）に含まれる

### 16.3 ファイル（予定）

| 種別 | ファイル |
|---|---|
| migration | `2026_11_11_2xxxxx_create_suna_sl_import_snapshots_table.php` / `…_add_undo_columns_to_suna_sl_imports_table.php`（売上DB） |
| Model | `app/Models/SunA/Sales/ImportSnapshot.php`、`Import.php`（取消の列・判定） |
| Service | `SunaSalesImportService`（確定時にスナップショットを保存し、古いものを削除）／新 `ImportUndoService`（取り消しの判定と実行） |
| Controller / Route | `ImportController@undo`（`POST suna/sales/report/api/history/{import}/undo`、`suna_sales_report:import`） |
| Vue | `Pages/SunA/Sales/ImportHistory.vue`（ボタン・確認ダイアログ・取消済み表示） |
| Test | 追加・変更・削除・担当部門の変更・年の入れ替えを取り消して、元と完全に同じになる／最新以外は不可／二重取り消し不可／スナップショットなしは追加のみなら可（変更があれば不可）／権限／会社分離／監査ログに名前・金額が出ない |

---

## 17. 段階3-e「得意先の名寄せ設定」の設計（2026-11-11 質疑で確定）

### 17.1 確定事項（ユーザーとの質疑）

| # | 項目 | 確定内容 |
|---|---|---|
| S3e-Q1 | 分析への反映 | **設定したら、常に統合して集計する**。画面にON/OFFは付けない。戻すときは名寄せ設定でグループを解除する |
| S3e-Q2 | 統合候補の見つけ方 | **法人格の表記を除いて一致するもの**を候補にする（「株式会社」「（株）」「㈱」「有限会社」「（有）」「（学）」「学校法人」「（一財）」「一般財団法人」など。名前の前後だけ除く。括弧内の部署名などが違う名称は勝手に候補にしない）。確定は必ず人が行う |
| S3e-Q3 | 設定できる人 | **取込できる人**（`suna_sales_report:import`。SuperAdmin は常に可）。閲覧だけの人は、統合された結果を見る |
| S3e-Q4 | 変更の記録 | 誰がいつ、どの得意先を統合・解除したかを記録する（得意先名は記録に含める）。**監査ログには件数のみ**（得意先名・金額は入れない） |

### 17.2 設計

- **データ**（売上DB `sales` 接続。全テーブル `company_id` 必須・`ScopedToCompany`）:
  - `suna_sl_client_groups`: id, company_id, name（統合後の表示名）, timestamps
  - `suna_sl_client_group_members`: id, company_id, group_id, client_key（売上の行の `client_key`。**会社内で1つの得意先は1つのグループにだけ所属**: unique(company_id, client_key)）, client_name（統合時の表示名。履歴・画面用）, timestamps
  - `suna_sl_client_group_events`: 変更の記録（company_id, user_id, action = create/rename/add/remove/dissolve, group_id, group_name, client_key, client_name, created_at）
  - **売上の行（`suna_sl_facts`）は変更しない**。取込・取り消しは今のまま `client_key` で動く。統合は集計時に重ねる
- **集計への反映**: 分析の集計では「実効キー」で得意先を数える。実効キー = 所属グループがあれば `g:<グループID>`、なければ元の `client_key`。実効名 = グループ名（なければ得意先名）。対象: 年次分析（取引社数・得意先ランキング・部門別の社数）／同月比較（取引社数）／得意先分析（検索・詳細）。**データ登録状況の件数は元のキーのまま**（登録状況は「取り込んだ行」の状況のため）。会社の一致を結合条件に含める（他社のグループが混ざらない）
- **得意先分析**: 検索結果はグループを1件として出し（グループ名・メンバー名のどちらでも検索可）、個々のメンバーは別に出さない。詳細は、メンバー全員の行を合算（同じ年・月に複数メンバーの行があれば合計）。担当部門は年ごとに、メンバーの部門を並べて表示
- **統合のルール**: グループは2社以上で作成。メンバーを外して1社になったら、グループは自動で解散（記録に残す）。すでに別のグループにいる得意先は、追加できない（先に外す）。存在しない得意先（その会社の売上に無いキー）は指定できない
- **候補の出し方**（`ClientGroupCandidates`）: 得意先名を正規化（全角半角・空白・括弧幅・`㈱`などの1文字の法人格）→ 名前の前後にある法人格の語を取り除く → 同じ名前になる、未所属の得意先が2社以上あるまとまりを候補にする。除いた名前が2文字未満のものは候補にしない。法人格の語の一覧は1か所（定数）にまとめ、後から追加できる
- **画面** `/suna/sales/report/client-groups`（独立レイアウト。ナビの「設定・取込」グループに「名寄せ」を追加。表示は閲覧できる人も可、変更は取込できる人のみ）:
  1. 統合の候補（まとまりごとに、得意先名・累計売上・直近の年。「統合する」→ グループ名を確認して作成。既定のグループ名は累計売上が最大の名前）
  2. 設定済みのグループ（名前の変更・メンバーの追加（検索して選ぶ）・メンバーの解除・グループの解散）
  3. 手動で作る（得意先を検索して複数選び、名前を付ける）
  4. 変更の履歴
- **ルート**（`routes/suna.php`）: 閲覧（`:view`）= 画面・データ取得／変更（`:import`）= グループの作成・名前変更・メンバー追加/解除・解散
- **AI は参照しない**（既存のガード）。監査ログは件数のみ

### 17.3 ファイル（予定）

| 種別 | ファイル |
|---|---|
| migration（売上DB） | `suna_sl_client_groups` / `suna_sl_client_group_members` / `suna_sl_client_group_events` |
| Model | `ClientGroup` / `ClientGroupMember` / `ClientGroupEvent` |
| Service | `ClientGroupService`（作成・変更・解散・履歴）／`ClientGroupCandidates`（候補）／`Analysis/EffectiveClient`（集計の実効キーの結合）。`Analysis/{Annual,SameMonth,ClientAnalysis}Service` を実効キーに対応 |
| Controller | `ClientGroupController` |
| Vue | `Pages/SunA/Sales/ClientGroups.vue`、`ReportNavigationTabs.vue`（タブ追加） |
| Test | 統合した集計が合算される／戻すと元に戻る／取引社数・ランキング・同月比較・得意先分析への反映／候補の出し方（法人格の前後・括弧内の部署名は候補にしない）／1社所属の制約・自動解散／権限（閲覧のみは変更不可）／会社分離／履歴と監査ログ |

---

## 18. 段階3-b/c「部門比較」「左右比較」の設計（2026-11-12 質疑で確定）

### 18.1 確定事項（ユーザーとの質疑）

| # | 項目 | 確定内容 |
|---|---|---|
| S3b-Q1 | 画面の作り方 | **部門比較**と、**左右比較（月次の見方も兼ねる）**の2画面。**月次分析の別画面は作らない**（前月比・前年同月比・動いた得意先は左右比較でできる） |
| S3b-Q2 | 部門比較の途中の年 | 既定は**「同じ月まで」に揃える**（最新年の登録済みの月に、全ての年を揃えて集計。画面に「各年 1〜9月累計」と明示）。切り替えで**「通年」**も見られる（途中の年は「途中（1〜9月）」と表示） |
| S3b-Q3 | 第三部の見せ方 | **「第三部全体」の行を設け、開閉（▶）で課・直轄を見せる**。第一部・第二部と第三部全体を並べて比べられ、第三部の内訳も見られる。グラフにも「第三部を課・直轄に分けて表示」の切り替えを付ける |

### 18.2 部門比較（`/suna/sales/report/department`）

- 上部の選択: 「同じ月まで／通年」の切り替え、「第三部を課・直轄に分けて表示」（グラフ用）
- **表**: 行 = 全部門合計／営業第一部／営業第二部／**営業第三部（全体）▶（開くと 第一課・第二課・直轄）**。列 = 年ごとの売上、選んだ年の構成比（%）、前年比。途中の年・一部の月が未登録の年には印と注記
- **グラフ**: 年別の積み上げ棒（部門ごとの色分け。既定は 第一部・第二部・第三部全体の3色。切り替えで第三部を課・直轄に分ける）
- 集計は売上の行の部門（年ごとの担当部門）。名寄せの影響は受けない（金額の集計のため）。「同じ月まで」の基準は、最新年の登録済みの月

### 18.3 左右比較（`/suna/sales/report/compare`）

- **2つの期間A・Bを並べて比べる**。モード: 「年と年」／「月と月」。部門の絞り込みは、年次分析と同じ（全部門／各部／課・直轄）
- 近道ボタン（月モード）: 「前月と比べる」「前年の同じ月と比べる」。既定は、Aが比べる側、Bが最終実績月
- 「年と年」は、**両方の年に登録のある月だけ**を集計して比べる（片方が途中の年でも公平。画面に「両方の年に登録のある 1〜9月の累計」と明示）。共通の月が無ければ、その旨を表示
- 「月と月」は、各期間（年・月）に登録が無ければ、「未登録」と表示して比べない
- 表示: KPI（売上・受注件数・平均受注単価・取引社数。A・B・差・増減率）／部門別（Aと B。第三部は開閉）／得意先別（Bの金額の多い順に上位15社＋その他。A・B・差・増減率、新規・終了の印）。得意先は**名寄せ後**で数える

### 18.4 サーバー・ファイル（予定）

| 種別 | ファイル |
|---|---|
| Service | `Analysis/DepartmentComparisonService` ／ `Analysis/CompareService`（`PeriodResolver`・`DepartmentFilter`・`EffectiveClient` を再利用） |
| Controller | `DepartmentComparisonController` ／ `CompareController`（画面＋JSON API。`suna_sales_report:view`） |
| Route | `suna.sales.report.department` / `.api.department.summary` / `.compare` / `.api.compare.summary` |
| Vue | `Pages/SunA/Sales/Department.vue` / `Compare.vue`、`ReportNavigationTabs.vue`（「分析」グループに「部門比較」「左右比較」を追加） |
| Test | 部門ごとの金額・同じ月まで／通年・途中の年の印・第三部全体＝課＋直轄・共通の月だけの比較・月と月の未登録・得意先の上位15社＋その他・名寄せの反映・権限・会社分離 |

---

## 19. 段階3-f「Excel出力」の設計（2026-11-12 質疑で確定）

### 19.1 確定事項（ユーザーとの質疑）

| # | 項目 | 確定内容 |
|---|---|---|
| S3f-Q1 | 出力の範囲 | **見ている画面の内容を、そのまま出力する**（元データの出力は作らない）。対象: 年次分析・同月比較・部門比較・左右比較・得意先分析。いま選んでいる条件（年・月・部門・期間・得意先）がそのまま反映される |
| S3f-Q2 | 出力できる人 | **売上レポートを閲覧できる人は全員**（画面で見られる数字を、そのまま持ち出せる）。出力のたびに監査ログに記録する |
| — | 前提（異論なし） | 1行目にタイトルと条件・出力日時、その下に表。金額は数値のセル（円単位の整数・桁区切りの書式）。ファイル名は画面と条件が分かる名前。名寄せは画面と同じ（統合した状態） |

### 19.2 設計

- **画面の数字と同じ元から作る**: 各画面の集計サービス（`AnnualAnalysisService` など）の結果をそのままExcelにする（別の集計を書かない。画面と数字が食い違わない）
- **出力の中身**
  - 年次分析: 「サマリー」（KPI・前年同期間・差・増減率）／「月別売上」（年×月。未登録は空欄）／「部門別」（部・課。第三部は全体＋内訳）／「得意先別」（**全件**。当期間・前年同期間・差・増減率・構成比・新規/終了/継続）
  - 同月比較: 「年別」／「部門別×年」
  - 部門比較: 「部門別の推移」（金額・構成比・前年比。途中の年の印と、集計の期間を明記）
  - 左右比較: 「サマリー」（A・B・差・増減率）／「部門別」／「得意先別」（上位15社＋その他）／「終了した得意先」
  - 得意先分析: 「年別」／「月別」／「担当部門の履歴」（名寄せしたグループは、まとめている得意先名も）
- **体裁**: 見出しは太字・色付き、列幅を整える、先頭行を固定、金額は `#,##0`、増減率は小数1桁。部門の表は階層をインデントで表す
- **安全**: 文字は必ず「文字列」として書き込む（得意先名が `=` や `+` で始まっても、Excelの数式として実行されない）。ファイルはサーバーに保存せず、その場で作ってダウンロードさせる
- **記録**: 出力のたびに監査ログ（`export`）に、**画面名と行数だけ**を残す（得意先名・金額・条件の内容は入れない）
- **ルート**: `suna.sales.report.export.{annual|same_month|department|compare|client}`（`GET`。画面のAPIと同じ条件のクエリ。`suna_sales_report:view`）。画面の右上（`ReportShell` の `actions`）に「Excel出力」ボタンを置く
- **ファイル名**: 例 `年次分析_2026年_全部門_20261112.xlsx`
- **AI は参照しない**: 既存のガードの対象（`App\Models\SunA\Sales`・`suna_sl_`）に含まれる。出力したファイルは保存・送信しない

### 19.3 ファイル（予定）

| 種別 | ファイル |
|---|---|
| Service | `Export/ReportWorkbook`（表を書く共通部品）／`Export/ReportExportService`（画面ごとの出力）。`Analysis/AnnualAnalysisService` に、得意先の全件を返す `clientRows` を切り出す（画面の動作は同じ） |
| Controller | `ReportExportController`（5つの出力＋監査ログ） |
| Vue | 5つの分析画面に「Excel出力」ボタン |
| Test | 各出力が xlsx として返る／中身の数字が画面と一致／名寄せの反映／数式注入の無害化（`=1+1` が文字のまま）／監査ログに名前・金額が出ない／権限（許可なしは403）／不正な条件は422／会社分離 |

## 20. 段階3-6「注目ポイント」の設計（2026-11-13 質疑で確定）

### 20.1 確定事項（ユーザーとの質疑）

| # | 項目 | 確定内容 |
|---|---|---|
| S36-Q1 | 置き場所 | **独立した「注目ポイント」タブ**（分析タブに追加。年次分析・同月比較・得意先分析・部門比較・左右比較の並びに加える） |
| S36-Q2 | 大きく増減の決め方 | **前年との差額の大きい順に、増加の上位10社・減少の上位10社**（基準値は設けない。率だけで小さな得意先が上に来ない） |
| S36-Q3 | 休眠の定義 | **直近の登録月から数えて、N か月間売上がなく、その前の12か月には売上があった得意先**。N は画面で 3・6・12 か月から選ぶ。**初期値は6か月**（印刷は季節の単発仕事があるので、画面で12か月に切り替えて見られるようにする） |
| — | 前提（異論なし・設計案） | 新規＝年次分析と同じ（前年に売上がなく、今年の登録済みの月に売上がある）。対象の年・部門は年次分析と同じ選び方。名寄せは常に反映。得意先名から得意先分析へ移動できる |

### 20.2 設計

- **画面**: 上に年と部門の選択（年次分析の `PeriodBar` を流用）と、休眠の期間（3／6／12か月）。下に4つの一覧を並べる。
  1. **大きく増えた得意先**（差額の上位10社）
  2. **大きく減った得意先**（差額の上位10社）
  3. **新規の得意先**（今年の売上の大きい順。件数が多いときは上位と総数）
  4. **休眠の得意先**（休眠になる前の12か月の売上が大きい順。最後に売上があった月も表示）
- **増減・新規**: `AnnualAnalysisService::clientRows()` の結果（`status`・`diff`・`rate`）をそのまま使う（年次分析と数字が一致する）。前年のない最初の年は、比較できない旨を表示する。
- **休眠**: 新サービス `Analysis/AttentionService`。直近の登録月 L を基準に、L の直近 N か月に売上がなく、その前の12か月に売上があった得意先を、名寄せ後のキーで抽出する。部門の絞り込みは、その前12か月に計上された部門で判定する。データが足りない（登録月が N＋12 か月に満たない）ときは、足りない旨のメッセージを出す。
- **ルート**: `suna.sales.report.attention`（画面）／`api.attention.summary`（`year`・`dept`・`dormant_months`）。`suna_sales_report:view`、`company_type:general`。Excel出力は §19 の方式で `export.attention` を追加（閲覧できる人は全員）。
- **AI は参照しない**／**サン・ブレーン不変**（既存ガードの対象）。新しいテーブルは無し（マイグレーションなし）。

### 20.3 ファイル（予定）

| 種別 | ファイル |
|---|---|
| Service | `Analysis/AttentionService`（休眠の抽出・4つの一覧の組み立て）／`Export/ReportExportService` に `attention()` を追加 |
| Controller | `AttentionController`（画面＋API）／`ReportExportController` に `attention` を追加 |
| Vue | `Pages/SunA/Sales/Attention.vue`／`ReportNavigationTabs.vue` に「注目ポイント」を追加 |
| Test | 増加・減少の上位10社の順序と数字が年次分析と一致／新規／休眠（3・6・12か月・前12か月に売上なしは対象外・名寄せ・部門絞り込み・データ不足）／権限／他社分離／Excel出力 |
