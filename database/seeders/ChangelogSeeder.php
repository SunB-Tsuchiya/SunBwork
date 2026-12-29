<?php

namespace Database\Seeders;

use App\Models\Changelog;
use Illuminate\Database\Seeder;

class ChangelogSeeder extends Seeder
{
    public function seedPersonalCalendarScratchpad(): void
    {
        Changelog::updateOrCreate(['version' => 'calendar-scratchpad-1'], [
            'title' => 'Userカレンダーに本人用の備忘録を追加',
            'released_at' => '2026-12-11',
            'summary' => '日付を決めず、忘れたくないことを備忘録に書いておけます。',
            'body' => '<section class="cl-feature"><h3>備忘録</h3><p>Userカレンダーの「備忘録」から、本人用のメモを編集・保存できます。</p></section>',
        ]);
    }

    public function seedPersonalCalendarDisplay(): void
    {
        Changelog::updateOrCreate(['version' => 'personal-calendar-display-1'], [
            'title' => 'Userカレンダーの予定・TODO表示と予定メモを改善',
            'released_at' => '2026-12-11',
            'summary' => '月間で予定・TODO・ジョブを切り替え、その日の予定メモを編集できます。',
            'body' => '<section class="cl-feature"><h3>User月間カレンダー</h3><ul><li>「表示」から予定・TODO・ジョブを個別に切り替え、完了したTODOを表示できます。</li><li>日付を選ぶと、その日の予定メモを追加・編集できます。</li></ul></section>',
        ]);
    }

    public function seedPrepressPdfUpload(): void
    {
        Changelog::updateOrCreate(['version' => 'prepress-pdf-upload-1'], [
            'title' => '製版伝票のPDF取り込みを復旧',
            'released_at' => '2026-12-10',
            'summary' => 'PDFの先頭ページをブラウザーで画像に変換し、製版伝票へ添付できるようにしました。',
            'body' => '<section class="cl-feature"><h3>製版伝票</h3><ul><li>PDFの先頭ページを添付画像として保存できます。</li><li>変換に失敗した場合は画面にエラーを表示し、既存の添付画像を保持します。</li></ul></section>',
        ]);
    }

    public function seedEventVisibilityDefault(): void
    {
        Changelog::updateOrCreate(['version' => 'event-visibility-default-1'], [
            'title' => '予定が自動的に「非公開」になる不具合を修正',
            'released_at' => '2026-12-21',
            'summary' => 'ジョブに連動して作られる予定などが、公開範囲の指定なしに「非公開」で保存されていた不具合を直しました。',
            'body' => '<section class="cl-fix"><h3>予定の公開範囲</h3><ul><li>旧形式の登録やジョブ連動で作られる予定が、自動的に「非公開」で保存されていた不具合を修正しました。今後は「社内公開」で保存されます。</li><li>11月以降に作られたジョブ連動の予定は、すべて「社内公開」に直しました。</li><li>マイジョブ作成で、前回の「内容を非公開」が履歴の引用や続きの入力に引き継がれないようにしました。</li><li>「内容を非公開」を選ぶと確認が出ます。必要がなければ「内容を表示」のままにしてください。不必要な非公開は、作業量分析などに影響がでる可能性があります。</li></ul></section>',
        ]);
    }

    public function seedScheduleOtherSplit(): void
    {
        (new ScheduleOtherSplitChangelogSeeder())->run();
    }
    public function seedWorkloadTrialRebuild(): void
    {
        Changelog::updateOrCreate(['version' => 'workload-trial-rebuild-1'], [
            'title' => '情報出版の作業実績分析に過去のジョブ・会議・案件負担を試験的に統合',
            'released_at' => '2026-10-10',
            'summary' => '作業実績の内訳で、簡易記録に加えて過去のジョブ予定、仕事の会議、記録のある残業、案件登録と管理負担を試験的に集計します。追加点は切り替えて順位を比較できます。',
            'design_files' => ['z_instructions/WORKLOAD_REBUILD_PLAN1.md'],
            'claude_notes' => 'Codex実装。project_jobsに登録者・補完元・作成方法を追加。過去案件の登録者は現リーダーで推定。作業時間は校正イベントのUTCをJSTへ解決し、昼休憩と予定重複を除いて集計。残業追加点は勤務記録と作業記録の重なる時間のみ、案件管理点は直近14日のチーム作業を条件とする。実データで係数を校正する試用段階で、SuperAdminかつINFO所属だけに表示。',
            'body' => '<section class="cl-feature"><h3>試験分析</h3><ul><li>マイジョブ・依頼ジョブ・簡易作業・仕事の会議を同じ時間軸で集計</li><li>残業・案件登録・案件管理の点数を分けて表示し、順位への算入を切替可能</li><li>複製・一括取込で作った案件も通常作成と同じ登録点</li><li>ページ数・サイズ・難易度は総合点に使わない</li></ul></section>',
        ]);
    }

    public function seedMGinbonFilenameBulk(): void
    {
        Changelog::updateOrCreate(['version' => 'mginbon-filename-bulk-1'], [
            'title' => '銀本進行にPDFファイル名からの一括工程登録を追加',
            'released_at' => '2026-10-03',
            'summary' => '決められた形式のPDFファイル名をまとめて読み取り、学校・媒体・教科を判定して、選択した工程日を確認後に一括登録できるようにしました。',
            'design_files' => ['z_instructions/archived/MGINBON_FILENAME_BULK_PLAN1.md'],
            'claude_notes' => 'Codex実装。MGinbonFilenameBulkServiceでNNNNYYYY__MEDIA_SUBJECT.pdfを解析し、Nコード・年度・媒体Q/A/AA/Y/T・教科Ko/Sa/Sh/Riを一意照合。previewとcommitで同じ判定を使い、既存値の保護、明示的な上書き、重複・対象なし・形式不正・年度相違を分類する。フォルダ選択、PDF複数選択、ドラッグ＆ドロップではブラウザー内でファイル名だけを抽出し、PDF本体は送信しない。登録時は再照合と行ロックを行い、milestoneと変更履歴をトランザクション更新。銀本関連47 tests / 200 assertions、Vite build、利用者画面確認成功。Sakura未デプロイ。',
            'body' => '<section class="cl-feature"><h3>追加した機能</h3><ul><li>PDFファイル名からNコード・年度・媒体・教科を自動判定</li><li>フォルダ選択、PDF複数選択、ドラッグ＆ドロップ、テキスト貼り付けに対応</li><li>登録前に対象学校・工程・現在値・登録値とエラーを一覧で確認</li><li>既存日付は初期状態で保護し、指定した場合だけ上書き</li><li>初校出から校了までの主要12工程を一括登録</li></ul></section>',
        ]);
    }

    public function seedMGinbonSmartSearch(): void
    {
        Changelog::updateOrCreate(['version' => 'mginbon-smart-search-1'], [
            'title' => '銀本進行にFileMaker型の詳細検索を追加',
            'released_at' => '2026-10-02',
            'summary' => '検索条件の追加・除外・演算子をFileMakerに近い操作で使えるようにし、よく使う条件、異常チェック、お気に入り保存、履歴、件数プレビューを追加しました。',
            'design_files' => ['z_instructions/archived/MGINBON_SMART_SEARCH_PLAN2.md'],
            'claude_notes' => 'Codex実装。MGinbonLedgerSearchで箱内AND・箱間OR・除外・FileMaker演算子・相対日付を共通化。便利な検索は置換／OR追加／結果内AND、異常検索12種、件数preview、シミュレーション、個人／共有のお気に入り、履歴に対応。結果セルの一致強調と一致理由、同一条件のCSV出力・検索メタデータ付記を追加。MGinbon関連38 tests / 151 assertions、Vite build成功。Sakura未デプロイ。',
            'body' => '<section class="cl-feature"><h3>追加・改善した機能</h3><ul><li>検索箱の追加、除外、FileMaker演算子、日付の直接入力に対応</li><li>よく使う検索、日付・未入力、異常チェック12種を追加</li><li>検索結果を確認してからお気に入り保存し、過去の検索履歴も再利用可能</li><li>一致セルと一致理由を表示</li><li>CSVに現在の検索条件と実行情報を引き継ぎ</li></ul></section>',
        ]);
    }

    public function seedClerkCalendarPerformance(): void
    {
        Changelog::updateOrCreate(['version' => 'clerk-calendar-7'], [
            'title' => 'Clerkカレンダーの予定読込を軽量化',
            'released_at' => '2026-09-15',
            'summary' => '年間連続表示と5週分の表示枠を維持したまま、予定の読込対象を選択年と前後の表示余白に限定しました。予定が年々増えても、過去から将来までの全件を毎回読み込まないようになります。',
            'design_files' => ['z_instructions/archived/CLERK_CALENDAR_PLAN1.md'],
            'claude_notes' => 'Codex実装。フロントは既存の年切替再取得を利用し、ClerkEventControllerのindexを年間stripRangeと同じ期間へ制限。starts_atが範囲より前でもends_atが範囲内以降なら含める。company_id+starts_at複合インデックスを追加。CSV出力は全期間を維持。',
            'body' => '<section class="cl-fix"><h3>変更内容</h3><ul><li>カレンダー予定APIを選択年と前後5週の範囲に限定</li><li>年をまたぐ長期予定も表示範囲と重なる場合は取得</li><li>会社・開始日による検索用インデックスを追加</li><li>CSV出力は従来どおり全期間を対象</li></ul></section>',
        ]);
    }

    public function seedClerkCalendarReminders(): void
    {
        Changelog::updateOrCreate(['version' => 'clerk-calendar-6'], [
            'title' => 'カレンダーにClerkからのリマインダーを追加',
            'released_at' => '2026-09-15',
            'summary' => '交通費精算などの案内を、指定した期間中、一般ユーザーのカレンダー上部へ帯状に表示できるようにしました。Clerkのリマインダー設定から内容・表示期間・色を会社単位で管理できます。',
            'design_files' => ['z_instructions/archived/CLERK_REMINDER_PLAN1.md'],
            'claude_notes' => 'Codex実装。clerk_calendar_remindersを会社単位で保存し、サーバーのAsia/Tokyo日付で開始日・終了日を含む表示判定を行う。表示先は一般ユーザーの/calendarのみ。SuperAdminがUser画面を開く場合は選択中の会社コンテキストを使う。color_keyで濃い枠線と薄い背景を選択し、一段の中央太字帯に「事務からのお知らせ：」を付ける。通知やevents/clerk_eventsには書き込まない。',
            'body' => '<section class="cl-fix"><h3>変更内容</h3><ul><li>表示期間中、一般ユーザーのカレンダー上部へ「事務からのお知らせ：」の帯を表示</li><li>Clerkメニューにリマインダー設定を追加し、内容・開始日・終了日・色・有効状態を管理可能</li><li>選択色の濃い枠線と薄い背景、中央太字の省スペース表示</li><li>会社ごとに分離し、通知ランプやカレンダー予定数には影響しない方式で実装</li></ul></section>',
        ]);
    }

    public function seedClerkScheduleRules(): void
    {
        Changelog::updateOrCreate(['version' => 'clerk-calendar-5'], [
            'title' => 'Clerkカレンダーに予定の複製と予定日設定を追加',
            'released_at' => '2026-09-15',
            'summary' => '登録済み予定の内容・色・期間を引き継いで日付をずらして複製できるようにしました。カレンダー設定では、毎月の日付、月末、第何曜日・最終曜日、個別指定日から会社共通の予定を自動登録できます。',
            'design_files' => ['z_instructions/archived/CLERK_SCHEDULE_PLAN1.md'],
            'claude_notes' => 'Codex実装。clerk_schedule_rulesとclerk_schedule_occurrencesで定義と生成回を分離。rule_id+nominal_dateの一意制約で表示時・日次コマンドの重複を防止。自動予定を個別に編集・完了・削除した回はcustomized/cancelledとして保護し、ルール変更・停止・再開で上書きまたは復活させない。',
            'body' => '<section class="cl-fix"><h3>変更内容</h3><ul><li>予定詳細から同じタイトル・内容・色・期間の予定を複製し、日付を変更して保存できるようにした</li><li>毎月の日付、月末、第N・最終曜日、複数の指定日から予定を自動登録する「予定日設定」を追加</li><li>ルール変更・停止・削除は、今後の未完了かつ個別変更していない予定だけに反映</li><li>画面表示時と毎日0:15の日次処理で今後の予定を補充し、同じ回の二重登録を防止</li></ul></section>',
        ]);
    }

    public function seedClerkCalendarStrip(): void
    {
        Changelog::updateOrCreate(['version' => 'clerk-calendar-4'], [
            'title' => 'Clerkカレンダーを日曜始まりの連続表示に変更し、祝日設定を追加',
            'released_at' => '2026-09-15',
            'summary' => '月をまたいで週が続くカレンダーを5週分の枠で表示し、年月選択とスクロールで移動できるようにしました。土曜は青、日曜・祝日は赤で表示します。カレンダー設定から会社共通の祝日を年別に追加・修正・削除できます。',
            'design_files' => ['z_instructions/archived/CLERK_CALENDAR_PLAN1.md'],
            'claude_notes' => 'Codex実装。基本dayGridのvisibleRangeを年間＋前後余白に設定し、FullCalendarの内部スクロールを使用。週間プランナーのISO週と掲示板は維持。clerk_calendar_yearsの初期化済み状態により削除した初期祝日を再登録しない。2026/2027年の内閣府公表値を同梱。設定APIはClerkミドルウェアと会社スコープを継承。',
            'body' => '<section class="cl-fix"><h3>変更内容</h3><ul><li>日曜始まりの年間連続カレンダーと5週表示、年月選択・前後週移動を追加</li><li>土曜を青、日曜・祝日を赤、日付セルを薄い背景色で表示</li><li>カレンダー設定に祝日設定を追加。2026・2027年の公表済み祝日を初期登録し、年ごとに追加・修正・削除が可能</li></ul></section>',
        ]);
    }

    public function seedDiaryAttachments(): void
    {
        Changelog::updateOrCreate(['version' => 'diary-attachments-1'], [
            'title' => '日報の画像添付で入力内容が消える不具合を修正し、添付ファイルを本文から独立させました',
            'released_at' => '2026-09-18',
            'summary' => '日報作成中にセッションが切れると、画像添付をきっかけに入力内容が保存されずログイン画面に戻ってしまう不具合を修正しました。あわせて、添付ファイルは本文に埋め込まず、一覧からプレビュー・ダウンロードできる独立した添付欄に変更しました。',
            'design_files' => ['z_instructions/archived/DIARYATT_PLAN1.md'],
            'claude_notes' => 'ユーザー報告（画像添付時にログイン画面へ戻り入力内容が消失）の原因調査で、bootstrap.jsが401/419受信時に即座にwindow.location.reload()する挙動が主因と判明（さくら本番ログでは419は発生していないことを確認、401はLaravel標準でログに残らないため状況証拠での判断）。対応としてCreate.vue/Edit.vueにlocalStorage下書き自動保存を追加。' . "\n\n" . '調査の過程で別の設計上の欠陥も発見: /api/uploadsで画像を同期アップロードした場合（通常はこちらが常に成功する）、Attachmentレコードは作られるがattachmentablesピボットが作成されず、日報の添付ファイル一覧に反映されない「孤児化」状態だった（紐付けが発生するのは本文中の[[attachment:id:filename]]プレースホルダをスキャンする非同期フォールバック時のみで、フロント側はこの経路をほぼ使っていなかった）。これを機に、画像を本文（Quillエディタ）に直接insertEmbedする方式を廃止し、アップロード完了後は独立した添付欄にステージングし、保存時にattachment_idsを送信してサーバー側で明示的にピボット紐付けする方式に変更。アップロード・プレビューモーダル・削除処理はuseDiaryAttachments.jsコンポーザブルに共通化し、Create/Edit/Show 3画面で利用。過去に保存済みの日報（本文に直接埋め込み済みのもの）はデータ移行せず、Show.vue側の後方互換表示ロジックをそのまま残している。',
            'body' => '<section class="cl-fix"><h3>修正内容</h3><ul><li>日報作成・編集中にセッションが切れても、入力内容をlocalStorageに自動保存し、再度開いたときに復元できるようにした</li><li>セッション切れによる自動リロード前に、理由を知らせるメッセージを表示するようにした</li></ul></section><section class="cl-fix"><h3>変更内容</h3><ul><li>添付ファイル（画像・PDF等）を本文に埋め込まず、独立した「添付ファイル」欄で管理するように変更</li><li>添付ファイルはサムネイル一覧から「開く」でモーダルプレビュー、ダウンロードが可能</li><li>過去に保存済みの日報（本文埋め込み方式）はそのまま従来通り表示される</li></ul></section>',
        ]);
    }

    public function seedMGinbonValueMasters(): void
    {
        Changelog::updateOrCreate(['version' => 'mginbon-value-master-1'], [
            'title' => '銀本に年度別の値一覧マスターを追加',
            'released_at' => '2026-09-26',
            'summary' => 'FileMakerで管理していた13種類の値一覧をWeb化し、年度ごとに値の追加・修正・有効無効・表示順を管理できるようにしました。 コピー元年度を選んで新年度へ引き継ぐこともできます。',
            'design_files' => ['z_instructions/MGINBON_VALUE_MASTER_PLAN1.md'],
            'claude_notes' => 'Codex実装。mginbon_value_lists / mginbon_value_list_itemsを銀本専用DBへ追加。既存年度は初回表示時、新年度は年度取込時に初期生成し、生成後は利用者が修正した値を初期値で復元しない。担当者リンク列は後続の工程区分マスター接続用に予約。Sakura未デプロイ。',
            'body' => '<section class="cl-feature"><h3>追加した機能</h3><ul><li>銀本ツールバーに「値一覧」を追加</li><li>13種類の値一覧を年度別に管理</li><li>値の新規追加・名称編集・有効無効・上下並べ替えに対応</li><li>任意の年度をコピー元に選び、対象年度へ値一覧を引き継げる</li></ul></section>',
        ]);
    }

    public function seedMGinbonProjectActors(): void
    {
        Changelog::updateOrCreate(['version' => 'mginbon-project-actors-1'], [
            'title' => '銀本進行の担当者を案件メンバー・MyJobと連携',
            'released_at' => '2026-09-29',
            'summary' => '銀本年度をSBWork案件へ接続し、年度別の担当区分から工程ごとの担当候補を管理できるようにしました。仮担当はMyJobへの正式登録、進行中、完了まで連動し、完了日は銀本の詳細編集にも自動反映されます。',
            'design_files' => ['z_instructions/archived/MGINBON_PROJECT_ACTOR_PLAN1.md'],
            'claude_notes' => 'Codex実装。ProjectJobを担当者・外注先の正本とし、project_job_subcontractorsとProjectJobAssigneeOptionsで案件所属候補を統一。銀本年度は年度取込時に既存案件接続または専用案件作成を必須化し、利用開始後の接続変更を保護。担当者系5値一覧は案件所属ユーザー／外注先へリンクし、MGinbonStageActorOptionsが工程コード別の候補を一元判定する。LIST・入稿チェック・媒体詳細・出稿表・仮担当保存・User自己登録で同じ候補制約を使用。値一覧の表示値と実ユーザー名を分離し、例として表示値「土屋」から実ユーザー「Super Admin」へ安全に連携可能。年度準備画面、銀本専用ヘッダー、保存トースト、詳細画面3列レイアウトも追加。legacy_completedは変更不可。MyJob登録直後は再読込なしで登録内容確認を表示。銀本関連25 tests / 87 assertions、Vite build、利用者による仮担当→MyJob登録→進行中→完了→日付反映を確認。Sakura未デプロイ。',
            'body' => '<section class="cl-feature"><h3>追加・改善した機能</h3><ul><li>銀本年度をSBWork案件へ接続し、案件メンバーと案件外注先だけを正式担当候補として利用</li><li>担当者系の値一覧を実ユーザー・外注先へリンクし、工程別に候補を絞り込み</li><li>銀本で設定した仮担当を、ユーザー自身がMyJobへ正式登録可能</li><li>MyJobの進行中・完了を銀本進行へ反映し、対応する工程日付も自動入力</li><li>年度準備画面、銀本専用ヘッダー、保存結果のトースト、見やすい媒体詳細編集を追加</li><li>完了済み工程や案件範囲外の担当者を変更・登録できないよう保護</li></ul></section>',
        ]);
    }

    public function seedMGinbonTextProof(): void
    {
        Changelog::updateOrCreate(['version' => 'mginbon-text-proof-1'], [
            'title' => '銀本進行に文字校正一覧とページ数入力を追加',
            'released_at' => '2026-09-29',
            'summary' => 'FileMakerの文字校正画面を銀本進行へ追加しました。学校・試験回ごとに校正担当者と発注・納品日をまとめて確認・編集でき、問題・解答・傾向と対策・解説のページ数を4教科別に入力できます。',
            'design_files' => ['z_instructions/archived/MGINBON_TEXT_PROOF_PLAN1.md'],
            'claude_notes' => 'Codex実装。LedgerIndexにtext_proofビューとTextProofLayoutを追加。担当者・日付はLedgerCellEditorを再利用してLISTと同じstage task / milestoneを更新するため、両画面へ同じ値が反映される。ページ数は媒体の存在から自動判定せず、mginbon_page_countsへproduction unit×subject×page_type(problem/answer/trend/explanation)で保存し、16セルを常時入力可能とした。MyJobのamountsは1ジョブ1値で複数教科へ逆配分できないため連動対象外。保存履歴はmginbon_change_logsへ記録し、ToastUnifiedの共通イベントで保存結果を通知。利用者が表示、16セル入力、担当・日付編集、LIST反映、トーストを確認。MGinbon 26 tests / 91 assertions、Vite build、git diff --check成功。Sakura未デプロイ。',
            'body' => '<section class="cl-feature"><h3>追加した機能</h3><ul><li>銀本進行のレイアウト選択に「文字校正」を追加</li><li>初校・再校・三校・四校の校正担当と、校正発注日・納品日を教科別に一覧表示</li><li>文字校正画面から担当者と日付を編集し、制作進行LISTにも同じ内容を反映</li><li>問題・解答・傾向と対策・解説のページ数を国語・算数・社会・理科別に入力</li><li>ページ数の保存時に結果をトーストで通知</li></ul></section>',
        ]);
    }

    public function seedMGinbonCompositionOutsource(): void
    {
        Changelog::updateOrCreate(['version' => 'mginbon-outsource-1'], [
            'title' => '銀本進行に組版外注一覧と初校発注書を追加',
            'released_at' => '2026-09-30',
            'summary' => 'FileMakerの組版外注一覧と初校組発注書を、銀本進行の既存データから再構成しました。初校組から四校組までの担当・進行日を一覧でき、初校発注書は学校情報を含めて印刷・PDF保存できます。',
            'design_files' => ['z_instructions/archived/MGINBON_COMPOSITION_OUTSOURCE_PLAN1.md'],
            'claude_notes' => 'Codex実装。LedgerIndexへcomposition_outsource / composition_initial_orderを追加。新規DB列は作らず、担当は既存stage task、発注・納品相当日はwork packageのassigned_at / completed_at、入稿・文字・作図日は既存milestoneを利用。FileMaker型コンパクトレイアウト規則を統合仕様へ追加し、内容量に応じた固定幅で画面全幅へのストレッチを禁止。初校発注書は左側を主表とし、右側は入稿日・文字完了日を単一セル、作図だけ4教科表示。選択印刷とA4縦PDFに対応し、印刷時もコード・分類・学校名・媒体を保持。利用者が両画面とレイアウトを確認。MGinbon 26 tests / 91 assertions、Vite build、git diff --check成功。Sakura未デプロイ。',
            'body' => '<section class="cl-feature"><h3>追加した機能</h3><ul><li>銀本進行のレイアウト選択に「組版外注」と「組版外注_初校 御中」を追加</li><li>初校組・再校組・三校組・四校組を4教科別に一覧表示</li><li>初校組発注書にコード・分類・学校名・媒体と4教科の担当・進行日を表示</li><li>入稿日・文字完了日・作図担当・作図納品日を既存データから再構成</li><li>選択した発注書をA4縦で印刷・PDF保存</li><li>FileMakerに合わせ、内容量に応じた読みやすい固定セル幅へ統一</li></ul></section>',
        ]);
    }

