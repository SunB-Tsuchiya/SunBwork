# EXTBOARD1_PROMPT.md — 新セッション開始用プロンプト

以下を新しいセッションの最初にそのまま貼り付けて使用すること。

---

```
在籍ボード外部公開URL（EXTBOARD）を継続します。
まず z_instructions/EXTBOARD_PLAN1.md と EXTBOARD_MANAGER1.md を読んでください。
（CLAUDE.md の作業ルールも守ること）

## 目的
サン・ブレーン以外（親会社 suna.co.jp の営業など）が、在籍ボードを手軽に確認できる外部URLを作る。

## 絶対原則
既存の社内ボード（IrukaBoard.vue / UserPresenceController）・認証・権限には触れない。
外部用は別ルート・別テーブル・別コントローラー・別 Vue。外部の人は users に作らない。読み取り専用。

## 確定仕様（要約）
- 対象: サン・ブレーン（company_type = 'sunbrain'）のみ。URL 1本
- 表示項目は現状のボードと同じ（氏名・部署・ステータス・コメント・最終更新）。コメント欄はそのまま表示
- 認証: メール6桁コード（10分有効・5回失敗で無効）。許可は suna.co.jp ドメイン一括
- 初回のみ認証。以降はブラウザ記憶（HttpOnly クッキー、使うたびに延びる 90 日）
- SuperAdmin 管理画面で ON/OFF・ドメイン・有効日数・全端末一括失効・閲覧者一覧
- 許可外ドメインでも応答は同一（列挙対策）。返却 JSON は id/name/department/status/comment/updated_at のみ

## 現状
設計完了（Phase 0）。実装は未着手。ユーザーの確認後に Phase 1 から着手する。

## 注意
- さくらでは XSRF-TOKEN クッキーが発行されない。CSRF は meta tag の csrf-token を使う
- クッキーのパスは /members 配下で有効になること。ナビは route() を使う
- 新規ページ作成前に CONSOLIDATED_01_layout_and_ui.md を確認（外部画面は AppLayout を使えない）
- 日付は JST 前提（UTC/JST 混在ルール参照）。updated_at の表示整形は社内ボードと同じ方式に合わせる
- Vue/JS 変更後は npm run build。ブラウザ確認はユーザーが行う
- さくらデプロイは DEPLOY_SAKURA.md と VITE_APP_BASE_PATH 手順を厳守。migrate は --force。SSH は事前にコマンドを提示して確認を取る
- 完了後: ChangelogSeeder 追記・実行、CONSOLIDATED_09 更新、3ファイルを archived/ へ移動
```
