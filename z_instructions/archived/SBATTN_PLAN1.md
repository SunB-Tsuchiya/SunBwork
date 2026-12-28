# SBATTN_PLAN1.md — サン・ブレーン売上分析「注目ポイント」設計書 v1

作成: 2026-11-14 / ステータス: **設計の確認待ち**（質疑は完了。実装は確認後）
関連: `SBATTN_MANAGER1.md`（進捗・判断ログ）/ `SBATTN1_PROMPT.md`（新セッション用）/ `SALES_ANALYSIS_PLAN1.md`（サン・ブレーン売上分析）/ `archived/SUNASALES_PLAN1.md` §20（サンエー印刷の注目ポイント。定義の元）/ `COLAYOUT_MANAGER1.md` D-11

---

## 1. 目的

サン・ブレーンの売上分析に、サンエー印刷で確認済みの「注目ポイント」を入れる。**大きく増えた・減った得意先、新規の得意先、売上が止まっている（休眠）得意先**を、1 つの画面で見られるようにする。
サンエー印刷のコード（`suna_sl_*`・`SunA/Sales`）は流用できない（データの持ち方・会社分離の仕組みが別）。**定義だけを引き継ぎ**、サン・ブレーンの集計（`SalesQueryService`）の上に作る。

## 2. 確定事項（2026-11-14 ユーザーとの質疑で確定）

| # | 項目 | 確定内容 |
|---|---|---|
| B-Q1 | 対象 | **得意先だけ**。サンエー印刷と同じ 4 つの一覧（増えた／減った／新規／休眠）。商品の注目ポイントは作らない |
| B-Q2 | 得意先統合 | **他の分析画面と同じ「得意先統合」切り替え**を付ける（初期値は「しない」。統合すると、グループを 1 社にまとめた数字） |
| B-Q3 | 休眠の判定範囲 | **選んだ部署の売上だけで判定**する。「全部署」のときは、3 部署のどれにも売上がない得意先だけ |
| B-Q4 | Excel出力 | **付ける**。画面の 4 つの一覧をシートごとに出力（新規・休眠は全件）。出力できるのは売上分析を見られる人。監査ログは画面名と行数だけ |
| — | 前提（サンエー印刷で確認済みの定義を踏襲。異論があれば指摘） | 下記 §3 |

## 3. 定義（サンエー印刷と同じ）

- **対象期間**: 年次分析と同じ。選んだ年の**登録済みの月**（その年の最後の登録月まで）を、**前年の同じ月**と比べる。前年のデータがなければ、増加・減少・新規は出さない（休眠は出す）。
- **大きく増えた／減った**: 前年との差額の大きい順に**上位 10 社ずつ**（基準値は設けない）。前年も今年も売上がある得意先が対象（新規・離脱は含めない）。
- **新規**: 前年の同じ月に売上がなく、今年は売上がある得意先。今年の売上の大きい順（画面は上位 30 社、総数も表示。Excel は全件）。
- **休眠**: **直近の登録月から N か月（3／6／12。初期値 6）売上がなく、その前の 12 か月には売上があった**得意先。前の 12 か月の売上が大きい順（画面は上位 30 社、総数も表示。Excel は全件）。最後に売上があった月も表示。印刷は季節の単発仕事（カレンダー・あいさつ状など）があるので、12 か月に切り替えて見られる。
- **休眠の基準月（サン・ブレーンでの決め方）**: 部署ごとに登録済みの月が違うため、
  - 部署を 1 つ選んだとき: その部署の**最新の登録月**
  - 「全部署」のとき: 3 部署のすべてに登録がある**最新の月**（いちばん遅れている部署に合わせる。足りていない部署の月を「売上ゼロ」と誤判定しないため）
  - 判定に必要な期間（基準月から N＋12 か月さかのぼった月）が、選んだ部署（全部署ならすべての部署）の**登録の最初の月より前**にあるときは、「データが足りません」と必要な期間を表示する。
- **得意先統合**: 切り替えが ON のとき、グループを 1 社として数える（既存の `clientDisplayNameResolver` を使う）。OFF のとき、元の得意先名のまま。
- **未設定の得意先**: 既存の分析と同じ「（得意先未設定）」として数える（休眠の一覧からは除く。名前がなく対応できないため）。

## 4. 設計

### 4.1 画面・ルート

