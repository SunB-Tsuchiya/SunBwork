# 部署の作業予定・休暇表示 設計1
2026-12-01。利用者はschedule?tab=work&view=plansで有休/午前休/午後休が反映されないため修正を依頼。保存ab3cbdb89を隔離worktreeへ展開。origin/main b1d57e1ddは別系列、本番と同一視しない。
## 原因
DepartmentWorkController::indexはevents/personal_work_entriesのみを投影し、personal_absence_plansを取得しない。休暇登録は既存PersonalAbsencePlansで個人カレンダーと在席へ接続済み（7e2652606、利用者の有休4条件確認済み）。
## 修正案
認可済みの同社・同部署かつshow_schedule表示対象のuser IDsだけで休暇予定を一括取得。表示日と重なる削除されていない登録済み予定を、既存itemsへ読取専用で投影。休暇名と時間だけ表示し内部キー/個人メモを出さない。有休/午前休/午後休を対象に、同じ登録機構の遅刻/早退も表示。終日の有休はタイムライン表示範囲内に描画し、半休等は登録時刻のまま。詳細モーダルでも休暇予定と区別。休暇は作業結果・作業時間・評価・稼働率計算へ渡さない。
表示OFFの人/他社他部署/削除済み/別日を除外。個人カレンダー/在席/登録権限/日報勤務実績/DBは変更しない。登録の一般公開は行わない。現在の一般ユーザーの部署閲覧権限で、表示対象者の休暇は閲覧できる。
## 対象と検証
DepartmentWorkController、必要なら読取投影サービス、DepartmentWorkBoard、合成Integration/実Vue検証、変更履歴コードと統合05、本3資料/CONTROL。SQLite memoryのfixtureだけで3休暇と時刻、会社部署と表示対象設定、削除/別日、通常ジョブとの共存、稼働率・評価不変を確認。/members buildと資産整合を確認し、正確なSSH手順承認後のみ配備。migration/Seeder/実予定の登録や変更は行わない。
次は具体設計の確認後に実装。
