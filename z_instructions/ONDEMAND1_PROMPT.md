# オンデマンド 見積・精算: 新しいセッションの始め方

次を読んでから始めてください。

1. `/home/w229/mitsumori_sa/docs/引継ぎ_オンデマンド.md`（守ること）
2. `CLAUDE.md`
3. `z_instructions/ONDEMAND_PLAN1.md`（仕様）
4. `z_instructions/ONDEMAND_MANAGER1.md`（進捗）

## 設計の要点

- SunBwork の中に、Prepress と同じ形で Ondemand メニューを作る
- 使う人: 部署の `module = 'ondemand'` の人と管理者（`company_type:sunbrain`）
- 見積 → 見積書 → 精算 → 生産システムへ手入力
- 見積の値と精算の値を別々に保存し、変更の理由（数量 / 作業 / 値引き・丸め）を残す
- 参考単価は過去の実績の中央値。幅と件数を添える。LLM は使わない

## 必ず守ること

- 実データは、依頼者がよいと言うまで開かない
- `高橋さん見積もり資料\見積ファイル\` には一切触れない
- 実データを会話、資料、Git に載せない
- 依頼者は日本語。質問は1つずつ。選択式を好む
- プッシュ、デプロイ、SSH のコマンドは、先に提示して確認する

## 作業の状態（2026-12-26）

- ブランチは `feature/ondemand`（`feature/build-untrack-20261223` から作成、未プッシュ）
- 切り替え前の `public/build` の控え: `/home/w229/sunbwork-build-backup-20261226`
- 進み具合は `ONDEMAND_MANAGER1.md`