- 売上分析の「分析」グループに**「注目ポイント」タブ**を追加（`SalesAnalysisNavigationTabs.vue`。商品分析の次）。
- 画面 `Pages/SalesAnalysis/Attention.vue`: `SalesAnalysisShell`＋既存の `PeriodNavigator`（部署・年・得意先統合）＋休眠の期間（3／6／12 か月）。4 つの一覧、得意先名は得意先分析（`client_analysis`）へのリンク。右上に「Excel出力」。
- ルートは、売上分析の他の画面と同じく、`$registerSalesAnalysisRoutes` の中（`sales_analysis` ミドルウェア）に追加する。superadmin／admin／clerk の各ロールグループに複製登録される（ルート名の接頭辞は既存どおり `{role}.sales_analysis.*`）。
  - `attention`（画面）／`api.attention`（JSON。`department_key`・`year`・`consolidate_clients`・`dormant_months`）／`attention.export`（Excel）
- 権限は既存の `sales_analysis` ミドルウェア（売上分析の閲覧権限）のまま。新しい権限は作らない。

### 4.2 サーバー

- `App\Services\SalesAnalysis\SalesAttentionService`（新規）: 4 つの一覧を組み立てる。会社は `forCompany()` で設定（既存の `SalesQueryService` と同じ流儀）。
- `SalesQueryService` には、**挙動を変えない公開メソッドを 2 つ足すだけ**:
  - `clientTotalsForPeriod(deptKey, year, startMonth, endMonth, consolidate)` — 既存の private `periodOrdersGroupedByClient` を包む（得意先ごとの期間売上）。
  - `registeredRange(deptKey)` — 部署（全部署なら 3 部署）の最初／最新の登録月（`sales_active_months`）。
- 増加・減少・新規は、`annualClientPanel` と同じ元（今年と前年の同じ月の得意先別売上）から作る（年次分析と数字が一致する）。
- 休眠は、基準月から数えた 2 つの期間（止まっている N か月／その前の 12 か月）の得意先別売上を、年をまたいで年ごとに取得して合算する。
- `AttentionController`（`SalesAnalysis`）: 画面・API・Excel。`ResolvesSalesAnalysisCompany`／`ResolvesSalesAnalysisRoutePrefix` を使う。
- Excel: `SalesExportService::attentionWorkbook()`（既存の出力と同じ体裁。4 シート）。`SalesAuditLog` に `export`（target_type=`attention`）を、画面名と行数だけで残す。
- **サン・ブレーンの既存画面・既存の集計の挙動は変えない。**

### 4.3 データ・マイグレーション

新しいテーブルは無し。**マイグレーションなし**。

### 4.4 ファイル（予定）

| 種別 | ファイル |
|---|---|
| Service | `SalesAttentionService`（新規）／`SalesQueryService`（公開メソッド 2 つを追加）／`SalesExportService`（`attentionWorkbook` を追加） |
| Controller | `SalesAnalysis/AttentionController`（新規） |
| ルート | `routes/web.php`（`$registerSalesAnalysisRoutes` に 3 本）／`ziggy.js` |
| Vue | `Pages/SalesAnalysis/Attention.vue`（新規）／`SalesAnalysisNavigationTabs.vue`（タブ追加） |
| Test | `tests/Feature/SalesAnalysis/SalesAttentionTest.php`（増加・減少の順序と年次分析との一致／新規／休眠 3・6・12 か月／部署ごとの判定・全部署の基準月／統合 ON・OFF／データ不足／権限／会社分離／Excel 出力と監査ログ） |

## 5. フェーズ

| フェーズ | 内容 |
|---|---|
| 1 | サービス（`SalesAttentionService`＋`SalesQueryService` の公開メソッド）とテスト |
| 2 | コントローラー・ルート・画面・タブ・Excel 出力 |
| 3 | 全体テスト（サン・ブレーン売上分析の既存テストが変わらず通ること）・`npm run build`・ユーザーのローカル確認 |
| 4 | 本番反映（隔離 worktree・ガード付きスクリプト。マイグレーションなし）・修正ログ・`CONSOLIDATED_*.md` 更新・3 文書を `archived/` へ |

## 6. リスクと注意

- サン・ブレーンは毎日使われている本番。**既存の分析画面・集計・テストの挙動を変えない**（公開メソッドの追加と、新しい画面・ルートの追加に限る）。
- 本番の売上データは、Claude/Codex が照会しない（テストはダミーデータで行う）。
- 部署ごとに登録済みの月が違う点が、休眠の誤判定のもと。基準月とデータ不足の扱い（§3）をテストで固める。
- ziggy.js は、サンエー印刷のときと同じく、本番反映の作業場所で文字列として追記する（作り直さない）。