    public function run(): void
    {
        // 1件だけ登録したいとき（本番反映用）: CHANGELOG_ONLY=event-visibility-default-1
        if (getenv('CHANGELOG_ONLY') === 'event-visibility-default-1') {
            $this->seedEventVisibilityDefault();
            return;
        }
        $this->seedPersonalCalendarScratchpad();
        $this->seedPersonalCalendarDisplay();
        $this->seedPrepressPdfUpload();
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'transport-expense-carryover-1') {
            (new TransportCarryoverChangelogSeeder())->run();
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'iruka-calendar-return-1') {
            Changelog::updateOrCreate(['version' => 'iruka-calendar-return-1'], [
                'title' => '会議・外出予定の終了後にイルカを在席へ更新',
                'released_at' => '2026-12-01',
                'summary' => '予定終了後の在席復帰と、PC・モバイルのイルカ表示の定期更新を整えました。',
                'design_files' => ['z_instructions/IRUKA_CALENDAR_RETURN_PLAN1.md'],
                'claude_notes' => '表示会社の対象者を予定一括読取後に同期。終了境界を排他化し、未対応種別の干渉を除外。JST解決・手動変更の優先・コメント/休暇投影を維持。ヘッダーは30秒pollとfocus/visibility復帰取得。勤務実績/日報/通知/DB構造変更なし。',
                'body' => '<section class="cl-fix"><h3>イルカの予定連動</h3><p>会議や外出が終わり、次の対象予定がない場合は在席に戻ります。手動変更した状態は優先し、画面を開いたままでも定期的に表示を更新します。</p></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'department-absence-display-1') {
            Changelog::updateOrCreate(['version' => 'department-absence-display-1'], [
                'title' => '部署の作業予定に休暇・遅刻・早退を表示',
                'released_at' => '2026-12-01',
                'summary' => '登録済みの有休・午前休・午後休などを、部署のタイムラインと詳細に表示します。',
                'design_files' => ['z_instructions/archived/DEPARTMENT_ABSENCE_PLAN1.md'],
                'claude_notes' => '認可済みの同社同部署・show_schedule対象者のみ、削除されていない休暇予定を一括読取投影。稼働率・作業集計・評価・勤務実績・在席同期・入力公開権限は変更しない。DB/migrationなし。',
                'body' => '<section class="cl-fix"><h3>部署の作業予定</h3><p>有休・午前休・午後休・遅刻・早退を予定として確認できます。休暇は作業実績へ加算しません。</p></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'transport-application-date-1') {
            Changelog::updateOrCreate(['version' => 'transport-application-date-1'], [
                'title' => '交通費申請書の日付をカレンダーで選択',
                'released_at' => '2026-11-27',
                'summary' => '申請日は入力・保存日に自動設定でき、手動指定も保持します。PDF・Excelにも同じ日付を記載します。',
                'design_files' => ['z_instructions/archived/TRANSPORT_APPLICATION_DATE_PLAN1.md'],
                'claude_notes' => 'billing_dateを自動保存・通常保存・再申請で保持。submitted_atと履歴は実送信日時を維持。最終営業日までの運用案内を追加し、既存の暦月末ロック・権限・通知・DB構造は変更しない。',
                'body' => '<section class="cl-feature"><h3>交通費の申請日</h3><ul><li>申請書に記載する日付を対象月内から選択できます</li><li>申請時に当日へ上書きせず、帳票にも選択日を反映します</li><li>管理画面では申請日と実際の送信日時を区別します</li></ul></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'diary-review-new-myjob-timeline-1') {
            Changelog::updateOrCreate(['version' => 'diary-review-new-myjob-timeline-1'], [
                'title' => '日報閲覧のタイムテーブルに新マイジョブを反映',
                'released_at' => '2026-11-27',
                'summary' => 'Admin・Leader・日報管理者が閲覧する日報にも、対象者の新マイジョブを表示します。',
                'design_files' => ['z_instructions/archived/DIARY_REVIEW_TIMELINE_PLAN1.md'],
                'claude_notes' => '認可済みの日報showから本人/対象日/現在会社部署の新形式を読取投影。本人mineを他人用に開放せず、機密/非公開は既存の表示権限で伏せる。対象者切替時の遅延応答を排除。日報本文/勤務実績/評価/完了/通知/DB構造/通常予定APIは変更なし。',
                'body' => '<section class="cl-fix"><h3>日報のタイムテーブル</h3><p>旧形式の予定に加え、新マイジョブも表示します。非公開・機密の名称は既存の閲覧ルールで保護され、ここから作業を編集することはありません。</p></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'progress-stage-confirmation-1') {
            Changelog::updateOrCreate(['version' => 'progress-stage-confirmation-1'], [
                'title' => '進行表の工程完了と日々の作業記録を区別',
                'released_at' => '2026-11-20',
                'summary' => '深夜の作業記録の完了は工程を確定せず、本人が工程完了を確定すると色・進捗・通知へ反映します。',
                'design_files' => ['z_instructions/archived/PROGRESS_STAGE_CONFIRM_PLAN1.md'],
                'claude_notes' => '既存progress_cells.completed_atを明示工程確定とする。旧新詳細で作業完了済みからの工程確定可。型別の表示/集計とリンク予定を統一、案件/割当/セルのロックと通知遷移で再送重複を防止。校正専用記録と通知を維持し一般通知を重ねない。DB/migration/過去セル一括補正なし、夜間バッチは変更なし。',
                'body' => '<section class="cl-fix"><h3>進行表の工程完了</h3><ul><li>深夜の自動完了は日々の作業記録を締める処理です。工程完了の通知は送りません。</li><li>工程が終わったら「完了にする」、作業記録が完了済みの場合は「工程完了を確定」を押します。</li><li>確定した工程の色・進捗・完了通知を揃えました。</li></ul></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'new-myjob-nightly-completion-1') {
            Changelog::updateOrCreate(['version' => 'new-myjob-nightly-completion-1'], [
                'title' => '新マイジョブも深夜に自動完了',
                'released_at' => '2026-11-19',
                'summary' => '旧形式と同じ毎日0:05の処理で、昨日以前の新マイジョブも自動で完了になります。当日以降の続きは残ります。',
                'design_files' => ['z_instructions/archived/MYJOB_NIGHTLY_PLAN1.md'],
                'claude_notes' => '旧対象/タイトル処理を維持し、情報出版本人のsource_event_idなし・work_date<今日JST・completed_at NULLを追加。新形式だけの日も処理。完了日時/更新日時のみ変更、通知/祖先連動/数量時間/DB追加なし。dry-run両形式対応。',
                'body' => '<section class="cl-feature"><h3>日付が過ぎた作業の整理</h3><p>新マイジョブも昨日以前の予定が深夜に完了表示になります。未来の続き、TODO、休暇予定をまとめて完了にはしません。</p></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'calendar-absence-preview-1') {
            Changelog::updateOrCreate(['version' => 'calendar-absence-preview-1'], [
                'title' => 'カレンダーから休暇・遅刻・早退を予定登録（試用）',
                'released_at' => '2026-11-18',
                'summary' => '有休・午前休・午後休・遅刻・早退をカレンダーへ登録し、該当時間の在席ボード表示へ連動します。',
                'design_files' => ['z_instructions/archived/CALENDAR_ABSENCE_PLAN1.md'],
                'claude_notes' => 'INFO SuperAdmin本人登録だけの試用。専用予定DBを読み取り投影し、後の手動状態/既存コメントを保護。日報/勤怠/ジョブ/時間集計/通知は変更せず、本人ログイン不要で同社ボードへ反映。',
                'body' => '<section class="cl-feature"><h3>休暇等の予定を共有</h3><p>日報入力の上から任意登録できます。在席ボードでは予定であることを明示し、日報の勤務時刻は自動変更しません。</p></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'personal-todo-repeat-preview-1') {
            Changelog::updateOrCreate(['version' => 'personal-todo-repeat-preview-1'], [
                'title' => '個人TODOに繰り返しを追加（試用）',
                'released_at' => '2026-11-17',
                'summary' => '毎日・平日・毎週・毎月・毎年のTODOを、完了時に次の1件へ引き継げるようにします。',
                'design_files' => ['z_instructions/PERSONAL_TODO_REPEAT_PLAN1.md'],
                'claude_notes' => 'INFO SuperAdmin限定。基準日を保持し月末/閏年のずれを回避。次回unique/本人ロック/versionで重複防止、未編集次回のみ完了取り消しと同一ID復元。旧hash/旧画面省略保持、通知/公開/MyJob集計変更なし。専用migrationのみ。',
                'body' => '<section class="cl-feature"><h3>定期TODO</h3><p>完了すると次の未来1件を作成し、チェックと今日やるをリセットします。次回が編集済みなら、完了の取り消しで内容を消すことはありません。</p></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'personal-todo-workspace-preview-1') {
            Changelog::updateOrCreate(['version' => 'personal-todo-workspace-preview-1'], [
                'title' => '個人TODOの整理画面を試用追加',
                'released_at' => '2026-11-17',
                'summary' => '個人TODOに専用ページ、今日やる、重要、マイリスト、チェック項目と表示設定を追加します。',
                'design_files' => ['z_instructions/PERSONAL_TODO_WORKSPACE_PLAN1.md'],
                'claude_notes' => '情報出版SuperAdmin限定。既存personal_calendar_itemsを同じIDで共用し旧hash再送と未送信メタ保持を維持。本人リスト/設定と4メタ列を専用migrationで追加。通知/一般公開/作業実績連動なし。',
                'body' => '<section class="cl-feature"><h3>本人専用のTODO整理</h3><p>期限と今日やるを分け、個人リストやチェック項目で整理できます。リストをアーカイブしてもTODOは残り、チェック項目の完了だけでは親TODOは完了しません。</p></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'diary-record-advice-seven-hours-1') {
            Changelog::updateOrCreate(['version' => 'diary-record-advice-seven-hours-1'], [
                'title' => '日報の記録確認メッセージを改善',
                'released_at' => '2026-11-17',
                'summary' => '日報をそのまま保存できることを注意欄の先頭に明記し、内容を箇条書きへ整理しました。一日をまとめた作業枠の注意は、昼休憩を含む7時間以上の枠を対象にします。',
                'design_files' => ['z_instructions/DIARY_RECORD_ALERT_PLAN1.md'],
                'claude_notes' => 'Codex修正。3時間以上を420分以上の予定枠へ置換。会議・外出との正の重複と本人INFOの既存条件を維持。共通DiaryWorkReminderで作成/編集とも先頭の太字と短い箇条書きを表示。保存処理・評価値・DB変更なし。',
                'body' => '<section class="cl-feature"><h3>日報はそのまま保存できます</h3><p>注意は記録を見直す案内です。3時間程度の重複は長い作業枠の注意に含めず、昼休憩を含む7時間以上で会議・外出が重なる場合に案内します。</p></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'personal-todo-sidebar-preview-1') {
            Changelog::updateOrCreate(['version' => 'personal-todo-sidebar-preview-1'], [
                'title' => '個人TODOをカレンダーの左側へ整理',
                'released_at' => '2026-11-17',
                'summary' => '試用中の個人TODO・締め切りをミニカレンダーの下へ移し、月・週・日で共通に確認できるようにしました。',
                'design_files' => ['z_instructions/PERSONAL_MONTH_PLAN1.md'],
                'claude_notes' => 'Codex実装。UserCalendarが共有状態と編集モーダルを保持し、既存sidebarスロットへ開閉式一覧を配置。月右側の一覧は撤去。開閉は本人・会社別、狭幅はボタンから表示。既存API/DB/試用限定権限は維持。',
                'body' => '<section class="cl-feature"><h3>月を広く、TODOはいつでも確認</h3><p>TODO・締切は左側で開閉でき、週・日でも追加・編集・完了ができます。狭い画面ではTODOボタンから開けます。</p></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'personal-month-calendar-preview-1') {
            Changelog::updateOrCreate(['version' => 'personal-month-calendar-preview-1'], [
                'title' => '個人の月カレンダー・TODOを試用',
                'released_at' => '2026-11-16',
                'summary' => '月表示で個人イベント・締め切りとTODOをまとめて管理する機能を、情報出版のSuper Admin限定で試用します。',
                'design_files' => ['z_instructions/PERSONAL_MONTH_PLAN1.md'],
                'claude_notes' => 'Codex実装。本人と実会社で所有範囲を限定した専用テーブル/API。月と一覧は同一ID、日付未定/期間/完了、再送キーと版照合を持つ。週日・作業評価・Clerk共有カレンダーは維持。一般公開は別承認。',
                'body' => '<section class="cl-feature"><h3>個人の月予定・TODO（試用）</h3><p>月表示のジョブは切替表示にし、個人予定・締め切り・期限未定を含むTODOを確認できます。本人専用のメモで、作業時間には計上されません。</p></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'myjob-inline-broad-project-1') {
            Changelog::updateOrCreate(['version' => 'myjob-inline-broad-project-1'], [
                'title' => 'マイジョブの案件検索から大まかな案件を追加',
                'released_at' => '2026-11-16',
                'summary' => '案件検索の画面から大まかな案件を追加し、そのまま選択できます。マイジョブの入力内容は保持されます。',
                'design_files' => ['z_instructions/MYJOB_INLINE_BROAD_PLAN1.md'],
                'claude_notes' => 'Codex実装。本人INFOの会社部署境界を検証するJSON経路で既存BroadProjectTreeの追加・重複・部署ロックを共用。共通フォームはinlineCreateの場合だけJSONで保存し、既存管理一覧のInertia保存を維持。分類だけを保存しMyJobは自動保存しない。DB変更なし。',
                'body' => '<section class="cl-feature"><h3>入力を続けながら分類を追加</h3><p>「案件を探す」の「大まかな案件を追加」から追加し、「追加して選択」で元の入力へ戻れます。追加した分類は共有され、マイジョブを取り消しても残ります。</p></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'myjob-time-details-1') {
            Changelog::updateOrCreate(['version' => 'myjob-time-details-1'], [
                'title' => 'マイジョブの時間内訳と詳細操作を整理',
                'released_at' => '2026-11-16',
                'summary' => '会議・外出や重複作業で配分された時間、未経過の時間を詳細に表示し、編集・削除をページ右上へ揃えました。',
                'design_files' => ['z_instructions/MYJOB_TIME_DETAIL_PLAN1.md'],
                'claude_notes' => 'Codex実装。既存Ledgerの計算式は維持し、優先配分と等分差分を本人詳細へ渡す。未経過は同じ計算時刻で分離。DB変更なし。',
                'body' => '<section class="cl-feature"><h3>時間の内訳</h3><p>予定枠から昼休憩・未経過・会議等への優先配分・重複作業の等分を差し引いた記録時間を確認できます。編集・削除はページ右上に配置しました。</p></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'sunbrain-info-myjob-unified-1') {
            Changelog::updateOrCreate(['version' => 'sunbrain-info-myjob-unified-1'], [
                'title' => '情報出版の部署の作業とマイジョブ入力を統一',
                'released_at' => '2026-11-15',
                'summary' => '情報出版の皆さんが部署の作業を確認できるようになり、カレンダーからのマイジョブ登録を新しい簡単な入力に統一しました。旧形式の入力と過去の記録も使えます。',
                'design_files' => ['z_instructions/archived/INFO_DEPARTMENT_MYJOB_PLAN1.md', 'z_instructions/archived/INFO_DEPARTMENT_MYJOB_MANAGER1.md'],
                'claude_notes' => 'Codex実装。サン・ブレーン情報出版の一般UserとUser画面兼用者に部署予定/直近記録の閲覧だけを公開。管理分析と評価点/順位の権限は保持。個人カレンダーのマイジョブ登録をPersonalWorkEntryの入力に接続し、旧形式選択・過去記録・進行表/管理表の既存経路を保持。新旧は統合BOXで投影し一括移行しない。PHP 35件177断言、Vue入力テスト、/membersビルド、固定差分でd579a6f99へ配備。一般Userの部署表示/新入力/旧形式引継ぎとカレンダー起点の保存/カレンダー・BOX一致を利用者が画面確認済み。サンエー、製版、オンデマンドは対象外。',
                'body' => '<section class="cl-feature"><h3>情報出版の仕事・案件</h3><ul><li>「部署の作業」で同じ部署の予定と直近の作業記録を確認できます</li><li>カレンダーの「マイジョブ登録」から新しい入力画面を使えます</li><li>必要なときは「旧形式で作成」を選べます。過去のマイジョブも統合BOXで確認できます</li><li>評価点や順位は一般ユーザー画面には表示しません</li></ul></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'sunbrain-coordinator-navigation-1') {
            Changelog::updateOrCreate(['version' => 'sunbrain-coordinator-navigation-1'], [
                'title' => 'サン・ブレーンの進行管理メニューを整理',
                'released_at' => '2026-11-14',
                'summary' => '案件と進行、取引先と担当者、管理と設定を分けて探せるようにしました。日報閲覧は従来の利用権限がある人だけに表示します。',
                'design_files' => ['z_instructions/COORDINATOR_NAV_PLAN1.md'],
                'claude_notes' => 'Codex実装。サン・ブレーンの進行管理画面だけを親子タブへ整理。進行レポートは10月8件・11月6件のアクセスを確認後、オペレーターカレンダーとともにメニュー入口だけ外し、画面とURLは保持。日報閲覧は旧日報管理のルートと権限を継続。サンエー、DB、一般ユーザー公開範囲は変更しない。利用者が今回の上段、内側タブ、銀本の別タブ、2入口の非表示を画面確認済み。',
                'body' => '<section class="cl-feature"><h3>進行管理メニュー</h3><ul><li>案件・進行、取引先・担当者、管理・設定に既存の入口を分類</li><li>日報閲覧は従来の権限がある人だけに表示</li><li>オペレーターカレンダーと進行レポートはメニューから外し、既存の画面とURLは保持</li></ul></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'sunbrain-superadmin-navigation-1') {
            Changelog::updateOrCreate(['version' => 'sunbrain-superadmin-navigation-1'], [
                'title' => 'サン・ブレーンのSuper Adminメニューを整理',
                'released_at' => '2026-11-13',
                'summary' => 'Super Admin画面の既存メニューを人・組織、記録・分析、権限管理、各種設定にまとめ、仕事・案件の試用入口を残しました。',
                'design_files' => ['z_instructions/SUPERADMIN_NAV_PLAN1.md'],
                'claude_notes' => 'Codex実装。サン・ブレーンのSuper Admin画面だけを整理。現行18入口、試用と分析の表示条件、別タブ、画面URL、権限を維持。サンエーのメニューと一般ユーザー公開範囲は変更しない。利用者が上段、分類、試用と分析入口を画面確認済み。',
                'body' => '<section class="cl-feature"><h3>Super Adminメニュー</h3><ul><li>関連画面を人・組織、記録・分析、権限管理、各種設定の4つに分類</li><li>仕事・案件（試用）は上段に残す</li><li>作業量分析は従来どおり別タブで開く</li><li>既存にない日報閲覧の入口は追加しない</li></ul></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'sunbrain-leader-navigation-1') {
            Changelog::updateOrCreate(['version' => 'sunbrain-leader-navigation-1'], [
                'title' => 'サン・ブレーンのLeaderメニューを整理',
                'released_at' => '2026-11-12',
                'summary' => 'Leader画面の日報閲覧をダッシュボードの右へ置き、案件、組織、権限、設定の画面をまとまりごとに探せるようにしました。',
                'design_files' => ['z_instructions/LEADER_NAV_PLAN1.md'],
                'claude_notes' => 'Codex実装。サン・ブレーンのLeader画面だけを整理。サンエーの従来表示、画面URL、権限、データは変更しない。利用者が上段、内側タブ、日報・勤務時間の見出しを画面確認済み。',
                'body' => '<section class="cl-feature"><h3>Leaderメニュー</h3><ul><li>日報閲覧をダッシュボードのすぐ右へ配置</li><li>人・組織、記録・分析、権限管理、各種設定に関連画面を分類</li><li>お知らせ通知は独立した入口を保持</li><li>勤務時間と日報の閲覧画面名を明確化</li></ul></section>',
            ]);
        }
        if (!getenv('CHANGELOG_ONLY') || getenv('CHANGELOG_ONLY') === 'sunbrain-admin-navigation-1') {
            Changelog::updateOrCreate(['version' => 'sunbrain-admin-navigation-1'], [
                'title' => 'サン・ブレーンの管理メニューを整理',
                'released_at' => '2026-11-12',
                'summary' => 'Admin画面の日報閲覧をダッシュボードの右へ置き、関連する画面を人・組織、記録・分析、権限管理、各種設定のタブにまとめました。',
                'design_files' => ['z_instructions/ADMIN_NAV_PLAN1.md'],
                'claude_notes' => 'Codex実装。サン・ブレーンのAdmin画面だけを整理。サンエーとLeaderは従来の表示を維持。画面URL、権限、データは変更しない。',
                'body' => '<section class="cl-feature"><h3>管理メニュー</h3><ul><li>日報閲覧をダッシュボードのすぐ右へ配置</li><li>関連する設定・権限を4つのまとまりで表示</li><li>勤務時間とポートフォリオの閲覧画面名を明確化</li></ul></section>',
            ]);
        }
        (new QuickWorkProofChangelogSeeder())->run();
        (new ProofCompletionNoticeChangelogSeeder())->run();
        (new LegacyReceivedCompletionChangelogSeeder())->run();
        (new ReceivedJobPrefillChangelogSeeder())->run();
        (new RequestJobCompletionChangelogSeeder())->run();
        (new UnifiedMyJobBoxChangelogSeeder())->run();
        (new WorkloadManagementMoveChangelogSeeder())->run();
        (new DepartmentRecordsPreviewChangelogSeeder())->run();
        (new UserWorkHubPreviewChangelogSeeder())->run();
        (new BroadProjectTreeChangelogSeeder())->run();
        (new BroadProjectOrganizationChangelogSeeder())->run();
        (new ProjectBroadProjectLinkChangelogSeeder())->run();
        (new BroadProjectFavoritesChangelogSeeder())->run();
        (new BroadProjectClientsChangelogSeeder())->run();
        (new EvaluationV3DefaultChangelogSeeder())->run();
        $this->seedScheduleOtherSplit();
        $this->seedWorkloadTrialRebuild();
        $this->seedMGinbonFilenameBulk();
        (new MGinbonTestEditionChangelogSeeder())->run();
        (new PersonalCalendarPlannerChangelogSeeder())->run();
        (new PersonalCalendarYearChangelogSeeder())->run();
        $this->seedMGinbonSmartSearch();
        $this->seedMGinbonCompositionOutsource();
        $this->seedMGinbonTextProof();
        $this->seedMGinbonProjectActors();
        $this->seedMGinbonValueMasters();
        $this->seedClerkCalendarPerformance();
        $this->seedClerkCalendarReminders();
        $this->seedClerkScheduleRules();
        $this->seedClerkCalendarStrip();
        $this->seedDiaryAttachments();
        $entries = [
            [
                'version' => 'schedule-invitation-trial-1',
                'title' => '会議招待を承認した予定の表示と試用評価の条件を整理',
                'released_at' => '2026-10-28',
                'summary' => '承認した招待会議は本人の予定として表示します。情報出版Super Adminの新しい試算では、11月以降の招待会議について承認状態と社員の同日勤怠を確認します。',
                'design_files' => ['z_instructions/EVALUATION_SCORE_PLAN1.md'],
                'claude_notes' => 'Codex実装。元イベントへの参照を維持し、承認時に独立コピーを作らない。V3の11月以降だけ参加者acceptedを必須にし、正社員・契約社員は始終業付き勤怠日も確認。派遣・業務委託はacceptedのみ。V2と10月までのV3は従来どおり。正式評価への切替は未承認。',
                'body' => '<section class="cl-feature"><h3>会議の招待</h3><ul><li>承認した会議は自分の予定として会議の色で表示</li><li>自分用のコピーは任意の編集操作と明記</li><li>11月以降の新しい試算は承認済みの招待のみを対象とし、社員は当日の勤怠記録も確認</li></ul></section>',
            ],
            [
                'version'      => 'clerk-calendar-3',
                'title'        => 'Clerkカレンダー：SuperAdminで会社が未選択のとき色設定・予定が読み込めない不具合を修正',
                'released_at'  => '2026-08-20',
                'summary'      => 'SuperAdminアカウントで会社コンテキストを切り替えずにClerkカレンダーを開くと、色設定パネルが空のまま表示され、予定も裏側で読み込みに失敗する不具合を修正しました。以後はコンテキスト未選択時、SuperAdmin自身が所属する会社のデータとして表示されます。',
                'design_files' => [],
                'claude_notes' => 'clerk-calendar-2 リリース直後にユーザーから「色設定パネルに何も表示されない」との報告。ログ調査の結果、ClerkCalendarColorController::companyId() が SuperAdmin かつ session(\'superadmin_context.company_id\') 未設定（会社切替UIで一度も会社を選んでいない）の場合に null を返し、戻り値型 int の宣言に違反してTypeErrorになっていた。フロント側（ClerkCalendarColorPanel.vue の fetchColors）のcatchが空実装で握りつぶしていたため、画面には何のエラーも出ず「パネルが開くだけで中身が空」に見えていた。' . "\n\n" . '同一パターンの companyId() を ClerkEventController・ClerkWeekPostController にも実装済みだったため、同じ条件（SuperAdminがコンテキスト未選択）ではカレンダーの予定一覧・週の掲示板も同様に裏側で失敗していたことが判明（画面は「予定0件」に見えるだけで気づきにくい状態だった）。' . "\n\n" . '調査の過程で、このアプリには同じ問題（SuperAdminのコンテキスト解決）を汎用的に扱う app/Http/Controllers/Concerns/ResolvesContextCompany.php というTraitが既に存在し、多数のコントローラー（Admin/DepartmentController、WorkloadSettingController等）で `contextCompanyId() ?? $user->company_id` という「未選択ならSuperAdmin自身の会社にフォールバックする」パターンで使われていることが分かった。Clerk\\AnnouncementControllerだけは意図的に「未選択ならグローバルモード（空表示）」という別パターンを採っていたため、実装時にそちらを参考にしてしまい、null安全性を見落としていた。' . "\n\n" . '対応は3コントローラーの private companyId(): int を `return $this->contextCompanyId() ?? Auth::user()->company_id;` に統一し、Trait を use するだけ。DBスキーマ・フロントの変更は無し。tinker でSuperAdminアカウントとして3つのcontroller（Event/WeekPost/CalendarColor）のindex()を直接呼び出し、正常応答することを確認済み。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>SuperAdminアカウントで会社コンテキストを一度も選択していない状態でClerkカレンダーを開くと、色設定パネルが常に空で表示されていた</li>
    <li>同じ条件で、予定の一覧・週の掲示板も裏側で読み込みに失敗しており、実際は0件ではないのに「予定なし」に見えてしまっていた</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>修正・改善内容</h3>
  <ul>
    <li>SuperAdminが会社コンテキストを選択していない場合、SuperAdmin自身が所属する会社のデータとして表示するようにした</li>
    <li>色設定・予定一覧・週の掲示板の3箇所すべてに同じ修正を適用</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'clerk-calendar-2',
                'title'        => 'Clerkカレンダーに予定の色分け・完了機能を追加',
                'released_at'  => '2026-08-20',
                'summary'      => 'Clerkカレンダーの予定に色を付けられるようにしました。色は製版ボード（Prepress）の担当色選択と同じ11色パレットで、各色には会社ごとに自由記入でラベル（6文字程度）を設定できます。設定は「色設定」ボタン（CSV取込ボタンから離して右側に配置）から行い、予定の作成・編集画面では丸いスウォッチとラベルから色を選べます。また、予定を「完了」にできるようになりました。完了にした予定は、色はそのままで薄く表示され、タイトルに取り消し線が入るため、色分けを保ったまま完了状態がひと目でわかります。',
                'design_files' => [],
                'claude_notes' => 'Phase1（clerk-calendar-1）の続き。ユーザーからスクリーンショット付きで「prepress/boardのカード担当色選択と同じ10色（実際は11色、後から追加されたcyanを含む）で色分けしたい、ただし担当者選択ではなく自由記入」「完了機能が欲しい、グレーアウトかその色のまま薄くなるなど」という要望を受けた。' . "\n\n" . '参考実装は Prepress/Board.vue の CARD_COLORS（indigo/blue/cyan/teal/green/yellow/orange/red/pink/purple/gray）とドラッグ並び替え可能な担当色変更パネル。ただし prepress/operator の色設定テーブル（PrepressColorAssignment / OperatorCalendarColorAssignment）は user_id を持つ全社共通の1セットなのに対し、Clerk は「自由記入ラベル」かつ「会社ごとに別々」という要件だったため、そのまま使い回さずに company_id + color_key のユニーク制約を持つ新テーブル clerk_calendar_colors を切った。会社は後から増えるため、マイグレーション時にレコードをseedする方式（prepress/operatorの方式）は使えず、ClerkCalendarColorController::index() で未作成のcolor_keyをfirstOrCreateで都度補完する方式にした。' . "\n\n" . 'FullCalendarはイベントの背景色をタイトルの通りTailwindクラスではなくinline styleで塗る実装だったため（eventDidMountでstyle.backgroundColorを直接設定）、11色それぞれのhexコードを持つ CLERK_EVENT_COLORS マップを新設（resources/js/Components/Clerk/clerkEventColors.js）。Tailwindのデフォルトパレットの400番台（teal/greenのみ500番台、Board.vueのCARD_COLORSに合わせた）を使用し、yellowだけ文字色を濃色にして視認性を確保した。' . "\n\n" . '完了表示は「グレーアウト」ではなく「その色のまま薄くする」を採用（ユーザーが挙げた2案のうち）。理由は、グレーアウトすると何色に分類されていた予定か分からなくなり、色分けの意味が失われるため。カレンダー・週間プランナー・スケジュール一覧パネルの3箇所すべてで opacity を下げてタイトルに取り消し線を入れる形で統一した。完了の切り替えは編集モーダルの「完了にする」ボタンからのみで、一覧からのワンクリック切替や完了予定のフィルタ非表示は今回のスコープ外とした。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>Clerkカレンダーの予定を種類ごとに色分けして識別したいという要望があった</li>
    <li>予定が完了したかどうかを、色分けを保ったまま一覧・カレンダー上で見分けたいという要望があった</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>修正・改善内容</h3>
  <ul>
    <li>予定の作成・編集時に11色から色を選べるようにした（製版ボードの担当色選択と同じパレット）</li>
    <li>各色には会社ごとに自由記入でラベル（6文字程度）を設定できる。設定はボタンバー右側の「色設定」ボタンから</li>
    <li>色はカレンダー・週間プランナー・スケジュール一覧パネルすべてに反映される</li>
    <li>予定を「完了」にできるようになった。完了した予定は色を保ったまま薄く表示され、タイトルに取り消し線が入る</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'clerk-calendar-1',
                'title'        => 'Clerk（クラーク）にカレンダー機能を追加',
                'released_at'  => '2026-08-20',
                'summary'      => 'Clerk のタブメニューに「カレンダー」を新設しました。チームルームのスケジュール機能（月カレンダー・週間プランナー・週の掲示板・CSV入出力）と同じ内容を移設したもので、同じ会社の Clerk / Admin / SuperAdmin / 部署リーダーで1つのカレンダーを共有します。Clerk は2〜3名で予定を共同管理したいとのことだったため、予定の作成者に関わらず、カレンダーにアクセスできる人であれば誰でも予定を編集・削除できます。',
                'design_files' => [],
                'claude_notes' => 'ユーザー要望は「team-rooms/{id}?tab=schedule のスケジュール機能一式を Clerk のタブに移設し、まずは移設からスタートしてあとで調整する」というもの。移設元は TeamRoom/Show.vue の schedule タブ（TeamScheduleCalendar.vue が本体、内部で TeamWeekPlanner.vue を切替表示）と TeamEventController / TeamWeekPostController、team_events / team_week_posts テーブル。' . "\n\n" . '最初の設計判断点は「Clerk にはチームが無いので、移設先のデータをどう区切るか」で、AskUserQuestion で確認したところ「会社単位で共有」を選択。company_id で clerk_events / clerk_week_posts の新規テーブルを切り、company_id の解決は同じ Clerk 配下の AnnouncementController が使っているパターン（isSuperAdmin なら session(\'superadmin_context.company_id\')、それ以外は $user->company_id）をそのまま踏襲した。アクセス制御も新規ミドルウェアを作らず、既存の ClerkMiddleware（clerk / admin / superadmin / 部署リーダーを許可）にそのまま乗せている。' . "\n\n" . '2点目の判断は編集権限。TeamEventController は「作成者本人 or SuperAdmin のみ編集可」だったが、ユーザーから「Clerk は2〜3人なので全員が編集できるようにしてほしい」と指摘があり、ClerkEventController / ClerkWeekPostController では所有者チェック（user_id !== Auth::id() の abort(403)）を意図的に外し、company_id が一致してミドルウェアを通過していれば誰でも編集・削除できる仕様にした。' . "\n\n" . 'フロント側は TeamScheduleCalendar.vue / TeamWeekPlanner.vue をほぼそのまま Components/Clerk/ClerkScheduleCalendar.vue / ClerkWeekPlanner.vue としてコピーし、teamId prop と route の team パラメータを除去して route 名を clerk.calendar.* に差し替えただけ（月カレンダー⇄週間プランナー切替、ホバーポップアップ、ドラッグ&ドロップ、スケジュール一覧パネルの編集モード、CSV入出力、週の掲示板の返信スレッドは全て同じ挙動）。ClerkNavigationTabs.vue にタブを追加する形で導線を作った（AppLayout 側の getTopTabActive() が route 名に "calendar" を含むかで判定する既存ロジックにそのまま乗るため、AppLayout 自体の変更は不要だった）。' . "\n\n" . '今回のスコープ外として、Clerk ダッシュボードとの統合や不要機能の取捨選択は次フェーズで別途相談する前提。UTC/JST 周りは移設元同様、all_day 予定は日付文字列のみを扱っており events テーブルの proof/UTC 問題とは無関係なため変更していない。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>Clerk（2〜3名）が予定を共有・共同管理する手段が無かった</li>
    <li>チームルームのスケジュール機能（月カレンダー・週間プランナー・週の掲示板・CSV入出力）と同等の機能が求められていた</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>修正・改善内容</h3>
  <ul>
    <li>Clerk のタブメニューに「カレンダー」を新設</li>
    <li>月カレンダー表示・週間プランナー（週別の予定一覧＋週の掲示板）を切り替えて利用可能</li>
    <li>予定のCSV出力・CSV取込に対応</li>
    <li>同じ会社の Clerk / Admin / SuperAdmin / 部署リーダーで1つのカレンダーを共有</li>
    <li>予定の作成者に関わらず、カレンダーにアクセスできる人なら誰でも編集・削除可能</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'meeting-date-autofill-1',
                'title'        => '会議予定の登録：当日の会議を選ぶと時刻超過で翌週になっていた自動日付入力を修正',
                'released_at'  => '2026-08-19',
                'summary'      => 'リーダーが登録した定例会議（毎週・毎月第N週・個別日付指定）を予定登録画面で選択すると、日付欄に開催日が自動入力されます。これまでは、選んだ日が今日で、かつ開催時刻をすでに過ぎている場合、自動的に来週（来月）の日付が入っていました。日報や実施記録をあとから入力する際、毎回日付を今日に直す手間が発生していたため、当日が対象日であれば時刻に関わらず当日の日付が入るようにしました。対象日が今週（今月）まだ来ていない場合や、すでに終わっている場合の動きは今までどおりです。',
                'design_files' => [],
                'claude_notes' => 'CreateInternalEvent.vue（予定新規登録画面）と Components/Schedule/EventModal.vue（スケジュールのモーダル）に、calcNextDate / calcNextMonthlyDate / calcNextCustomDate という全く同じロジックの複製が存在していた。いずれも「当日が対象日と一致していても、会議開始時刻(start_time)を過ぎていれば diff=7（来週）に繰り上げる」という時刻比較を持っており、これが本件の原因。' . "\n\n" . 'ユーザーからは当初「来週を指すのを当日以降に変えられるか」という要望だったが、挙げられた具体例（水曜が対象の会議を木曜に選ぶと「最新の水曜」＝過去日を指してほしい）は文字どおりには「次回」ではなく「直近（当日を含む過去方向）」への仕様転換だったため、AskUserQuestion で意図を確認。「事前に来週の会議を予定したいケースに影響するが良いか」を聞いたところ、「当日は時刻を問わず当日、それ以外（今週まだ来ていない／すでに終わっている）は今まで通り来週」という、時刻判定の削除のみに着地した。月次・個別日付指定への適用要否も別途確認し、両方に同じ修正を適用している。' . "\n\n" . '実装は3関数とも「当日一致時のみ meetingStart と now を比較して diff=7 にする」ブロックを削除しただけ。calcNextMonthlyDate は candidate > today と candidate.getTime() === today.getTime() の分岐を candidate >= today に統合、calcNextCustomDate も dateValue > today / === today の分岐を dateValue >= today に統合した。start_time/end_time を渡していた引数（sh, sm や startHour, startMinute）は日付計算では不要になったため関数シグネチャから削除したが、呼び出し元で startTime/endTime のフォーム値を設定する処理自体は変更していない。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>予定登録画面や会議登録モーダルで定例会議を選ぶと、日付欄に開催日が自動入力される</li>
    <li>選んだ会議が「今日開催」でも、開催時刻をすでに過ぎていると自動的に来週（毎月の会議なら来月）の日付が入ってしまい、日報や実施記録をあとから登録する際に毎回日付を今日へ直す手間が発生していた</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>修正・改善内容</h3>
  <ul>
    <li>選んだ会議の対象日が「今日」の場合、開催時刻を過ぎていても時刻に関わらず今日の日付が自動入力されるようにした</li>
    <li>毎週・毎月第N週・個別日付指定のいずれの会議でも同様に修正した</li>
    <li>対象日が今週（今月）まだ来ていない場合や、すでに終わっている場合の自動入力（来週・来月の日付が入る）は今までどおり</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'diary-edit-redirect-1',
                'title'        => '日報：編集して保存すると毎回カレンダー画面に戻ってしまう不具合を修正',
                'released_at'  => '2026-08-19',
                'summary'      => '日報を新規作成したあとに内容を修正して保存すると、日報一覧ではなくカレンダー画面に戻ってしまい、続けて編集する場合も毎回カレンダーを経由する必要がありました。新規作成時と同じく、編集を保存したあとは日報一覧に戻るようにしました。',
                'design_files' => [],
                'claude_notes' => 'サーバー側（DiaryController::update）は元から redirect()->route(\'diaries.index\') を返しており問題なし。原因は Pages/Diaries/Edit.vue の submit() 側で、更新成功時（添付ファイルありの axios post 成功時、添付ファイルなしの Inertia form.put の onSuccess 時の両方）に router.get(route(\'calendar.index\')) を明示的に呼び出しており、サーバーのリダイレクト先を上書きしていたこと。新規作成側の Create.vue の submit() にはこの上書きが無く、サーバーのリダイレクトにそのまま従うため一覧に戻っていた（挙動差の原因）。' . "\n\n" . '2箇所とも router.get(route(\'calendar.index\'))（失敗時フォールバックの route(\'events.index\') 込み）を router.get(route(\'diaries.index\')) に置き換え、不要になった try/catch フォールバックも削除した。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>日報を新規保存したあと、内容を修正して保存すると、日報一覧ではなくカレンダー画面に戻ってしまっていた</li>
    <li>その状態から再度編集して保存しても、毎回カレンダー画面に戻るため、続けて修正するのが面倒だった</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>修正・改善内容</h3>
  <ul>
    <li>日報の編集を保存したあとは、新規作成時と同じく日報一覧に戻るようにした</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'jobcode-duplicate-allow-1',
                'title'        => '案件登録：同じ受注番号でも別作業として登録できるようにした',
                'released_at'  => '2026-08-14',
                'summary'      => '同じ受注番号で組版・可変・発送など複数の作業が発生する場合に、これまでは2件目以降を登録できず、受注番号をダミーにする・品名に「_可変」を付けるといった回避が必要でした。今回から、既存案件がある場合は確認画面が表示され、内容を確認したうえで「別作業として登録する」を選べば、そのまま登録できるようになりました。確認画面には既存案件の会社名・クライアント名・リーダー名が表示され、「別タブで開く」から中身も確認できます。グループ会社（サンエー印刷・サン・ブレーン）で同じ伝票番号を扱う場合も、どちらの会社の案件かがひと目で分かります。なお品名の重複はこれまでも確認のうえ登録できていましたが、確認画面がエラーに見えていたため、文言を分かりやすく整理しました。案件編集画面にも同じ確認画面を追加しています。',
                'design_files' => [],
                'claude_notes' => '発端は現場からの相談。受注番号 4603448 の案件が組版で登録済みのところに可変作業が回ってきたが登録できず、大本の担当者にメンバー追加してもらう運用で回避していた（担当者が休みだと詰まる）。別案件では受注番号をダミー・品名を「秋無料送り① Ａ4ハガキ 8/21投函_可変」として登録していた。' . "\n\n" . '調査の結果、ブロックしていたのは受注番号のみで、品名は Coordinator\\ProjectJobController::checkDuplicate + Create.vue の確認モーダル（forceSubmit）で以前から強行登録可能だった。現場が「品名も重複するとエラーが出る」と認識していたのは、モーダルの見た目（黄色の警告アイコン・「それでも登録する」）が禁止表示に見えていたため。' . "\n\n" . 'project_jobs.jobcode には DB のユニーク制約が無く（2025_09_07_000000 の migration は string()->nullable() のみ）、アプリ層の where()->exists() チェックだけだったため、マイグレーション不要で緩められた。store() / update() は allow_duplicate_jobcode フラグを受け取り、フラグが無ければ従来どおり弾く（フロントを迂回した直接 POST での意図しない重複登録は引き続き防ぐ）。' . "\n\n" . '当初は受注番号チェックが company_id を見ず全社横断で検索している点をマルチテナントのバグとして報告したが、ユーザーからサンエー印刷（親会社・印刷）とサン・ブレーン（データ制作）がグループ会社で、印刷伝票処理 → 組版・下版 → 印刷 と同じ伝票番号・クライアントを共有して流れる業務であることを確認。会社スコープに絞ると正しい重複まで弾いてしまうため、横断検索は維持し、代わりに結果へ same_company フラグと会社名を付けてフロントで色分け（自社=黄バッジ／他社=青バッジ）する方式にした。clients は既に company_clients 中間テーブルで会社間共有される設計になっており、方針とも整合する。' . "\n\n" . 'checkDuplicate は品名専用（client_id required）から、jobcode と title の両方を任意で受け取り duplicates / jobcode_duplicates の2系統を返す形に拡張。判定ロジックは findTitleDuplicates() / findJobcodeDuplicates() に分離し、SuperAdmin のコンテキスト切替を含む会社ID解決は resolveActorCompanyId() に切り出して store() の既存コードもそこへ寄せた。jobcode 側は with([company:id,name, user:id,name, client:id,name]) を select の外部キーと合わせて eager load し、limit 20。' . "\n\n" . 'フロントは Create.vue / Edit.vue で同じものが必要になるため、Components/DuplicateJobModal.vue（2セクション構成のモーダル）と Composables/useJobDuplicateCheck.js（fetch + モーダル状態）に共通化した。Edit.vue はこれまで事前チェックが無くサーバーエラーを表示するだけだったため、確認モーダルの流れを新規に追加（exclude_id で自分自身を除外）。ローカルDBで受注番号 000 が2件重複しているデータ（過去にチェックをすり抜けたもの）を使い、会社名・リーダー名・クライアント名まで正しく引けることを確認済み。' . "\n\n" . '未対応として残したもの: (1) ProjectJobCsvController の CSV 一括取込は重複行をスキップする挙動のまま（同じ CSV を二度取り込んでも増えない仕様と判断） (2) Prepress\\TicketController（製版チケット）は別テーブル・別業務のため据え置き。サンエー印刷側の伝票処理で同じ問題が出るようなら同方式を適用できる。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>同じ受注番号で複数の作業（組版のあとに可変、印刷のあとに発送など）が発生しても、2件目以降を登録できなかった</li>
    <li>回避のため、受注番号をダミーにする・品名に「_可変」を付ける・大本の担当者に案件のメンバーへ追加してもらう、といった手間が発生していた。担当者が休みの日は登録を進められなかった</li>
    <li>品名が重複したときの確認画面が警告表示に見えており、登録できないものと受け取られていた（実際は確認のうえ登録できていた）</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>修正・改善内容</h3>
  <ul>
    <li>受注番号が既存案件と重複する場合、エラーで止めるのではなく確認画面を表示し、「別作業として登録する」を選べばそのまま登録できるようにした</li>
    <li>確認画面に、既存案件の会社名・品名・クライアント名・リーダー名・登録月を表示し、「別タブで開く」から案件の中身も確認できるようにした</li>
    <li>グループ会社の案件は青、自社の案件は黄色のバッジで表示し、どちらの会社で登録済みかが分かるようにした</li>
    <li>品名の重複時の確認画面の文言を「閉じる（内容を修正する）」「このまま登録する」に整理し、登録できることが分かるようにした</li>
    <li>案件編集画面にも同じ確認画面を追加した（これまでは保存してからエラーが出ていた）</li>
    <li>確認画面に「品名に作業内容（例: 可変・発送）を入れておくと一覧で見分けやすくなります」の案内を追加した</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'diary-department-read-all-1',
                'title'        => '日報：部署ごとに「全部既読にする」ができるようにした',
                'released_at'  => '2026-08-14',
                'summary'      => '日報の日付別表示で部署ごとに表示しているとき、「全部既読にする」ボタンを押すとその日のすべての部署の日報が既読になっていました。今回から、押した部署の日報だけが既読になります。ボタンの名前も「この部署を全部既読にする」に変更し、既読にしたあとのメッセージにも部署名が表示されるようになりました。',
                'design_files' => [],
                'claude_notes' => 'Diaries\\DiaryInteractionController::markReadAll() と DiaryManager 側の同名メソッドの2箇所に department パラメータの絞り込みを追加。Diary::with(user.department) で読み込んだうえで、部署名（department が無い場合は「未所属」）で filter してから addReadBy() する。フラッシュメッセージも部署指定時は「◯◯の日報を既読にしました」に切り替える。' . "\n\n" . 'ByDate.vue 側は部署グループごとのボタンから group.department を送るよう変更し、ラベルを「全部既読にする」→「この部署を全部既読にする」に変更した。Vue と PHP がセットで完結する変更のため、どちらか片方だけをデプロイすると部署ボタンが全部署を既読にしてしまう点に注意。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>日報の日付別表示で部署ごとに分けて表示しているとき、部署見出しの横にある「全部既読にする」を押すと、その日の全部署の日報が既読になっていた</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>修正・改善内容</h3>
  <ul>
    <li>押した部署の日報だけが既読になるようにした</li>
    <li>ボタンの名前を「この部署を全部既読にする」に変更した</li>
    <li>既読にしたあとのメッセージに部署名を表示するようにした</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'tzfix-1',
                'title'        => '日付・時刻のずれを全体点検し、カレンダー／工数集計／日付表示の不具合をまとめて修正',
                'released_at'  => '2026-08-13',
                'summary'      => '校正ジョブの時刻が9時間ずれる不具合の修正をきっかけに、日付・時刻の扱いをシステム全体で点検し、見つかった不具合をまとめて修正しました。主なものは、①朝9時より前に始まる校正予定がカレンダーに表示されず工数集計からも漏れていた問題（8時シフトの方が対象）、②校正コーディネーターの割当画面で、校正者の夕方（15時以降）の予定が「空き」に見えてしまい二重割当を招く恐れがあった問題、③下版日・入稿日・交通費の日付などが1日前に表示されていた問題、④校正カレンダーの「前日／翌日」ボタンが2日単位で移動していた問題、⑤進行表カレンダーのメモが保存できなかった問題です。あわせて、深夜0時から朝9時の間に画面を開くと「今日」が前日として扱われる箇所を全体で洗い出して直しました。',
                'design_files' => [],
                'claude_notes' => 'events テーブルが proof=UTC / 通常=JST の混在保存であることに起因する不具合を、読み書き・期間フィルタ・フロントの日付生成の全レイヤーで是正した作業。z_instructions/TZFIX_PLAN1.md / TZFIX_MANAGER1.md に全記録あり（完了後 archived へ移動）。' . "\n\n" . 'フェーズ1（期間フィルタ）: EventController::index / DashboardController / Leader\\WorkloadAnalyzerController(3箇所) / ProofCoordinator\\CalendarController::pickerData の期間絞り込みが DB の文字列比較のみで完結しており、proof(UTC保存)が範囲から漏れていた。CalendarEventsController::range() と同じ「±9hバッファ取得 → resolveJstCarbon() で JST 判定」方式に統一。8時シフト相当（JST 08:00 = UTC 前日23:00）で検証し、修正前は当日に出ず前日に誤混入していたのが解消。工数集計は event:0 → event:4 に是正。デグレ確認として既存データの集計を md5 比較し修正前後で完全一致を確認。' . "\n\n" . 'ProofCoordinator\\CalendarController では検証により別の2件を発見: (a) 日境界を JST→UTC 変換して starts_at(JST保存) と比較していたため、proof 以前に通常イベントの JST 15:00 以降が当日から欠落していた（割当モーダルで校正者の夕方の予定が見えず二重割当を招く状態） (b) 返却値の $e->starts_at->utc() が datetime キャスト(JST解釈)を経るため proof で二重変換になっていた。' . "\n\n" . 'フェーズ2（date キャスト）: 11モデル17箇所の \'date\' を \'date:Y-m-d\' に変更。migration を確認し全カラムが date() 型であることを確認済み。本番で修正前の JSON がすべて前日15:00 UTC になっていることを実データで確認した（例: plate_down_date DB=2026-05-29 → JSON=2026-05-28T15:00:00Z）。画面実害は SuperAdmin/Billing/Transport/Index.vue が slice(0,10) で切っており日付が1日前に表示、かつ occurrence_date は明細のソートキーでもあった。Changelog.released_at は Vue 側が new Date() 経由のため元から実害なし。' . "\n\n" . 'フェーズ2 の派生対応: ProjectScheduleComment の date キャストを削除しようとして、モデル・Controller が実テーブル(comment / comment_date)と全面的に食い違っており、コメント投稿が実装当初から一度も動いていなかったことが判明（本番レコード0件）。Unknown column \'body\' で INSERT 失敗、存在しないルート coordinator.project_schedules.show へのリダイレクト、Policy 不在による常時403、axios 呼び出しに redirect を返す、の4件を修正。Event モデルの start<->starts_at と同じアクセサ／ミューテタ方式で body<->comment / date<->comment_date を吸収し、Vue は無変更で済ませた。' . "\n\n" . 'フェーズ3（Vue の日付生成）: codex が挙げたのは11箇所だったが実際には47箇所あり、1件ずつ用途を確認して43箇所を toLocaleDateString(\'sv-SE\') に修正。allDay の ±1日計算4箇所（日付のみ入力で UTC 一貫）と、`+09:00` を明示して UTC タイムスタンプを作る正しい用法5箇所は意図的に据え置いた。特に Proof/Calendar.vue の前日/翌日は \'T00:00:00\' でローカル解釈した Date を toISOString() しており常に1日余分にずれていた。Calendar.vue の eventResize/eventDrop は date が UTC・startHour がローカルという不整合だった。本番稼働中のため保存値に影響する箇所（team_meeting_minutes.held_at / transport_expenses.billing_date）を本番DBで調査し、JST 0〜8時台に作成されたレコードが0件でずれの実データが存在しないことを確認（データ補正不要）。' . "\n\n" . 'あわせて残骸だった app/Models/UserDailyWorktype.php を削除（テーブルは 2026-03-28 の migration で user_monthly_schedules に置換済み、参照ゼロ・削除後の動作検証済み）。再発防止として CLAUDE.md に「UTC/JST 混在ルール ⑥期間フィルタ ⑦Vue の日付生成」を追記し、CONSOLIDATED_05 にも反映した。' . "\n\n" . '追加点検（フェーズ4 完了後）: /proof-coordinator/calendar のページ本体 ProofCoordinator\\CalendarController::getSchedulesForDate() にも pickerData と同じ2件のバグを確認し修正。(1) UTC 化した日境界で events.starts_at を比較しており JST 15:00 以降が当日から漏れる (2) 返却値の $ev->starts_at->utc() が datetime キャスト(JST解釈)を経るため proof で9時間ずれる。前提として pja101 には job_type=proof（UTC保存）と NULL（JST保存）が混在していることを本番データで確認済みで、片方だけの対応では不十分なため両方を resolveJstCarbon() 経由に統一した。3ケース（proof 01:15 / NULL 13:30 / NULL 16:00）で検証し、修正前は proof が 2026-04-23T16:15:00Z と9時間ずれ、NULL 16:00 は取得できず漏れていたのが解消。なお getMonthEvents() は proof_requests.deadline / proof_reservations を UTC 前提で正しく扱っており問題なし。' . "\n\n" . '総合レビュー（全作業の最後に実施）: Event モデルを扱う全 PHP ファイルを機械的に洗い出し、CalculatesEventTime 未使用のものを1件ずつ精査したところ、修正漏れを3件発見して修正した。根本原因は、同じ処理を持つ3コントローラのうち Coordinator\\ProjectJobController だけが過去に修正（Q-07）されており他2つが取り残されていたこと。(1) Leader\\ProjectJobController は Carbon::parse($ev->starts_at) で日付を出し $ev->start をそのまま返却 (2) User\\MyProjectJobController は同じ処理が2箇所あり同様 (3) Console\\SendScheduleNotifications は whereBetween の DB 比較のみで JST 09:00 より前の校正予定が前日扱いで通知から漏れていた。いずれも with(job_type) + resolveJstCarbon() 経由に統一し、通知バッチは ±9h バッファ取得 + JST 判定に変更。8時シフト proof で修正前 $ev->start=2026-04-23T23:00:00+09:00（9時間ずれ）→ 修正後 2026-04-24T08:00:00+09:00 を確認。' . "\n\n" . 'あわせて予防的対応として、UserPresenceController（在席状況の自動同期）と Coordinator\\ProjectJobMemberScheduleController（メンバー予定）が「event_item_type_id が付くイベントに proof は含まれない」前提で JST 直接比較していた箇所を、前提に依存しない resolveJstCarbon() 経由へ変更した（後者は返却値の toUtcIso() も廃止）。proof イベントに event_item_type_id を付けて現在進行中の時間帯に設定する再現テストを行い、修正前ロジックでは進行中と判定できず在席に戻ってしまうこと、修正後は正しく status_source=calendar になることを確認済み。現状この前提は成立しているため画面の見た目は変わらず、将来の破綻を防ぐ変更。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>朝9時より前に始まる校正予定が、カレンダーに表示されず工数集計からも漏れていた（8時シフトの方が対象）</li>
    <li>校正コーディネーターの割当画面で、校正者の夕方（15時以降）の予定が表示されず、空いているように見えていた。そのまま割り当てると予定が重なる恐れがあった</li>
    <li>下版日・入稿日・案件メモの日付・交通費の請求日などが、実際より1日前に表示されていた。交通費明細は並び順も狂っていた</li>
    <li>校正カレンダーの「前日」「翌日」ボタンが2日単位で移動していた</li>
    <li>進行表カレンダーのメモが保存できず、エラーになっていた</li>
    <li>深夜0時から朝9時の間に画面を開くと、「今日」が前日として扱われる箇所が多数あった</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>修正・改善内容</h3>
  <ul>
    <li>朝9時より前に始まる校正予定が、カレンダー・ダッシュボード・工数分析に正しく表示・集計されるようにした</li>
    <li>割当画面のタイムラインに、校正者の夕方以降の予定も正しく表示されるようにした</li>
    <li>下版日・入稿日・案件メモ・進行表・管理シート・交通費・派遣契約期間などの日付が、登録したとおりに表示されるようにした（交通費明細の並び順も修正）</li>
    <li>校正カレンダーの「前日」「翌日」ボタンが1日ずつ移動するようにした</li>
    <li>案件カレンダーの初期表示月が、月初・月末で1日ずれないようにした</li>
    <li>進行表カレンダーのメモを保存・編集できるようにした</li>
    <li>校正カレンダー（校正コーディネーター）で、校正者がセットした作業予定の時刻が9時間ずれて表示される問題と、夕方（15時以降）の予定が当日に表示されない問題を修正した</li>
    <li>部署の案件詳細ページとマイ案件の工数分析で、校正ジョブの作業時刻が9時間ずれて表示される問題を修正した</li>
    <li>朝のまとめ通知で、朝9時より前に始まる校正予定が前日扱いとなり通知されない問題を修正した</li>
    <li>深夜〜早朝に画面を開いたときに「今日」が前日になる箇所を全体で洗い出して修正した</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'proof-event-timezone-fix-1',
                'title'        => 'カレンダー：校正ジョブの時刻が9時間ずれる不具合と、修正ページに古い時刻が出る不具合を修正',
                'released_at'  => '2026-08-13',
                'summary'      => 'カレンダーでジョブの時間をドラッグで動かした後にジョブ修正ページを開くと、動かす前の古い時刻が表示される問題を修正しました。あわせて、校正（proof）ジョブの予定を保存するたびに時刻が9時間後ろにずれていく不具合も修正しています。校正ジョブの予定は保存の仕方が通常の予定と異なるにもかかわらず、カレンダーのドラッグ・予定編集・ジョブ修正ページのいずれから保存しても通常の予定と同じ形式で書き込まれていたため、開いて保存するたびに9時間ずつ進んでいました。すでにずれていた本番の予定7件についても正しい時刻に補正済みです。',
                'design_files' => [],
                'claude_notes' => 'events テーブルは job_type=proof の校正ジョブが UTC 保存、通常イベントが JST 保存という混在形式になっている。読み出し側（CalculatesEventTime::resolveJstCarbon / CalendarEventsController / ProofRequestController）はこの規則に従っていたが、書き込み側が常に JST 文字列を書いていたため、proof イベントは保存のたびに +9 時間ずれていた（開く→保存を繰り返すと9時間ずつ累積する）。' . "\n\n" . 'CalculatesEventTime トレイトに書き込み用の逆変換を追加: eventStorageTimezone()（保存TZ判定）/ toEventStorageString()（JST日時→保存形式の文字列）/ rawToJstCarbon()（生値→JST Carbon）。resolveJstCarbon() は rawToJstCarbon() へ委譲する形に整理し、recalcInterruptionMinutes() の旧時刻（$oldStart/$oldEnd）も Carbon::parse による JST 決め打ちからイベントの保存形式に従う解釈へ修正した。' . "\n\n" . '書き込み側は EventController の store() / update() / update_from_calendar() と User\\ProjectJobAssignmentController::update() の4経路すべてを toEventStorageString() 経由に変更。update_from_calendar() は Components/Calendar.vue のドラッグと ProofCoordinator/Assignments/Edit.vue の時刻保存も通る共通経路のため、これで校正コーディネーター画面のずれも解消する。User\\ProjectJobAssignmentController::update() にあった独自の重複時間計算（starts_at を全て JST として比較し increment で累積する方式）は proof で誤差が出るうえ再計算にならないため、共通トレイトの recalcInterruptionMinutes() に委譲した。' . "\n\n" . 'ジョブ修正ページに古い時刻が出る件は別原因。カレンダーのドラッグ（update_from_calendar）が events だけを更新し project_job_assignments を更新していなかったのに対し、修正ページ（AssignmentForm.vue の _isSelfEdit 分岐）は assignment.start_time / desired_time を event より優先して復元していたため。EventController::update() と同じ同期処理を update_from_calendar() にも追加した。ユーザーモードでは start_time=作業開始・desired_time=作業終了として使われている一方、Coordinator 割当では desired_time が締め切り時刻を意味するため、desired_time の同期は自己割当（sender_id = user_id）のときのみに限定し、desired_end_date（締め切り日）は変更しない。' . "\n\n" . '検証はローカルDBに proof イベントが0件だったため、トランザクション内で一時的に job_type=proof に変えて4経路すべてを往復させ、DB生値が UTC・画面表示が JST になること、再保存してもずれないこと、通常イベントの保存形式が変わらないことを確認してロールバックした。本番調査では job_type=proof のイベント11件のうち4件（ev=2802/2840/3073/3718）のずれを検出。判定は project_job_assignments.start_time / desired_time（以前から JST 同期されていた）との一致と、proof_schedules に残っていた作成時の正しい UTC 値（event_id=NULL のレコード id=20 が ev=3718 の元値 01:00〜01:30 を保持）との突合で行った。events 4件と proof_schedules 3件（id=5/8/21）を -9時間 補正し、補正後は全11件が業務時間内（JST 09:00〜17:42）に収まることを確認済み。ev=2840 のみ start_time が NULL で機械的に判定できなかったため、18時以降の校正作業は行わないというユーザーの業務判断で JST 09:00〜13:00 に確定した。なお proof_schedules が指すイベントのうち3件（ev=3059/3315/3811）は assignment が削除済みの孤立イベントで、job_type を引けず JST 解釈にフォールバックするが、生値が JST として自然なため補正対象外とした。PHP のみの変更のため npm run build は不要。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>カレンダー上でジョブの時間をドラッグで動かした後にジョブ修正ページを開くと、動かす前の古い時刻が表示されていた。そのまま保存すると、ドラッグした結果が消えて元の時刻に戻ってしまっていた</li>
    <li>校正ジョブの予定は、カレンダーのドラッグ・予定の編集・ジョブ修正ページのいずれから保存しても、時刻が9時間後ろにずれていた。開いて保存し直すたびに9時間ずつ進んでいくため、17時の予定が翌日の午前2時になるといった状態になっていた</li>
    <li>校正コーディネーターの割当編集画面で時刻を直す操作でも同じずれが発生していた</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>修正・改善内容</h3>
  <ul>
    <li>カレンダーでジョブの時間を動かしたとき、ジョブ側の作業開始・終了時刻も一緒に更新されるようにした。これにより修正ページを開いても動かした後の時刻が正しく表示される</li>
    <li>校正ジョブの予定について、保存時に正しい形式へ変換するようにし、保存のたびに9時間ずれる問題を解消した（カレンダーのドラッグ・予定の編集・新規作成・ジョブ修正ページ・校正コーディネーターの割当編集画面すべてが対象）</li>
    <li>すでにずれていた既存の予定7件（予定4件・校正スケジュール3件）を正しい時刻に補正した</li>
    <li>作業時間の重なりによる中断時間の計算も、校正ジョブの時刻を正しく解釈するようにした</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'diary-comment-notify-1',
                'title'        => '日報：コメントが付いたら「お知らせ」で通知するように',
                'released_at'  => '2026-08-04',
                'summary'      => 'これまで日報にコメントが付いても、日報の作成者本人には何も通知されず、自分から日報を開いて確認するまで気づけませんでした。今回、管理者・リーダー・日報管理者が日報にコメントを書き込むと、コメントを書いた本人以外の日報作成者宛に「お知らせ」（/members/announcements）が自動送信されるようにしました。誰がいつどんなコメントを書いたかがお知らせ一覧・未読バッジに反映されます。',
                'design_files' => [],
                'claude_notes' => 'Diary::addComment() の末尾に notifyCommentToOwner() を追加し、DiaryComment 作成後にコメント投稿者(user_id)と日報作成者(diary->user_id)が異なる場合のみ Announcement(target_type=individual) + AnnouncementRecipient を作成する方式を採用。コメント投稿経路は app/Http/Controllers/Diaries/DiaryInteractionController::markRead() と app/Http/Controllers/DiaryManager/DiaryInteractionController::markRead() の2つが存在するが、いずれも Diary::addComment() を共通で呼んでいるためモデル側1箇所の実装で両経路をカバーできると判断した。既存の Announcement 機能（お知らせ一覧・未読バッジ・AnnouncementRecipient.read_at）をそのまま流用し、新規テーブル・マイグレーションは追加していない。お知らせ本文はプレーンテキスト表示（Show.vue が {{ }} でエスケープ表示）のため、日報詳細ページへのクリック可能なリンクは含めない方針をユーザーに確認済み（本文はコメント投稿者名・日報の日付・コメント本文のみ）。Vue/JS の変更は無いため npm run build は不要、さくらへは PHP ファイルのみ git pull で反映した。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>管理者・リーダーが日報にコメントを書いても、日報を書いた本人には通知が届かず、自分から日報を開いて確認するまで気づけなかった</li>
  </ul>
</section>

<section class="cl-feature">
  <h3>追加した機能</h3>
  <ul>
    <li>日報にコメントが付くと、日報の作成者宛に「お知らせ」（/members/announcements）が自動送信されるようにした</li>
    <li>お知らせには、誰がいつどの日付の日報にどんなコメントを書いたかが表示される</li>
    <li>既存のお知らせ未読バッジにもそのまま反映される</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'prepress-stage-check-1',
                'title'        => '製版伝票ボード：作業チェックを初校/再校/三校/下版の4工程に対応',
                'released_at'  => '2026-07-06',
                'summary'      => '製版伝票ボードの詳細モーダルにある「作業チェック」を、これまでの単一チェックリストから初校・再校・三校・下版の4工程に分けました。各工程で同じ7項目（仕上がりサイズ・トンボ・面付・色数・線数・Nマークのトラップ処理・色調補正）をチェックできるほか、工程ごとに担当した製版部署の作業者を選択できるようになりました。既存のチェック内容はすべて初校工程に引き継がれています。',
                'design_files' => ['STAGECHECK_PLAN1.md', 'STAGECHECK_MANAGER1.md'],
                'claude_notes' => 'prepress_ticket_stage_checks テーブルを新設（prepress_ticket_id + stage enum のunique）し、旧 prepress_tickets.check_* 7カラムはデータを初校行へ移行後に削除。indesign_version/illustrator_version/check_memoは工程共通のためprepress_ticketsに残置。工程行は初回チェック時にfirstOrCreateで遅延作成し、事前に4行を一括生成しない方針。BoardController::updateChecks()をupdateMeta()（indesign/illustrator/memo）とupdateStageCheck()（7チェック+作業者user_id、stage別）に分割。作業者セレクターは既存の「担当色変更」パネルと同じprepressUsers（department.name===\'製版\'）を再利用。codexレビューで3件検出し修正: ①保存成功時にlocalStageChecksのみ更新しticket.stage_checksに反映していなかったためモーダル再オープン時に表示が戻る不具合→syncStageCheckToTicket()で同期、②同一工程への初回チェックが同時に飛ぶとfirstOrCreateがunique制約で競合する可能性→QueryExceptionを捕捉して再取得するリトライを追加、③migration rollback時に旧カラムをfalseで復元し既存チェック値を失う問題→down()内でprepress_ticket_stage_checksの初校行（この時点では未削除）から値を復元するよう修正し、実際にrollback→migrateのラウンドトリップでデータ保持を確認。さくら本番デプロイ時も移行前後でチェック件数（23件）が完全一致することを確認済み。あわせて詳細モーダルのラベル/値間隔をw-32固定幅からgap-2に変更し「1文字アキ」程度に詰め、作成日・入稿日・下版日を1行にまとめた。419（CSRFトークン期限切れ）検知時はwindow.location.reload()で再試行を促すガードも追加。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>製版伝票ボードの「作業チェック」は工程の区別がなく、初校〜下版までの作業状況を1セットのチェックボックスでしか記録できなかった</li>
    <li>誰がその工程を担当したかを記録する手段がなかった</li>
  </ul>
</section>

<section class="cl-feature">
  <h3>追加した機能</h3>
  <ul>
    <li>作業チェックを「初校」「再校」「三校」「下版」の4工程に分割し、それぞれ同じ7項目をチェックできるようにした</li>
    <li>工程ごとに、担当した製版部署の作業者を選択できるようにした</li>
    <li>既存のチェック済みデータはすべて「初校」工程に引き継がれ、消えることはない</li>
    <li>詳細モーダルのラベルと値の間隔を詰め、作成日・入稿日・下版日を1行にまとめて見やすくした</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'actual-copy-1',
                'title'        => 'カレンダー：招待された会議を「実績」として自分の予定にコピーできるように',
                'released_at'  => '2026-07-03',
                'summary'      => '他の人が主催する会議に招待された場合、これまではカレンダー・予定表のどちらからも編集・削除ができませんでした。今回、招待された会議の詳細画面に「実績として記録する」ボタンを追加し、押すとその会議の内容をコピーした自分専用の予定を作成できるようにしました。以後は普通のカレンダー予定として自由に時刻や内容を編集・削除でき、元の会議が主催者側で変更・削除されても影響を受けません。',
                'design_files' => ['ACTUALCOPY_PLAN1.md', 'ACTUALCOPY_MANAGER1.md'],
                'claude_notes' => 'events テーブルに source_schedule_event_id（nullable, onDelete set null）と is_materialized_copy（bool, 独立フラグ）を追加し、ScheduleEventController::materialize() で自分名義の events 行を複製する方式を採用。当初検討した「別テーブルでの表示オーバーレイ方式」は、WorkloadAnalyzerController が Event::where(user_id, ...) で自分名義のイベントのみ集計する実装のため、複製方式でないと工数分析に反映されないと判明し不採用とした。range() 側で自分が既にコピー済みの元イベントを attendeeEvents から除外し重複表示を防止。生成トリガーはユーザーの希望により手動ボタンのみ（自動生成なし）。ユーザー報告の具体事例（本番DB調査）はDB上の孤児レコードではなく、フロント側にスケジュール変更のリアルタイム反映機構が無いことによる表示遅延の可能性が高いと判断し、今回のスコープ外とした。' . "\n\n" . 'カレンダー/スケジュール全体の多角的レビュー（Codex複数回・計6ラウンド）で以下の不具合も発見し修正: ①ScheduleCalendar.vue に materialized イベントハンドラ未実装で /schedule 側の表示が更新されない、②materialize() が meeting_definition_id/destination をコピーしていなかった、③event_item_type_id が null な複製が /schedule に出ない、④authorizeView() が private 可視性の招待イベントを弾いていた（attendee チェックのみに変更）、⑤materialize() で recalcInterruptionMinutes() を呼んでおらず重複時間が反映されなかった、⑥【重要・既存バグ】CalculatesEventTime トレイトの recalcInterruptionMinutes()/EventController・ScheduleEventController の destroy() 内候補クエリが user_id を SELECT していなかったため、重複相手側イベントの interruption_minutes 再計算が常に 0 にリセットされてしまう不具合が本機能と無関係に既存していた（3箇所で get([\'id\',\'starts_at\',\'ends_at\',\'project_job_assignment_id\']) に user_id を追加して修正）、⑦UserCalendar.vue の allEvents で companyEvents と personalEvents の id 重複除去がなく、event_item_type_id 付きの個人予定が /calendar で二重表示される既存バグも発見し dedup ロジックを追加、⑧source_schedule_event_id が nullOnDelete で消えると複製判定ができなくなる問題を is_materialized_copy の独立カラムで解消、⑨materialize() の同時リクエストでの unique 制約違反(500)を catch して 422 に変換、⑩辞退済み(status=declined)の attendee が materialize できてしまう穴を修正。また EventController::update()/destroy()/update_from_calendar() に room_reservation_id の編集不可ガードが無く、ScheduleEventController 側にしか無かった不整合も発見し同様のガードを追加した。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>カレンダーは自分の1日の作業タイムテーブルを記録するものだが、他人が主催する会議に招待された予定は編集・削除ができず、実際は30分で終わったのに60分の会議として表示され続けるなど、実態と合わない状態になっていた</li>
    <li>主催者が予定を変更・削除しない限り、招待された側では一切手を出せなかった</li>
  </ul>
</section>

<section class="cl-feature">
  <h3>追加した機能</h3>
  <ul>
    <li>招待された会議の詳細画面に「実績として記録する」ボタンを追加（隣の？アイコンで説明を表示）</li>
    <li>押すと、その会議の内容をコピーした自分専用の予定が作成される</li>
    <li>以後はコピーした予定を通常のカレンダー予定として自由に時刻・内容を編集・削除できる</li>
    <li>元の会議（スケジュール側）が後で変更・削除されても、既にコピーした自分の実績には影響しない</li>
    <li>コピー済みの会議は工数分析・レポートにも自分の作業時間として正しく反映される</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'iruka-board-fix-1',
                'title'        => '在籍ボード：ステータス反映不具合・モバイル会社切替・更新時刻表示を改善',
                'released_at'  => '2026-07-03',
                'summary'      => '在籍ボードのステータス変更が、カレンダー予定によって直後に上書きされてしまう不具合を修正しました。またモバイル(iOS Safari)でステータス保存に失敗した際に無反応で閉じていた問題にエラー表示を追加。SuperAdminがモバイルから会社コンテキストを切り替えられず部署タブが表示されない問題も修正しました。あわせて更新時刻を「〇時間前」から実際の時刻表示に変更し、視認性を改善しています。',
                'design_files' => [],
                'claude_notes' => 'UserPresenceController::syncCalendarStatus() の手動優先チェックを status_changed_at (新規カラム) で判定するよう修正。当初 updated_at で判定していたが、PresenceBoardSettingsController::update() の並び替え保存でも updated_at が進んでしまい誤判定するとCodexレビューで指摘され修正。IrukaMobileStatusButton.vue の楽観的クローズ(先にモーダルを閉じる)はiOS Safari対策として過去コミット(85965f9c3)で意図的に入れられていたものと判明したため維持し、失敗時のトースト表示のみ追加。SuperAdminContextSwitcher をAppLayout.vueのモバイル用レスポンシブナビゲーションメニューにも追加。IrukaBoard.vue の formatTime() を相対時間表示から絶対時刻表示(当日はHH:mm、それ以前はMM/DD HH:mm)に変更し、文字色を text-gray-300 から text-black/80 に変更。グループヘッダーに「最終更新」ラベルを追加。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>在籍ボードのステータス更新モーダルで、会議・来客対応などカレンダー予定が入っている時間帯にステータスを手動変更しても、直後の自動同期でカレンダー由来の値に戻されてしまい「押しても切り替わらない」ように見えていた</li>
    <li>モバイル(iOS Safari)でステータス保存に失敗した場合、エラー表示がないままモーダルだけが閉じ、実際には更新されていないことに気づけなかった</li>
    <li>SuperAdmin がモバイル画面から会社コンテキストを切り替える手段がなく、部署タブが表示されず全メンバーが1グループにまとめて表示されていた</li>
    <li>更新時刻が「1時間前」のような相対表示で、実際に何時に更新されたのか分かりにくかった</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>修正・改善内容</h3>
  <ul>
    <li>進行中のカレンダー予定開始後に手動でステータス変更した場合は、その予定が終わるまで手動設定を優先するようにした</li>
    <li>モバイルでステータス保存に失敗した場合、エラーメッセージ（トースト）を表示するようにした</li>
    <li>モバイルのハンバーガーメニューから会社コンテキスト（表示する会社）を切り替えられるようにした（SuperAdmin向け）</li>
    <li>在籍ボードの更新時刻を、当日分は実際の時刻（例: 14:32）、前日以前は日付+時刻で表示するように変更した</li>
    <li>更新時刻の文字色を薄いグレーから濃いグレー（黒に近い色）に変更し、見やすくした</li>
    <li>「出社中」グループのヘッダー右端に「最終更新」ラベルを追加し、右側の数字が更新時刻であることを分かりやすくした</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'management-template-1',
                'title'        => '管理シート：テンプレート管理機能を追加',
                'released_at'  => '2026-06-30',
                'summary'      => '管理シート用テンプレートを一覧・新規作成・編集・削除できる専用画面を追加しました。案件詳細の管理シートタブから開き、保存した列構成を新しい管理シートへ適用できます。',
                'design_files' => ['MANAGEMENT_TEMPLATE_PLAN1.md', 'MANAGEMENT_TEMPLATE_MANAGER1.md'],
                'claude_notes' => 'ProgressTemplateのsheet_type=managementを正として専用ManagementTemplateControllerとInertia画面を追加。旧WorkflowTemplateは互換性維持のため存置し、新機能には接続しない。進行管理用と管理シート用のテンプレート一覧・作成モーダルを種別分離し、本人作成または共有テンプレートのみ参照可能、編集削除は本人またはAdmin/SuperAdminに限定。',
                'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>管理シートテンプレート管理</h3>
  <ul>
    <li>管理シートタブの「テンプレート管理」から専用一覧を開けるようになった</li>
    <li>テンプレート名・説明・共有設定・列とステージの構成を新規作成・編集できる</li>
    <li>不要になったテンプレートを一覧から削除できる</li>
    <li>作成したテンプレートを管理シートの新規作成時に選択して列構成を引き継げる</li>
    <li>進行管理表用テンプレートと管理シート用テンプレートを分けて表示するようになった</li>
  </ul>
</section>
HTML,
            ],
            // NSystem normalized database - 2026-06-19
            [
                'version'      => 'nsystem-schema-1',
                'title'        => '入試問題DBデモ：5年度対応のデータベース構造へ更新',
                'released_at'  => '2026-06-19',
                'summary'      => '学校、年度、試験、Nコード、問題・解答を分離したNSystem専用テーブルへ移行しました。既存の問題は2024年度として登録し、将来5年度分を同じ学校・試験系列で比較できる構造にしました。',
                'design_files' => ['NDBSCHEMA_PLAN1.md', 'NDBSCHEMA_MANAGER1.md'],
                'claude_notes' => 'NSystemテーブルをn_プレフィックスの11テーブルへ正規化。学校は内部IDとNコード先頭3文字、試験は年度とNコード全体、問題・解答はdocument_typeで管理。旧3テーブルはn_legacy_*へ退避。2024年の有効158試験、問題2244件、解答2376件を移行。仮コード464Fは464Nへ誤統合せず監査テーブルで未解決として保持。検索・一覧・大問表示を新構造へ切替。',
                'body'         => <<<'HTML'
<section class="cl-fix">
  <h3>変更内容</h3>
  <ul>
    <li>学校マスターと年度別学校名を分離し、名称変更を履歴として保存可能にした</li>
    <li>Nコード全体を年度別試験へ登録し、問題・解答を試験へ紐付けた</li>
    <li>2024年度の既存データを新テーブルへ移行した</li>
    <li>旧データは検証用のlegacyテーブルへ保持した</li>
    <li>取込元の不明コードを監査テーブルで追跡できるようにした</li>
  </ul>
</section>
HTML,
            ],
            // NSystem client demo search - 2026-06-19
            [
                'version'      => 'nsystem-search-1',
                'title'        => '入試問題DBデモ：検索精度とリアルタイム検索を改善',
                'released_at'  => '2026-06-19',
                'summary'      => 'クライアント提案用の入試問題DBデモで、入力語を含まない問題まで表示される全文検索の誤ヒットを解消しました。入力中のリアルタイム検索、一致箇所の前後表示、検索方法・科目・学校・カテゴリの絞り込み、対象大問への直接移動を追加しました。',
                'design_files' => ['NSEARCH_PLAN1.md', 'NSEARCH_MANAGER1.md'],
                'claude_notes' => 'NQuestionSearchServiceでMySQL ngram FULLTEXTを候補抽出に限定し、エスケープ済みリテラルLIKEで最終一致を保証。exact/all/anyの3モード、20件ページング、安全なbefore/match/afterスニペットを実装。検索画面をNSystem専用レイアウトのInertia/Vueページへ移行し、300ms debounce、IME composition、AbortController、URL状態保持を追加。社内AppLayoutは外部ゲスト向けデモには使用していない。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>日本語全文検索のngram分割により、「平安時代」の検索で「大正時代」など、入力した文字列そのものを含まない問題も表示されていました。また、結果には本文先頭部分しか表示されず、どこが一致したのか確認しにくい状態でした。</p>
</section>
<section class="cl-fix">
  <h3>改善内容</h3>
  <ul>
    <li>入力した文字列が実際に問題本文へ存在することを確認してから結果を表示</li>
    <li>入力中に結果を更新するリアルタイム検索と20件ごとのページ表示</li>
    <li>「そのまま含む」「すべての語」「いずれかの語」の3検索方法</li>
    <li>科目・学校・カテゴリによる絞り込み</li>
    <li>一致語を中心に前後の本文を表示し、該当箇所を強調</li>
    <li>検索結果から該当する学校・科目・大問へ直接移動</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'nsystem-schema-2',
                'title'        => '入試問題DBデモ：年度別Mコードと学校一覧の年度切替に対応',
                'released_at'  => '2026-06-19',
                'summary'      => '5年度分のMコード掲載順を年度ごとに取り込み、学校一覧を選択年度のMコード順で表示するよう改善しました。問題文書がある年度だけ切り替えボタンを表示するため、現状のデモでは2024年度のみ選択できます。',
                'design_files' => ['NDBSCHEMA_PLAN1.md', 'NDBSCHEMA_MANAGER1.md'],
                'claude_notes' => 'n_publication_entriesへschool_idとexam_idを直接追加し、n_publication_entry_examsを廃止。NPublicationCatalogImportServiceで2022-2026 Excelをヘッダー名で読込み、2025/2026 M109は4551/4751の2行へ分割、2026 M106 4331→4335は監査注記を残して4331で登録。/n-demo一覧は選択年度のmikuni_code昇順、年度ボタンはpublicationEntries.exam.documentsが存在する年度のみ表示。',
                'body'         => <<<'HTML'
<section class="cl-fix">
  <h3>追加内容</h3>
  <ul>
    <li>2022年度から2026年度までのMコード掲載順を年度別に取り込めるようにした</li>
    <li>学校一覧は選択年度のMコード順で並ぶようになった</li>
    <li>年度ボタンは問題文書が登録済みの年度だけを表示するため、現状は2024年度のみ表示する</li>
    <li>2025年以降の開智中学校と開智所沢中等教育学校のM109共有を正式例外として保持する</li>
    <li>2026年の江戸川学園取手の表記変更は監査用に残しつつ、現状運用に合わせて4331で扱う</li>
  </ul>
</section>
HTML,
            ],
            // ─────────────────────────────────────────────────────────────
            // 0h. ANNOUNCEMENT-DRAFT-1 — 2026-06-01
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'announcement-draft-1',
                'title'        => 'お知らせ通知：Leader 追加・下書き機能の追加',
                'released_at'  => '2026-06-01',
                'summary'      => 'Leader ロールでもお知らせ通知を送信できるようになりました。また、Clerk・Leader 両方でお知らせを「下書き」として保存し、確認後に送信できる機能を追加しました。下書き中は受信者には表示されません。',
                'design_files' => [],
                'claude_notes' => 'announcements テーブルに status カラム追加（draft/sent、デフォルト sent）。Leader\\AnnouncementController を新規作成（LeaderMiddleware = 全 Leader + Admin + SuperAdmin が対象、部署リーダー限定なし）。ClerkMiddleware は部署リーダーのみ許可のまま。受信者側 AnnouncementController に status=sent フィルタを追加（下書きは受信者の受信箱に表示されない）。下書き保存時も recipients テーブルに保存済みなので詳細画面で「送信予定 N 人」を事前確認できる。下書き Edit フォームは宛先変更も可能。送信は詳細画面の POST .../send で status を sent に更新するだけ。routes/web.php の leader グループと clerk グループ両方に announcements.send ルートを追加。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>お知らせ通知機能は Clerk ロール以上にのみ存在し、Leader はお知らせを送信できませんでした。また、作成したお知らせは即時送信しかできず、事前確認してから送信するワークフローに対応していませんでした。</p>
</section>

<section class="cl-fix">
  <h3>追加内容</h3>
  <ul>
    <li>Leader ロール（部署リーダーでなくても全 Leader）でお知らせ通知を送信できるようになった（leader/announcements）</li>
    <li>作成フォームに「下書き保存」ボタンを追加。送信せずに内容を保存しておける</li>
    <li>下書きは受信者の受信箱には表示されない。送信後に初めて相手に届く</li>
    <li>一覧画面が「下書き」「送信済み」の2テーブルに分割された</li>
    <li>下書き詳細画面から「送信する」ボタンで即時配信できる</li>
    <li>下書き編集時は宛先（全員・社員のみ・個別選択）も変更可能</li>
    <li>送信済み一覧にタイトル/内容での検索・年月フィルタを追加</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 0g. CLIENT-EDIT-1 — 2026-05-31
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'client-edit-1',
                'title'        => '案件編集画面：クライアントを変更できるように改善',
                'released_at'  => '2026-05-31',
                'summary'      => '案件編集画面（案件編集）でクライアントを変更できるようになりました。仮登録クライアントを後から正式クライアントへ差し替えたい場合など、統合・削除をせずにクライアントを付け替えられます。',
                'design_files' => [],
                'claude_notes' => 'Edit.vue のクライアント欄を readonly から Create.vue と同等のオートコンプリートUIに変更。clientCodeInput（コード検索）・client_name（名前検索）の2入力 + サジェストドロップダウン。coordinator.clients.json エンドポイントを利用。form.client_id は既存の useForm に含まれており、update() の validation にも client_id:required が存在するため、バックエンド変更なし。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>案件作成後にクライアントを変更したい場合（例：仮登録クライアントで作成した案件を後から正式クライアントへ差し替えたい）、クライアントの統合・削除をしないと変更できませんでした。仮クライアントを他の案件でも使用している場合は身動きが取れない状態でした。</p>
</section>

<section class="cl-fix">
  <h3>改善内容</h3>
  <ul>
    <li>案件編集画面のクライアント欄が編集できるようになった（従来は表示のみで変更不可）</li>
    <li>クライアントコード（Client ID）または名前のいずれかを入力するとオートコンプリートで候補が表示される</li>
    <li>キーボード操作（↑↓Enter）でも候補を選択可能</li>
    <li>クライアントを変更して「更新」ボタンを押すと案件に反映される</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 0f. CLIENT-UPDATE-1 — 2026-05-26
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'client-update-1',
                'title'        => 'クライアント管理：全ロール統一・任意統合・重複検知精度向上・登録エラー修正',
                'released_at'  => '2026-05-26',
                'summary'      => 'Leader/Coordinator のクライアント管理画面を SuperAdmin と同じ構成に統一しました。重複チェックページに「任意のクライアントを選んで統合」機能を追加。「その他」と「そのほか」など漢字・ひらがなの表記ゆれも重複として検知するよう改善。Leader がクライアントIDを保存できなかった問題も解消しました。',
                'design_files' => [],
                'claude_notes' => 'ClientController: store()/update() の client_code unique バリデーションを非admin時は where(company_id) スコープに変更（Leader が他社と同コードを使えなかった問題の解消）。normalizeClientName() の mb_convert_kana フラグを h→H に修正（半角カタカナ→全角に統一してから c で全角カタカナ→ひらがなの順に変更）し、str_replace("他","ほか") を追加。Edit.vue/Create.vue からロール別分岐を削除して全ロール共通の全部署選択UIに統一。DuplicateCheck.vue に任意選択マージ機能（検索→選択→残す指定→統合）を追加。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>Leader・Coordinator がクライアント管理を開くと SuperAdmin と異なるレイアウト（制限付きビュー）が表示されており、一部のボタンや編集項目が使えない状態だった</li>
    <li>「その他」と「そのほか」のように漢字とひらがなで書き方が違うだけの同一クライアントが、重複として検知されず二重登録されることがあった。また半角カタカナと全角カタカナの違いも検知できていなかった</li>
    <li>Leader がクライアントIDを入力・保存しても反映されない（エラーも出ずに無視される）という報告があった</li>
    <li>重複チェックは自動検出のみで、手動で「このクライアントとこのクライアントを統合したい」という操作ができなかった</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li><strong>全ロール画面統一：</strong>Leader・Coordinator・Clerk のクライアント管理画面が SuperAdmin と同じ構成になった。テーブル表示・編集ボタン・削除ボタン・部署の複数選択がすべて使えるようになった</li>
    <li><strong>重複検知の精度向上：</strong>「その他」と「そのほか」（漢字・ひらがなの違い）を同一として検知するようになった。半角カタカナと全角カタカナの違いも吸収して比較するよう改善した</li>
    <li><strong>クライアントID保存エラーの解消：</strong>Leader が他社で使われているクライアントIDと同じ値を入力するとエラーになっていた（他社の情報は見えないため原因不明に見えていた）。自社内のみでの重複チェックに変更し、正常に保存できるようになった</li>
    <li><strong>任意統合機能の追加：</strong>重複チェックページに「任意のクライアントを選んで統合」セクションを追加。名前やIDで検索してクライアントを複数選び、残すクライアントをラジオボタンで指定して統合できる。自動検出リストに出てこない組み合わせでも使用可能</li>
  </ul>
</section>

<section class="cl-note">
  <h3>補足</h3>
  <ul>
    <li>任意統合は「重複チェック」ページ内の折りたたみセクションに配置されています（初期表示は開いた状態）</li>
    <li>統合すると、削除されるクライアントに紐づいていた案件がすべて残すクライアントへ移動します。この操作は取り消せないため、統合前に確認ダイアログが表示されます</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 0e. DEDUP-1 — 2026-05-24
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'dedup-1',
                'title'        => 'クライアント管理：重複チェック機能追加・部署フィルターボタン追加',
                'released_at'  => '2026-05-24',
                'summary'      => 'クライアント一覧に「重複チェック」ボタンを追加。伝票番号重複・コード欠損同名・名前類似（カタカナ/全角半角差異）の3ルールで疑わしいペアを一覧表示し、残すクライアントを選んで一括統合できます。admin/leader/coordinator の全ロール対応。クライアント管理とユーザー管理の部署フィルターボタン並び順も「情報出版→製版→オンデマンド」に固定しました。',
                'design_files' => ['DEDUP_PLAN1.md', 'DEDUP_MANAGER1.md'],
                'claude_notes' => 'ClientController に duplicateCheckPage()・batchMerge() を追加。normalizeClientName() を拡張（mb_convert_kana h/c で半角・全角カタカナをひらがなに統一）。routes/web.php の admin/leader/coordinator 3グループに clients/duplicate-check と clients/batch-merge を追加（Resource より前に定義）。Clients/DuplicateCheck.vue 新規作成（使い方ガイド折りたたみ付き）。Clients/Index.vue・Admin/Users/Index.vue に部署フィルターボタンと固定ソート順を追加。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>クライアントが名前表記のゆれ（カタカナ/ひらがな・全角/半角・空白有無など）や伝票番号の入力漏れにより、実質同一のクライアントが重複登録されることがあった</li>
    <li>重複に気づかず案件が別々のクライアントに紐づくと、集計・検索・統合の際に支障が出ていた</li>
    <li>クライアント管理の部署フィルターボタンの並び順が五十音順になっており、実際の業務部署の並びと異なっていた</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li>クライアント一覧に「重複チェック」ボタンを追加。ページに遷移してDBを全件スキャンし、疑わしいペアを一覧表示する</li>
    <li>重複の検出ルールは3種類：①伝票番号の完全一致（コード重複）、②片方にコードなし・名前完全一致（コード欠損）、③名前を正規化後に一致（名前類似 — 空白・カタカナ/ひらがな・全角半角差異を吸収）</li>
    <li>各ペアにはクライアント名・伝票番号・案件数・登録日を並べて表示。案件数が多い方をデフォルトで「残す」に自動選択</li>
    <li>チェックボックスで複数ペアを選択し、「選択した〇件を統合」ボタンで一括統合できる。統合は既存の安全なDB処理（トランザクション）を使用</li>
    <li>使い方ガイドを折りたたみ式で掲載（初期表示は開いた状態）</li>
    <li>クライアント管理・ユーザー管理の部署フィルターボタンの並び順を「情報出版→製版→オンデマンド」の固定順に統一</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 0d. MISC-FIX-1 — 2026-05-24
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'misc-fix-1',
                'title'        => '役職称号の全ロール対応・クライアント管理403修正・在席ボード名前幅拡張',
                'released_at'  => '2026-05-24',
                'summary'      => '役職称号（係長・主任）を admin/leader に限らず全ロールのユーザーに設定できるようにしました。クライアント管理で新規作成直後に「編集」が403になる問題を leader/coordinator/clerk を含む全ロールで修正。在席ボードのメンバー名が5文字で切れていたのを8文字程度まで表示できるよう拡張しました。',
                'design_files' => [],
                'claude_notes' => 'PositionTitlesSeeder に主任(sort_order=9)を追加。Admin/UserController・Leader/UserManagementController の positionTitles 渡しを全件統合し role フィルター廃止。CSV インポートの leader 限定制限も削除。ClientPolicy::view()/update() を superadmin/admin は無条件許可、leader/coordinator/clerk は company_id 一致または null の場合は通すよう変更（delete は update に委譲なので自動対応）。IrukaBoard.vue の名前 span を w-16 → w-28 に変更。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>役職称号（係長など）が admin/leader ロールのユーザーにしか設定できず、coordinator や user など他のロールには表示されなかった</li>
    <li>クライアント管理でユーザーが新規作成したクライアントを即座に「編集」しようとすると403エラーが発生していた（company_id が null の場合にポリシーが弾いていた）。leader・coordinator でも同様の問題が起きうる状態だった</li>
    <li>在席ボードのメンバー名が約5文字で省略されており、名前が長いメンバーのフルネームが確認できなかった</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>修正内容</h3>
  <ul>
    <li>役職称号に「主任」を新規追加（係長の次）。全ロールのユーザー作成・編集フォームで選択できるようになった</li>
    <li>クライアント管理の認可ポリシーを修正。superadmin/admin は全クライアントを管理可能、leader/coordinator/clerk は同一会社のクライアントを管理可能（company_id 未設定の場合も許可）</li>
    <li>在席ボードのメンバー名表示幅を拡張し、7〜8文字程度まで省略なく表示されるようになった</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 0c. PJOB1 — 2026-05-23
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'pjob-manager-1',
                'title'        => '案件管理強化：CSV一括登録・担当営業・セッション維持・重複チェック',
                'released_at'  => '2026-05-23',
                'summary'      => 'coordinator の案件新規作成フォームに担当営業・製版入稿日・下版日を追加。案件一覧から CSV 一括登録（No列自動判定・Shift-JIS対応・クライアント/営業担当インラインマッチング）が可能になりました。製版ボードにもサンプル CSV ダウンロードボタンを追加。長時間放置後の操作不能問題を解消し、受注番号の重複登録防止チェックも追加しています。',
                'design_files' => ['PJOB_PLAN1.md', 'PJOB_MANAGER1.md'],
                'claude_notes' => '詳細は z_instructions/archived/PJOB_PLAN1.md および PJOB_MANAGER1.md を参照。DB: project_jobs に sales_rep/sales_rep_id/plate_submission_date/plate_down_date 追加（migration 済み）。coordinator CSV ルート・コントローラーを新設（prepress とは完全分離）。No列の有無を header[0] で自動判定（detectNoColumnOffset）。Keep-Alive Ping は AppLayout.vue に 10 分間隔。coordinator store/update に jobcode 重複チェック追加（prepress は実装済み）。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>coordinator の案件登録フォームに担当営業や製版日程を入力する手段がなく、大量の案件を CSV から一括登録する機能もありませんでした。長時間ページを開いたままにするとセッションが切れて操作できなくなる問題もありました。</p>
</section>

<section class="cl-fix">
  <h3>追加・改善内容</h3>
  <ul>
    <li>coordinator 案件新規作成フォームに「担当営業」（dropdown + フリーテキスト）・「製版入稿日」・「下版日」を追加した</li>
    <li>coordinator 案件一覧から CSV 一括登録ができるようになった（会社既存の受注 CSV をそのままアップロード可能）</li>
    <li>CSV のクライアント名・営業担当名はファジーマッチングで自動解決。未マッチ時はその場で新規登録ができる</li>
    <li>CSV の「No（行番号）」列はあってもなくても自動判定して正しく読み込む</li>
    <li>Shift-JIS（Excel 保存形式）の CSV にも対応している</li>
    <li>製版ボード（prepress）の CSV 確認画面にサンプル CSV ダウンロードボタンを追加した</li>
    <li>長時間ページを開いたままにしてもセッションが切れなくなった（10 分ごとに自動的に接続を維持）</li>
    <li>coordinator で案件を登録・編集する際、受注番号（伝票番号）が既存案件と重複していると警告が表示されるようになった</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 0a. CLIENTCODE — 2026-05-21
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'client-code',
                'title'        => 'クライアントIDの追加と重複チェックの改善',
                'released_at'  => '2026-05-21',
                'summary'      => 'クライアントに業務用の識別コード（クライアントID）を設定できるようになりました。また、クライアント名の重複チェックのロジックも見直し、より正確に判定されるようになっています。',
                'design_files' => ['CLIENTCODE_PLAN1.md', 'CLIENTCODE_MANAGER1.md'],
                'claude_notes' => '詳細は z_instructions/archived/CLIENTCODE_PLAN1.md および CLIENTCODE_MANAGER1.md を参照。client_code カラム追加（マイグレーション済み）、重複チェックは client_code の有無で3パターン分岐。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>クライアントの管理をシステム内部のID番号だけで行っていたため、業務で使い慣れた独自のコードで検索・管理する手段がありませんでした。また、同じ名前のクライアントが重複登録されてしまうことがありました。</p>
</section>

<section class="cl-fix">
  <h3>追加・改善内容</h3>
  <ul>
    <li>クライアントに業務用の「クライアントID」を設定できるようになった（登録・編集・一覧すべての画面で対応）</li>
    <li>クライアントID が設定されている場合は、IDが一致しないと同名でも別クライアントとして扱えるようになった</li>
    <li>クライアント名の重複チェックがより正確になった（ID有無・名前の組み合わせで3パターン判定）</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 0b. IRUKA — 2026-05-15
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'iruka-board',
                'title'        => 'イルカボード（在籍管理）の新設',
                'released_at'  => '2026-05-15',
                'summary'      => 'メンバー全員の在籍状況をリアルタイムで確認・変更できる「イルカボード」を追加しました。18種類のステータスから選べ、ヘッダーに常時表示されます。退社ステータス設定時の自動日報作成にも対応しています。',
                'design_files' => ['IRUKA_PLAN1.md', 'IRUKA_MANAGER1.md'],
                'claude_notes' => '詳細は z_instructions/archived/IRUKA_PLAN1.md および IRUKA_MANAGER1.md を参照。Phase 1〜9 完了。user_presence_statuses テーブル。30秒ポーリング。ヘッダーの IrukaStatusBadge・IrukaStatusModal が中核コンポーネント。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>社内にいるメンバーが今どういう状況なのか（在席・外出・テレワーク等）をすぐに確認する手段がありませんでした。電話やチャットで確認する必要があり、手間がかかっていました。</p>
</section>

<section class="cl-fix">
  <h3>追加内容</h3>
  <ul>
    <li>全ページのヘッダーに自分のステータスが常時表示されるようになった。クリックするとステータスを変更できる</li>
    <li>「在席」「外出」「テレワーク」「有給休暇」「離席」など18種類のステータスから選択可能</li>
    <li>コメント（一言メモ）を添えてステータスを設定できる</li>
    <li>ダッシュボードに「イルカボード」として全メンバーの状況が一覧表示されるようになった（30秒ごとに自動更新）</li>
    <li>部署ごとのフィルター表示に対応（情報出版・製版・オンデマンド・全部署）</li>
    <li>他のメンバーの名前をクリックして、そのメンバーのステータスを変更することもできる</li>
    <li>「退社」ステータスを設定した際に、その日の日報がまだ作成されていない場合は自動で日報が作成されるようになった</li>
    <li>Admin・Leaderがイルカボードのメンバー表示順・表示/非表示を管理できるようになった</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 0c. SCRIPTS — 2026-05-16
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'scripts',
                'title'        => 'スクリプトツールの追加',
                'released_at'  => '2026-05-16',
                'summary'      => '業務効率化のための「スクリプトツール」セクションをヘッダーに追加しました。Admin・Leader（権限設定次第）がアクセスでき、各種業務ツールをここから呼び出せるようになっています。',
                'design_files' => ['SCRIPT_PLAN1.md', 'SCRIPT_MANAGER1.md'],
                'claude_notes' => '詳細は z_instructions/archived/SCRIPT_PLAN1.md および SCRIPT_MANAGER1.md を参照。scripts テーブル（slug, title, description, component_key）。コンポーネントは resources/js/Components/Scripts/ に配置。SCRIPTS_SECTION_GUIDELINES.md（z_instructions/ に現存）も参照。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>業務で繰り返し行う作業（データ整理・一括処理など）をシステム上で実行できる仕組みがなく、手作業や外部ツールに頼る必要がありました。</p>
</section>

<section class="cl-fix">
  <h3>追加内容</h3>
  <ul>
    <li>ヘッダーに「スクリプト」ボタンを追加。クリックするとスクリプトツールの一覧ページへアクセスできる</li>
    <li>各スクリプトのページでは、ボタン操作や簡単なフォーム入力で業務処理を実行できる</li>
    <li>アクセス権限はAdmin・SuperAdmin、および権限設定されたLeaderのみ（一般ユーザーには非表示）</li>
    <li>今後、新しい業務ツールはここに追加されていく予定</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 0d. WORKFLOW + PROCESS — 2026-05-14
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'workflow-sheet',
                'title'        => '工程シートの新設',
                'released_at'  => '2026-05-14',
                'summary'      => '案件に「工程シート」を追加できるようになりました。進行管理表と同様に担当者を登録・完了管理でき、カレンダーのイベントから作業時間を自動集計します。また、案件詳細に「項目リスト」タブが追加され、作業項目の登録・確認が一元管理できます。',
                'design_files' => ['PROCESS_PLAN1.md', 'PROCESS_MANAGER1.md', 'WORKFLOW_V2_PLAN1.md', 'WORKFLOW_V2_PLAN2.md', 'WORKFLOW_V2_PLAN3.md', 'WORKFLOW_V2_MANAGER1.md', 'WORKFLOW_V2_MANAGER2.md', 'WORKFLOW_V2_MANAGER3.md'],
                'claude_notes' => '詳細は z_instructions/archived/PROCESS_PLAN1.md / WORKFLOW_V2_PLAN*.md / WORKFLOW_V2_MANAGER*.md を参照。workflow_sheets / workflow_rows / workflow_cells / workflow_templates テーブル。工程シートは Coordinator/WorkflowSheets/Show.vue。進行表との違い: 工程シートは時間軸ベースで担当者1名/セル。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>案件の作業工程を管理する専用の仕組みがなく、進行管理表と予定管理が分離していました。担当者を設定しても実際の作業時間がシステムに反映されず、工数集計を手作業で行う必要がありました。</p>
</section>

<section class="cl-fix">
  <h3>追加内容</h3>
  <ul>
    <li>案件に「工程シート」を追加できるようになった。テンプレートから工程の雛形を作成し、担当者を登録・完了管理できる</li>
    <li>工程セルに担当者を登録すると、カレンダーのイベントから作業時間が自動で集計されて表示される</li>
    <li>担当者の完了操作・未完了への差し戻しが工程シート上から直接できる</li>
    <li>案件詳細に「項目リスト」タブを追加。作業項目（組版・校正・修正など）を一覧登録・管理できるようになった</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 0e. GHOST — 2026-05-13
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'ghost-user',
                'title'        => 'テストユーザー（ゴーストユーザー）機能の追加',
                'released_at'  => '2026-05-13',
                'summary'      => 'Coordinatorが仮のテストユーザーを作成し、ジョブ割り当ての流れを実際のユーザー操作で確認できるようになりました。テストユーザーは14日間で自動削除され、正規のユーザーリストには影響しません。',
                'design_files' => ['GHOST_PLAN1.md', 'GHOST_MANAGER1.md'],
                'claude_notes' => '詳細は z_instructions/archived/GHOST_PLAN1.md および GHOST_MANAGER1.md を参照。users テーブルに is_ghost / ghost_owner_id / ghost_expires_at カラム追加済み。GhostUserController でセッション切り替え。GlobalScope でゴーストユーザーをリストから除外。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>Coordinatorがジョブの割り当てから完了までの流れを実際の画面で確認しようとすると、テスト用に別のユーザーアカウントが必要でした。テスト用アカウントを作ると正規のユーザーリストが汚れてしまうという問題がありました。</p>
</section>

<section class="cl-fix">
  <h3>追加内容</h3>
  <ul>
    <li>Coordinatorのダッシュボードから「テストユーザー」を1つ作成できるようになった</li>
    <li>テストユーザーのボタンをクリックするだけで、そのユーザーとしてサイトを操作できる（別ログイン不要）</li>
    <li>テストユーザーはジョブ受信・マイジョブBOX・進行表からの自己割当・完了操作が確認できる</li>
    <li>テストユーザーは自分の作成したCoordinatorにのみ見える（ユーザー一覧・進行表・メンバー選択には表示されない）</li>
    <li>作成から14日後に自動で削除される</li>
    <li>ジョブ割り当て画面では「[テスト]」ラベル付きで末尾に表示される</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 1. REPAIR5 — 2026-05-23
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'repair-5',
                'title'        => '案件・ジョブ・日報の不具合修正と機能改善',
                'released_at'  => '2026-05-23',
                'summary'      => 'ユーザーから寄せられた不具合・使い勝手の問題16項目を修正しました。日報のタイムライン操作、案件一覧の表示カスタマイズ、ジョブ重複防止など多方面を改善しています。',
                'design_files' => ['REPAIR_PLAN5.md', 'REPAIR_MANAGER5.md'],
                'claude_notes' => '詳細は z_instructions/archived/REPAIR_PLAN5.md および REPAIR_MANAGER5.md を参照。R5-01〜R5-16 の16タスク。R5-16は後から追加（日報タイムライン編集・カレンダー連動）。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>日常業務で気になっていた「小さな不具合」や「もう少し便利にしてほしい」という要望を16項目にまとめ、一括して修正・改善しました。</p>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li>通知ページの時間表記が「15時：40」のように表示されていたのを「15:40」に修正</li>
    <li>案件一覧のお気に入り星をクリックしても反応しない問題を修正（進行表では動いていたが案件一覧では未実装だった）</li>
    <li>案件スケジュールパネルでCSVボタンが2つ重複して表示されていた問題を解消</li>
    <li>進行管理表ジョブのタイトル表記が全角ハイフン「ー」とアンダーバー「_」で不統一だったのをアンダーバーに統一</li>
    <li>ジョブ編集時に開始時刻が常に現在時刻に上書きされてしまう問題を修正（編集時は元の時刻を保持するように）</li>
    <li>案件一覧に伝票番号のカラムを追加。表示する列（登録日・伝票番号・クライアント名・ステータス）を各自カスタマイズできるようになった</li>
    <li>スケジュールCSVや案件CSVのインポートがShift-JIS + CRLF（Excelで保存した形式）でも正しく読み込めるようになった</li>
    <li>進行管理表からジョブを割り当てても担当者名が進行表に表示されない問題を修正</li>
    <li>進行管理表から「完了」「未完了に戻す」を操作しても反映されないことがあった問題を修正。操作後にモーダルが自動で閉じるようになった</li>
    <li>伝票画像を登録・削除してもモーダルを閉じるまで画面に反映されない問題を修正（登録・削除直後に画面が更新されるようになった）</li>
    <li>マイジョブBOXで「予定をセット」を何度も押すと同じジョブが際限なく増える問題を修正。既に登録済みのジョブには「登録済」バッジを表示するようになった</li>
    <li>日報の作成・編集ページに、当日のスケジュール（タイムライン）を表示するようになった</li>
    <li>日報ページのタイムライン上で、カレンダーの予定をドラッグやリサイズして直接時間変更できるようになった</li>
    <li>日報の入力欄（Quillエディター）で箇条書きや番号付きリストが正しく表示・動作しない問題を修正</li>
    <li>日報入力欄の各ボタンにカーソルを合わせると機能名（「太字」「箇条書き」等）がポップアップ表示されるようになった</li>
    <li>案件一括作成ページに「テンプレートから作成」タブを追加。テンプレートを選ぶと項目が自動入力された状態でフォームが表示される</li>
    <li>案件一括作成ページで伝票番号を入力できるようになった（空欄でもOK）</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 2. REPAIR4 — 2026-05-12
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'repair-4',
                'title'        => 'スマートフォン・タブレット対応',
                'released_at'  => '2026-05-12',
                'summary'      => 'スマートフォンやタブレットでサイトを使用した際のレイアウト崩れ・操作しにくさを全面的に改善しました。ナビゲーション、フォーム、テーブルなどがモバイル画面に対応しています。',
                'design_files' => ['REPAIR_PLAN4.md', 'REPAIR_MANAGER4.md'],
                'claude_notes' => '詳細は z_instructions/archived/REPAIR_PLAN4.md および REPAIR_MANAGER4.md を参照。R-01〜R-11 の11タスク（レスポンシブ対応）。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>スマートフォンやタブレットでアクセスした際に、ナビゲーションが使いにくかったり、フォームが画面からはみ出したり、テーブルが横に切れるなど、モバイルでの操作に支障がありました。</p>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li>ナビゲーションタブがスマートフォン画面でも使いやすいドロップダウン形式になった</li>
    <li>案件作成フォームがスマートフォン画面に対応（縦1列レイアウトに）</li>
    <li>ジョブ割り振りフォームがスマートフォン画面に対応</li>
    <li>カレンダーイベント登録フォームがスマートフォン画面に対応</li>
    <li>スマートフォン表示時のカレンダーデフォルトビューを見やすい形式に変更</li>
    <li>ハンバーガーメニューとサブタブの整合性を修正</li>
    <li>ヘッダーのレイアウトをスマートフォンに対応（要素が折り返しても崩れないように）</li>
    <li>「戻る」ボタンのテキストが折り返さないように修正</li>
    <li>テーブルが横にはみ出す場合に横スクロールで表示できるように対応</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 3. REPAIR3 — 2026-05-09
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'repair-3',
                'title'        => '工数・時間計算の精度改善',
                'released_at'  => '2026-05-09',
                'summary'      => 'カレンダーの予定が重複する場合の工数計算や、昼休憩時間の扱いに不正確な部分がありました。計算ロジックを全体で統一し、工数レポートの精度を向上させました。',
                'design_files' => ['REPAIR_PLAN3.md', 'REPAIR_MANAGER3.md'],
                'claude_notes' => '詳細は z_instructions/archived/REPAIR_PLAN3.md および REPAIR_MANAGER3.md を参照。Q-01〜Q-07 の7タスク。CalculatesEventTime トレイト（app/Http/Controllers/Concerns/CalculatesEventTime.php）が中核。CLAUDE.md の UTC/JST 混在ルールも参照のこと。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>カレンダーの予定が重なっている場合の工数計算（重複除外）が正確でなく、予定を編集・削除した後も古い計算結果が残ることがありました。また、個人設定の昼休憩時間が一部のページで正しく適用されていないケースもありました。</p>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li>カレンダーの予定を編集・削除した際に、重複計算が正しく再計算されるようになった（以前は古い値が残ることがあった）</li>
    <li>個人設定で設定した昼休憩時間が全ページで正しく適用されるようになった（共通ロジックに統一）</li>
    <li>校正ジョブのイベント（UTC形式で保存）と通常イベント（JST形式で保存）が混在する場合に9時間ずれる問題を修正</li>
    <li>「重複除算」の用語表記を「中断」に統一し、ページ間で表示が一致するようになった</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 4. REPAIR2 — 2026-04-26
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'repair-2',
                'title'        => '案件・ジョブ・UIの改善（第2版）',
                'released_at'  => '2026-04-26',
                'summary'      => '第1版リリース後に見つかった不具合と使い勝手の問題を引き続き改善しました。カレンダー削除エラー、ジョブのステータス表示不統一、案件タブ構成の見直しなど12項目を対応しました。',
                'design_files' => ['REPAIR_PLAN2.md', 'REPAIR_MANAGER2.md'],
                'claude_notes' => '詳細は z_instructions/archived/REPAIR_PLAN2.md および REPAIR_MANAGER2.md を参照。N-01〜N-12 の12タスク。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>第1版のリリース後も引き続き「カレンダーが壊れる」「戻るボタンが効かない」「ジョブの表示がページによって違う」など、日常操作で気になる問題が報告されていました。</p>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li>カレンダーの予定削除時に500エラーが出ることがあった問題を修正</li>
    <li>ジョブを削除した後のリダイレクト先が「ジョブ一覧」になっていたのを、前の画面に戻るように変更</li>
    <li>ジョブのステータス表示がページによって異なっていた問題を統一</li>
    <li>「戻る」ボタンが機能しないページを追加修正</li>
    <li>ジョブ履歴の初期表示を展開済みに変更（開くと一覧がすぐ見える）</li>
    <li>ジョブ割り振り時の開始時刻初期値を現在時刻（5分刻み）に設定するようになった</li>
    <li>案件詳細のスケジュールをタブとして独立させた（以前は概要タブに混在していた）</li>
    <li>案件カレンダーのCSV出力ファイル名に案件名が含まれるようになった</li>
    <li>進行管理表の行をクリックで展開・折りたたみできるようになった</li>
    <li>ジョブタイトルの命名規則をアンダーバー区切りに統一</li>
    <li>案件詳細への戻りリンクで進行管理表タブが開いた状態に戻れるようになった</li>
    <li>案件ジョブ一覧の表示モード（リスト/グループ）がページをまたいでも記憶されるようになった</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 5. PROOF-JOBS — 2026-04-30
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'proof-jobs',
                'title'        => '校正管理者のジョブ管理を一本化',
                'released_at'  => '2026-04-30',
                'summary'      => '校正管理者（Proof Co.）が使う「割り振り管理」と「校正履歴」の画面を統合し、1つの「ジョブ管理」ページで進行中・完了を切り替えて管理できるようになりました。',
                'design_files' => ['PROOF_JOBS_PLAN.md', 'PROOF_JOBS_MANAGER.md'],
                'claude_notes' => '詳細は z_instructions/archived/PROOF_JOBS_PLAN.md および PROOF_JOBS_MANAGER.md を参照。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>校正管理者は「割り振り管理」と「案件校正履歴」を別々のページで確認する必要があり、進行中のジョブと完了済みのジョブを横断して把握するのが不便でした。また、一度「完了」にしたジョブを未完了に戻す手段がありませんでした。</p>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li>「割り振り管理」と「案件校正履歴」を「ジョブ管理」ページに統合。1画面で全ジョブを確認できるようになった</li>
    <li>進行中・完了済みをタブで切り替えて確認できるようになった</li>
    <li>完了済みのジョブを「未完了に戻す」操作ができるようになった</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 6. UI-STATE — 2026-04-29
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'ui-state',
                'title'        => '画面の状態が自動的に記憶されるようになった',
                'released_at'  => '2026-04-29',
                'summary'      => 'ページをリロードしたり他のページから戻ってきた際に、フィルターやタブの選択状態がリセットされてしまう問題を解消しました。最後に操作した状態が自動的に復元されます。',
                'design_files' => ['UI_STATE_PERSIST_PLAN.md', 'UI_STATE_PERSIST_MANAGER.md'],
                'claude_notes' => '詳細は z_instructions/archived/UI_STATE_PERSIST_PLAN.md および UI_STATE_PERSIST_MANAGER.md を参照。useUIState コンポーザブル（resources/js/Composables/useUIState.js）が中核。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>「完了を表示しない」フィルターをONにして作業していても、ページをリロードするとOFFに戻ってしまうなど、操作した設定がリセットされてしまうことがありました。</p>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li>ジョブ一覧の「完了を表示しない」フィルターがページをまたいでも保持されるようになった</li>
    <li>ジョブ一覧の表示モード（リスト形式 / グループ形式）が保持されるようになった</li>
    <li>案件一覧のソート順が保持されるようになった</li>
    <li>各種タブの選択状態（どのタブを開いていたか）が保持されるようになった</li>
    <li>案件一覧の表示列設定（伝票番号・クライアント名等の表示/非表示）が保持されるようになった</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 7. PREPRESS — 2026-04-28
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'prepress',
                'title'        => '製版部署専用エリアの新設',
                'released_at'  => '2026-04-28',
                'summary'      => '製版担当者が伝票をカード形式で視覚的に管理できる専用エリアを新設しました。ドラッグ＆ドロップで状態を移動したり、伝票画像からOCRで情報を自動抽出する機能も含まれています。',
                'design_files' => ['PREPRESS_PLAN.md', 'PREPRESS_MANAGER.md', 'PREPRESS_PLAN2.md', 'PREPRESS_MANAGER2.md', 'PREPRESS_BOARD_V2_DESIGN.md'],
                'claude_notes' => '詳細は z_instructions/archived/PREPRESS_PLAN.md / PREPRESS_MANAGER.md / PREPRESS_PLAN2.md / PREPRESS_MANAGER2.md を参照。OCR機能は CONSOLIDATED_10_ocr_local_tesseract.md（z_instructions/ に現存）も参照。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>製版担当者が伝票情報を管理する専用の場所がなく、他部署のシステムと混在していました。また、伝票情報の入力は手作業で、画像から情報を読み取る仕組みがありませんでした。</p>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li>製版担当者専用の「Prepressボード」エリアを新設</li>
    <li>伝票ボード：伝票を「準備中」「作業中」「完了」のカード形式で管理できる。ドラッグ＆ドロップで状態を移動可能</li>
    <li>伝票一覧：登録した伝票を一覧表示・絞り込みできる</li>
    <li>OCR伝票読み取り：伝票画像をアップロードすると、受注番号・クライアント名・品目名を自動抽出。クライアントのデータベース照合と新規登録も同画面で完結できる</li>
    <li>営業担当の設定・管理機能を追加</li>
    <li>CSVによる伝票一括登録（クライアントIDや部署情報を含む形式に対応）</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 8. PROGRESS-V2 — 2026-04-27
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'progress-v2',
                'title'        => '進行管理表の全面刷新',
                'released_at'  => '2026-04-27',
                'summary'      => '進行管理表を全面的に作り直しました。担当者管理・締め切り管理・ジョブ完了を1つのセルで完結させられるようになり、色分けアラート・完了率表示・共有URL・印刷など多数の機能が追加されています。',
                'design_files' => ['PROGRESS_SHEET_V2_DESIGN.md', 'PROGRESS_SHEET_V2_MANAGER1.md', 'PROGRESS_SHEET_V2_MANAGER2.md', 'PROGRESS_SHEET_V2_MANAGER3.md'],
                'claude_notes' => '詳細は z_instructions/archived/PROGRESS_SHEET_V2_DESIGN.md および PROGRESS_SHEET_V2_MANAGER1〜3.md を参照。進行表関連は CONSOLIDATED_05_calendar_and_jobbox.md も参照。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>進行管理表で担当者の設定、締め切り管理、ジョブの登録がそれぞれ別々の操作で行う必要があり、操作が煩雑でした。期日が過ぎていても一目でわかる仕組みがなく、全体の進捗状況を把握するのも困難でした。</p>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li>担当者の設定・締め切り・ジョブ完了の管理を1つのセルで完結できるようになった</li>
    <li>締め切りアラートの色分け：期日超過は赤、3日以内は黄、完了は緑で一目でわかる</li>
    <li>各行・シート全体の完了率をパーセントで表示するバッジを追加</li>
    <li>セルにメモを残せるようになった（ポップアップで確認可能）</li>
    <li>閲覧専用の共有URLを発行して社外の人にも安全に共有できるようになった</li>
    <li>複数案件の進捗を横断的に一覧確認できる「進行レポート」機能を追加（Coordinator向け）</li>
    <li>スケジュールの項目を選ぶだけで進行表の行と日付が自動生成されるようになった</li>
    <li>進行表を印刷できるようになった</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 9. REPAIR1 — 2026-04-24
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'repair-1',
                'title'        => 'バグ修正・機能改善（第1版）',
                'released_at'  => '2026-04-24',
                'summary'      => '日常業務で発見されたバグ7件を修正し、ジョブステータスの4段階整理・台割行の強化・週間プランナー追加など10項目の機能改善、さらにスケジュール連動・案件複製などの大規模機能2件を実装しました。',
                'design_files' => ['REPAIR_PLAN.md', 'REPAIR_MANAGER.md', 'LAYOUT_REPAIR_PLAN.md', 'LAYOUT_REPAIR_MANAGER.md', 'G01_ITEM_DESIGN.md'],
                'claude_notes' => '詳細は z_instructions/archived/REPAIR_PLAN.md および REPAIR_MANAGER.md を参照。B-01〜B-07（バグ修正）、L-01〜L-02（レイアウト）、F-01〜F-10（機能改善）、G-01〜G-02（大規模機能）の計21タスク。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>カレンダーの予定が削除できない、日付がずれるなど日常的な操作で「おかしいな」と感じていた不具合が複数ありました。同時に、進行管理表・スケジュール・案件複製など改善要望が多かった機能の大幅強化も実施しました。</p>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li>カレンダーの予定が削除できない問題を修正</li>
    <li>カレンダーの日付が1日ずれる問題を修正</li>
    <li>スケジュール編集後に同じ予定が2つ表示される問題を修正</li>
    <li>進行管理表の「ジョブ詳細を開く」ボタンが反応しない問題を修正</li>
    <li>「未完了にする」操作がジョブ一覧に反映されない問題を修正</li>
    <li>ジョブ一覧「完了を表示しない」フィルターが機能しない問題を修正</li>
    <li>案件内割り当て一覧→ジョブ一覧が空になる問題を修正</li>
    <li>ジョブのステータスを「未読・確認済み・セット済み・完了」の4段階に整理し、全ページで統一</li>
    <li>台割行への追加・編集・削除・複製・並び替えを強化。Enterキーで保存できるようになった</li>
    <li>スケジュールをカレンダー以外からも直接入力できるインライン編集モードを追加（追加・編集・削除・並び替え・CSV出力取込）</li>
    <li>案件詳細への「戻る」リンクで、進行管理表タブが開いた状態に戻れるようになった</li>
    <li>カレンダーに週間プランナービューを追加。定例会議の自動登録・多段スレッド掲示板・ロールカラー表示に対応</li>
    <li>スケジュールと進行管理表が連動するようになった（項目を紐づけると双方に反映）</li>
    <li>案件複製機能を強化：スケジュール・進行管理表の構造（担当者情報は除く）も一緒にコピーされるようになった</li>
    <li>全ページで「戻る」ボタン・操作ボタンの配置・色を統一</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            // 10. BULK-CREATE — 2026-04-20
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'bulk-create',
                'title'        => '案件の一括登録・複製・テンプレート機能の追加',
                'released_at'  => '2026-04-20',
                'summary'      => 'Coordinatorが短いスパンで多数の案件を効率よく登録できるよう、ワンクリック複製・CSV一括登録・テンプレート管理の3機能を追加しました。',
                'design_files' => ['BULK_PROJECT_CREATE_DESIGN.md', 'BULK_PROJECT_CREATE_PROPOSAL.md'],
                'claude_notes' => '詳細は z_instructions/archived/BULK_PROJECT_CREATE_DESIGN.md および BULK_PROJECT_CREATE_PROPOSAL.md を参照。実装ファイルは BulkProjectJobController.php・ProjectJobTemplateController.php・BulkCreate.vue。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>Coordinatorが短いスパンで数十件の似た案件を1件ずつ手入力しなければならず、非常に手間がかかっていました。チームメンバーは変わらずクライアントだけ変わるケースが多いため、効率化が求められていました。</p>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li>ワンクリック複製：既存の案件を1クリックで複製できるようになった。スケジュール・進行管理表の構造（担当者情報は除く）も一緒にコピーされる</li>
    <li>CSV一括登録：CSVファイルから複数の案件を一括登録できるようになった。登録前にプレビューでエラーを確認してから確定できる</li>
    <li>テンプレート管理：よく使う設定（リーダー・チームメンバー・サイズ・クライアント等）をテンプレートとして保存し、次回から自動入力で使い回せるようになった</li>
    <li>クライアントプリセット：案件作成画面でクライアントを選ぶと、そのクライアントの直近案件の設定が自動で引き継がれるようになった</li>
    <li>Shift-JIS + CRLF形式のCSVファイル（Excelで保存した形式）を正しく読み込めるように対応</li>
  </ul>
</section>
HTML,
            ],
            // ─────────────────────────────────────────────────────────────
            // 0g. PROOF-UNIFY-1 — 2026-05-30
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'proof-unify-1',
                'title'        => '校正ジョブUI統合：「依頼されたジョブ」フローへの統一・完了同期修正',
                'released_at'  => '2026-05-30',
                'summary'      => '校正ジョブ専用タブを廃止し、通常の「依頼されたジョブ → マイジョブ」フローに統一しました。校正割当と通常割当の完了が連動しなかった問題を修正。スケジュールは校正担当者のカレンダーに直接反映されるようになりました。',
                'design_files' => [],
                'claude_notes' => 'ProofRequestController: complete()/uncomplete() の sender!=user 条件を削除（自己proof時の完了不具合を解消）。MyProjectJobController: completeAssignment() に maybeCompleteProofRequest() を追加（pja100直接 / supersedes_assignment_id 経由の両パターン対応）。EventController: supersedes_assignment_id パスへのproof完了フック追加。SavesProofWorkSlots: pja101作成を廃止しpja100に直接Eventを作成。ProofRequestController::assignStore(): JobAssignmentMessage 作成で「依頼されたジョブ」タブへの表示を実現。UserNavigationTabs.vue: 校正ジョブタブを削除。MyJobBox/Show.vue: proof型割当に校正依頼情報カード（依頼者・校正管理者・締切・ステータス）を追加。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>校正ジョブが「校正ジョブ」タブと「マイジョブBOX」に二重表示され、どちらかを完了にしても連動しなかった</li>
    <li>校正管理者がセットしたスケジュールがマイジョブBOXに反映されなかった</li>
    <li>「校正ジョブ」タブが「依頼されたジョブ」と役割が重複しており、利用者が混乱していた</li>
    <li>校正担当者=自分（自己proof）の場合に完了ボタンが機能しなかった</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li><strong>「校正ジョブ」タブ廃止：</strong>ナビゲーションから「校正ジョブ」タブを削除。既存URLはすべて「依頼されたジョブ」へリダイレクト</li>
    <li><strong>依頼されたジョブへ統合：</strong>校正割当時に JobAssignmentMessage が自動生成されるため、通常の「依頼されたジョブ」タブに自然に表示されるようになった</li>
    <li><strong>完了連動の修正：</strong>マイジョブBOXから完了にすると、対応する ProofRequest も完了になり完了通知が送信される。逆に校正管理者が完了にした場合も同様に連動する</li>
    <li><strong>スケジュール直接反映：</strong>校正管理者がセットした作業スロットが校正担当者のカレンダーに直接反映される（中間割当 pja101 を廃止）</li>
    <li><strong>校正依頼情報カードの表示：</strong>マイジョブBOX詳細ページで校正ジョブを開くと、依頼者・校正管理者・締切・ステータス（校正待ち/校正中/校正完了）が表示されるようになった</li>
  </ul>
</section>

<section class="cl-note">
  <h3>補足</h3>
  <ul>
    <li>PCを持たない校正担当者向けの「校正管理者が代わりに完了する」フローは引き続き利用可能です</li>
    <li>校正担当者がマイジョブにした場合（「マイジョブにする」ボタン経由）も、元の校正割当と完了が連動します</li>
  </ul>
</section>
HTML,
            ],
            // ─────────────────────────────────────────────────────────────
            // 0h. COTYPE-1 — 2026-05-30
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'cotype-1',
                'title'        => '会社タイプ別機能分離：サン・ブレーン専用機能の部署制御・SuperAdmin コンテキスト管理',
                'released_at'  => '2026-05-30',
                'summary'      => '会社ごとに使える機能を切り分ける仕組み（COTYPE）を導入しました。サン・ブレーンでは情報出版・製版など部署ごとに専用機能を有効化できます。SuperAdmin がヘッダーから会社を切り替えて各社の管理ができるコンテキスト切り替え機能も追加しました。校正依頼ボタンや「校正管理へ依頼」オプションは情報出版部署のユーザーにのみ表示されるよう制御されています。',
                'design_files' => ['z_instructions/COTYPE_PLAN1.md', 'z_instructions/COTYPE_MANAGER1.md'],
                'claude_notes' => '【DB】companies.company_type(sunbrain|general), departments.module(publishing|prepress|ondemand), users.home_company_id を追加（migration 3本）。【ミドルウェア】CheckCompanyType: company_type を検証してルートを保護。ProofCoordinator・Prepress ルートに company_type:sunbrain を追加。【フロントエンド】CompanyModules レジストリ（sunbrain.js/general.js/index.js）でナビゲーションボタンの会社別制御を実現。CompanyModuleNavButtons.vue が extraRoles を動的描画（group=beforeUser/afterUser で位置制御）。SuperAdminContextSwitcher.vue でヘッダーから会社コンテキスト切り替え。【featureFlags】HandleInertiaRequests に auth.featureFlags.proofRequest/prepressBoard を追加。MyJobBox/Show・User/ProjectJobs/Show・Coordinator/ProjectJobs/Show・ProgressSheets/Show・WorkflowSheets/Show の校正依頼UIをフラグでガード。ProgressCell.vue の「校正管理へ依頼」オプションも usePage() 経由でガード。【SuperAdmin UX】DashboardController に ResolvesContextCompany を追加しイルカボードをコンテキスト会社でフィルタ。UserPresenceController も同様に対応。SuperAdmin/Users/Index.vue に会社タブ（filter_company クエリパラメータ）追加。SuperAdminNavigationTabs に「ユーザー管理」リンク追加。CompanyController に generateCode() ヘルパー追加（部署・担当の code 自動生成）。会社登録・編集フォームに code 入力欄とコード説明 Tips ボタンを追加。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>サン・ブレーンと将来のグループ各社（サンエー印刷など）が同じシステムを使うにあたり、サン・ブレーン固有の機能（校正管理・製版ボード・校正依頼ジョブフロー）が他社ユーザーにも表示されてしまっていた</li>
    <li>SuperAdmin がどの会社の管理をしているかが画面上で分からず、ユーザー一覧や在籍ボードに全社のデータが混在していた</li>
    <li>情報出版部署以外のユーザーが「校正依頼」ボタンを押してエラーになるケースが想定された</li>
    <li>会社・部署・担当の新規登録時に code カラムが必須のためエラーが発生していた</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li><strong>会社タイプ制御の導入：</strong>companies テーブルに company_type（sunbrain / general）を追加。サン・ブレーン専用ルート（校正管理・製版）には company_type:sunbrain ミドルウェアを付与し、他社ユーザーは 403 でアクセス不可になった</li>
    <li><strong>部署モジュールによる機能制御：</strong>departments テーブルに module（publishing / prepress / ondemand）を追加。ナビゲーションボタン「Proof Admin」「Prepress」の表示を部署モジュールとロールで制御。情報出版 Leader のみ「Proof Admin」が表示され、Coordinator・User には表示されない</li>
    <li><strong>校正依頼 UI のガード：</strong>auth.featureFlags.proofRequest フラグを導入し、情報出版部署（または Admin/SuperAdmin）以外では校正依頼ボタン・セクション・「校正管理へ依頼」オプションが非表示になった。進行表・管理シートのモーダルも同様にガード済み</li>
    <li><strong>SuperAdmin コンテキスト切り替え：</strong>ヘッダーに会社切り替えドロップダウンを追加。選択した会社に応じてユーザー一覧・在籍ボード・ナビゲーションメニューが切り替わる</li>
    <li><strong>SuperAdmin ユーザー一覧の改善：</strong>ユーザー一覧画面に会社タブ（全て・各社）を追加。タブ切り替えで会社ごとのユーザーを確認可能。SuperAdmin タブメニューに「ユーザー管理」リンクも追加</li>
    <li><strong>会社登録・編集フォームの改善：</strong>部署・担当の code フィールドを任意入力に（未入力時は自動生成）。「コードとは？」ボタンで説明を確認できる Tips を追加</li>
  </ul>
</section>

<section class="cl-note">
  <h3>補足</h3>
  <ul>
    <li>新しいグループ会社を追加するには SuperAdmin → 会社追加 から company_type を選択してください。sunbrain 専用機能が不要な場合は「一般」を選びます</li>
    <li>部署に専用機能を割り当てるには会社編集画面の「機能」セレクトを使います（sunbrain タイプの会社のみ表示）</li>
    <li>進行表・管理シートの proof_v2 セル（校正担当列）はデータを保持したまま、情報出版部署以外では「校正管理へ依頼」オプションが非表示になります</li>
    <li>さくら本番への適用には migration 3本（company_type・module・home_company_id）をコードデプロイ前に実行する必要があります</li>
  </ul>
</section>
HTML,
            ],
            // ─────────────────────────────────────────────────────────────
            // 0i. ANNEX-1 — 2026-05-30
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'annex-1',
                'title'        => 'お知らせ機能強化：会社横断送信・添付ファイル・編集削除・SuperAdmin ユーザー管理改善',
                'released_at'  => '2026-05-30',
                'summary'      => 'お知らせ（通知）機能を大幅に強化しました。サンエー印刷の Clerk は全会社またはグループ各社を選んで通知を送信できるようになりました。通知に PDF・画像などの添付ファイルを付けられるようになり、受信側では本文の下に画像・PDF の内容が直接表示されます。送信済み通知のタイトル・本文・添付ファイルを編集・削除できるようにもなりました。SuperAdmin のユーザー管理画面にも詳細・編集ページと会社タブを追加しています。',
                'design_files' => ['z_instructions/ANNEX_PLAN1.md', 'z_instructions/ANNEX_MANAGER1.md'],
                'claude_notes' => '【DB】announcements.target_company_id (nullable FK) を追加（migration 1本）。【モデル】Announcement に target_company_id fillable + attachments() morphToMany 追加。【ルート】clerk.announcements.edit / update / destroy を追加。【featureFlags】HandleInertiaRequests に crossCompanyAnnouncement フラグ追加（general タイプ会社の Clerk/Admin）。【コントローラー】Clerk/AnnouncementController: store() に会社スコープ対応（未選択=全会社 / 指定会社=その会社のみ / 一般ユーザー=自社のみ）+ AttachmentService による添付保存。edit() / update()（タイトル・本文・添付のみ、受信者変更なし）/ destroy()（添付クリーンアップ含む）追加。AnnouncementController: 受信者側 show() に attachments eager load 追加。attachments mapping: mime_type カラム名修正（$a->mime → $a->mime_type）。【フロントエンド】Create.vue: 会社チェックボックス（複数選択対応 / ソート可能）+ ドロップゾーン添付 + PDF.js サムネイル（scale 1.5/2.5）+ ライトボックス + router.post forceFormData で送信。Show.vue (Clerk): 添付インライン表示 + PDF.js で描画 + 50%幅 + ライトボックス + 編集・削除ボタンを #headerExtras へ。Edit.vue: 新規作成（タイトル・本文・既存添付削除 + 新規追加）。Announcements/Show.vue (受信側): 同様に添付インライン表示 + PDF.js 描画。【SuperAdmin ユーザー管理】SuperAdmin/Users/Show.vue・Edit.vue 新規作成（Admin 版をベースに superadmin ルートへ適用）。SuperAdmin/UserController::edit() / update() を Admin 相当に強化（companies + positionTitles 渡し / 完全バリデーション）。Index.vue に SuperAdminNavigationTabs(active=all_users) 追加。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>お知らせ機能は自社内のみの送信で、グループ会社（サンエー印刷）から他社への通知ができなかった</li>
    <li>お知らせに添付ファイルを添付する機能がなく、PDF や画像を共有するにはメッセージ機能を使う必要があった</li>
    <li>送信済みのお知らせを後から修正・削除できなかった</li>
    <li>SuperAdmin のユーザー管理画面に詳細・編集ページがなく、「詳細」「編集」ボタンを押してもエラーになっていた</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li><strong>会社横断送信：</strong>サンエー印刷（グループ親会社）の Clerk は通知作成時に会社チェックボックスで送信先を選択できる。未選択で全会社、特定会社を選ぶとその会社のメンバーのみに送信</li>
    <li><strong>添付ファイル：</strong>お知らせ作成時にドロップ兼クリック選択で複数ファイルを添付できる。画像は即時プレビュー、PDF は PDF.js でサムネイル表示。受信側では本文の下に添付内容が直接描画される</li>
    <li><strong>PDF インライン表示：</strong>添付 PDF は PDF.js で第1ページを画像化して表示。50% 幅で表示され、クリックすると全画面ライトボックスで拡大確認できる</li>
    <li><strong>編集・削除：</strong>送信済みお知らせのタイトル・本文・添付ファイルを編集できる（受信者は変更不可）。削除時は添付ファイルも含めて完全削除される</li>
    <li><strong>SuperAdmin ユーザー管理強化：</strong>詳細ページ（Show.vue）・編集ページ（Edit.vue）を新規作成。Admin の編集画面と同等の項目（会社・部署・担当・権限・雇用形態・役職称号・パスワード変更）を設定可能</li>
  </ul>
</section>

<section class="cl-note">
  <h3>補足</h3>
  <ul>
    <li>会社横断送信は general タイプ会社の Clerk / Admin / SuperAdmin のみ利用可能。サン・ブレーンの Clerk は引き続き自社内のみに送信</li>
    <li>個別選択（individual）で宛先を指定した場合、選択した会社チェックボックスに関係なく指定ユーザーのみに送信されます</li>
    <li>編集は送信者本人のみ可能。編集しても既読状況はリセットされません</li>
    <li>PDF サムネイルはページ読み込み後に非同期で描画されます（数秒かかる場合があります）</li>
  </ul>
</section>
HTML,
            ],

            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'tenant-1',
                'title'        => 'マルチテナント情報隔離：会社ごとにデータを完全分離',
                'released_at'  => '2026-05-30',
                'summary'      => '複数会社（サン・ブレーン・サンエー印刷）が同一システムを使う際に、会社をまたいだデータ漏洩が発生する問題を修正しました。Admin・Leader の案件総覧・進行レポート・チーム管理が自社データのみに絞り込まれます。校正機能（校正状況タブ・校正ジョブ）はサン・ブレーン専用機能となり、他社ユーザーには表示されなくなりました。',
                'design_files' => ['z_instructions/TENANT_PLAN1.md', 'z_instructions/TENANT_MANAGER1.md'],
                'claude_notes' => '【DB】project_jobs に company_id (nullable FK → companies) を追加。backfill: client.company_id 経由で全既存レコードに反映。【モデル】ProjectJob: company_id fillable 追加 / company() BelongsTo / scopeForCompany() 追加。【重大バグ修正】Leader/ProjectJobController: deptMemberIds・unitMemberIds が両方空のとき Laravel の where クロージャが WHERE 句なしになり全案件が返る問題。チームなし Leader は早期 return で 0 件を返すよう修正。【Admin/ProjectJobController】ResolvesContextCompany trait 追加。index(): Team/ProjectJob を contextCompanyId でフィルタ。show(): job.company_id がコンテキスト会社と不一致なら 403。【Admin/TeamController】ResolvesContextCompany trait 追加。index(): company_id でフィルタ。【Coordinator/ProjectJobController】store() / storeFromTemplate() / clone() / shareToUser() の ProjectJob::create 呼び出しに company_id をセット。【Coordinator/ProgressReportController】Admin/Clerk 時も自社の project_jobs でスコープ。SuperAdmin は contextCompanyId に応じてスコープ（null=全社参照）。【Leader/ProjectJobController】index() に company_id フィルタ追加 + 空チーム早期 return。show() に 他社案件 403 チェック追加。【routes/web.php】user proof 5ルート（user.proof.status / user.proof_jobs.*）を company_type:sunbrain ミドルウェアグループで保護。【UserNavigationTabs.vue】auth.companyType === sunbrain のときのみ「校正状況」タブを表示。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>サンエー印刷を追加したところ、そのAdmin・Leaderがサン・ブレーンの案件・チーム・進行レポートを参照できる状態になっていた</li>
    <li>チームに未所属のLeaderがログインすると全社全案件が表示されるバグが潜在していた（Laravelの空whereクロージャ問題）</li>
    <li>校正機能（校正状況・校正ジョブ）のルートが company_type 制限なしで公開されており、他社ユーザーもアクセス可能だった</li>
    <li>project_jobs テーブルに company_id がなく、会社単位のスコープができない構造だった</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li><strong>DB追加：</strong>project_jobs に company_id カラムを追加。既存89件はclient経由でcompany_id=2（サン・ブレーン）にバックフィル済み</li>
    <li><strong>Admin 案件総覧：</strong>部署フィルタが自社部署のみに、案件一覧も自社案件のみに絞り込まれるよう修正。他社案件URLへの直接アクセスは403</li>
    <li><strong>Admin チーム管理：</strong>自社チームのみ表示されるよう修正</li>
    <li><strong>Leader 案件総覧（重大バグ修正）：</strong>チーム未割り当てのLeaderが全案件を閲覧できるバグを修正。空チーム時は0件を返す + 他社案件への直接アクセスは403</li>
    <li><strong>進行レポート：</strong>AdminおよびClerkも自社案件のみ表示されるよう修正</li>
    <li><strong>新規案件作成：</strong>案件作成・複製・テンプレート作成時に company_id を自動セット</li>
    <li><strong>校正機能の会社制限：</strong>校正状況・校正ジョブの全ルートを company_type:sunbrain で保護。他社ユーザーは 403</li>
    <li><strong>ナビゲーション：</strong>「校正状況」タブをサン・ブレーンユーザーのみに表示</li>
  </ul>
</section>

<section class="cl-note">
  <h3>補足</h3>
  <ul>
    <li>SuperAdmin はコンテキスト会社切り替えに応じて各社データを参照可能（グローバルモードは全社参照を維持）</li>
    <li>client_id が未設定の案件（id=6「その他」）は company_id=NULL のまま。Admin 案件総覧では forCompany スコープにより表示されない</li>
    <li>サンエー印刷の部署間隔離は「チーム単位のメンバー管理」で自然に担保される。総務チームのLeaderは総務メンバーが担当する案件のみ閲覧可能</li>
  </ul>
</section>
HTML,
            ],
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'coshare-1',
                'title'        => 'クライアント会社間データ隔離：company_clients 中間テーブル導入',
                'released_at'  => '2026-05-30',
                'summary'      => 'サンエー印刷のAdminがサン・ブレーンのクライアント一覧・部署タブを閲覧できてしまう問題を修正しました。company_clients 中間テーブルを導入し、各社は自社に登録されたクライアントのみ表示・操作できるようになりました。クライアントはグループ共通マスターとして管理され、複数社で共有することも、一社専用にすることも可能です。',
                'design_files' => ['z_instructions/COSHARE_PLAN1.md', 'z_instructions/COSHARE_MANAGER1.md'],
                'claude_notes' => '【DB】company_clients (company_id FK, client_id FK, PK複合) テーブルを新設。既存44件のクライアントを全てサン・ブレーン(id=2)として移行。clients.company_id カラムは互換性維持のため残存。【Client モデル】companies() belongsToMany 追加。scopeForCompany を clients.company_id 比較 → company_clients の whereHas に変更。【ClientPolicy】view/update/delete を client->companies()->where(companies.id, user.company_id)->exists() ベースに変更。SuperAdmin のみ全クライアント操作可。【ClientController】index(): superadmin のみ全件、それ以外は forCompany 適用。自社部署一覧を departments prop として追加 pass。create()/edit(): departments を自社のみにフィルタ。store()/csvStore(): クライアント作成時に company_clients へも attach。merge()/batchMerge(): マージ時に source の company_clients を syncWithoutDetaching で target に引き継ぐ。clientsJson()/checkDuplicate(): admin も forCompany 適用。client_code uniqueness をグローバルに統一。【Index.vue】departments prop を新設しサーバーから自社部署のみ受け取る。DEPT_COLORS ハードコード除去し id ベースのカラーパレットに変更。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>サンエー印刷のAdminがクライアント管理を開くと、サン・ブレーンの全44件と部署タブ（情報出版・製版・オンデマンド）が表示されてしまっていた</li>
    <li>原因：ClientController::index() でadminロールはforCompanyスコープが未適用で、全クライアントを取得していた</li>
    <li>clients.company_id カラムは「どの会社が所有するか」を表すが、グループ間で同じクライアントを共有する場合に対応できない構造だった</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li><strong>company_clients 中間テーブル導入：</strong>「どの会社がどのクライアントを使うか」を管理。既存44件はサン・ブレーン所属として一括移行済み</li>
    <li><strong>表示スコープの修正：</strong>SuperAdmin以外は自社に登録されたクライアントのみ表示・操作可能に</li>
    <li><strong>部署タブの修正：</strong>クライアント一覧の部署フィルタタブが自社の部署のみ表示されるよう変更</li>
    <li><strong>クライアント作成：</strong>新規作成・CSV一括登録時に自動でcompany_clientsに登録</li>
    <li><strong>クライアント統合：</strong>マージ時に統合元のcompany_clients（利用会社の紐付け）を統合先に引き継ぐ</li>
    <li><strong>スケーラビリティ：</strong>将来のグループ会社追加時も、company_clientsにレコードを追加するだけで対応可能</li>
  </ul>
</section>

<section class="cl-note">
  <h3>補足</h3>
  <ul>
    <li>クライアントはグループ共通マスター。同一クライアント（同じclient_code）を複数社で使う場合はcompany_clientsに両社分のレコードを登録する</li>
    <li>clients.company_idカラムは削除せず残存（互換性維持）</li>
    <li>本番デプロイ時にphp artisan migrateが必要（company_clientsテーブル作成 + 既存データ移行）</li>
  </ul>
</section>
HTML,
            ],
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'coshare-2',
                'title'        => 'クライアント共有UI拡張：編集モード・共有確認モーダル・削除ロジック改善',
                'released_at'  => '2026-05-31',
                'summary'      => 'クライアント管理に「編集モード」と「共有確認モーダル」を追加しました。編集モードでは Admin/Leader/Coordinator が自社部署の紐付けをワンクリックで切り替えられ、SuperAdmin はグループ全社の部署を会社ごとに色分けして一覧管理できます。また、他社が使っているクライアントIDを入力した際に「共有しますか？」の確認モーダルが表示されるようになりました。削除時も共有状態に応じて「共有解除」と「完全削除」を自動的に使い分けます。',
                'design_files' => ['z_instructions/COSHARE_PLAN2.md', 'z_instructions/COSHARE_MANAGER2.md'],
                'claude_notes' => '【新ルート×3】clients/{client}/share-to-my-company / toggle-dept / toggle-company（admin/leader/coordinator 各グループ）。【ClientController】checkDuplicate(): other_company_match を whereNotIn on company_clients で実装（whereDoesntHaveより確実）。store(): 他社同コードチェックを Rule::unique より先に実行しユーザーフレンドリーなエラーを返す。index(): allDepts（全社部署+会社名）を SuperAdmin 用に追加 pass。edit(): sharedWith（他社リスト）を追加。toggleDeptAdmin(): SA は全社部署を操作可 + company_clients 自動同期。destroy(): 他社共有中は company_clients detach のみ、自社専用時のみ物理削除。shareToMyCompany(): department_ids を受け取り自社部署にも紐付け。【Create.vue】checkDuplicate fetch が419のとき window.location.reload()。other_company_match 検出時に共有確認モーダル（部署選択 + 色付きバッジ付き）。DEPT_COLORS ハードコードを deptColor(dept) パレット関数に統一。【Edit.vue】sharedWith prop を受け取り confirmDelete() で「共有解除 vs 完全削除」メッセージを切り替え。【Index.vue】編集モードOFF時に router.reload({only:[clients]})。clientsState を props.clients の watch で再同期。SuperAdmin 編集モード: COMPANY_PALETTES で会社ごとの色系、legendCompanies で凡例表示、allDepts の全部署ボタンで部署トグル。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>他社のクライアントIDを入力しても何の警告もなく別クライアントとして登録できてしまっていた</li>
    <li>クライアントを削除すると共有中でも物理削除されてしまい、他社のデータも消える問題があった</li>
    <li>部署の紐付けや会社間共有を変更するには編集画面を個別に開く必要があり、一括管理ができなかった</li>
    <li>SuperAdmin が別会社のクライアントを管理するには別アカウントでログインし直す必要があった</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li><strong>共有確認モーダル：</strong>クライアント新規作成時に他社が使用中のコードを入力すると「共有しますか？」モーダルを表示。部署も同時に選択して共有登録できる</li>
    <li><strong>編集モード（Admin/Leader/Coordinator）：</strong>クライアント一覧で「編集モード」をONにすると各行に自社部署のトグルボタンが表示され、ワンクリックで部署の紐付けを変更できる</li>
    <li><strong>編集モード（SuperAdmin）：</strong>グループ全社の部署が会社ごとに色分けされて表示され、凡例と合わせて横断的に管理可能。部署の追加・削除で company_clients も自動同期</li>
    <li><strong>削除ロジックの改善：</strong>他社と共有中のクライアントは「共有解除（自社の紐付けのみ削除）」、自社専用の場合のみ「完全削除」。削除確認ダイアログでも状態に応じてメッセージを変更</li>
    <li><strong>419エラー対策：</strong>CSRFタイムアウト時は自動でページリロードし、サーバーサイドでも他社同コードを事前チェックするガードを追加</li>
  </ul>
</section>

<section class="cl-note">
  <h3>補足</h3>
  <ul>
    <li>編集モードをOFFにすると画面がリロードされ、変更が即座に通常表示に反映される</li>
    <li>SuperAdmin の編集モードでは部署名が複数社でかぶる場合も会社色で識別可能</li>
    <li>共有解除時は自社の company_clients エントリと自社部署の紐付けのみ削除。他社のデータは保持される</li>
  </ul>
</section>
HTML,
            ],
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'tenant-2',
                'title'        => 'company_id フィルター漏れ修正：Coordinator/User コントローラー全域',
                'released_at'  => '2026-06-02',
                'summary'      => 'Coordinator ロールの案件作成・一括作成・ジョブ割り当て・進行テンプレート各画面で、リーダー/メンバー/部署/マスターデータの選択肢が他社データを含んでいた問題を修正しました。バリデーションでも他社ユーザーIDを指定できた脆弱性を塞ぎました。',
                'design_files' => ['z_instructions/TENANT_PLAN2.md', 'z_instructions/TENANT_MANAGER2.md'],
                'claude_notes' => '【ProjectJobController】coordinatorCandidates() に company_id フィルター追加。create()/edit() の members・departments を同一会社のみに絞り込み。【BulkProjectJobController】index()/sharedProps() の coordinatorCandidates・users・departments・members を company_id フィルター。validateRow() と findClientByFlexibleName() に companyId 引数を追加し leader 名マッチング・クライアント名マッチングを自社限定に。store() の ProjectJob::create() に company_id を追加（欠落バグ修正）。resolveCompanyId() ヘルパー追加（SuperAdmin はセッションコンテキスト参照）。【ProjectJobAssignmentsController】Rule 追加。update()/store() の user_id・sender_id バリデーションを Rule::exists() に変更し他社ユーザーID指定を防止。create()/edit()/show() の WorkItemType/Size/Stage/Status を whereNull("company_id")->orWhere("company_id", $id) でフィルター。【ProgressTemplateController】create()/edit() の Stage/Size/WorkItemType を同フィルターに修正。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>案件作成・一括作成フォームで、リーダー・サブリーダー・チームメンバーの選択肢に他社ユーザーが表示されていた</li>
    <li>一括CSV インポート時、リーダー名マッチングが全ユーザーを対象にしており他社の同名ユーザーに誤マッチする可能性があった</li>
    <li>一括作成で登録された案件に company_id がセットされておらず、会社フィルターが効かない状態で作成されていた（バグ修正）</li>
    <li>ジョブ割り当て画面のバリデーションで他社ユーザーのIDをPOSTできてしまう脆弱性があった</li>
    <li>ジョブ割り当て・進行テンプレートの各種マスター選択肢（ステージ・サイズ・作業種別・ステータス）が全社から返されていた</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li><strong>案件作成・編集：</strong>リーダー候補・メンバー・部署を自社のみに絞り込み</li>
    <li><strong>一括作成：</strong>選択肢フィルター加えて CSV インポートのリーダー名・クライアント名マッチングも自社限定に。作成時の company_id 欠落バグも修正</li>
    <li><strong>ジョブ割り当てバリデーション：</strong>user_id・sender_id に Rule::exists() で company_id 条件を追加</li>
    <li><strong>マスターデータ：</strong>ステージ・サイズ・作業種別・ステータスを「全社共通(NULL) または自社」のみ返すよう変更</li>
    <li><strong>SuperAdmin 対応：</strong>resolveCompanyId() ヘルパーでセッションコンテキストを参照</li>
  </ul>
</section>
HTML,
            ],
            // ─────────────────────────────────────────────────────────────
            [
                'version'      => 'subleader-1',
                'title'        => 'サブリーダー権限チェック漏れ修正：日報タイムテーブル・日報一覧・勤務記録',
                'released_at'  => '2026-06-02',
                'summary'      => '部署サブリーダーが日報詳細のタイムテーブル・日報一覧・勤務記録一覧を閲覧できなかった問題を修正しました。各コントローラーの権限チェックが teams.leader_id のみを参照しており、team_sub_leaders テーブルを考慮していないことが原因でした。',
                'design_files' => [],
                'claude_notes' => '【EventController】buildPermittedUserIdsForActor() に team_sub_leaders テーブル参照を追加。サブリーダーのチームもマージして permitted user ids を構築するよう修正。日報詳細ページ（Interactions/Show.vue）が events.index に user_id 付きでリクエストする際、サブリーダーは 403 になりタイムテーブルが空になっていた。【Diaries/DiaryController】index() の $isLeader 判定を team_sub_leaders 含む $allTeams.isNotEmpty() に変更。サブリーダーが leader_id に登録されていない場合 abort(403) になっていた。【WorkRecordController】buildPermittedUserIds() の Leader セクションで leader_id チームに加え team_sub_leaders 経由のチームをマージ。サブリーダーのメンバーが勤務記録一覧に表示されなかった。',
                'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <ul>
    <li>部署サブリーダーが日報詳細ページを開いてもタイムテーブル（当日の予定）が空欄のままだった</li>
    <li>サブリーダーが日報一覧ページを開くと 403 エラーになり閲覧できなかった</li>
    <li>勤務記録一覧でサブリーダーが管轄するメンバーのデータが表示されなかった</li>
    <li>原因：各コントローラーの権限チェックが <code>teams.leader_id</code> のみを参照し、<code>team_sub_leaders</code> 中間テーブルを参照していなかった</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>改善・修正内容</h3>
  <ul>
    <li><strong>EventController：</strong><code>buildPermittedUserIdsForActor()</code> に <code>team_sub_leaders</code> 参照を追加し、サブリーダーのチームも permitted user ids に含めるよう修正</li>
    <li><strong>Diaries/DiaryController：</strong><code>$isLeader</code> 判定をサブリーダーチームも含む形に変更。日報一覧の 403 を解消</li>
    <li><strong>WorkRecordController：</strong><code>buildPermittedUserIds()</code> でリーダーチームとサブリーダーチームをマージして処理するよう変更</li>
    <li>参照実装（DiaryInteractionController の <code>buildPermittedUserIds</code>）はすでに正しく対応済みであり、これに揃える形で統一</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'workload-dept-1',
                'title'        => '作業項目設定の部署スコープ対応：会社全体・部署別に独立して設定可能',
                'released_at'  => '2026-06-02',
                'summary'      => '作業項目設定（Stages / Work Item Types / Sizes / Statuses / Difficulties）に部署スコープ切り替え機能を追加しました。会社全体の共通設定と部署ごとの固有設定を完全に独立して登録・編集できます。また、client_id なしでも案件を登録・更新できるようバリデーションを修正しました。',
                'design_files' => ['z_instructions/WORKLOAD_DEPT_PLAN1.md'],
                'claude_notes' => '【WorkloadSettingController】resolveScope() / fetchDepartments() / fetchItems() を新設。Leader は自部署スコープを強制、SuperAdmin/Admin は ?dept= クエリパラメータで切り替え。store() は POST の scope パラメータから department_id を決定し、Leader が他部署スコープで送信した場合は 403。fetchItems() はスコープに応じて department_id IS NULL（会社全体）または department_id = X（部署固有）でフィルタリング。【Index.vue / Edit.vue】ページ上部に部署スコープバーを追加。Leader は自部署ボタンのみ有効（青）、会社全体・他部署はグレー・disabled。SuperAdmin/Admin は全ボタン有効で切り替え可能。【ProjectJobController】store()/update() の client_id バリデーションを required→nullable に変更。DBスキーマは nullable だったが PHP バリデーションが required のままで本番で登録不可になっていた。',
                'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>新機能：作業項目設定の部署スコープ</h3>
  <ul>
    <li>設定ページ上部に「会社全体」「部署名」のスコープ切り替えボタンを追加</li>
    <li>会社全体（<code>department_id = NULL</code>）と部署固有（<code>department_id = X</code>）の設定が完全に独立して管理可能</li>
    <li><strong>Leader：</strong>自分の部署ボタンのみ有効（青色）、会社全体・他部署はグレー表示で操作不可</li>
    <li><strong>SuperAdmin / Admin：</strong>すべてのボタンをクリックして自由にスコープを切り替え可能</li>
    <li>既存の設定データはすべて「会社全体」スコープに自動分類（互換性を維持）</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>バグ修正</h3>
  <ul>
    <li><strong>案件登録・更新：</strong><code>client_id</code> が未入力の場合に登録がはじかれる問題を修正。DBは <code>nullable</code> だがPHPバリデーションが <code>required</code> になっていたことが原因</li>
  </ul>
</section>
HTML,
            ],
            [
                'version'      => 'workload-ui-2',
                'title'        => '作業項目設定 UI 大改修：インライン編集モード・部署トグルボタン・使い方ガイド',
                'released_at'  => '2026-06-02',
                'summary'      => '作業項目設定（workload-setting）を大幅に改修しました。別ページだった編集画面を廃止し、一覧ページ内でインライン編集できるようになりました。部署トグルボタンで会社全体の項目を各部署に割り当てる操作が直感的に行えます。また、使い方ガイドボタンも追加しました。',
                'design_files' => ['z_instructions/WORKLOAD_UI2_PLAN1.md'],
                'claude_notes' => '【主な変更】①Edit.vue廃止→Index.vueにインライン編集モード統合。②headerExtrasに「✎ 編集モード」ボタン。③編集モードで全5タイプのインライン編集（追加・削除・▲▼並べ替え）。④グループ化タイプでグループ追加・名前変更・削除・並べ替え。⑤既存項目行に部署トグルボタン（青ベタ=登録済、白枠=未登録）→保存時にON→部署追加/OFF→部署削除を実行。⑥会社全体スコープで部署バッジ（読み取り・編集両モード）。⑦GeneralWorkItemDefaultsService: company_id/department_id の fillable 追加、スキップ判定を会社全体スコープ（dept=NULL）の有無に修正。⑧buildGroupConfig の null 強制追加バグ修正（savedOrder フィルタリング）。⑨使い方ガイドモーダル追加。',
                'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>主な改善内容</h3>
  <ul>
    <li><strong>インライン編集モード：</strong>「✎ 編集モード」ボタンで一覧ページ内のまま全タイプを編集可能に。別ページへの遷移が不要になりました</li>
    <li><strong>部署トグルボタン：</strong>会社全体の項目に部署ボタンが表示され、クリックで ON/OFF を切り替え。保存するとその部署への追加・削除が自動で行われます</li>
    <li><strong>グループ管理：</strong>グループの追加・名前変更・削除・並べ替えを編集モード内で直接操作可能</li>
    <li><strong>部署バッジ（読み取りモード）：</strong>会社全体スコープの各項目に、登録済み部署のバッジを表示</li>
    <li><strong>使い方ガイド：</strong>ページ右上の「使い方」ボタンから操作フローを確認できます</li>
    <li><strong>新規会社への自動登録：</strong>新しい会社を追加すると、一般的な作業項目（総務・経理・営業・管理共通）が自動で登録されます</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>バグ修正</h3>
  <ul>
    <li>編集モードで未登録グループが表示される問題を修正（保存済みグループ順序と実際の項目の不一致）</li>
    <li><code>WorkItemType</code> モデルの <code>company_id</code> / <code>department_id</code> が fillable に含まれておらず、スコープが正しく保存されなかった問題を修正</li>
  </ul>
</section>

<section class="cl-guide">
  <h3>推奨ワークフロー</h3>
  <ol>
    <li>「会社全体」スコープで共通作業項目を登録する</li>
    <li>編集モードの部署ボタンで各部署に割り当てる（青ボタン=登録済）</li>
    <li>必要に応じて部署スコープで独自の追加項目を登録する</li>
  </ol>
</section>
HTML,
            ],
        [
            'version'      => 'diary-team-1',
            'title'        => '日報権限チーム機能追加・日報編集の流用ボタン修正',
            'released_at'  => '2026-06-02',
            'summary'      => 'Admin が「日報権限チーム」を作成し、Clerk・Coordinator・校正Coordinator をチームのリーダーに任命できるようになりました。任命されたユーザーは「日報管理」メニューから担当チームのメンバーの日報を閲覧・既読・コメントできます。また、日報編集ページでも「過去データから流用」ボタンが使用できるようになりました。',
            'design_files' => ['z_instructions/DIARYTEAM_PLAN1.md'],
            'claude_notes' => '【主な変更】①新規テーブル3つ: diary_teams / diary_team_leaders（pivot）/ diary_team_members（pivot）。②DiaryTeamモデル追加。③User::isDiaryManager() / diaryManagerMemberIds() 追加。④DiaryManagerMiddleware追加（diary_team_leadersに登録済みユーザーのみ許可）。⑤Admin/DiaryTeamController (CRUD, diary_management権限で制御, SuperAdmin対応)。⑥DiaryManager/DiaryInteractionController（buildPermittedUserIdsをdiaryManagerMemberIds()に差し替え、routePrefix=diary_manager）。⑦diary-manager. ルートグループ追加。⑧HandleInertiaRequests にisDiaryManager shared data追加。⑨AppLayout.vue: currentRouteContext に diary_manager.* 対応, getTopTabActive に diary_teams 対応。⑩Admin/DiaryTeams/{Index,Create,Edit}.vue追加。⑪Clerk/Coordinator/ProofCoordinatorNavigationTabsに「日報管理」タブ（isDiaryManager条件付き）追加。AdminNavigationTabsに「日報権限管理」タブ追加。⑫Diaries/Edit.vue に「過去データから流用」ボタン追加（DiaryController::create() が既存日報があると edit にリダイレクトするため、Edit 側にも流用機能が必要だった）。',
            'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>新機能：日報権限チーム</h3>
  <ul>
    <li><strong>Admin → 日報権限管理：</strong>Admin メニューの「日報権限管理」タブから日報権限チームを作成・管理できます。チームに「日報マネージャー（Clerk / Coordinator / 校正Co）」と「閲覧対象メンバー」を設定します</li>
    <li><strong>日報マネージャー：</strong>チームのリーダーに任命されたユーザーのナビに「日報管理」ボタンが出現します</li>
    <li><strong>限定閲覧：</strong>担当チームのメンバーの日報のみ閲覧可能。既読マーク・コメントも可能です</li>
    <li><strong>複数チーム対応：</strong>1人が複数チームのリーダーを兼任する場合、全チームのメンバーの日報を閲覧できます</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>バグ修正</h3>
  <ul>
    <li><strong>日報編集の「過去データから流用」ボタン：</strong>当日すでに日報を作成済みの場合、日報作成ページが編集ページにリダイレクトされますが、編集ページに流用ボタンがなかったため使用できない状態でした。編集ページにも同様の流用ボタンを追加しました</li>
  </ul>
</section>

<section class="cl-guide">
  <h3>日報権限チームの使い方</h3>
  <ol>
    <li>Admin メニューの「日報権限管理」から日報チームを新規作成する</li>
    <li>チーム名を入力し、日報マネージャー（Clerk / Coordinator / 校正Co）と閲覧対象メンバーを選択して保存</li>
    <li>設定されたリーダーのナビに「日報管理」ボタンが出現する</li>
    <li>「日報管理」から担当チームのメンバーの日報を閲覧・既読・コメントできる</li>
  </ol>
</section>
HTML,
        ],
        [
            'version'      => 'announce-1',
            'title'        => 'お知らせ通知：送信権限者全員が全履歴を閲覧・編集可能に',
            'released_at'  => '2026-06-02',
            'summary'      => 'これまでお知らせ通知の送信履歴は「自分が送った通知のみ」が表示されていました。今後は同じ会社で送信権限を持つユーザー（Clerk・Leader・SuperAdmin）であれば、誰が送った通知でも一覧で確認し、編集・送信・削除が行えます。Aさんが下書き保存 → 上長が確認して送信、といったワークフローが可能です。また SuperAdmin が会社コンテキストを切り替えることで、各会社の通知履歴を正しく確認できるよう修正しました。',
            'design_files' => [],
            'claude_notes' => '【主な変更】Clerk/AnnouncementController・Leader/AnnouncementController の index/show/edit/update/destroy/send を修正。①index: sender_id = 自分 フィルターを削除し、sender.company_id = 自社（SuperAdminはコンテキスト会社）でフィルタリングに変更。②show/edit/update/destroy/send: abort_if(sender_id != user->id) を authorizeForCompany() ヘルパーに置き換え（sender.company_id を確認）。③一覧に sender_name カラム追加（コントローラーで with sender:id,name を追加、map に sender_name 追記）。④Clerk/Leader Announcements/Index.vue に「送信者」カラム追加。⑤Clerk/Leader Announcements/Show.vue に送信者名表示追加。SuperAdmin が サンエー コンテキストでサンエーAdminの通知履歴（id=3,4,5）を確認できることを curl で確認済み。',
            'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>改善内容</h3>
  <ul>
    <li><strong>共有送信履歴：</strong>同じ会社の送信権限者（Clerk・Leader）なら、誰が送ったお知らせでも一覧で確認・編集できるようになりました</li>
    <li><strong>送信者名の表示：</strong>一覧・詳細画面に「送信者」を表示するようになりました</li>
    <li><strong>SuperAdmin の会社別履歴：</strong>SuperAdmin が会社コンテキストを切り替えると、その会社の通知履歴が正しく表示されます（従来は自分の送信履歴しか見えなかった）</li>
    <li><strong>ワークフロー対応：</strong>Aさんが下書き保存 → 上長が内容を確認して送信、BさんがAさんの送信履歴を参考に次の通知を作成、といった運用が可能になりました</li>
  </ul>
</section>
HTML,
        ],
        [
            'version'      => 'announce-2',
            'title'        => 'お知らせ受信者一覧：会社フィルター・部署・担当・ソート機能追加',
            'released_at'  => '2026-06-02',
            'summary'      => 'お知らせ通知の詳細ページ（受信者一覧）を大幅に改善しました。複数会社に送信した場合は「全員 / サンエー印刷 / サン・ブレーン」のようなフィルターボタンが表示され、会社ごとの既読状況を把握できます。また、名前・会社・部署・担当・雇用形態・既読状況・既読日時の各カラムをクリックして並べ替えができるようになりました。',
            'design_files' => [],
            'claude_notes' => '【主な変更】Clerk/AnnouncementController・Leader/AnnouncementController の show メソッドに user.company・user.department を eager load 追加。recipients に company_id, company_name, department_name を追加。Clerk/Leader Announcements/Show.vue を全面改修：①会社フィルターボタン（isMultiCompany が true のときのみ表示）。②displayRecipients computed（フィルター＋ソート）。③filteredReadCount / readRate を displayRecipients ベースに変更（絞り込み中はバー横に「絞り込み中」表示）。④全カラムにクリックソート（toggleSort/sortIcon、↕/↑/↓）。⑤会社カラムは isMultiCompany 時のみ表示。⑥部署カラム追加。⑦データなし時の空行メッセージ。',
            'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>改善内容</h3>
  <ul>
    <li><strong>会社フィルター：</strong>複数会社に送信した通知の詳細ページに「全員 / 会社名」のフィルターボタンが表示されます。クリックするとその会社の受信者だけに絞り込まれ、既読バーもリアルタイムで更新されます</li>
    <li><strong>部署・会社カラム追加：</strong>受信者一覧に「部署」を追加しました。複数会社への通知では「会社」カラムも表示されます</li>
    <li><strong>ソート機能：</strong>名前・会社・部署・担当・雇用形態・既読状況・既読日時のすべての列ヘッダーをクリックして昇順・降順に並べ替えできます（↕ 未ソート / ↑ 昇順 / ↓ 降順）</li>
  </ul>
</section>
HTML,
        ],
        [
            'version'      => 'team-room-1',
            'title'        => 'チームルーム機能追加',
            'released_at'  => '2026-06-03',
            'summary'      => 'チームルーム機能を追加しました。各チームの専用ページとして「概要・メンバー」「スケジュール」「プロジェクトボード」「会議記録」の4タブを提供します。スケジュールタブは月カレンダーと週間プランナー（週単位の予定一覧＋掲示板）を切り替えられます。プロジェクトボードはカンバン形式でカードを管理でき、カラムの折り畳みやドラッグ＆ドロップに対応しています。会議記録はキーワード・年月フィルターで絞り込み検索が可能です。',
            'design_files' => [],
            'claude_notes' => '【主な変更】①新規テーブル: team_week_posts（チーム週間掲示板）。②TeamWeekPost モデル追加。③TeamWeekPostController 追加（GET/POST/DELETE、year/week パラメータで投稿を管理）。④TeamBoardCardController に show/edit メソッドを追加（Inertia レンダリング）。⑤routes/web.php: team-rooms グループに week_posts 3ルート・board.cards.show/edit 2ルートを追加。⑥TeamWeekPlanner.vue 新規作成（左:週ナビ+日別イベント一覧、右:週の掲示板＋スレッド返信）。⑦TeamScheduleCalendar.vue: currentView===week-planner 時に TeamWeekPlanner を表示、月カレンダーは v-show で保持。⑧TeamBoard.vue: 列を flex:1 0 240px で横幅いっぱいに展開、折り畳み時は writing-mode:vertical-rl の縦バーに、カード追加ボタンをヘッダー右上に移動、一覧ビューに詳細/編集/削除ボタン追加。⑨Pages/TeamRoom/Board/CardShow.vue・CardEdit.vue 新規作成（mx-auto max-w-2xl の白カード）。⑩TeamMinutesList.vue: 編集ボタン追加、行クリックで詳細遷移、content フィールドも検索対象に追加（HTMLタグ除去後にキーワードマッチ）。⑪TeamMeetingMinuteController・TeamRoomController の minutes クエリに content カラムを追加。⑫AppLayout.vue: 重複していたチームルームリンクボタンを削除。⑬Index.vue: テーブル行クリックでshow遷移。⑭Show.vue: ボードタブ時のみ bg-white を除去してページ背景色と統一。',
            'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>新機能：チームルーム</h3>
  <ul>
    <li><strong>概要・メンバータブ：</strong>チーム名・部署・説明とメンバー一覧（リーダー・サブリーダー・メンバー）を表示します</li>
    <li><strong>スケジュールタブ：</strong>月カレンダーでチームの予定を管理できます。週間プランナーに切り替えると、週単位の予定一覧と「週の掲示板」（スレッド形式の投稿・返信）を表示します</li>
    <li><strong>プロジェクトボード：</strong>カンバン形式のボードでタスクカードを管理します。カラムは折り畳み可能（縦バー表示）、カードはドラッグ＆ドロップで移動できます。カードをクリックすると詳細・編集ページに遷移します</li>
    <li><strong>会議記録タブ：</strong>議事録の一覧をキーワード・年月フィルター・日付ソートで絞り込めます。タイトル・作成者・本文を横断検索でき、行クリックで詳細に遷移します</li>
  </ul>
</section>
HTML,
        ],
        [
            'version'      => 'team-manage-1',
            'title'        => 'チーム管理機能の強化',
            'released_at'  => '2026-06-04',
            'summary'      => 'ユニットチームのリーダーに Coordinator・Clerk を選べるようにしました。チームごとにリーダーが日報を閲覧できるかどうかを設定できます（デフォルト：オフ）。副リーダー制度をユニットチームから廃止しました。チーム作成フォームを部署横断メンバー選択に刷新し、部署・会社の選択が不要になりました。Admin 画面に「特別チーム」管理を追加し、会社をまたいだメンバー構成のチームを作成できます。',
            'design_files' => [],
            'claude_notes' => '【主な変更】① Leader/UnitController・Leader/TeamController: リーダー候補クエリに coordinator・clerk を追加。② teams テーブルに can_read_diary（boolean, default true）カラム追加（マイグレーション: 2026_06_04_100001）。Team モデルの fillable・casts に追加。③ Leader/UnitController::store()・Leader/TeamController::update(): can_read_diary のバリデーションと保存を追加。④ DiaryInteractionController::buildPermittedUserIds(): can_read_diary=true のチームのみ日報閲覧対象に絞り込む。⑤ Leader/Teams/Create.vue・EditForUnits.vue: 日報閲覧チェックボックスを追加（デフォルト OFF）。⑥ チーム作成時デフォルトを can_read_diary=false に変更。⑦ ユニットチームの副リーダー廃止: Leader/UnitController::store() の team_sub_leaders 挿入ロジック削除、Leader/TeamController::index() のサブリーダー検索削除、Leader/TeamController::update() のサブリーダー sync 削除。Create.vue・EditForUnits.vue からサブリーダー UI を削除。さくら本番 DB の unit チームサブリーダーを削除（department チームは維持）。⑧ チーム作成フォーム刷新: UnitController::create() を部署横断対応に変更（auth_company_id・auth_department_id を渡す）、Create.vue を EditForUnits.vue と同様の絞り込みモーダル付き全社横断テーブルに刷新。⑨ Admin 特別チーム: Admin/SpecialTeamController 新規作成（team_type="special"）、routes/web.php に admin.special_teams.* 追加、Ziggy 再生成、AdminNavigationTabs.vue に「特別チーム」タブ追加、Admin/SpecialTeams/Index・Create・Edit.vue 新規作成。SuperAdmin は全会社からリーダーを選択可。',
            'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>チーム管理機能の強化</h3>
  <ul>
    <li><strong>リーダー権限の拡張：</strong>ユニットチームのリーダー・副リーダーに Coordinator（進行）・Clerk（事務）の権限を持つユーザーも設定できるようになりました</li>
    <li><strong>日報閲覧設定：</strong>チームごとに「リーダーがメンバーの日報を閲覧できるか」を設定できます。チーム作成・編集フォームのチェックボックスで切り替えられます（デフォルト：オフ）</li>
    <li><strong>副リーダー制度の廃止：</strong>ユニットチームの副リーダー機能を廃止しました。部署チーム（情報出版・製版など）の副リーダーは従来通り機能します</li>
    <li><strong>チーム作成フォームの刷新：</strong>部署や会社を選ぶ手間がなくなりました。メンバーは自社の全部署から選択でき、絞り込みモーダルで部署・担当を指定して素早く絞り込めます</li>
    <li><strong>特別チーム（Admin 新機能）：</strong>Admin メニューに「特別チーム」を追加しました。会社をまたいだメンバーで構成するチームを作成できます。会社セレクト→部署セレクトで絞り込み、複数社のメンバーをまとめて選択できます。登録されたメンバーは通常のチームと同様にチームメニューから切り替えられます</li>
  </ul>
</section>
HTML,
        ],
        [
            'version'      => 'workload-group-1',
            'title'        => '作業項目設定のグループ・カスタム項目強化',
            'released_at'  => '2026-06-05',
            'summary'      => '作業項目設定のカスタム項目（job_field_options）でグループ名が保存されない不具合を修正しました。グループ機能を Difficulties にも追加し、「グループなしで追加」ボタンによりグループ不要な項目も登録できます。カスタム項目には「カスタム設計名」をスコープ別に保存する機能を追加し、セクションヘッダーに「カスタム項目：○○」と表示されます。Statuses セクションは他機能と連動しているため表示のみに変更しました。',
            'design_files' => [],
            'claude_notes' => '【主な変更】① job_field_options の group_key が保存されないバグを2層修正（Vue の v-if 条件除去 + Controller の validationRules に items.*.group 追加）。② workload_custom_field_configs テーブル新規作成（マイグレーション: 2026_06_05_100001）、WorkloadCustomFieldConfig モデル追加。カスタム設計名を company_id + department_id の UNIQUE キーで保存。③ difficulties テーブルに group_key カラム追加（マイグレーション: 2026_06_05_100002）。Difficulty モデルの fillable に group_key 追加。④ WorkloadSettingController: enrichWithDeptUsage を汎用化（$modelClass パラメータ追加）、difficulties・job_field_options にも部署使用状況を付与。index() で customFieldLabel・difficultiesGroupOrders を props に追加。store() で Difficulty の group_key 保存・difficulties の group_orders 保存に対応。⑤ Index.vue: GROUP_TYPES に difficulties 追加。READ_ONLY_TYPES に statuses 追加（編集不可バッジ表示）。カスタム設計名インライン編集バー（blur で確定）。グループヘッダーに紫/インディゴの帯。グループなし null キーのラベルを「グループなし」に統一。ヘッダーに「グループなしで追加」ボタン追加（group=null で addRow）。項目追加ボタンを「＋追加」に簡素化。difficultiesGroupOrders prop 追加。',
            'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>作業項目設定の強化</h3>
  <ul>
    <li><strong>グループ名保存の不具合修正：</strong>カスタム項目（カスタム設計）のグループ名が保存されなかった不具合を修正しました</li>
    <li><strong>Difficulties にグループ機能追加：</strong>Difficulties にもグループを作成して項目を整理できるようになりました。「グループなしで追加」ボタンでグループに属さない項目も登録できます</li>
    <li><strong>カスタム設計名の保存：</strong>カスタム項目のセクション名（例：「カスタム項目：営業進捗」）を会社・部署スコープごとに保存できます。セクションヘッダーに設定した名前が表示されます</li>
    <li><strong>Statuses セクションの表示専用化：</strong>ジョブ依頼の進行状態と連動しているため、Statuses は閲覧のみとなりました（「他機能と連動・設定不可」バッジで明示）</li>
  </ul>
</section>
HTML,
        ],
        [
            'version'      => 'team-room-2',
            'title'        => 'チームルーム一覧に部署チーム・特別チームを追加',
            'released_at'  => '2026-06-06',
            'summary'      => 'チームルーム一覧ページ（team-rooms）に、部署チームと特別チームを表示するセクションを追加しました。部署チームは薄青の枠、特別チームは薄緑の枠で上部に表示されます。各セクション内でチームをドラッグ＆ドロップで並べ替えられ、順序は端末ごとに localStorage へ保存されます。',
            'design_files' => [],
            'claude_notes' => '【主な変更】① TeamRoomController::index(): team_type を unit のみから department/special/unit の3種に拡張。departmentTeams / specialTeams / unitTeams の3プロパティに分けて Inertia に返す。② TeamRoomController::assertMember(): team_type !== unit の 404 チェックを in_array([unit, department, special]) に変更し、部署・特別チームルームへのアクセスを許可。③ Pages/TeamRoom/Index.vue 全面刷新: 3セクション構成（部署=bg-blue-50/border-blue-200、特別=bg-green-50/border-green-200、一般=bg-white）。onMounted で localStorage の保存順序を適用。HTML5 drag-and-drop（dragstart/dragover/dragend）でセクション内並べ替えを実装し、dragend 時に localStorage へ保存。localStorage キー: team-rooms-order-dept / team-rooms-order-special / team-rooms-order-unit。各行左端に ⠿ グリップアイコン。一般チームセクションのヘッダー「一般チーム」は部署か特別チームが存在する場合のみ表示。',
            'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>チームルーム一覧の強化</h3>
  <ul>
    <li><strong>部署チームを一覧に追加：</strong>自分が所属する部署チームを薄青の枠で一覧の最上部に表示します。チーム名をクリックしてチームルームに入れます</li>
    <li><strong>特別チームを一覧に追加：</strong>Admin が設定した特別チーム（会社横断チーム）は薄緑の枠で中段に表示されます</li>
    <li><strong>ドラッグ＆ドロップ並べ替え：</strong>各セクション内でチームをドラッグして順序を変更できます。設定した順序は端末ごとに保存され、ページを再読み込みしても維持されます</li>
  </ul>
</section>
HTML,
        ],
        [
            'version'      => 'team-room-3',
            'title'        => 'チームルーム：係・当番表タブを追加',
            'released_at'  => '2026-06-06',
            'summary'      => 'チームルームに「係・当番」タブを追加しました。CSV または Excel ファイルをアップロードすると HTML 表に変換してプレビュー表示し、確定すると表が保存されます。保存した表はタイトル行の「再読み込み」「削除」ボタンで管理できます。CSV は Shift-JIS・BOM 付きに対応し、Excel は PhpSpreadsheet で読み込みます。',
            'design_files' => [],
            'claude_notes' => '【主な変更】① マイグレーション 2026_06_06_100001: team_duty_tables テーブル（id/team_id/user_id/title/description/html_content）を新規作成。② TeamDutyTable モデル追加。③ TeamDutyTableController: create（フォーム表示）/ preview（ファイル→HTML変換・プレビュー返却）/ store（html_content を DB 保存）/ destroy。NormalizesCsvEncoding トレイトで CSV Shift-JIS 対応、PhpSpreadsheet で xlsx/xls/ods 対応。④ routes/web.php: duty-tables.create / preview / store / destroy の4ルートを team-rooms グループに追加。Ziggy 再生成。⑤ TeamRoomController::show() に dutyTables prop 追加。⑥ Pages/TeamRoom/DutyTable/Create.vue: タイトル・説明・ファイル入力 → プレビューフォーム送信 → HTML プレビュー表示 → 確定保存の2ステップ。失敗時は赤枠エラーメッセージ。⑦ Pages/TeamRoom/Show.vue: 「係・当番」タブ追加、duty-table-content CSS クラスでテーブルスタイル。',
            'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>チームルーム：係・当番表タブ</h3>
  <ul>
    <li><strong>ファイルから表を登録：</strong>CSV（Shift-JIS 可）または Excel（.xlsx/.xls）をアップロードすると、内容を HTML 表に変換してプレビュー表示します。表示を確認してから「確定して保存」で登録できます</li>
    <li><strong>再読み込み・削除：</strong>登録済みの表はタイトル行右端の「再読み込み」ボタンで新しいファイルに差し替え、「削除」ボタンで削除できます</li>
    <li><strong>ファイル読み込みエラー時：</strong>ファイルが壊れている場合やサポート外の形式の場合は赤いエラーメッセージで通知し、ファイルを修正して再アップロードするよう案内します</li>
  </ul>
</section>
HTML,
        ],
        [
            'version'      => 'team-room-4',
            'title'        => 'チームルーム：メモ・連絡タブを追加',
            'released_at'  => '2026-06-06',
            'summary'      => 'チームルームに「メモ・連絡」タブを追加しました。週間プランナーの掲示板と同様のスレッド形式で投稿・返信ができます。自分の投稿はインライン編集と削除が可能です。投稿者名・返信者名・内容のキーワード検索と年月フィルターを搭載し、新しい投稿が上に表示されます。',
            'design_files' => [],
            'claude_notes' => '【主な変更】① マイグレーション 2026_06_06_100002: team_memo_posts テーブル（id/team_id/user_id/body/parent_id）を新規作成。parent_id は自己参照 FK（cascade）。② TeamMemoPost モデル追加。③ TeamMemoPostController: index（JSON）/ store（JSON）/ update（JSON、投稿者 or SuperAdmin のみ）/ destroy（JSON、同）。④ routes/web.php: memo-posts.index / store / update / destroy の4ルートを team-rooms グループに追加。Ziggy 再生成。⑤ Components/TeamRoom/TeamMemoBoard.vue 新規作成: axios で JSON API を呼び出し。スレッドツリー表示（parent_id を辿って深さ計算）。ルート投稿は新しい順、返信は古い順。キーワード検索（スレッド単位ヒット）・年月フィルター・キーワードハイライト（mark タグ）。インライン編集・削除（確認ダイアログ）。Enter 送信（isComposing チェックで IME 対応、Shift+Enter で改行）。⑥ Pages/TeamRoom/Show.vue: 「メモ・連絡」タブ追加、TeamMemoBoard コンポーネント組み込み。',
            'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>チームルーム：メモ・連絡タブ</h3>
  <ul>
    <li><strong>掲示板形式の投稿：</strong>チームメンバーが自由にメモや連絡事項を投稿できます。投稿への返信もスレッド形式で表示されます（↳ でインデント）</li>
    <li><strong>編集・削除：</strong>自分の投稿はインラインで編集でき、削除ボタンから削除できます（返信も連動削除）</li>
    <li><strong>検索・絞り込み：</strong>投稿者名・返信者名・本文のキーワード検索と年月フィルターで過去の投稿を探せます。キーワードは黄色くハイライト表示されます</li>
    <li><strong>Enter で送信：</strong>日本語入力（IME）の変換確定後に Enter を押すと投稿できます。Shift+Enter で改行できます</li>
  </ul>
</section>
HTML,
        ],
        // スケジュール（予定表）機能 - 2026-06-22
        [
            'version'      => 'schedule-1',
            'title'        => '予定表（スケジュール）機能：会議室予約・他人の予定オーバーレイ・使い方ガイド',
            'released_at'  => '2026-06-22',
            'summary'      => '会議・打合せ・イベントを会社全体で共有できる「予定表（スケジュール）」機能をリリースしました。会議室予約（テスト機能）と他のメンバーの予定をオーバーレイ表示する機能を搭載。月・週・日の3ビューに対応し、日ビューでは自分と指定した人の予定を横並びで確認できます。使い方ガイドページも追加しました。',
            'design_files' => ['SCHED_PLAN1.md'],
            'claude_notes' => '【主な機能】① 予定表ページ（/schedule）: Outlook 類似の月・週・日ビュー共有カレンダー。② 会議室予約（テスト機能）: 田端会議室・多目的ルーム・応接室を時間帯ドラッグで予約。③ オーバーレイパネル: 他ユーザー・部署の予定を日ビューに追加表示し空き時間を確認。④ 朝の予定通知（毎朝8時）。⑤ RoomReservationModal.vue: linkEventId を exclude_event_id として渡すことで既存イベント紐付け時の自己競合誤検知を修正。⑥ Guide/Schedule.vue 新規作成: 予定表 vs カレンダーの違い・会議室予約手順・オーバーレイ手順を解説。⑦ Schedule/Index.vue: タイトルバナー右端に使い方ガイドボタンを追加。',
            'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>予定表（スケジュール）機能</h3>
  <ul>
    <li><strong>共有カレンダー：</strong>会議・打合せ・外出・来社などを会社全体で共有できるカレンダーです。ユーザー個人のカレンダー（作業記録）とは別に、チームのスケジュールを管理できます</li>
    <li><strong>月・週・日ビュー：</strong>3つのビューを切り替えて確認できます。日ビューでは複数人の予定を横並びで表示できます</li>
    <li><strong>会議室予約（テスト機能）：</strong>田端会議室・多目的ルーム・応接室を予定表から予約できます。終了時刻と次の予約開始時刻が同じ連続予約もOKです。正式な予約は引き続き Outlook で行ってください</li>
    <li><strong>他の人の予定を表示（オーバーレイ）：</strong>同僚の予定を日ビューに追加表示して、いつ空いているか確認できます。設定は次回ログイン時も保持されます</li>
    <li><strong>朝の予定通知：</strong>当日に予定がある方に毎朝8時ごろ通知が届きます</li>
    <li><strong>使い方ガイド：</strong>予定表ページ右上の「📖 使い方ガイド」ボタン、またはガイド一覧から確認できます</li>
  </ul>
</section>
HTML,
        ],
        [
            'version'      => 'proof-reservation-1',
            'title'        => '案件に紐づく校正予約と校正カレンダー連携',
            'released_at'  => '2026-06-30',
            'summary'      => '案件一覧から校正予約を送れるようになりました。依頼予定と締め切りは日時または自由記述で入力でき、確定日時の予約は校正カレンダーに期間予定として登録できます。予約モーダルから送信済み予約を確認でき、タイトルまたは日程が重複する場合は送信前に確認します。予約受付・校正中・完了・削除の状態管理と、proof-admin一覧の日付順切替にも対応しました。',
            'design_files' => ['PROOFRESV_PLAN1.md'],
            'claude_notes' => '【DB】proof_reservations を新設し、通常の proof_requests と予約を分離。status（reserved/in_progress/completed/deleted）を追加。【案件一覧】ステータス右に校正予約ボタン、専用モーダルで依頼予定・締め切りを日時/テキスト切替入力。モーダル右上の送信予約一覧で案件別履歴を表示。【重複確認】同一案件でタイトル一致、または依頼予定日・締切日の両方一致（時間無視）をAPIとstoreの両方で判定し、confirm承認後のみ送信。【proof-admin】校正予約一覧タブ、ジョブ管理相当の検索・年月絞り込み・グループ表示、予約詳細を追加。詳細から予約受付・校正中・完了・削除へ変更可能。一覧の完了非表示はデフォルトONでlocalStorage保存。受信箱・予約一覧・ジョブ管理にcreated_at基準の新しい順/古い順を追加（デフォルトdesc）。【カレンダー】詳細の登録ボタンで calendar_registered_at を記録し、月表示へ requested_at〜deadline_at の期間ストリップを表示。自由記述を含む予約は登録不可。deletedはカレンダーから除外。【修正】ProofReservationのAttributeヘルパーがEloquentのアクセサとして誤認識される500エラーを修正。ProofDispatcherControllerが存在しないorderedスコープを呼んで単発派遣管理が500になる問題を、ProofDispatcher::scopeOrdered追加で修正。旧実装の proof_requests 流用、通常 ProofRequestModal 流用、不要な予約CRUDを撤去。',
            'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>校正予約</h3>
  <ul>
    <li><strong>案件から予約：</strong>案件一覧の「校正予約」ボタンから、案件に紐づく校正予約を送れます</li>
    <li><strong>未確定日程にも対応：</strong>依頼予定と締め切りは、カレンダーと時刻だけでなく自由なテキストでも入力できます</li>
    <li><strong>送信予約一覧・重複確認：</strong>予約モーダルから同じ案件の送信履歴を確認できます。同じタイトル、または同じ依頼予定日・締め切り日の予約がある場合は送信前に確認します</li>
    <li><strong>ステータス管理：</strong>予約詳細から「予約受付」「校正中」「完了」「削除」を切り替えられます。予約一覧では完了した予約を非表示にできます</li>
    <li><strong>日付順の切替：</strong>校正依頼受信・校正予約一覧・ジョブ管理を、依頼日の新しい順または古い順で表示できます</li>
    <li><strong>予約一覧・詳細：</strong>proof-admin の「校正予約一覧」で検索・年月絞り込みを行い、予約内容を詳細画面で確認できます</li>
    <li><strong>校正カレンダー連携：</strong>開始・終了が確定している予約は、校正カレンダーへ1本の期間予定として登録できます</li>
  </ul>
</section>
HTML,
        ],
        [
            'version'      => 'schedule-overlay-fix-1',
            'title'        => 'カレンダー・予定表：他人の予定オーバーレイの表示範囲を修正',
            'released_at'  => '2026-07-07',
            'summary'      => '個人カレンダーおよび予定表の月・週表示で、オーバーレイ登録した他人の予定が自分の予定と混在して表示され、招待されていない予定まで確定済みの予定のように見えてしまう不具合を修正しました。オーバーレイ表示は予定表の日表示（担当者ごとのカラム表示）でのみ有効になります。',
            'design_files' => [],
            'claude_notes' => '【原因】ScheduleEventController::range() が生成する overlayEvents（個人/会社/部署オーバーレイおよびオーバーレイ対象ユーザーの参加会議）が、is_own=false 以外の区別タグを持たないまま events 配列に混在していたため、カラム分割のない MonthView/WeekView や /calendar（UserCalendar.vue）でも他人の予定がそのまま表示されていた。【修正】① ScheduleEventController::range(): overlayEvents の全エントリに is_overlay=true フラグを付与（overlay_user_id タグはDay view用に維持）。② ScheduleCalendar.vue: MonthView/WeekView へ渡す events から is_overlay を除外した nonOverlayEvents を新設し使用。DayView へは従来通り全件渡し、担当者別カラム表示は維持。③ UserCalendar.vue: companyEvents から is_overlay を除外してから合成し、/calendar の月/週/日すべてでオーバーレイを非表示化。DBマイグレーションなし。',
            'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>予定表で他人の予定をオーバーレイ表示する設定をしていると、個人カレンダー（/calendar）や予定表の月・週表示にもその人の予定が自分の予定と混ざって表示されてしまい、実際には招待されていない予定なのに「承認・辞退できない確定済みの予定」のように見えてしまう問題がありました。</p>
</section>

<section class="cl-fix">
  <h3>修正内容</h3>
  <ul>
    <li>個人カレンダー（/calendar）の月・週・日表示から、他人のオーバーレイ予定を非表示にしました</li>
    <li>予定表（/schedule）の月・週表示からも、他人のオーバーレイ予定を非表示にしました</li>
    <li>予定表の日表示のみ、これまで通りオーバーレイ登録した人の予定を専用カラムで確認できます</li>
  </ul>
</section>
HTML,
        ],
        [
            'version'      => 'schedule-conflict-block-fix-1',
            'title'        => '予定表：参加者の予定重複で保存できない不具合を修正',
            'released_at'  => '2026-07-07',
            'summary'      => '予定表で会議・打ち合わせや会議室予約を作成する際、招待した参加者に既存の予定がある場合、これまでは警告が出た上で保存自体ができなくなっていました。使い方ガイドの案内どおり、警告バナーは表示しつつ保存できるように修正しました。',
            'design_files' => [],
            'claude_notes' => '【原因】resources/js/Components/Schedule/EventModal.vue と RoomReservationModal.vue の submit() が、schedule.events.conflicts の結果(conflictWarnings)が1件でもあると早期returnしてPOST自体を送信せず、保存ボタンも disabled にしていた。一方、自分自身のジョブ予定との重複は confirmOverlap() の confirm() ダイアログで警告するだけで保存継続でき、使い方ガイド(Guide/Schedule.vue)にも「参加者に競合予定がある場合は黄色いバナーで通知されます」→保存ボタンを押す、と案内されており、参加者側だけ保存不可になっていたのは実装上の不整合だった。【修正】EventModal.vue submit()・RoomReservationModal.vue submit() から conflictWarnings によるハードブロック(早期returnと保存ボタンのdisabled条件)を削除。警告バナー自体の表示は維持。RoomReservationModal.vue で不要になった showToast/useToasts のimportも削除。DBマイグレーションなし。',
            'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>予定表で会議・打ち合わせや会議室予約を作成する際、招待した参加者に既存の予定が少しでも重なっていると、警告バナーが出るだけでなく保存ボタンが押せなくなり、予定を登録できないという問題がありました。</p>
</section>

<section class="cl-fix">
  <h3>修正内容</h3>
  <ul>
    <li>参加者の予定が重複している場合、これまで通り黄色い警告バナーは表示されます</li>
    <li>警告が出ていても保存ボタンで登録できるようになりました（内容を確認のうえ登録してください）</li>
  </ul>
</section>
HTML,
        ],
        [
            'version'      => 'job-assign-dup-notify-1',
            'title'        => 'ジョブ依頼：保存の連打で割当・通知が重複する不具合を修正',
            'released_at'  => '2026-07-07',
            'summary'      => 'ジョブ割り当てフォームで保存ボタンを連打するなど短時間に二重送信された場合、同じ内容のジョブ割り当てが2件作成され、依頼通知も2重に届いてしまう不具合を修正しました。',
            'design_files' => [],
            'claude_notes' => '【原因】resources/js/Pages/Coordinator/ProjectJobs/JobAssign/AssignmentForm.vue の save() に多重実行を防ぐガードが無く、保存ボタンは :disabled="saving" のみで save() 冒頭に再入防止チェックが無かった。二重に呼ばれると Coordinator/ProjectJobAssignmentsController::store() が assignments 配列を無条件に create() するため、同一内容の project_job_assignments が2件作成され、notifyNewJob() も2回呼ばれて通知が重複していた（実データで確認: 同一秒に作成された重複レコード2組を本番DBで特定）。【修正】① AssignmentForm.vue save() の冒頭に `if (saving.value) return;` を追加しフロント側で二重実行を防止。② ProjectJobAssignmentsController::store() に保険的ガードを追加: 同一 project_job_id・user_id・sender_id・title の割当が直近15秒以内に作成済みなら二重送信とみなして作成・通知をスキップ。DBマイグレーションなし。',
            'body'         => <<<'HTML'
<section class="cl-problem">
  <h3>背景・問題</h3>
  <p>ジョブ割り当てフォームで保存ボタンを連打するなどして短時間に二重送信されると、同じジョブ割り当てが2件登録され、依頼された側に同じ内容の通知が2件届いてしまうことがありました。</p>
</section>

<section class="cl-fix">
  <h3>修正内容</h3>
  <ul>
    <li>保存処理が完了するまでは、連打しても二重に送信されないようにしました</li>
    <li>万一二重送信された場合も、サーバー側で同一内容の直近の重複登録を検知してスキップするようにしました</li>
  </ul>
</section>
HTML,
        ],
        [
            'version'      => 'operator-calendar-enhance-1',
            'title'        => 'オペレーターカレンダー：色担当一覧表示・メンバー追加の部署制限・並べ替え機能を追加',
            'released_at'  => '2026-07-09',
            'summary'      => 'オペレーターカレンダーのカレンダー上部に、製版伝票ボードと同じ「色○＋名前」の担当色一覧を表示するようにしました。また「＋メンバー」の追加候補を自分の部署のユーザーのみに限定し、部署内の並び順で表示するようにしました（SuperAdminは会社切替の状態に応じて絞り込みを調整します）。カレンダーのオペレーター行は上下ボタンで並べ替えでき、順序はデータベースに保存されます。',
            'design_files' => [],
            'claude_notes' => 'OperatorCalendar.vue: ツールバーの「色設定」トグルボタンを削除し、タイムライン直上に製版ボード Board.vue と同じ見た目（色丸＋苗字＋右下「担当色変更」リンク）のセクションを追加。苗字抽出は Board.vue の colorUserName() と同じ split(/[\s　]+/)[0] ロジックを colorUserFamilyName() として実装。' . "\n\n" . 'OperatorCalendarController.php: getCandidateUsers()（＋メンバー候補一覧）を自分の部署のユーザーのみ・User::ordered()（sort_order→name順）に限定。SuperAdmin は既存の ResolvesContextCompany トレイト（superadmin_context.company_id セッション）を使い、会社切替コンテキストが自社と一致する場合のみ自分の部署で絞り込み、他社選択中／会社未選択のグローバルモードでは部署では絞らず選択中の会社全体（またはグローバルなら無制限）を候補にする。絞り込みロジックは candidateScope() として共通化。' . "\n\n" . 'メンバー並べ替え: operator_calendar_members.sort_order（既存カラム、追加マイグレーション不要）を使用。PUT /operator-calendar/members/reorder（reorderMembers()）を新設し、「並べ替え」トグルON時に各メンバー行へ表示される▲▼ボタンでlocalMembers配列を入れ替え→即APIで永続化。' . "\n\n" . '実データ（company_id=2の情報出版/製版部署）で再現テストを実施: leader/adminユーザーでの部署絞り込みは正しく機能することをtinker経由の直接呼び出しで確認。ユーザー報告の「製版メンバーが見える」件は、修正前に開いていたブラウザタブがInertia SPAのため props 未更新のまま残っていたことが原因と判明（ページ再読み込みで解消）。' . "\n\n" . 'codexレビュー（--uncommitted）で1件（P2）検出し修正: getCandidateUsers() の部署・会社絞り込みは「＋メンバー」候補一覧のUI表示のみを制限しており、追加API storeMember() 自体には範囲チェックが無く、直接APIリクエストで範囲外（他部署・他社）のユーザーを追加できてしまう状態だった。candidateScope() を storeMember() 側でも呼び出し、対象ユーザーが会社・部署スコープ外の場合は403を返すよう修正。tinkerで範囲外ユーザー（403でブロック）・範囲内ユーザー（正常追加）の両方を実データで確認済み。',
            'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>追加した機能</h3>
  <ul>
    <li>カレンダー上部に、製版伝票ボードのカードと同じ「色○＋担当者名」の一覧を表示するようにした</li>
    <li>一覧の右下の「担当色変更」リンクから、色ごとの担当者設定を開けるようにした（従来のツールバーのボタンは統合して削除）</li>
    <li>「＋メンバー」の追加候補を自分の部署のユーザーのみに限定し、部署内の並び順で表示するようにした</li>
    <li>「並べ替え」ボタンを追加。ONにするとオペレーター行に▲▼ボタンが表示され、クリックで表示順を入れ替えられる（並べ替えた順序は自動的に保存され、次回アクセス時も維持される）</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>修正・改善内容</h3>
  <ul>
    <li>「＋メンバー」追加APIについても、候補一覧と同じ部署・会社の範囲チェックを行うようにし、一覧に出ない範囲外のユーザーを追加できないようにした</li>
  </ul>
</section>
HTML,
        ],
        [
            'version'      => 'sales-analysis-order-channel-1',
            'title'        => '売上分析：サン・ブレーンの受注経路（サンエー印刷経由／独自受注）を分離表示',
            'released_at'  => '2026-09-06',
            'summary'      => 'サン・ブレーンの売上分析に「サンエー印刷経由」「独自受注」の区別を追加しました。Excel取込時はファイル名（末尾が「_独自」かどうか）だけで自動判定され、既存の取込データはすべて「サンエー印刷経由」として扱われます。データ登録状況・月次/年次/期別分析・同月比較・左右比較・得意先/商品分析・Excel出力の各画面で、合計に加えて両経路の内訳・独自受注比率を確認できます。サンエー印刷側の画面・運用は変更ありません。',
            'design_files' => [],
            'claude_notes' => '対象は会社コードSUNBRAINのみ（SalesOrderChannels::supportsChannelsFor()で判定）。DB: sales_imports/sales_active_monthsへorder_channel(varchar16, default standard)を追加、sales_active_monthsのunique制約を[company_id,department_key,order_channel,sales_year,sales_month]へ拡張し、standard/directを同時にactiveにできるようにした（migration 2026_09_06_100001/100002、down()はdirect行が残っている場合に例外で停止しデータを消さない）。ファイル名解析: SalesOrderChannels::parseFilename()が正規表現で部署ラベル・年・月・終了月・_独自サフィックスを厳格判定。サン・ブレーンではImportController::preview()がこの解析結果を正として採用し、フォーム送信値は無視する（手入力による救済なし）。SalesImportValidator/SalesImportServiceのnextVersion・active pointer切替・他月重複検証を経路単位にスコープし、経路間の同一受注Noは許可・経路内の重複検出は維持。SalesQueryServiceは新設のregistrationState()（no_data/partial/complete判定）・channelAmounts()（CASE WHEN集計）・detailBreakdownQuery()（明細への経路JOIN）を軸に、monthlyTotal/annualSummary/fiscalYearSummary/sameMonthComparison/sideBySideComparison/clientRanking/得意先・商品ランキング・分類/項目内訳など主要な集計へstandard_amount/direct_amount/direct_share/registrationを伝播。RankingPanel.vueは行データにstandard_amountがあれば自動的に内訳列を表示するため、月次/年次/期別/得意先/商品の各ランキングパネルに横展開済み。SalesExportServiceで年次・期別Excel出力（概要・月別推移・得意先別・分類別・項目別・該当明細シート）にも同じ内訳列を追加。得意先ランキング・商品の新規/取扱終了パネル等の一部の副次的な内訳表示は今回のスコープ外（合計値は正しく伝播済み）。テスト: SalesOrderChannelsTest（Unit）・SalesOrderChannelImportTest・SalesQueryServiceChannelTest・SalesExportServiceChannelTest（Feature）を新設し、既存275件と合わせてSalesAnalysis配下301件・プロジェクト全体415件（27件skipは既存の無関係な設定ルート未登録によるもの）が成功。npm run build成功。本番デプロイ・Codexレビューは別途実施予定。',
            'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>追加した機能（サン・ブレーンのみ対象）</h3>
  <ul>
    <li>Excel取込時、ファイル名の末尾が「_独自」なら「独自受注」、それ以外は「サンエー印刷経由」として自動的に区別して取り込むようにした（例: 企画_2026年08月_独自.xlsx）</li>
    <li>データ登録状況画面で、月ごとに両経路の登録状況（登録完了・一部未登録・未登録）を確認できるようにした</li>
    <li>月次・年次・期別分析、同月比較、左右比較、得意先分析、商品分析の各画面のKPI・ランキング・明細で、合計に加えてサンエー印刷経由/独自受注の内訳と独自受注比率を表示するようにした</li>
    <li>年次・期別分析のExcel出力にも、同じ内訳列を追加した</li>
    <li>取込履歴・データ登録状況のファイル一覧に「受注経路」を表示するようにした</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>その他</h3>
  <ul>
    <li>既存の取込データはすべて「サンエー印刷経由」として扱われ、これまでの集計結果・画面表示は変わらない</li>
    <li>サンエー印刷側の画面・取込運用は変更していない</li>
  </ul>
</section>
HTML,
        ],
        [
            'version'      => 'sales-expense-import-1',
            'title'        => '売上分析：部署別経費データ（外注加工費等）の取込と参考表示を追加',
            'released_at'  => '2026-10-08',
            'summary'      => 'サン・ブレーンの部署別経費表（主材料費・外注加工費・消耗品費・リース料・通信費など全科目）を取り込み、期別分析画面に売上とは別枠の参考情報として表示できるようにしました。科目をクリックすると会社名（支払先）別の内訳も確認できます。粗利計算は行わず、あくまで参考情報として並べて表示するだけです。',
            'design_files' => [],
            'claude_notes' => '対象は会社コードSUNBRAINのみ（SalesExpenses::supportsExpensesFor()で判定）。DB: sales_expense_imports/sales_expense_line_itemsを新設（sales接続）。1ファイル＝1会計年度（4月始まり）＝全社分のため、売上Excelのような月単位のactive pointerテーブルは持たず、(company_id, fiscal_year)内の最大versionで現在有効な版を解決する設計。SalesExpenseWorkbookReaderが情報出版/製版/オンデマンド/共有の4シートを解析し、科目ブロック（A列=科目名の行が開始、B列に「小計」を含む行は無視、「合計」を含む行が終端マーカーで「折半」注記があれば経路フラグを確定）をバッファ＋flush方式で明細行（会社名×月×金額）へ変換する。計算式は評価しない（既存SalesWorkbookReaderと同じ方針）。レガシーシート名（情報出版/製版）は現行の部署定義（企画/制作）とは別名称のため、SalesExpenses::SHEET_DEPARTMENT_MAPという本機能専用の固定対応表で変換する。共有シートは企画/制作/オンデマンドのいずれにも配分せず、department_key="shared"という独立区分として扱う。ExpenseImportControllerは売上Excelと異なりプレビュー/確定の2段階を設けず単一ステップで確定する（受注単位の部分除外のような複雑な要件が無いため）。fiscal_yearはフォーム入力を正とし、タイトル行との不一致は警告のみで取込をブロックしない。SalesExpenseQueryServiceのdepartmentMonthlyTotals()/vendorBreakdown()で科目×月の金額表と会社名別内訳を集計。FiscalYearAnalysis.vueに売上KPIとは視覚的に区別された（破線ボーダー・別背景色）経費セクションを追加し、部署タブ（企画/制作/オンデマンド/共通費）・科目クリックでの内訳ドロワー・折半バッジを実装。実装中にdepartmentMonthlyTotals()のhas_dataがインポートの存在だけで判定されており、該当部署に行が無い場合も誤ってtrueになる不具合をテスト作成中に自己発見し修正した。新規テスト23件（Unit: ワークブック解析8件、Feature: 取込HTTPフロー5件・集計サービス5件・API5件）を追加し、SalesAnalysis配下332件・プロジェクト全体518件成功を確認。本番デプロイは未実施。',
            'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>追加した機能（サン・ブレーンのみ対象）</h3>
  <ul>
    <li>部署別経費表（主材料費・外注加工費・消耗品費・リース料・通信費など全科目）を取り込めるようにした（「経費取込」画面）</li>
    <li>期別分析画面に「経費」セクションを追加し、部署（企画/制作/オンデマンド/共通費）ごとに科目×月の金額を確認できるようにした</li>
    <li>科目をクリックすると、会社名（支払先）別の内訳（どこにどれだけ払っているか）を確認できるようにした</li>
    <li>サンエー印刷と折半している科目には、その旨の注意書きバッジを表示するようにした</li>
    <li>同じ会計年度の経費表を再度アップロードすると、新しい内容に全体が差し替わる（古い内容は履歴として残る）</li>
  </ul>
</section>

<section class="cl-fix">
  <h3>その他</h3>
  <ul>
    <li>経費データは売上と見た目で明確に区別して表示し、粗利計算は行わない（あくまで参考情報として並べて見られるだけ）</li>
    <li>サンエー印刷会社側の画面・運用は変更していない</li>
  </ul>
</section>
HTML,
        ],
        [
            'version'      => 'sales-expense-compare-1',
            'title'        => '売上分析：経費表示の改善（並び順・小計表示）と経費比較ページを追加',
            'released_at'  => '2026-10-09',
            'summary'      => '期別分析の経費セクションの科目並び順をExcelと同じ順序に修正し、内訳表示を右ドロワーからアコーディオン方式に変更、Excelの小計（小計①②等）も再現して表示するようにしました。あわせて経費を間違った会計年度で取り込んでしまった場合に取込を止められるようにし、科目ごとの複数年推移・支払先（外注先）への依存度を比較できる新しい「経費比較」ページを追加しました。',
            'design_files' => [],
            'claude_notes' => 'DB: sales_expense_line_itemsへcategory_order（科目のExcel登場順）・subtotal_group/subtotal_label（Excelの小計の区切り）を追加。既存取込データは再取込みが必要（旧版は履歴として残る）。SalesExpenseWorkbookReaderのflushロジックを拡張し、小計行をスキップではなくラベル付きでグループを閉じる処理に変更。SalesExpenseQueryService::departmentMonthlyTotals()の並び順をsortByDesc(total_amount)からcategory_order昇順へ変更、vendorBreakdown()の戻り値をフラットなvendorsからgroups（小計グループ単位）へ変更（破壊的変更）。FiscalYearAnalysis.vueの経費セクションを右ドロワーから単一開閉のアコーディオンへ置換。同一内容ファイルの再取込みを明示的に許可するforceフラグをSalesExpenseImportService::confirm()に追加し、sales_expense_importsのunique(company_id, file_sha256)制約を通常indexへ変更（DB側で物理的にブロックされていたため）。タイトル行の年度と指定した会計年度が不一致の場合、従来は警告のみで取込を継続していたが、誤った年度のまま取り込んでしまう事故が実際に発生したため既定でブロックする設計に変更（forceで意図的にスキップ可能）。ナビゲーションの「Excel取込」「経費取込」の2タブを新規ImportHubController/ImportHub.vue（ルート名import_hub）の1つの入口へ統合し、「年度別データの読み込み」「経費読み込み」の2枚のカードから選ぶ構成にした。新規「経費比較」ページ（ExpenseComparisonController/ExpenseComparison.vue）を追加し、SalesExpenseQueryServiceにavailableFiscalYears/categoriesForDepartment/categoryMultiYearTrend/vendorRanking/vendorComparisonを追加。経費データの出どころが会計年度単位のため、年次分析（暦年）への展開はユーザーと合意のうえ見送った。回帰テスト計50件以上追加、SalesAnalysis配下・プロジェクト全体のテストは引き続き全件成功。本番デプロイは未実施。',
            'body'         => <<<'HTML'
<section class="cl-feature">
  <h3>追加した機能（サン・ブレーンのみ対象）</h3>
  <ul>
    <li>期別分析の経費セクションで、科目の並び順をExcelと同じ順序で表示するようにした</li>
    <li>科目をクリックしたときの内訳表示を、右から出るパネルから、その場で下に開くアコーディオン形式に変更した</li>
    <li>Excelにある小計（小計①・小計②等）の区切りを、内訳表の中でそのまま再現するようにした</li>
    <li>経費表を同じ内容のまま取り込み直したい場合に、チェックを入れて再取込みできるようにした</li>
    <li>タイトル行と指定した会計年度が一致しない場合、取込前に止めて確認を促すようにした（間違った年度で取り込んでしまう事故の防止）</li>
    <li>「Excel取込」の入口を1つにまとめ、「年度別データの読み込み」「経費読み込み」の2つから選べるようにした</li>
    <li>新しい「経費比較」ページを追加。科目を選ぶと複数年の推移・支払先（外注先）ごとの金額と前年比較を確認できる</li>
  </ul>
</section>
HTML,
        ],
            [
                'version' => 'personal-work-schedule-1',
                'title' => '情報出版：部署の作業予定と日報の作業結果を簡単に記録',
                'released_at' => '2026-10-08',
                'summary' => '個人カレンダーから簡単な作業予定を登録し、作業中に数量や結果を追記できます。案件はチーム・過去のマイジョブから選ぶか検索できます。日報には記録済みの結果を取り込み、部署内で日・週・月の内訳を見られます。',
                'design_files' => [],
                'claude_notes' => '情報出版部署の同一会社・同一部署のみ対象。既存ジョブ予定は読み取り専用で表示し、簡易予定はpersonal_work_entriesへ保存。極秘案件はproject_jobs.show_on_department_schedule=falseで部署タブの詳細を伏せる。日報専用欄は既存DiaryPolicyに従う。評価点・順位は含めない。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>追加した機能</h3><ul>
<li>個人カレンダーで日時を選び、簡単入力から大まかな作業区分と任意の案件を登録できます。会議などの従来の詳細入力も使えます。</li>
<li>カレンダーでは案件名と作業名を合わせて表示します。作業名は本人の過去の入力から選び直せます。</li>
<li>案件はチーム案件や最近使った案件を優先して表示し、案件名・番号・取引先名で過去案件も検索できます。</li>
<li>部署内の予定と埋まり具合を確認できます。未登録は「不明」と表示します。</li>
<li>予定表から個人カレンダーと作業実績の内訳へ移動できます。内訳の日表示では、結果未入力の予定を実績と分けて確認できます。</li>
<li>簡易予定の編集画面で、ファイルを手放す前に数量・単位・結果を追記できます。単位は過去の入力や共通候補から選べます。作業時間はカレンダーの予定時間から計算します。朝は大まかな区分と予定枠だけで登録できます。</li>
<li>日報では記録済みの簡易予定を選び、結果を文章として取り込みます。既存ジョブ予定や予定外作業は日報で入力できます。</li>
<li>事務を含む作業区分から種類を選べます。部署内で日・週・月の作業内訳を見られます。</li>
<li>極秘案件は案件編集画面で部署予定表への表示を停止できます。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'personal-work-analysis-2',
                'title' => '情報出版：作業実績の記録量を作業種類ごとに比較',
                'released_at' => '2026-10-09',
                'summary' => '作業実績の内訳に、同じ作業種類の記録時間・件数・同一単位の数量を比べる表示と、試用用の暫定ポイント順位を追加しました。予定のみは認定実績・ポイントに含めません。',
                'design_files' => [],
                'claude_notes' => '情報出版の既存部署権限と非公開案件のフィルタ後のpersonal_work_entriesだけを使う。結果文・作業種類・actual_minutesのある行のみ集計し、既存WorkloadAnalyzerスコアには足さない。暫定ポイントはactual_minutes/60×10×作業種類係数（0.8～1.3）。数量は作業種類・単位内でのみ比較し、ポイントには使わない。順位と同作業種類の比較を左右に並べ、登録時の担当コードを優先して棒色を分ける。未分類Clerkは事務色。ローカル専用PersonalWorkDemoSeederは本番実行をガード。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>追加した機能</h3><ul>
<li>作業実績の内訳で、結果を記録した人数、認定実績件数、記録時間を日・週・月で確認できます。</li>
<li>作業種類を選び、同じ種類の仕事について人別の記録時間と、同じ単位で入力された数量を比較できます。</li>
<li>人別の作業時間を区分ごとの色付き棒でも表示します。予定だけの登録は認定実績に入りません。</li>
<li>試用用に、結果を記録した時間と作業種類の係数から計算する暫定ポイント順位を表示します。予定だけなら0点です。係数は画面でも確認できます。</li>
<li>ポイント順位と同じ作業種類の比較を左右に並べ、登録された担当ごとにグラフの色を分けました。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'personal-work-visibility-1',
                'title' => '情報出版の試用予定表で所属会社が空欄の案件を表示',
                'released_at' => '2026-10-13',
                'summary' => '部署に表示する設定の案件は、案件の所属会社が未設定でも同部署の試用予定表に予定名を表示します。極秘案件と非公開の個人・共有予定は引き続き伏せます。予定の帯から「【完了】」を省きました。',
                'design_files' => ['z_instructions/JOB_VISIBILITY_AUDIT1.md'],
                'claude_notes' => '情報出版 Super Admin 限定試用。10/09 の部署予定99件中、案件会社IDがNULLのマイジョブ42件が自動マスクされていたため公開判定を修正。既存の show_on_department_schedule=false と private を保持し、保存済みの予定名や完了状態、DB値は変更しない。',
                'body' => '<section class="cl-fix"><h3>試用予定表の表示</h3><ul><li>案件の所属会社が空欄でも「部署に表示する」が有効なら件名を表示</li><li>極秘案件と非公開の個人・共有予定は引き続き非公開</li><li>帯の表示から「【完了】」を省略</li></ul></section>',
            ],
            [
                'version' => 'broad-project-trial-1',
                'title' => '情報出版の試用向けに大まかな案件を登録',
                'released_at' => '2026-10-13',
                'summary' => 'Super Admin が大まかな案件を登録し、簡単な作業予定で選べるようにしました。名前だけで先に登録でき、取引先と年度は任意です。',
                'design_files' => ['z_instructions/BROAD_PROJECT_PLAN1.md'],
                'claude_notes' => '情報出版 Super Admin の試用限定。broad_projects を ProjectJob と分け、personal_work_entries に任意の参照を追加。既存 ProjectJob への紐づけ、ProjectJob 登録画面の選択、Coordinator メニューは後工程。',
                'body' => '<section class="cl-feature"><h3>大まかな案件</h3><ul><li>Super Admin の専用メニューから登録・編集・休止</li><li>簡単な作業予定から大まかな案件を選択</li><li>取引先と年度は任意で、細かな案件を作る前に登録可能</li></ul></section>',
            ],
            [
                'version' => 'suna-nencho-1',
                'title' => '総務に「年末調整」と「社員情報」を追加（サンエー印刷・サン・ブレーン共通）',
                'released_at' => '2026-10-18',
                'summary' => '総務が年末調整の受付を作り、従業員が画面の案内に沿って控除申告を入力・提出できるようになりました。社員情報（マイナンバーを含む）は権限を与えた人だけが扱えます。',
                'design_files' => ['z_instructions/NENCHO_PLAN1.md', 'z_instructions/NENCHO_MANAGER1.md', 'z_instructions/SUNA_MANAGER1.md'],
                'claude_notes' => 'SunA 配置規約（app/**/SunA, suna_ga_* テーブル, routes/suna.php）。社員情報・年末調整は会社をまたぐ例外で、会社ではなく権限（社員情報権限管理）で制御。マイナンバーは encrypted キャスト＋閲覧ログ、提出時スナップショットには含めない。国税庁XML定義（r8_v7）への適合チェックは artisan suna:nencho-check。本番反映は migrate（--force）が18本、権限付与、申請の種類への年末調整登録（feature_key=nencho）が必要。外部取込・XML出力は後回し（NENCHO_MANAGER1 D-1, D-2）。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>総務の機能</h3><ul>
<li>申請メニューに「年末調整」を追加。受付（年度・期間・案内文）の作成と、対象者の自動取り込み・除外ができます。</li>
<li>提出状況（未入力／入力中／提出済み／差戻し）を一覧で確認し、差戻し・管理者メモ・履歴を残せます。</li>
<li>社員情報（マイナンバーを含む）を登録・編集できます。見る・編集・マイナンバー閲覧・年末調整の管理は、権限管理で人ごとに許可します。</li>
<li>本人が入力した住所などと社員情報の差異を照合し、社員情報へ反映するかを選べます。</li>
<li>従業員に代わって総務が入力することもできます。同じ画面を同時に編集することはできません。</li>
<li>受付開始のお知らせと、未提出の方への催促を、既存の「お知らせ」で送れます（送信履歴と既読数つき）。カレンダーのリマインダーも受付期間に合わせて設定できます。</li>
</ul></section>
<section class="cl-feature"><h3>従業員の機能</h3><ul>
<li>ユーザー用のタブ「年末調整」から、ステップに沿って入力・一時保存・前年からの引き継ぎ・提出ができます。</li>
<li>郵便番号から住所を補完し、生年月日は「19770905」「和暦」でも入力できます。金額は自動でカンマが入ります。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'transport-expense-1',
                'title' => '交通費の申請を、月ごとの申請に刷新（サン・ブレーン・サンエー印刷共通）',
                'released_at' => '2026-10-20',
                'summary' => '交通費を「1人1か月1申請」で入力・申請できるようになりました。入力は自動で保存され、申請書（PDF・Excel）は原本と同じ様式で出力できます。総務・経理は、受理・差戻し・請求済みを管理し、運賃マスタで運賃を自動で検算できます。',
                'design_files' => ['z_instructions/TRAINS_PLAN2.md', 'z_instructions/TRAINS_MANAGER2.md'],
                'claude_notes' => '両社共通（SunA には置かない。transport_* テーブル）。申請者は /user/applications → 交通費（user.billing.transport.*、全ロール可）、総務・経理は Clerk の「申請」ハブ（clerk.billing.transport.*。SuperAdmin も同じ画面）。旧 SuperAdmin 用の交通費入力・請求データ・交通費一覧は削除（DB の transport_billing_requests / billing_request_id は残す）。月末ルール: 当月末日(JST)を過ぎたら新規保存・申請不可、差戻しは期限後も可、期限後の依頼・許可は先月分まで（config/transport.php。本番の .env に TRANSPORT_ENFORCE_DEADLINE を書かない＝true）。申請タブの表示は SuperAdmin・Admin・Clerk のみ（UserNavigationTabs の APPLY_TAB_ROLES。確認後に全員へ）。本番反映は migrate（--force）8本。Excel の部門 ○ は GD で描画（GD 不可なら太字・下線にフォールバック）。PDF は dompdf の日本語フォントのサブセット化を無効にして出力。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>申請者（全ロール）</h3><ul>
<li>「申請」→「交通費」から、月ごとに入力します。入力は自動で保存され、「申請する」で申請します（差戻しされた場合は、直して再申請できます）。</li>
<li>Excel の行をそのまま貼り付ける「まとめて貼り付け」、よく使う行先の登録と候補、「0901 国際」のようなクイック入力、複数日への追加・複製で、たくさんの入力も楽になります。</li>
<li>申請書（PDF・Excel）を、原本と同じ様式で出力できます。右上に「from SunBWork 申請No.」が入ります。</li>
<li>当月末日を過ぎると申請できません。やむを得ない場合は、先月分に限り、総務・経理に「期限後の申請」を依頼できます。</li>
</ul></section>
<section class="cl-feature"><h3>総務・経理</h3><ul>
<li>「申請」→「交通費」で、月ごとの申請を、部門別に一覧し、受理・差戻し（コメント必須）・請求済み・各取り消しができます。月次集計は CSV で保存できます。</li>
<li>詳細画面で、運賃マスタとの照合（一致・相違・未検査）と、台帳での合計の自動計算、重複・休日・金額の異常などの注意が出ます。一致した行は、ボタン1つで確認済みにできます。</li>
<li>運賃マスタ（経路と運賃の台帳）を登録できます。申請された未登録の経路は、候補に自動で溜まります。</li>
<li>申請・再申請・期限後の依頼は、お知らせで届きます。依頼は、一覧の先頭で、許可・却下するだけです。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'calsync-1',
                'title' => 'チームルームと案件のスケジュールを、Clerk のカレンダーと同じ使い心地に',
                'released_at' => '2026-10-28',
                'summary' => 'チームルームのスケジュールと、案件詳細のスケジュールタブが、Clerk のカレンダーと同じ「連続スクロールの月カレンダー」になり、祝日の表示と色設定が使えるようになりました。',
                'design_files' => ['z_instructions/CALSYNC_PLAN1.md', 'z_instructions/CALSYNC_MANAGER1.md'],
                'claude_notes' => 'Clerk のストリップ部品は引数化のみ（既定は Clerk の経路）。色設定はチームごと・案件ごとに独立（team_calendar_colors / project_calendar_colors）。案件の予定は状態色（完了・超過・間近）を優先し、通常のときだけ種類の色（project_schedules.color_key）。ProjectCalendar は stripStyle の opt-in。別画面 ProjectSchedules/Calendar は未変更。祝日は会社の休日カレンダーの読み取りのみ（DB は書き換えない）。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>チームルームのスケジュール</h3><ul>
<li>月を連続でスクロールでき、年・月の選択、今月・前の週・次の週のボタンが使えます。祝日と土日が色で分かります。</li>
<li>予定に色を付けられ、色ごとの名前（例：会議）をチームで決められます（メンバー全員が変更できます）。</li>
<li>予定に「完了チェック」と「複製」が加わりました。完了にできるのは、予定を作った人と Super Admin です。複製は、メンバー全員ができます。</li>
</ul></section>
<section class="cl-feature"><h3>案件のスケジュール（案件詳細のスケジュールタブ）</h3><ul>
<li>同じく、連続スクロールの月カレンダーと、祝日の表示になりました。</li>
<li>予定に種類の色を付けられ、色ごとの名前は案件ごとに決められます（変更できるのは、案件を編集できる人です。案件に関わる人は、見るだけです）。</li>
<li>期限が近い（黄）・期限超過（赤）・完了（緑）の色は、今までどおり優先されます。種類の色は、期限に余裕があるときの色になります。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'expense-sheet-1',
                'title' => '売上分析の経費比較に「部署シート」と「基準年度」を追加',
                'released_at' => '2026-10-28',
                'summary' => '経費比較で、Excel の部署シートと同じ「科目→支払先→月→累計」を1画面で見られる「部署シート」タブを追加しました。基準年度を前後に選べるようになり、データが無いときの案内も出ます。',
                'design_files' => ['z_instructions/SALES_ANALYSIS_PLAN1.md', 'z_instructions/SALES_ANALYSIS_MANAGER1.md'],
                'claude_notes' => 'Phase23。DB 変更なし。部署シートは SalesExpenseQueryService::departmentSheet()（科目=category_order 順、小計グループ・支払先=Excel 登場順（支払先は MIN(id)）、前年度合計付き）と ExpenseSheetTable.vue。ルート api.expense_comparison.sheet（superadmin/admin/clerk）。基準年度バーは取込済み年度の間だけ移動できる。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>経費比較：部署シート（新しいタブ）</h3><ul>
<li>Excel の部署ごとのシートと同じ形で、科目・支払先・4月〜3月・累計を1画面で見られます。科目をクリックすると支払先が開き、「全部開く」で一度に全部を開けます。</li>
<li>Excel の小計行・合計行を再現しています。支払先の並びは「Excel の順」と「金額の大きい順」を切り替えられ、金額の濃淡も表示できます。</li>
<li>前年度との比較（増減の割合）が、科目と支払先ごとに出ます。前年に無かった支払先は「新規」と表示されます。</li>
</ul></section>
<section class="cl-feature"><h3>経費比較：基準年度</h3><ul>
<li>「前年度／翌年度」と年度の選択で、取り込み済みの年度の間を移動できます。複数年推移のグラフでは、基準年度が濃い色で表示されます。</li>
<li>データが無いときは、取込画面へのボタンや、データのある年度の案内が出ます。支払先別のグラフは、支払先の数に関わらず棒の太さが一定になりました。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'expense-compare-2',
                'title' => '経費の部署シートに、年度の比較と「経費の名寄せ」を追加',
                'released_at' => '2026-10-29',
                'summary' => '部署シートで比較する年度を選べるようになり、期の途中の年度は同じ月までで比べます。年度ごとに表記が変わる科目名をまとめる「経費の名寄せ」も追加しました。',
                'design_files' => ['z_instructions/SALES_ANALYSIS_PLAN1.md', 'z_instructions/SALES_ANALYSIS_MANAGER1.md'],
                'claude_notes' => 'Phase24-1/24-1b。比較年度・比較期間（ytd/full）・最終実績月（金額>0の最後の会計月、ファイル全体で判定）。名寄せは売上DBの sales_expense_aliases（マイグレーションあり）と SalesExpenseAliasService、集計時に別名→正式名へ読み替え（取込データは書き換えない）。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>経費：部署シートの年度比較</h3><ul>
<li>比較する年度を選べます（初期値は前年度）。表示は「金額」「前年差」「前年比%」で切り替えられます。</li>
<li>期の途中の年度は、比較する年度も同じ月までの累計で比べます（「通年」にも切り替えられます）。見出しに「◯月まで実績」と出ます。</li>
</ul></section>
<section class="cl-feature"><h3>経費：経費の名寄せ（設定・取込）</h3><ul>
<li>経費Excelは年度ごとに科目名の表記が変わります（例：外注加工→外注加工費）。同じ科目をひとつにまとめると、年度をまたいで正しく比べられます。</li>
<li>候補を確認して統合でき、手動での統合・解除もできます。取り込んだデータは書き換えず、表示するときだけ読み替えます。</li>
<li>部署シート、科目別比較、期別分析の経費に反映されます。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'expense-highlights-1',
                'title' => '経費の部署シートに「注目ポイント」と画面間のリンクを追加',
                'released_at' => '2026-10-29',
                'summary' => '部署シートの上に、大きく増減した科目・支払先、新規の支払先、消えた可能性のある支払先をまとめて表示します。クリックすると、表の該当の行へ移動します。',
                'design_files' => ['z_instructions/SALES_ANALYSIS_PLAN1.md', 'z_instructions/SALES_ANALYSIS_MANAGER1.md'],
                'claude_notes' => 'Phase24-2。DB・ルート変更なし。departmentSheet() に vanished_vendors（比較年度の同期間に払いがあり当年は無い支払先）を追加。ExpenseHighlights.vue（基準は画面で変更・localStorage 保存）。期別分析の経費セクション／科目別比較から部署シートへのリンク。支払先カルテへのリンクは24-3で追加。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>経費：注目ポイント（部署シート）</h3><ul>
<li>比較する年度（期の途中は同じ期間）と比べて、大きく増減した科目・支払先、新規の支払先、消えた可能性のある支払先を、一覧にまとめて表示します。</li>
<li>「大きな増減」の基準（％・万円）は、画面で変えられます。行をクリックすると、表の該当の行へ移動して強調されます。</li>
</ul></section>
<section class="cl-feature"><h3>経費：画面間のリンク</h3><ul>
<li>期別分析の経費セクションから、同じ部署・年度の部署シートを開けます。</li>
<li>科目別比較から、選んでいる科目を部署シートで開けます。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'expense-vendors-1',
                'title' => '経費に「支払先カルテ」を追加（支払先ごとの総額・傾向）',
                'released_at' => '2026-10-29',
                'summary' => '経費比較に新しいタブ「支払先」を追加しました。全部署・全科目・全年度を支払先ごとにまとめて、ランキングと、1社ごとのカルテ（年度推移・内訳・月別の動き）を見られます。',
                'design_files' => ['z_instructions/SALES_ANALYSIS_PLAN1.md', 'z_instructions/SALES_ANALYSIS_MANAGER1.md'],
                'claude_notes' => 'Phase24-3。DB 変更なし（sales_expense_aliases を kind=vendor・department_key=all で流用）。SalesExpenseVendorService（ranking/detail）、ExpenseVendorController、ExpenseVendors.vue。支払先の名寄せは SalesExpenseAliasService に支払先版を追加し、部署シート・支払先別の依存度・カルテに反映。統合した支払先が同一科目の別小計グループにまたがる場合は最初のグループにまとめる。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>経費：支払先カルテ（新しいタブ「支払先」）</h3><ul>
<li>全部署・全科目の支払先を、金額の大きい順に表示します。部署での絞り込みと、支払先名での検索ができます。</li>
<li>支払先をクリックすると、その支払先のカルテが開きます。年度ごとの支払総額（前年比）、基準年度の内訳（部署×科目）、月別の動き（直近5年度を重ねて表示）を見られます。</li>
<li>部署シートの支払先名をクリックしても、その支払先のカルテへ移動できます。</li>
</ul></section>
<section class="cl-feature"><h3>経費：支払先の名寄せ（設定・取込 → 経費の名寄せ）</h3><ul>
<li>「株式会社○○」と「○○(株)」のような表記の違いや社名変更を、同じ支払先としてまとめられます。候補を確認して承認でき、手動での統合・解除もできます。</li>
<li>取り込んだデータは書き換えず、表示するときだけ読み替えます。部署シート、支払先別の依存度、支払先カルテに反映されます。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'expense-departments-1',
                'title' => '経費に「部署比較」とExcel出力を追加',
                'released_at' => '2026-10-29',
                'summary' => '経費比較に新しいタブ「部署比較」を追加しました。部署ごとの合計・構成比・月別の推移・科目×部署の一覧を見比べられます。部署シートと部署比較から、Excel出力もできます。',
                'design_files' => ['z_instructions/SALES_ANALYSIS_PLAN1.md', 'z_instructions/SALES_ANALYSIS_MANAGER1.md'],
                'claude_notes' => 'Phase24-4。DB 変更なし。departmentsOverview()（各部署の departmentSheet を束ねる）、SalesExpenseExportService（部署比較シート＋部署ごとの部署シート。formula injection 対策は売上 Excel 出力と同じ）、ルート api.expense_comparison.departments / expense_comparison.export（監査ログ export/expense_comparison）。部署タブ切替で基準年度をリセットしない挙動に変更。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>経費：部署比較（新しいタブ）</h3><ul>
<li>企画・制作・オンデマンド・共通費の年間合計と構成比、前年（同期間）との増減を一覧できます。</li>
<li>月別の推移（部署の積み上げ）と、科目×部署の一覧も見られます。部署の行や一覧のセルをクリックすると、その部署の部署シートが開きます。</li>
</ul></section>
<section class="cl-feature"><h3>経費：Excel出力</h3><ul>
<li>部署シートと部署比較の画面に「Excel出力」ボタンを追加しました。部署比較のシートと、部署ごとのシート（科目→支払先→4月〜3月→累計、小計・合計、比較年度との増減）を出力します。</li>
<li>部署を切り替えても、選んでいる年度は変わりません。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'expense-notes-1',
                'title' => '経費に「メモ」機能を追加（科目・支払先・月へのコメント）',
                'released_at' => '2026-10-29',
                'summary' => '経費の部署シートで、科目・支払先・月にコメントを残せます。翌年度に同じ行を開くと、前年度のメモも並べて見られます。',
                'design_files' => ['z_instructions/SALES_ANALYSIS_PLAN1.md', 'z_instructions/SALES_ANALYSIS_MANAGER1.md'],
                'claude_notes' => 'Phase24-5。売上DBに sales_expense_notes を追加（マイグレーションあり）。名寄せ後の正式名で保存・表示（取込の版とは切り離し、再取込でも消えない）。編集・削除は書いた本人と SuperAdmin のみ（サーバー側でも判定）。ルート api.expense_notes.*。Excel 出力にメモ列（先頭が数式文字のメモはアポストロフィ付き文字列）。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>経費：メモ</h3><ul>
<li>部署シートの科目名・支払先名のすぐ右の📝から、メモ（例：「◯月は臨時案件のため増」）を追加できます。月を指定することもできます。部署全体へのメモは、表の上の「📝 部署メモ」から付けます。</li>
<li>翌年度に同じ科目・支払先を開くと、前年度のメモも並べて見られます。表の上の「メモ一覧」で、その年度のメモを見渡せます。</li>
<li>支払先カルテには、その支払先のメモが、全年度・全部署分まとめて表示されます。Excel出力にも「メモ」の列が付きます。</li>
<li>編集・削除できるのは、書いた本人とSuper Adminだけです。取込Excelを取り込み直しても、メモは消えません。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'expense-import-diff-1',
                'title' => '経費の再取込で「前の版との差分」を表示（取込履歴つき）',
                'released_at' => '2026-10-29',
                'summary' => '経費Excelを同じ会計年度に取り込み直すと、前の版との違い（金額が変わった支払先・追加・削除）が表示されます。取込画面には、取込履歴も追加しました。',
                'design_files' => ['z_instructions/SALES_ANALYSIS_PLAN1.md', 'z_instructions/SALES_ANALYSIS_MANAGER1.md'],
                'claude_notes' => 'Phase24-6。DB 変更なし（旧版は履歴として残っているため、その都度計算）。SalesExpenseImportDiffService（history/diff。名寄せ後の名前で比較、1円未満は無視）、ExpenseImportController に history/diff と diff_summary、ExpenseImportDiff.vue。ルート expense_import.history / expense_import.diff。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>経費：再取込時の差分</h3><ul>
<li>同じ会計年度の経費Excelを取り込み直すと、前の版との違いが表示されます。金額が変わった支払先、追加された支払先、消えた支払先、追加・削除された科目をまとめて確認でき、「差分の詳細を見る」で、部署→科目→支払先（変わった月つき）の順に開けます。</li>
<li>科目名・支払先名は、名寄せの設定を反映して比べます。表記の違いだけでは、差分になりません。</li>
</ul></section>
<section class="cl-feature"><h3>経費：取込履歴</h3><ul>
<li>取込画面の下に、経費の取込履歴を追加しました。版、ファイル名、取込者、日時、件数、合計を一覧でき、使用中の版と旧版が分かります。2版目以降は「前の版との差分」から、いつでも差分を見られます。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'reminder-target-richtext-1',
                'title' => 'リマインダーに宛先選択、お知らせ・リマインダーに文字色などの装飾を追加',
                'released_at' => '2026-10-30',
                'summary' => 'リマインダーを「全員／社員のみ／個別選択」で出す相手を絞れるようになり、お知らせとリマインダーの本文に太字・文字色などを付けられるようになりました。',
                'design_files' => ['z_instructions/REMINDER_PLAN1.md', 'z_instructions/REMINDER_MANAGER1.md'],
                'claude_notes' => 'clerk_calendar_reminders.target_type（既存行は all）と clerk_calendar_reminder_users を追加。ユーザー選択は Components/Clerk/RecipientPicker.vue に切り出し。本文は Quill（SimpleRichText）で入力し、保存時に HtmlSanitizer::purifyRich（文字色・背景色のみ許可）、表示は RichTextView（DOMPurify）。メッセージ用 purify() は不変。旧データ・自動生成のプレーンテキストは改行を保って表示。本番反映は migrate（--force）が2本必要。複数件表示の要望は要望者の整理待ちで保留（REMINDER_MANAGER1 D-1）。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>リマインダー</h3><ul>
<li>宛先を「全員」「社員のみ」「個別選択」から選べます。個別選択では、お知らせと同じ画面でメンバーを選べます。</li>
<li>宛先に含まれる人のカレンダーにだけ表示されます。既存のリマインダーは今までどおり全員に表示されます。</li>
<li>一覧に宛先の列を追加しました。</li>
</ul></section>
<section class="cl-feature"><h3>お知らせ・リマインダーの文字装飾</h3><ul>
<li>太字・斜体・下線・取り消し線・文字色・背景色・箇条書きを使えます（事務・リーダーのお知らせ作成／編集、リマインダー登録）。</li>
<li>これまでのお知らせは、そのままの見た目で表示されます。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'announcement-blocks-1',
                'title' => 'お知らせに「全社／本社／小台」の対象範囲を追加（サン・ブレーン）',
                'released_at' => '2026-10-30',
                'summary' => 'サン・ブレーンのお知らせで、宛先区分の上に対象範囲（全社・本社・小台）を選べるようになりました。本社は情報出版、小台は製版とオンデマンドが対象です。管理者はどの範囲にも含まれます。',
                'design_files' => ['app/Services/AnnouncementBlocks.php'],
                'claude_notes' => 'announcements.target_block（既存は all）。部署名で判定（情報出版=本社 / 製版・オンデマンド=小台）、admin ロールは全ブロック対象。送信者の所属がサン・ブレーンのときだけ画面に出し、サーバー側も同条件で無視する。受信者は送信時に確定（既存のお知らせは不変）。本番反映は migrate（--force）1本。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>お知らせの対象範囲</h3><ul>
<li>事務・リーダーのお知らせ作成／編集に「対象範囲」（全社・本社・小台）を追加しました。サン・ブレーン所属のときだけ表示されます。</li>
<li>本社は情報出版、小台は製版とオンデマンドの所属が対象です。管理者はどの範囲にも含まれます。</li>
<li>範囲を選ぶと、その中で「全員」「社員のみ」「個別選択」を指定できます。個別選択の一覧もその範囲の人だけになります。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'portfolio-1',
                'title' => 'ポートフォリオ機能を追加（サン・ブレーン・試用中）',
                'released_at' => '2026-11-06',
                'summary' => 'デザイナーが客先で作品（画像・PDF・動画）を見せるためのポートフォリオを追加しました。利用を許可されたメンバーが、自分の作品をコレクションとタグで整理でき、別タブの全画面ページでスライドショー表示できます。',
                'design_files' => ['z_instructions/PORTFOLIO_PLAN1.md', 'z_instructions/PORTFOLIO_MANAGER1.md'],
                'claude_notes' => 'テーブルは portfolio_ 接頭辞（permissions / profiles / collections / items / item_pages / tags / item_tag ＋ items.poster_path の migration 2 本）。ファイルは storage の portfolio/{user_id}/ 配下（公開ディレクトリ外）で、認証付きコントローラー（FileController）経由で配信。権限は PortfolioAccess に集約（作成・編集・削除は本人のみ、Admin/SuperAdmin は SB メンバー分を閲覧のみ、サンエー印刷は不可）。AppLayout はルート名の接頭辞でロール別ナビを決めるため、admin.portfolio.* / user.portfolio.* で登録（接頭辞なしだと全員がユーザーナビになる）。閲覧ページ portfolio.view は AppLayout を使わない独立レイアウトで別タブ表示。画像は Imagick で縮小、PDF は Imagick+Ghostscript で数ページずつ画像化（上限 60 ページ・300MB）、動画はブラウザ側（mediabunny）で MP4 に変換してから 2MB ずつ分割アップ（さくらに ffmpeg なし・Web 側アップロード上限 5MB 対策）。軽い H.264 は再エンコードせず詰め替え。未完了作品は portfolio:prune-stale を毎時実行して 24 時間後に削除。本番反映は migrate（--force）が 2 本必要。さくらでの PDF 変換・動画配信の実機確認が未了（PORTFOLIO_MANAGER1 D-6 / D-7）、HEVC 動画の確認は社用スマホ刷新後（D-8）。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>ポートフォリオ（試用中・サン・ブレーン）</h3><ul>
<li>デザイナーが客先で自分の作品を見せるための機能です。利用を許可されたメンバーだけが使えます。</li>
<li>画像（JPG・PNG・WebP）、PDF（60ページまで）、動画（MP4・MOV）をアップできます。大きなファイルは自動で軽くなります。</li>
<li>作品はコレクション（フォルダ）とタグで整理できます。タイトルと説明を付けて、追加・修正・削除・並べ替えができます。</li>
<li>「客先で見せる」を押すと、別タブで全画面のポートフォリオが開きます。コレクションの表紙一覧から選ぶとスライドショーになり、PDF は見開きでページをめくれます。スワイプや矢印キーで操作できます。</li>
<li>表示の色（アクセント色）と名前・肩書きは、自分で設定できます。</li>
<li>管理者は、メンバーの作品を閲覧できます（修正・削除は本人が行います）。</li>
</ul></section>
<section class="cl-feature"><h3>動画をアップするときの注意</h3><ul>
<li>iPhone は「設定 → カメラ → フォーマット → 互換性優先」にして撮ると、確実にアップ・再生できます。</li>
<li>アップ中は、画面を閉じたり別のページへ移動したりしないでください。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'suna-sales-1',
                'title' => '営業：売上レポート（基盤）を追加（サンエー印刷）',
                'released_at' => '2026-11-10',
                'summary' => 'サンエー印刷の営業向けに、「売上レポート」の基盤を追加しました。営業部の「得意先別」売上Excelを取り込み、年・月ごとの登録状況を確認できます。見られる人は、管理者が個別に許可します。',
                'design_files' => ['z_instructions/SUNASALES_PLAN1.md', 'z_instructions/SUNASALES_MANAGER1.md'],
                'claude_notes' => 'SunA/Sales 段階1。サンエー印刷専用（company_type=general）。売上DBに suna_sl_*（全テーブル company_id・会社未設定は例外）、通常DBに suna_sl_report_permissions。許可は管理者（Admin/SuperAdmin）が「売上レポート利用設定」で個別に設定（既定は全員OFF・SuperAdmin は常に可）。取込は得意先×年の行単位で追加・更新。AIは売上データを参照しない（自動テストで担保）。サン・ブレーンの売上分析・メニューは変更なし。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>営業：売上レポート（サンエー印刷）</h3><ul>
<li>サンエー印刷の営業向けの「売上レポート」を追加しました。ロール行の「経理」の後ろに「営業」ボタンが出ます（管理者が許可した人だけ）。</li>
<li>営業部の「得意先別」売上Excelを取り込めます。取込の前に、追加・変更・削除される内容を確認できます。取込の履歴も見られます。</li>
<li>「データ登録状況」で、年（1月〜12月）・月ごとの登録状況、最終実績月、担当部門（部・課）ごとの集計を確認できます。</li>
<li>管理者は、「売上レポート利用設定」で、見られる人・取込できる人を、部署・役職などで選んで設定します。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'suna-sales-1b',
                'title' => '営業：ダッシュボードとカレンダーを追加／総務・経理・営業のカレンダーを分離（サンエー印刷）',
                'released_at' => '2026-11-11',
                'summary' => 'サンエー印刷の営業に、ダッシュボードと営業だけのカレンダーを追加しました。あわせて、総務・経理・営業がそれぞれ別のカレンダー・予定を持つようになりました。',
                'design_files' => ['z_instructions/SUNASALES_PLAN1.md', 'z_instructions/SUNASALES_MANAGER1.md'],
                'claude_notes' => 'SunA/Sales 段階1b。clerk_events 等5テーブルに calendar_kind（空=従来/サン・ブレーン、soumu/keiri/sales）を追加。サンエー印刷の既存行は soumu に移行。色の名前の一意制約は (company_id, calendar_kind, color_key) に差し替え（サン・ブレーンは全行が空のため内容は同じ）。休日は会社共通。営業のリマインダーは設けない。サン・ブレーンの挙動・見た目は変更なし。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>営業：ダッシュボードとカレンダー（サンエー印刷）</h3><ul>
<li>営業に、経理と同じ形の「ダッシュボード」を追加しました。タブは「ダッシュボード／カレンダー／売上分析」です。</li>
<li>総務・経理・営業は、それぞれ別のカレンダーと予定を持ちます（予定・週の投稿・色の名前・繰り返しルールが別々です。休日は共通）。</li>
<li>各画面の見出しが、「クラーク」ではなく「総務」「経理」「営業」になりました。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'suna-sales-2',
                'title' => '営業：売上レポートに分析画面を追加（年次分析・同月比較・得意先分析／サンエー印刷）',
                'released_at' => '2026-11-11',
                'summary' => 'サンエー印刷の売上レポートに、年次分析・同月比較・得意先分析を追加しました。部門で絞り込み、前年の同じ期間と比べて、売上の動きを見られます。',
                'design_files' => ['z_instructions/SUNASALES_PLAN1.md', 'z_instructions/SUNASALES_MANAGER1.md'],
                'claude_notes' => 'SunA/Sales 段階2。suna_sl_facts を読むだけで新しいテーブルは無し。当年が途中の年は、登録済みの月だけを前年の同じ月と比較。データの最初の年は前年比・新規・終了を出さない。部門の絞り込みは年ごとの担当部門で集計（第三部＝課＋直轄）。サン・ブレーンの共通部品（RankingPanel・ShareCompositionBar・useSalesChart）は変更せず import のみ。期間バーは SunA 専用の PeriodBar を新設。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>営業：売上レポートの分析（サンエー印刷）</h3><ul>
<li>「年次分析」: 売上・受注件数・平均受注単価・取引社数を、前年の同じ期間と比べて見られます。月別のグラフ、部門別、得意先ランキング（増加・減少・新規・終了）があります。</li>
<li>「同月比較」: 選んだ月を、年どうしで比べます。その月に登録のない年は含めません。</li>
<li>「得意先分析」: 得意先を探して、年別・月別の推移と、担当部門の履歴を見られます。</li>
<li>当年が途中のときは、登録済みの月だけを前年の同じ月と比べます。部門は「全部門／各部／課・直轄」で絞り込めます。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'suna-sales-3a',
                'title' => '営業：売上レポートの取込を取り消せるように（サンエー印刷）',
                'released_at' => '2026-11-11',
                'summary' => '売上レポートで取り込んだExcelを、取込履歴から取り消して、取り込む前の状態に戻せるようになりました。',
                'design_files' => ['z_instructions/SUNASALES_PLAN1.md', 'z_instructions/SUNASALES_MANAGER1.md'],
                'claude_notes' => 'SunA/Sales 段階3-a。売上DBに suna_sl_import_snapshots（変更・削除される行の変更前の姿。company_id 必須）を新設し、suna_sl_imports に undone_at/undone_by を追加。取り消せるのは最新の取込のみ（新しい方から順に）。追加された行は変更ログの「追加」で特定（import_id は更新で書き換わるため使えない）。この機能より前の取込は、変更ログが追加のみのときに限り取り消せる。監査ログは件数のみ。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>営業：取込の取り消し（サンエー印刷）</h3><ul>
<li>売上レポートの「取込履歴」で、最新の取込に「この取込を取り消す」ボタンが出ます（取込できる人のみ）。押すと、その取込の前の状態に完全に戻ります。</li>
<li>取り消せるのは最新の取込だけです。さらに前の取込を戻したいときは、新しい方から順に取り消します。取り消した取込には「取消済み」と表示されます。</li>
<li>この機能より前に取り込んだデータのうち、変更や削除を含む取込は、変更前の内容が残っていないため取り消せません（追加だけの取込は取り消せます）。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'suna-sales-3e',
                'title' => '営業：売上レポートに得意先の名寄せ設定を追加（サンエー印刷）',
                'released_at' => '2026-11-12',
                'summary' => '表記ゆれのある得意先（例: 「株式会社A」と「A（株）」）を1社にまとめて集計する「名寄せ」設定を追加しました。設定すると、分析の数字が常に統合された状態になります。',
                'design_files' => ['z_instructions/SUNASALES_PLAN1.md', 'z_instructions/SUNASALES_MANAGER1.md'],
                'claude_notes' => 'SunA/Sales 段階3-e。売上DBに suna_sl_client_groups / suna_sl_client_group_members / suna_sl_client_group_events（全て company_id 必須）を新設。売上の行は変更せず、集計時に実効キー（所属グループがあれば g:<ID>）で得意先を数える（Analysis/EffectiveClient）。設定したら常に統合して集計（ON/OFFなし）。候補は名前の前後の法人格を除いて一致するもの。設定できるのは取込できる人、閲覧は閲覧できる人。変更の記録に得意先名を残し、監査ログは件数のみ。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>営業：得意先の名寄せ（サンエー印刷）</h3><ul>
<li>売上レポートの「名寄せ」で、表記ゆれのある得意先（例: 「株式会社A」と「A（株）」）を1社にまとめられます。「株式会社」「（株）」「（学）」などを除くと同じ名前になる得意先は、候補として出ます。</li>
<li>統合すると、年次分析・同月比較・得意先分析の数字が、常に統合された状態になります。売上の元データは変わりません。解散すると元に戻ります。</li>
<li>統合・解除できるのは取込できる人です。誰がいつ、どの得意先を統合・解除したかが、履歴に残ります。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'suna-sales-3bc',
                'title' => '営業：売上レポートに部門比較・左右比較を追加（サンエー印刷）',
                'released_at' => '2026-11-12',
                'summary' => 'サンエー印刷の売上レポートに、部門比較と左右比較を追加しました。部門ごとの年の推移と、2つの期間（年と年、月と月）の比較を見られます。',
                'design_files' => ['z_instructions/SUNASALES_PLAN1.md', 'z_instructions/SUNASALES_MANAGER1.md'],
                'claude_notes' => 'SunA/Sales 段階3-b/c。新しいテーブルは無し（suna_sl_facts を読むだけ）。部門比較は既定「同じ月まで」（最新年の登録済みの月に全ての年を揃える）、切替で通年。営業第三部は「全体」の行を持ち、開閉で課・直轄を表示。左右比較は「年と年」が両方の年に登録のある月だけ、「月と月」は未登録なら比べない。得意先は名寄せ後で数える。年次分析の集計の一部を PeriodAggregator に切り出した（動作は同じ）。月次分析の別画面は、左右比較で月どうしを比べられるため作らない。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>営業：部門比較・左右比較（サンエー印刷）</h3><ul>
<li>「部門比較」: 営業第一部・第二部・第三部（全体）の売上を、年ごとに並べて見られます。第三部の▶を開くと、第一課・第二課・直轄の内訳が出ます。既定は「同じ月まで」に揃えて集計し、「通年」にも切り替えられます。</li>
<li>「左右比較」: 2つの期間を並べて比べます。「月と月」（前月・前年の同じ月への近道つき）と「年と年」があり、売上・受注件数・平均受注単価・取引社数、部門別、得意先別の増減を見られます。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'suna-sales-3bc2',
                'title' => '営業：部門別の表に「営業第三部（全体）」を追加（サンエー印刷）',
                'released_at' => '2026-11-12',
                'summary' => '年次分析・同月比較の部門別の表に、営業第三部（全体）の行を追加し、課・直轄を開閉できるようにしました。',
                'design_files' => ['z_instructions/SUNASALES_PLAN1.md', 'z_instructions/SUNASALES_MANAGER1.md'],
                'claude_notes' => 'SunA/Sales 段階3-b/c の改善。年次分析・同月比較の部門別を DepartmentTree の階層（部→課）に統一し、第三部（全体）＋開閉に変更（構成比の分母は部の合計で課を二重に数えない）。部門比較・左右比較・年次分析・同月比較の表で、三角は名前の後ろ・既定で開く・（全体）は常に表示して、開閉で数字の位置が動かないようにした。新しいテーブル・ルートは無し。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>営業：部門別の表の改善（サンエー印刷）</h3><ul>
<li>年次分析・同月比較の部門別の表に、「営業第三部（全体）」の行を追加しました。第一部・第二部と第三部全体を、そのまま比べられます。</li>
<li>営業第三部の三角（▶/▼）で、第一課・第二課・直轄の内訳を開閉できます。最初から開いた状態で、開閉しても数字の位置は動きません。</li>
<li>部門比較・左右比較の表も、同じ見た目にそろえました。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'suna-sales-3e2',
                'title' => '営業：売上レポートをExcelに出力（サンエー印刷）',
                'released_at' => '2026-11-13',
                'summary' => '年次分析・同月比較・部門比較・左右比較・得意先分析の画面から、表示中の内容をExcelファイルで出力できるようにしました。',
                'design_files' => ['z_instructions/SUNASALES_PLAN1.md', 'z_instructions/SUNASALES_MANAGER1.md'],
                'claude_notes' => 'SunA/Sales 段階3-5。画面と同じ集計サービスの結果をそのまま PhpSpreadsheet で出力（文字は文字列固定で数式にならない）。ファイルは保存せずダウンロードのみ。監査ログは画面名と行数だけ。閲覧権限があれば出力可。新しいテーブルは無し。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>営業：売上レポートのExcel出力（サンエー印刷）</h3><ul>
<li>年次分析・同月比較・部門比較・左右比較・得意先分析の右上の「Excel出力」で、いま表示している内容をExcelで保存できます。</li>
<li>各シートの先頭に、タイトル・条件・出力日時が入ります。金額は数値で、桁区切りの書式です。</li>
<li>名寄せした得意先は、1社にまとめた数字で出力されます。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'suna-sales-36',
                'title' => '営業：売上レポートに「注目ポイント」を追加（サンエー印刷）',
                'released_at' => '2026-11-13',
                'summary' => '大きく増えた・減った得意先、新規の得意先、売上が止まっている（休眠）得意先を、1つの画面で見られるようにしました。',
                'design_files' => ['z_instructions/SUNASALES_PLAN1.md', 'z_instructions/SUNASALES_MANAGER1.md'],
                'claude_notes' => 'SunA/Sales 段階3-6。増減・新規は年次分析と同じ集計（前年との差額の上位10社）。休眠は「直近の登録月から N か月（3/6/12。初期6）売上がなく、その前の12か月には売上があった得意先」。名寄せ反映・Excel出力あり。新しいテーブルは無し。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>営業：注目ポイント（サンエー印刷）</h3><ul>
<li>売上レポートに「注目ポイント」タブを追加しました。大きく増えた得意先・大きく減った得意先（前年との差額の上位10社）と、新規の得意先を表示します。</li>
<li>「休眠の得意先」では、直近の登録月から3・6・12か月のあいだ売上が止まっている得意先を確認できます（初期値は6か月）。</li>
<li>得意先名を押すと得意先分析に移動します。Excel出力にも対応しています。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'suna-role-1',
                'title' => 'サンエー印刷：部署ごとのエリアで見える範囲を決める（総務・経理・営業）',
                'released_at' => '2026-11-13',
                'summary' => 'サンエー印刷では、総務は総務、経理は経理、営業は営業と、所属部署のエリアだけが見えるようにしました。部長の上に本部長・副本部長の役職を追加しました。',
                'design_files' => ['z_instructions/SUNAROLE_PLAN1.md', 'z_instructions/SUNAROLE_MANAGER1.md'],
                'claude_notes' => 'SUNAROLE。サンエー印刷（一般会社）だけ、ロールの上下ではなく部署のエリア（departments.area）で総務・経理・営業の入口を判定（Area）。管理者も自分のエリアだけ・SuperAdmin は全部。権限レベルは管理者/一般の2種類（旧ロールの値は変えない）。担当は不要。本部長・副本部長は position_titles.company_type=general の専用役職。サン・ブレーンは変更なし。会社管理から担当・部署を追加すると code 未指定で失敗する不具合も修正。マイグレーションあり。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>サンエー印刷：部署のエリアで見える範囲を決めるようにしました</h3><ul>
<li>総務・経理・営業の画面は、所属する部署の「エリア」で決まります。管理者も、自分の部署のエリアと管理者の画面が使えます。「ユーザー」の画面は誰でも共通です。</li>
<li>部署管理に「エリア」の選択欄を追加しました（総務／経理／営業／なし）。</li>
<li>ユーザー登録の「権限レベル」は「管理者」と「一般」の2種類になり、担当の入力は不要になりました。</li>
<li>役職に「本部長」「副本部長」を追加しました（部長の上）。</li>
<li>営業の売上レポートは、営業の部署の人で、許可された人だけが開けます。</li>
<li>会社管理から担当や部署を追加するときにエラーになる不具合を直しました。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'sb-attention-1',
                'title' => '売上分析：「注目ポイント」を追加',
                'released_at' => '2026-11-14',
                'summary' => '大きく増えた・減った得意先、新規の得意先、売上が止まっている（休眠）得意先を、1つの画面で見られるようにしました。',
                'design_files' => ['z_instructions/SBATTN_PLAN1.md', 'z_instructions/SBATTN_MANAGER1.md'],
                'claude_notes' => 'SBATTN。サン・ブレーンの売上分析に注目ポイントを追加（SalesAttentionService）。増減・新規は年次分析と同じ集計（登録済みの月を前年の同じ月と比較）。休眠は選んだ部署の最新の登録月から N か月（3/6/12。初期6）売上がなく、その前の12か月には売上があった得意先。全部署は3部署すべてに登録がある最新の月を基準にする。得意先統合の切り替え・Excel出力あり。SalesQueryService には公開メソッドを3つ追加しただけで既存の集計は変更なし。マイグレーションなし。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>売上分析：注目ポイント</h3><ul>
<li>売上分析に「注目ポイント」のタブを追加しました。大きく増えた得意先・大きく減った得意先（前年との差額の上位10社）と、新規の得意先を表示します。</li>
<li>「休眠の得意先」では、最新の登録月から3・6・12か月のあいだ売上が止まっている得意先を確認できます（初期値は6か月。選んだ部署の売上だけで判定します）。</li>
<li>得意先統合の切り替えと、得意先名から得意先分析への移動、Excel出力に対応しています。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'weekly-schedule-1',
                'title' => '週間スケジュールを追加（情報出版）',
                'released_at' => '2026-12-03',
                'summary' => '情報出版の週間スケジュール（これまで Excel で管理）を、SB サイトで確認・入力できるようになりました。',
                'design_files' => ['z_instructions/WSCHED_PLAN1.md', 'z_instructions/WSCHED_MANAGER1.md'],
                'claude_notes' => '新規テーブル weekly_schedule_teams / weekly_schedule_rows。対象チームは 鈴木/矢山/土屋チーム（WeeklyScheduleTeamSeeder で登録）。権限は WeeklyScheduleAccess に集約（メンバー=自分の行のみ、チームのリーダー・サブリーダー=自チーム全行、情報出版のリーダー・サブリーダー=全チーム、Admin=閲覧のみ）。ルートは portfolio と同じくロール別グループ内に登録（user./coordinator./leader./clerk./proof_coordinator./admin./superadmin.weekly_schedule.*）。印刷ページは AppLayout を使わない独立レイアウト。Excel は weekly-schedule:import で1回だけ取り込み。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>週間スケジュール（情報出版）</h3><ul>
<li>ナビの「設定」の前に「週間スケジュール」タブが出ます（情報出版の正社員・契約社員、Admin が対象）。</li>
<li>鈴木チーム・矢山チーム・土屋チームを切り替えて見られます。週ごとに記録され、「◀ 前週／今週／翌週 ▶」で移動できます。</li>
<li>閲覧モードは Excel のような表です。「編集モード」で、行の追加・コピー・削除・ドラッグでの並べ替えができます。入力は欄を離れると自動保存され、最終更新日時と更新者が表示されます。</li>
<li>品目に入力すると登録済みの案件が候補に出ます。選ぶとクライアント・営業・頁数が自動で入ります。候補にないものは自由に入力できます。</li>
<li>自分の担当の行だけ編集できます。チームのリーダー・サブリーダーは自分のチームの全行、情報出版のリーダー・サブリーダーは全チームを編集できます。</li>
<li>新しい週は「前週からコピー」で引き継げます（備考もコピーされます）。</li>
<li>「このチームを印刷」「全チームを印刷」で、A4縦で印刷できます。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'external-board-1',
                'title' => '在籍ボードの外部公開URLを追加',
                'released_at' => '2026-12-11',
                'summary' => '親会社（suna.co.jp）の方が、メール認証だけで在籍ボードを確認できる外部URLを用意しました。',
                'design_files' => ['z_instructions/EXTBOARD_PLAN1.md', 'z_instructions/EXTBOARD_MANAGER1.md'],
                'claude_notes' => 'EXTBOARD。社内ログインとは別系統（routes/external_board.php、ExternalBoard\\PresenceController）。認証はメール6桁コード（10分・5回失敗で無効・同一メール3回/10分）＋長期クッキー（既定90日・使うたびに延長）。許可は設定のドメイン一括（既定 suna.co.jp）。新規テーブル external_board_codes / external_board_sessions / external_board_settings。返す項目は id/name/department/status/comment/updated_at のみ。SuperAdmin 管理画面（各種設定>在籍ボード外部公開）で ON/OFF・ドメイン・有効日数・全端末失効・端末ごとの失効・閲覧端末一覧。既存の社内ボード・認証には変更なし。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>在籍ボードの外部公開URL</h3><ul>
<li>サン・ブレーン以外の方（親会社の営業など）が、在籍ボードを確認できる専用のURLを追加しました。閲覧専用です。</li>
<li>初回だけ、会社のメールアドレス（suna.co.jp）に届く6桁のコードで認証します。以降は同じブラウザなら認証なしで開けます。</li>
<li>各自のコメント欄に書いた内容（連絡先など）は、そのまま外部の方にも見えます。外部に見せたくない内容は書かないようご注意ください。</li>
<li>SuperAdmin は「各種設定」の「在籍ボード外部公開」で、URLの確認、公開の停止、許可ドメインの変更、端末の失効ができます。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'weekly-schedule-2',
                'title' => '週間スケジュール: 公開・印刷プレビュー・自動コピー・チーム変更への追従',
                'released_at' => '2026-12-22',
                'summary' => '週間スケジュールを情報出版のメンバーに公開しました。印刷プレビューでその場で直せ、翌週分は自動で作られます。',
                'design_files' => ['z_instructions/WSCHED_PLAN1.md', 'z_instructions/WSCHED_MANAGER1.md'],
                'claude_notes' => '①公開: .env WEEKLY_SCHEDULE_SUPERADMIN_ONLY=false（config/weekly_schedule.php。戻すときは true）。メニューはユーザーエリアのみ。②印刷: Print.vue を印刷プレビューに変更（行の高さを測って画面側でA4のページ分け。セル修正・★切替・行削除は編集モードと同じ API・権限で本体に保存。保存すると別タブの一覧へ localStorage で通知）。担当セルの結合をやめ、見出しを各ページに繰り返し、列幅を調整。③自動コピー: WeeklyScheduleRollover。weekly-schedule:rollover --next（翌週分）を毎週水曜0:20（JST）にだけ実行（月曜の自動実行は廃止）。担当者ごとに、翌週にまだ行がない人の分だけコピー（備考・★・最終更新は元のまま）。④チーム変更追従: realign() が今週以降の行を担当者の現在のチームへ付け替える（過去の週は元のまま。所属が0または複数のチームの人は動かさない）。画面を開いたときと自動コピーの前に実行。⑤2026-12-22 に最新の Excel で今週(12/21)分を入れ替え（旧112件→108件）。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>週間スケジュールを公開しました</h3><ul>
<li>情報出版の正社員・契約社員の方は、メニューの「設定」の前に表示される「週間スケジュール」から見られるようになりました。編集できるのは、自分の行と、チームのリーダー・サブリーダーの管轄する行です。</li>
<li>今週（12/21〜）分は、最新の Excel の内容に入れ替えました。</li>
</ul></section>
<section class="cl-feature"><h3>印刷プレビュー</h3><ul>
<li>「このチームを印刷プレビュー」「全チームを印刷プレビュー」で、A4に印刷したときのページの区切りを確認できます。チームごとのページ数と、最後のページの行数も表示されます。</li>
<li>プレビューの画面で、セルをクリックして文字を直したり、行の右の「×」で行を削除したりできます。直した内容はスケジュール本体に保存されます（翌週へのコピーにも反映されます）。</li>
<li>担当者のセルの結合をやめ、名前が5文字でも1行に収まるようにしました。2ページ目以降にもチーム名と週が表示されます。クライアント・品目の幅を広げ、備考は小さく折り返して表示します。</li>
</ul></section>
<section class="cl-feature"><h3>翌週分の自動作成</h3><ul>
<li>毎週水曜の0:20に、今週の内容をもとにした翌週分を自動で作ります（まだ書き込んでいない人の分だけ）。木・金に翌週分を書くときは、この内容を書き換えてください。</li>
<li>月曜の自動コピーはありません。書き換えた内容が上書きされることはありません。</li>
<li>「前週からコピー」は、その週にまだ予定が入力されていない人の分だけをコピーします。押すと、対象の人と元の週が表示されます。すでに入力済みの人の予定は変わりません。</li>
</ul></section>
<section class="cl-feature"><h3>チームが変わったとき</h3><ul>
<li>チームが変わると、その人の今週以降の案件は、新しいチームに自動で移ります。過去の週は、そのときのチームのまま残ります。</li>
<li>チームから外れた人の案件は、「元メンバー」として表示されます。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'progress-sheet-skip-1',
                'title' => '進行管理表: 工程スキップ・進捗表示の修正・メモ入力の修正',
                'released_at' => '2026-12-18',
                'summary' => '担当者なしで工程をスキップでき、縦列の進捗が正しく数えられ、メモに日本語を入力できるようになりました。',
                'design_files' => [],
                'claude_notes' => 'コーディネーター平賀さんの指摘対応。①案件一覧「案件ごと」の並びを数値順（localeCompare numeric）②進行管理表の進捗集計から見出し用の親行を除外③メモ欄の Enter 保存を IME 変換中は無視④User\\ProgressSheetController::show に cell_note を追加（ユーザー画面でメモ表示）⑤progress_cells.skipped_at を追加し、worker 型セルを「この工程なし」にできる（担当者・ジョブ・完了済みのセルは不可、進捗の分母から除外）。POST coordinator/progress-sheets/{sheet}/cell-skip。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>進行管理表</h3><ul>
<li>二校抜きなど、行わない工程は担当者を入れずに「スキップ」できます。スキップした工程は進捗の分母から除かれます（「取消」で戻せます）。</li>
<li>縦列の進捗が「0/5」のように1つ多く表示される問題を直しました。</li>
<li>メモに日本語を入力して変換を確定すると、入力が消える問題を直しました。</li>
<li>コーディネーターが書いたメモが、ユーザーの進行管理表にも表示されます。</li>
</ul></section>
<section class="cl-fix"><h3>案件一覧</h3><p>「案件ごと」の並びで、日付を先頭に付けた案件名（3/6・3/14・10/1 など）が日付順に並びます。</p></section>
HTML,
            ],
            [
                'version' => 'ondemand-1',
                'title' => 'オンデマンド: 見積・精算とスケジュールボードを追加（試作）',
                'released_at' => '2026-12-26',
                'summary' => 'オンデマンドの見積・精算とスケジュールボードを試作しました。指定された方に表示されます。',
                'design_files' => ['z_instructions/ONDEMAND_PLAN1.md', 'z_instructions/ONDEMAND_MANAGER1.md'],
                'claude_notes' => 'Ondemand/*。見積シートは resources/ondemand/sheet.html。スケジュールボードは ondemand_tickets（製版とは別の表、営業担当の一覧は共用）。部署判定は Department::isOndemand()（module か部署名）。過去明細は本番では別途取り込みが必要。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>見積・精算（オンデマンド）</h3><ul>
<li>過去の明細をもとに、会話形式や選択式で見積書を作れます。</li>
<li>保存した見積は「見積もり一覧」から開き、そのまま精算へ進めます。精算を確定したものは「精算一覧」に移ります。</li>
</ul></section>
<section class="cl-feature"><h3>スケジュールボード</h3><ul>
<li>入稿予定・作業中・作業完了・納品済みの4つで、仕事の状態を管理します。登録は、保存した見積・手入力・CSVからできます。</li>
<li>閲覧を指定された方は、所属に関係なく、スケジュールボードと見積・精算を見られます（閲覧のみ）。</li>
</ul></section>
<section class="cl-feature"><h3>在籍ボード</h3><p>製版とオンデマンドのダッシュボードでは、それぞれの部署のタブが最初に開きます。</p></section>
HTML,
            ],
            [
                'version' => 'sb-direct-1',
                'title' => '売上分析：独自受注の取り込みと、「合計／経由／独自」の切り替え',
                'released_at' => '2026-12-29',
                'summary' => 'サン・ブレーンが直接受けた案件（独自受注）の売上を取り込めるようにし、合計・サンエー印刷経由・独自受注を切り替えて見られるようにしました。',
                'design_files' => ['z_instructions/SBDIRECT_PLAN1.md', 'z_instructions/SBDIRECT_MANAGER1.md'],
                'claude_notes' => 'SBDIRECT。A（作業明細。企画_2026年_独自.xlsx）と B（受注の一覧。SB独自_2026.xlsx）を受注番号でつなぎ、sales_orders（order_channel=direct）を作る。金額と月は B、部署と内訳は A。部署を決められない受注は「部署未定」（unassigned）として全部署の合計にだけ入る。切り替えは SalesQueryService::forChannel()・salesApi・OrderChannelSwitch.vue。マイグレーションあり（sales 接続に3表）。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>独自受注の読み込み（サン・ブレーン）</h3><ul>
<li>「Excel取込」に「独自受注の読み込み」を追加しました。受注の一覧と作業明細をまとめて選ぶと、受注番号でつないで売上に入れます。</li>
<li>保存の前に、年ごとの件数・金額と、確認が必要な受注（番号が合わないもの、部署を決められないものなど）を表示します。</li>
</ul></section>
<section class="cl-feature"><h3>「合計／サンエー印刷経由／独自受注」の切り替え</h3><ul>
<li>売上分析の各画面のタブの下に、切り替えのボタンを追加しました。グラフ・ランキング・前年比・Excel出力が、選んだものだけの数字になります。</li>
<li>左右比較では、AとBで別々に選べます。同じ年の経由と独自を並べて比べられます。</li>
</ul></section>
HTML,
            ],
            [
                'version' => 'weekly-schedule-3',
                'title' => '週間スケジュール: 新しいチーム（鈴木・平賀・土屋）に対応／チーム編集の修正',
                'released_at' => '2026-12-30',
                'summary' => '情報出版の新しいチーム構成に合わせて、週間スケジュールの案件を移しました。チームのリーダーを変えたあとに、旧リーダーを外せない問題も直しました。',
                'design_files' => ['z_instructions/WSCHED_PLAN1.md', 'z_instructions/WSCHED_MANAGER1.md'],
                'claude_notes' => '①チーム再編: team 7 を平賀チームに改名（ID は同じ。weekly_schedule_teams の変更は不要）。過去の週は当時の team_id のまま。②Leader\\TeamController::update: リーダー変更時に、旧リーダーの team_user.role=owner を null に戻す（owner は編集画面のメンバー欄に出ず、保存しても削除されないため、外せなかった）。メンバーの入れ替えより後に行う。③WeeklyScheduleRollover: 複数チームに所属する担当者の行を、所属する全チームへ二重にコピーしないようにした（コピー元のチームに今も所属していればそのチーム、いなければ並び順で最初の所属チーム）。④WeeklyScheduleTeamSeeder のチーム名を更新。マイグレーションなし・画面のビルドなし。',
                'body' => <<<'HTML'
<section class="cl-feature"><h3>週間スケジュール（情報出版）</h3><ul>
<li>チームが「鈴木チーム・平賀チーム・土屋チーム」になりました。12/28の週から、案件は担当者の新しいチームに表示されます。</li>
<li>過去の週の案件は、当時のチームの枠に残しています。旧・矢山チームの過去の週は、「平賀チーム」の名前で表示されます。</li>
</ul></section>
<section class="cl-fix"><h3>修正</h3><ul>
<li>チームのリーダーを変えると、前のリーダーをチームから外せなくなる問題を直しました。前のリーダーは一般メンバーとして残るので、外すときは、もう一度編集画面を開いてメンバー欄から外してください。</li>
<li>2つのチームに登録されている人の案件が、翌週分の自動作成で両方のチームに作られることがある問題を直しました。</li>
</ul></section>
<section class="cl-feature"><h3>チームを移るときの注意</h3><p>メンバーを別のチームへ移すときは、元のチームからも外してください。2つのチームに登録されている間は、週間スケジュールの案件は移りません。</p></section>
HTML,
            ],
        ];

        // 一部の機能だけを本番へ反映するときは、そのバージョンだけを登録できる（他の登録済みエントリを上書きしない）。
        // 例: CHANGELOG_ONLY=portfolio-1 php artisan db:seed --class=ChangelogSeeder --force
        // 未指定なら従来どおり全エントリを登録する。
        $only = getenv('CHANGELOG_ONLY') ?: null;

        foreach ($entries as $entry) {
            if ($only !== null && $entry['version'] !== $only) {
                continue;
            }
            Changelog::updateOrCreate(
                ['version' => $entry['version']],
                $entry
            );
        }
    }
}
