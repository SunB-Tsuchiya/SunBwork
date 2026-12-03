<?php

use App\Http\Controllers\WeeklySchedule\ScheduleController;
use App\Http\Controllers\WeeklySchedule\SuggestController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| 週間スケジュール（情報出版。SB専用）
|--------------------------------------------------------------------------
| 設計: z_instructions/WSCHED_PLAN1.md
|
| ⚠️ AppLayout はルート名の接頭辞（user. / coordinator. / …）でロール別ナビを決める。
|    接頭辞なしだと全員が「ユーザー」のナビになるため、portfolio.php と同じく、
|    各ロールのルートグループの中でこのクロージャを呼び、`{ロール}.weekly_schedule.*` の名前で登録する。
|    権限判定は WeeklyScheduleAccess（コントローラー内で必ず通す）。サンエー印刷は deny_general で除外。
*/
return function () {
    Route::middleware(['deny_general'])
        ->prefix('weekly-schedule')
        ->name('weekly_schedule.')
        ->group(function () {
            Route::get('/', [ScheduleController::class, 'index'])->name('index');
            Route::get('print', [ScheduleController::class, 'print'])->name('print');
            // 行の操作（JSON）。権限は行ごとに WeeklyScheduleAccess で判定する
            Route::post('rows', [ScheduleController::class, 'store'])->name('rows.store');
            Route::post('copy-previous', [ScheduleController::class, 'copyPrevious'])->name('copy_previous');
            Route::post('rows/reorder', [ScheduleController::class, 'reorder'])->name('rows.reorder');
            Route::put('rows/{row}', [ScheduleController::class, 'update'])->name('rows.update');
            Route::delete('rows/{row}', [ScheduleController::class, 'destroy'])->name('rows.destroy');
            Route::post('rows/{row}/duplicate', [ScheduleController::class, 'duplicate'])->name('rows.duplicate');
            Route::get('suggest', SuggestController::class)->name('suggest');
        });
};
