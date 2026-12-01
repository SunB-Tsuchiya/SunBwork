# 再開: 部署の作業予定に休暇表示
AGENTS→JOB_EVALUATION_CONTROL1→DEPARTMENT_ABSENCE_PLAN1/MANAGER1→archived/CALENDAR_ABSENCE_PLAN1とMANAGER1→統合01/05を読む。基準ab3cbdb89、隔離feature/department-absence-display-20261201。ユーザーの登録済み休暇が部署予定に出ない問題。Controllerが休暇テーブルを読まない原因を確認。表示対象と会社部署を守りitemsへ読取投影、時間集計/評価へは混ぜない具体設計は確認待ち。アプリ未変更。直近本番既知1b3a24f09だが12/1本番未照合。SSHは正確コマンドの事前確認必須。既確認の交通費/休暇登録を再試験せず、TODO4条件は保留維持。

2026-12-01 利用者「go」で具体設計を承認。実装・コード検証完了、今回未配備/利用者画面未確認。同社同部署/表示対象ユーザーだけの休暇投影を既存itemsへ追加。作業計算の入力は変更せず、休暇のactual/resultはnull。有休は終日、半休/遅刻/早退は登録時刻、削除済み/別日/他社他部署/表示OFFは除外。関連回帰232件2,416断言、実Vue3スクリプト（新しいバー/詳細、既存休暇モーダル、Admin表示対象）成功、PHP3件構文・/members build・manifest887/ref1135欠落0を確認。初回回帰の1エラーは既存の継承MyJobテストに必要なworktypes表不足で、合成fixtureへ空表追加後に全件成功。実DBは未変更。
本番12/1読取は1b3a24f09/main、追跡変更なし、既知未追跡7件。今回migration不要、Seeder未実行。次の1手は固定差分の配備手順承認後に反映し、部署予定の休暇表示だけ画面確認。TODO繰返し4条件は引続き未確認。
