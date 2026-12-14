<?php

use App\Http\Controllers\ExternalBoard\PresenceController;
use App\Http\Controllers\SuperAdmin\ExternalBoardSettingsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| 在籍ボード 外部公開ルート（サン・ブレーン専用・読み取り専用）
|--------------------------------------------------------------------------
| 社内ログイン（auth）の外に置く。認証はメール6桁コード + 記憶クッキー（external_board ミドルウェア）。
| 設計: z_instructions/EXTBOARD_PLAN1.md
| 社内ルートとは別系統。ナビには出さず、URLを直接共有する。
*/
Route::prefix('external/presence')->name('external.presence.')->group(function () {
    // ボード画面（有効クッキーならボード、なければ認証画面）
    Route::get('/', [PresenceController::class, 'index'])->middleware('throttle:60,1')->name('index');

    // メール認証（IP 単位のレート制限。同一メール単位の制限はサービス側）
    Route::post('code', [PresenceController::class, 'requestCode'])->middleware('throttle:10,10')->name('code');
    Route::post('verify', [PresenceController::class, 'verify'])->middleware('throttle:20,10')->name('verify');

    // 認証済みのみ
    Route::middleware(['external_board', 'throttle:120,1'])->group(function () {
        Route::get('data', [PresenceController::class, 'data'])->name('data');
        Route::post('logout', [PresenceController::class, 'logout'])->name('logout');
    });
});

/*
|--------------------------------------------------------------------------
| 在籍ボード 外部公開の管理（SuperAdmin 限定）
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'superadmin'])
    ->prefix('superadmin/external-board')
    ->name('superadmin.external_board.')
    ->group(function () {
        Route::get('/', [ExternalBoardSettingsController::class, 'index'])->name('index');
        Route::put('/', [ExternalBoardSettingsController::class, 'update'])->name('update');
        Route::post('approvals', [ExternalBoardSettingsController::class, 'approve'])->name('approvals.store');
        Route::post('approvals/{approval}/revoke', [ExternalBoardSettingsController::class, 'revokeApproval'])->name('approvals.revoke');
        Route::post('revoke-all', [ExternalBoardSettingsController::class, 'revokeAll'])->name('revoke_all');
        Route::post('sessions/{session}/revoke', [ExternalBoardSettingsController::class, 'revokeSession'])->name('sessions.revoke');
    });
