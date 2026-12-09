# 交通費の前月明細追加を再開する

`z_instructions/archived/TRAINS_CARRYOVER_PLAN1.md` と `z_instructions/archived/TRAINS_CARRYOVER_MANAGER1.md` を読む。申請者側の実装・対象テスト・ビルドは完了。本番反映が依頼された時点で、交通費の変更を既存の未コミット作業から分け、`z_instructions/DEPLOY_SAKURA.md` に沿って反映する。反映後の画面では、入力可能な対象月に前月初日が入力でき、前々月末日は保存できないこと、前月画面に当月への案内が出ることを確認する。
