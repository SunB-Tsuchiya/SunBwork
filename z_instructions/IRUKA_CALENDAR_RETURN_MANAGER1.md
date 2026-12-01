# イルカ予定終了対応 進捗1
2026-12-01 調査/設計済み、具体設計確認待ち。アプリ変更/検証/本番配備/今回画面確認は未着手。保存6680114ba、隔離/tmp/sunbwork-department-absence-20261201、branch feature/department-absence-display-20261201。実装開始時は今回専用ブランチへ分ける。次は設計確認後にpollと同社対象者の予定同期を修正。TODO繰返し4条件は保留維持。

2026-12-01 利用者yesで具体設計を承認し実装。保存用専用branch feature/iruka-calendar-return-20261201（作業場所は既存隔離/tmp/sunbwork-department-absence-20261201）。CalendarPresenceSyncで同社対象者の会議/外出を一括取得・JST判定、終了時刻を排他、対象外種別の干渉除外。対象予定またはcalendar状態の人だけ本人/在席行lockで再読取して更新、予定後の手動変更とコメントを保持、同じ状態は再保存しない。PC/モバイルは共有usePresenceRefreshで30秒poll/画面復帰/cleanup。休暇投影は既存のまま最後に適用。
コード検証: 関連回帰121件1245断言成功、対象者絞り込み後の最終13件112断言成功。新しい実Vue PC/モバイルpollとfocus/visibility/unmount/休暇表示、既存休暇Vueも成功。変更PHP構文、/members build33.77秒・manifest887/ref1135欠落0成功。本番読取は1a688a5f0/main・追跡変更なし・既知未追跡7件。今回未配備/利用者画面未確認。次は固定差分と正確なpush/SSH手順を確認して配備。migration/Seeder/本番の試験状態変更/通知は行わない。TODO4条件は保留。

2026-12-01 本番配備完了: 利用者「本番反映してよいです」で提示済み2コマンドを承認。手順SHA256 2cf42d830391b1a53e90dbe5f3b1f8bb2d38d596082acb8383523857ddb930cd、固定元1a688a5f0→9d4e5df3bをff-only反映。PHP事前構文/固定差分/HEAD・既知未追跡7件保持、manifest887/ref1135欠落0・/members base、DEPLOY_OK/SSH exit0を確認。config/cache clearのみ、migration/Seeder/試験予定登録/勤務実績変更/通知送信なし。通常/presence取得時の予定同期は今回の承認機能として動く。実際の利用者状態はSSHで未参照。
今回の利用者画面は未確認。次の1手: 画面再読込後、会議/外出終了と他の対象予定なしの条件で、イルカ/ボードが通常30秒以内に在席へ戻ることを確認。予定開始後の手動状態と適用中休暇が保護されることは合成確認済みで、実例がない画面まで成功扱いしない。既確認の部署休暇/交通費は反復不要。TODO4条件は保留。
