# SBDIRECT1_PROMPT.md — 新セッション開始用プロンプト

サン・ブレーンの独自受注を売上分析に取り込む作業を続けます。最初に次を読んでください。

1. `CLAUDE.md`（質問は 1 つずつ。ブラウザ確認はユーザー）
2. `z_instructions/SBDIRECT_PLAN1.md`（設計・確定事項・調査結果）
3. `z_instructions/SBDIRECT_MANAGER1.md`（進捗・判断ログ）
4. `z_instructions/SALES_ANALYSIS_PLAN1.md` 2.3〜2.4 節・Phase 20

## 要点
- A（作業明細）と B（受注の一覧）を受注番号でつなぐ。**金額と月は B、部署と作業内訳は A。**
- A と B は元データとして別の表に残し、つないだ結果を既存の `sales_orders`（`order_channel=direct`）に作る。
- 部署を決められない受注は「部署未定」とし、全部署の合計にだけ入れる。
- 経由の取込・集計は変えない。
- 実ファイルは `/mnt/c/Users/W229/Documents/W229/売上ファイル/独自/`。中身（得意先名・品名・金額）は表示せず、件数と比率だけを扱う。
