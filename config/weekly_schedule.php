<?php

return [
    /*
    | 週間スケジュールを SuperAdmin だけに公開するか（既定: true）。
    | 動作確認が済むまでの暫定措置。全員に公開するときは .env に WEEKLY_SCHEDULE_SUPERADMIN_ONLY=false を書く
    | （または既定値を false に変えてデプロイする）。config:clear を忘れずに。
    */
    'superadmin_only' => env('WEEKLY_SCHEDULE_SUPERADMIN_ONLY', true),
];
