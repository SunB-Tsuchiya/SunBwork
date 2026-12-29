<?php

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Carbon\Carbon;

// 売上分析ルート（SuperAdmin/Admin/Clerkの各グループ内でロール別prefixとして複製登録する）
// currentRouteContext（AppLayout.vue）がルート名プレフィックスでロールタブを判定するため、
// 単一の共有ルート名空間にはせず、ロールごとに同名ルートをprefix複製する既存パターンに合わせる。
// 交通費の申請者側ルート（本人の分だけ）。ユーザー用の入口（user.billing.transport.*）。全ロールが使える
$registerTransportApplicantRoutes = function () {
    $expense = App\Http\Controllers\Billing\Transport\ExpenseController::class;
    $preset  = App\Http\Controllers\Billing\Transport\PresetController::class;
    Route::get('/', [$expense, 'index'])->name('index');
    Route::post('/', [$expense, 'store'])->name('store');
    Route::post('autosave', [$expense, 'autosave'])->name('autosave');
    // よく使う行き先（本人の登録）
    Route::post('presets', [$preset, 'store'])->name('presets.store');
    Route::put('presets/{preset}', [$preset, 'update'])->name('presets.update');
    Route::delete('presets/{preset}', [$preset, 'destroy'])->name('presets.destroy');
    // 期限（当月末日）を過ぎた月の申請の依頼（申請者から総務・経理へ）
    Route::post('deadline-requests', [App\Http\Controllers\Billing\Transport\DeadlineRequestController::class, 'store'])->name('deadline_requests.store');
    Route::delete('deadline-requests/{extension}', [App\Http\Controllers\Billing\Transport\DeadlineRequestController::class, 'destroy'])->name('deadline_requests.destroy');
    Route::post('{expense}/submit', [$expense, 'submit'])->name('submit');
    Route::post('{expense}/withdraw', [$expense, 'withdraw'])->name('withdraw');
    Route::delete('{expense}', [$expense, 'destroy'])->name('destroy');
    Route::get('{expense}/excel', [$expense, 'exportExcel'])->name('excel');
    Route::get('{expense}/pdf', [$expense, 'exportPdf'])->name('pdf');
};

// 交通費の管理側ルート（総務・経理＝Clerk の画面: clerk.billing.transport.*。SuperAdmin も、同じ画面を使う）
$registerTransportManageRoutes = function () {
    $manage = App\Http\Controllers\Billing\Transport\ManageController::class;
    $fares  = App\Http\Controllers\Billing\Transport\FareController::class;
    Route::get('summary', [$manage, 'summary'])->name('summary');
    // 運賃マスタ（{expense} より先に定義する）
    Route::get('fares', [$fares, 'index'])->name('fares.index');
    Route::post('fares', [$fares, 'store'])->name('fares.store');
    Route::put('fares/{fare}', [$fares, 'update'])->name('fares.update');
    Route::delete('fares/{fare}', [$fares, 'destroy'])->name('fares.destroy');
    // 期限（当月末日）の解除（総務・経理）
    Route::post('deadlines', [App\Http\Controllers\Billing\Transport\DeadlineController::class, 'store'])->name('deadlines.store');
    Route::post('deadlines/{extension}/approve', [App\Http\Controllers\Billing\Transport\DeadlineController::class, 'approve'])->name('deadlines.approve');
    Route::post('deadlines/{extension}/reject', [App\Http\Controllers\Billing\Transport\DeadlineController::class, 'reject'])->name('deadlines.reject');
    Route::delete('deadlines/{extension}', [App\Http\Controllers\Billing\Transport\DeadlineController::class, 'destroy'])->name('deadlines.destroy');
    Route::get('/', [$manage, 'index'])->name('index');
    Route::get('{expense}', [$manage, 'show'])->name('show');
    Route::post('{expense}/approve', [$manage, 'approve'])->name('approve');
    Route::post('{expense}/return', [$manage, 'returnBack'])->name('return');
    Route::post('{expense}/bill', [$manage, 'bill'])->name('bill');
    Route::post('{expense}/unapprove', [$manage, 'unapprove'])->name('unapprove');
    Route::post('{expense}/unbill', [$manage, 'unbill'])->name('unbill');
    // 行ごとの確認チェック・運賃マスタへの登録（詳細画面）
    Route::post('{expense}/items/check-all', [$manage, 'checkAll'])->name('items.check_all');
    Route::post('{expense}/items/check-matched', [$manage, 'checkMatched'])->name('items.check_matched');
    Route::post('{expense}/items/{item}/check', [$manage, 'checkItem'])->name('items.check');
    Route::post('{expense}/items/{item}/fare', [$fares, 'fromItem'])->name('items.fare');
};

// デザイナー用ポートフォリオ（SB専用。z_instructions/PORTFOLIO_PLAN1.md）。各ロールのグループ内で呼ぶ
$registerPortfolioRoutes = require __DIR__ . '/portfolio.php';
// 週間スケジュール（情報出版）。ユーザーエリアのみ（WSCHED_PLAN1.md）
$registerWeeklyScheduleRoutes = require __DIR__ . '/weekly_schedule.php';

$registerSalesAnalysisRoutes = function () {
    Route::middleware('sales_analysis')->prefix('sales-analysis')->name('sales_analysis.')->group(function () {
        // ホーム画面（2026-09-03 Codexレビュー2回目により、旧DashboardController相当を「データ登録状況」へ差し替え）
        Route::get('/', [App\Http\Controllers\SalesAnalysis\RegistrationStatusController::class, 'index'])->name('dashboard');
        Route::get('api/registration-status', [App\Http\Controllers\SalesAnalysis\RegistrationStatusController::class, 'data'])->name('api.registration_status');
        Route::get('api/registration-status/files', [App\Http\Controllers\SalesAnalysis\RegistrationStatusController::class, 'files'])->name('api.registration_status.files');
        Route::get('api/registration-status/direct', [App\Http\Controllers\SalesAnalysis\RegistrationStatusController::class, 'direct'])->name('api.registration_status.direct');

        // 月次分析（旧DashboardController。ホームの座を譲り、部署・年月を選ぶ単月分析画面として存続。
        // 2026-09-03 実態が単月分析であるため、改名前の年次分析ルートから monthly_analysis へ改名）
        Route::get('monthly', [App\Http\Controllers\SalesAnalysis\MonthlyAnalysisController::class, 'index'])->name('monthly_analysis');
        Route::get('api/summary', [App\Http\Controllers\SalesAnalysis\MonthlyAnalysisController::class, 'summary'])->name('api.summary');
        Route::get('api/trend', [App\Http\Controllers\SalesAnalysis\MonthlyAnalysisController::class, 'trend'])->name('api.trend');
        Route::get('api/same-month-history', [App\Http\Controllers\SalesAnalysis\MonthlyAnalysisController::class, 'sameMonthHistory'])->name('api.same_month_history');
        Route::get('api/latest-period', [App\Http\Controllers\SalesAnalysis\MonthlyAnalysisController::class, 'latestPeriod'])->name('api.latest_period');
        Route::get('api/clients', [App\Http\Controllers\SalesAnalysis\MonthlyAnalysisController::class, 'clients'])->name('api.clients');
        Route::get('api/categories', [App\Http\Controllers\SalesAnalysis\MonthlyAnalysisController::class, 'categories'])->name('api.categories');
        Route::get('api/items', [App\Http\Controllers\SalesAnalysis\MonthlyAnalysisController::class, 'items'])->name('api.items');
        Route::get('api/products', [App\Http\Controllers\SalesAnalysis\MonthlyAnalysisController::class, 'products'])->name('api.products');

        // 年次分析（新規。2026-09-03 Codexレビュー2回目 6C節）
        Route::get('annual', [App\Http\Controllers\SalesAnalysis\AnnualAnalysisController::class, 'index'])->name('annual_analysis');
        Route::get('api/annual-summary', [App\Http\Controllers\SalesAnalysis\AnnualAnalysisController::class, 'summary'])->name('api.annual_summary');
        Route::get('api/annual-products', [App\Http\Controllers\SalesAnalysis\AnnualAnalysisController::class, 'products'])->name('api.annual_products');
        Route::get('api/annual-latest-period', [App\Http\Controllers\SalesAnalysis\AnnualAnalysisController::class, 'latestPeriod'])->name('api.annual_latest_period');
        Route::get('api/annual-clients', [App\Http\Controllers\SalesAnalysis\AnnualAnalysisController::class, 'clients'])->name('api.annual_clients');
        Route::get('api/annual-categories', [App\Http\Controllers\SalesAnalysis\AnnualAnalysisController::class, 'categories'])->name('api.annual_categories');
        Route::get('api/annual-items', [App\Http\Controllers\SalesAnalysis\AnnualAnalysisController::class, 'items'])->name('api.annual_items');
        Route::get('api/annual-multi-year-trend', [App\Http\Controllers\SalesAnalysis\AnnualAnalysisController::class, 'multiYearTrend'])->name('api.annual_multi_year_trend');
        Route::get('annual/export', [App\Http\Controllers\SalesAnalysis\AnnualAnalysisController::class, 'export'])->name('annual_analysis.export');

        // 注目ポイント（SBATTN_PLAN1.md。大きく増減・新規・休眠）
        Route::get('attention', [App\Http\Controllers\SalesAnalysis\AttentionController::class, 'index'])->name('attention');
        Route::get('api/attention', [App\Http\Controllers\SalesAnalysis\AttentionController::class, 'summary'])->name('api.attention');
        Route::get('attention/export', [App\Http\Controllers\SalesAnalysis\AttentionController::class, 'export'])->name('attention.export');

        // 期別分析（新規。4月始まり〜翌3月終わりの会計年度専用画面。実機フィードバック対応、2026-09-04）
        Route::get('fiscal-year', [App\Http\Controllers\SalesAnalysis\FiscalYearAnalysisController::class, 'index'])->name('fiscal_year_analysis');
        Route::get('api/fiscal-year-summary', [App\Http\Controllers\SalesAnalysis\FiscalYearAnalysisController::class, 'summary'])->name('api.fiscal_year_summary');
        Route::get('api/fiscal-year-products', [App\Http\Controllers\SalesAnalysis\FiscalYearAnalysisController::class, 'products'])->name('api.fiscal_year_products');
        Route::get('api/fiscal-year-latest-period', [App\Http\Controllers\SalesAnalysis\FiscalYearAnalysisController::class, 'latestPeriod'])->name('api.fiscal_year_latest_period');
        Route::get('api/fiscal-year-clients', [App\Http\Controllers\SalesAnalysis\FiscalYearAnalysisController::class, 'clients'])->name('api.fiscal_year_clients');
        Route::get('api/fiscal-year-categories', [App\Http\Controllers\SalesAnalysis\FiscalYearAnalysisController::class, 'categories'])->name('api.fiscal_year_categories');
        Route::get('api/fiscal-year-items', [App\Http\Controllers\SalesAnalysis\FiscalYearAnalysisController::class, 'items'])->name('api.fiscal_year_items');
        Route::get('api/fiscal-year-multi-year-trend', [App\Http\Controllers\SalesAnalysis\FiscalYearAnalysisController::class, 'multiYearTrend'])->name('api.fiscal_year_multi_year_trend');
        Route::get('fiscal-year/export', [App\Http\Controllers\SalesAnalysis\FiscalYearAnalysisController::class, 'export'])->name('fiscal_year_analysis.export');
        Route::get('api/fiscal-year-expenses', [App\Http\Controllers\SalesAnalysis\FiscalYearAnalysisController::class, 'expenses'])->name('api.fiscal_year_expenses');
        Route::get('api/fiscal-year-expenses/vendors', [App\Http\Controllers\SalesAnalysis\FiscalYearAnalysisController::class, 'expenseVendors'])->name('api.fiscal_year_expenses.vendors');

        // 部署別経費データ取込（新規。Phase 21）
        Route::get('expense-import', [App\Http\Controllers\SalesAnalysis\ExpenseImportController::class, 'create'])->name('expense_import.create');
        Route::post('expense-import/store', [App\Http\Controllers\SalesAnalysis\ExpenseImportController::class, 'store'])->name('expense_import.store');
        // 経費の取込履歴・再取込時の差分（新規。Phase24-6）
        Route::get('expense-import/history', [App\Http\Controllers\SalesAnalysis\ExpenseImportController::class, 'history'])->name('expense_import.history');
        Route::get('expense-import/diff', [App\Http\Controllers\SalesAnalysis\ExpenseImportController::class, 'diff'])->name('expense_import.diff');

        // 経費比較（新規。Phase 22。部署×科目を選んで複数年推移・支払先の依存度を比較する）
        Route::get('expense-comparison', [App\Http\Controllers\SalesAnalysis\ExpenseComparisonController::class, 'index'])->name('expense_comparison');
        Route::get('api/expense-comparison/meta', [App\Http\Controllers\SalesAnalysis\ExpenseComparisonController::class, 'meta'])->name('api.expense_comparison.meta');
        Route::get('api/expense-comparison/trend', [App\Http\Controllers\SalesAnalysis\ExpenseComparisonController::class, 'trend'])->name('api.expense_comparison.trend');
        Route::get('api/expense-comparison/vendors', [App\Http\Controllers\SalesAnalysis\ExpenseComparisonController::class, 'vendors'])->name('api.expense_comparison.vendors');
        Route::get('api/expense-comparison/sheet', [App\Http\Controllers\SalesAnalysis\ExpenseComparisonController::class, 'sheet'])->name('api.expense_comparison.sheet');
        Route::get('api/expense-comparison/departments', [App\Http\Controllers\SalesAnalysis\ExpenseComparisonController::class, 'departments'])->name('api.expense_comparison.departments');
        Route::get('expense-comparison/export', [App\Http\Controllers\SalesAnalysis\ExpenseComparisonController::class, 'export'])->name('expense_comparison.export');

        // 経費の名寄せ設定（新規。Phase24。年度ごとに表記が変わる科目名を正式名へ読み替える）
        Route::get('expense-aliases', [App\Http\Controllers\SalesAnalysis\ExpenseAliasController::class, 'index'])->name('expense_aliases');
        Route::get('api/expense-aliases', [App\Http\Controllers\SalesAnalysis\ExpenseAliasController::class, 'data'])->name('api.expense_aliases.data');
        Route::post('api/expense-aliases', [App\Http\Controllers\SalesAnalysis\ExpenseAliasController::class, 'save'])->name('api.expense_aliases.save');
        Route::post('api/expense-aliases/approve-suggestions', [App\Http\Controllers\SalesAnalysis\ExpenseAliasController::class, 'approveSuggestions'])->name('api.expense_aliases.approve');

        // 経費の支払先カルテ（新規。Phase24-3。全部署・全科目・全年度を支払先で横断して見る）
        Route::get('api/expense-vendors', [App\Http\Controllers\SalesAnalysis\ExpenseVendorController::class, 'ranking'])->name('api.expense_vendors.ranking');
        Route::get('api/expense-vendors/detail', [App\Http\Controllers\SalesAnalysis\ExpenseVendorController::class, 'detail'])->name('api.expense_vendors.detail');

        // 経費メモ（新規。Phase24-5。科目・支払先・月へのコメント。編集・削除は書いた本人とSuperAdminのみ）
        Route::get('api/expense-notes', [App\Http\Controllers\SalesAnalysis\ExpenseNoteController::class, 'index'])->name('api.expense_notes.index');
        Route::get('api/expense-notes/vendor', [App\Http\Controllers\SalesAnalysis\ExpenseNoteController::class, 'vendor'])->name('api.expense_notes.vendor');
        Route::post('api/expense-notes', [App\Http\Controllers\SalesAnalysis\ExpenseNoteController::class, 'store'])->name('api.expense_notes.store');
        Route::put('api/expense-notes/{note}', [App\Http\Controllers\SalesAnalysis\ExpenseNoteController::class, 'update'])->name('api.expense_notes.update')->whereNumber('note');
        Route::delete('api/expense-notes/{note}', [App\Http\Controllers\SalesAnalysis\ExpenseNoteController::class, 'destroy'])->name('api.expense_notes.destroy')->whereNumber('note');

        // 同月比較（新規。2026-09-04 Codexレビュー2回目 10.4節・PLAN1.md「6D. 同月比較 詳細設計」）
        Route::get('same-month-comparison', [App\Http\Controllers\SalesAnalysis\SameMonthComparisonController::class, 'index'])->name('same_month_comparison');
        Route::get('api/same-month-comparison', [App\Http\Controllers\SalesAnalysis\SameMonthComparisonController::class, 'summary'])->name('api.same_month_comparison');
        Route::get('api/same-month-comparison-latest-period', [App\Http\Controllers\SalesAnalysis\SameMonthComparisonController::class, 'latestPeriod'])->name('api.same_month_comparison.latest_period');

        // 左右比較（新規。2026-09-04 Codexレビュー2回目 10.5節・PLAN1.md「6E. 左右比較 詳細設計」）
        Route::get('side-by-side-comparison', [App\Http\Controllers\SalesAnalysis\SideBySideComparisonController::class, 'index'])->name('side_by_side_comparison');
        Route::get('api/side-by-side-comparison', [App\Http\Controllers\SalesAnalysis\SideBySideComparisonController::class, 'summary'])->name('api.side_by_side_comparison');

        // 得意先統合設定（新規。Phase 7。2026-09-04 PLAN1.md「Phase 7-0 詳細設計」）
        Route::get('client-groups', [App\Http\Controllers\SalesAnalysis\ClientGroupController::class, 'index'])->name('client_groups.index');
        Route::get('api/client-groups', [App\Http\Controllers\SalesAnalysis\ClientGroupController::class, 'data'])->name('api.client_groups');
        Route::post('api/client-groups', [App\Http\Controllers\SalesAnalysis\ClientGroupController::class, 'store'])->name('api.client_groups.store');
        Route::patch('api/client-groups/{group}', [App\Http\Controllers\SalesAnalysis\ClientGroupController::class, 'update'])->name('api.client_groups.update');
        Route::delete('api/client-groups/{group}', [App\Http\Controllers\SalesAnalysis\ClientGroupController::class, 'destroy'])->name('api.client_groups.destroy');
        Route::post('api/client-groups/{group}/members', [App\Http\Controllers\SalesAnalysis\ClientGroupController::class, 'addMember'])->name('api.client_groups.members.store');
        Route::delete('api/client-groups/{group}/members/{member}', [App\Http\Controllers\SalesAnalysis\ClientGroupController::class, 'removeMember'])->name('api.client_groups.members.destroy');
        Route::post('api/client-groups/preview', [App\Http\Controllers\SalesAnalysis\ClientGroupController::class, 'preview'])->name('api.client_groups.preview');

        // 得意先分析（新規。Phase 7と接続。2026-09-04 PLAN1.md「Phase 7-0 詳細設計」）
        Route::get('client-analysis', [App\Http\Controllers\SalesAnalysis\ClientAnalysisController::class, 'index'])->name('client_analysis');
        Route::get('api/client-analysis/ranking', [App\Http\Controllers\SalesAnalysis\ClientAnalysisController::class, 'ranking'])->name('api.client_analysis.ranking');
        Route::get('api/client-analysis/ranking-panel', [App\Http\Controllers\SalesAnalysis\ClientAnalysisController::class, 'rankingPanel'])->name('api.client_analysis.ranking_panel');
        Route::get('api/client-analysis/detail', [App\Http\Controllers\SalesAnalysis\ClientAnalysisController::class, 'detail'])->name('api.client_analysis.detail');

        Route::get('product-analysis', [App\Http\Controllers\SalesAnalysis\ProductAnalysisController::class, 'index'])->name('product_analysis');
        Route::get('api/product-analysis/ranking-panel', [App\Http\Controllers\SalesAnalysis\ProductAnalysisController::class, 'rankingPanel'])->name('api.product_analysis.ranking_panel');
        Route::get('api/product-analysis/detail', [App\Http\Controllers\SalesAnalysis\ProductAnalysisController::class, 'detail'])->name('api.product_analysis.detail');
        Route::get('api/product-analysis/year-over-year', [App\Http\Controllers\SalesAnalysis\ProductAnalysisController::class, 'yearOverYear'])->name('api.product_analysis.year_over_year');

        // 取込メニュー入口（新規。年度別データ取込・経費取込の2本のボタンがタブで分かれて
        // 迷いやすいとの実機フィードバックを受け、1つの入口から選ぶ構成にした。2026-10-09）
        Route::get('import-hub', [App\Http\Controllers\SalesAnalysis\ImportHubController::class, 'index'])->name('import_hub');

        Route::get('import', [App\Http\Controllers\SalesAnalysis\ImportController::class, 'create'])->name('import.create');
        Route::post('import/preview', [App\Http\Controllers\SalesAnalysis\ImportController::class, 'preview'])->name('import.preview');
        Route::post('import/store', [App\Http\Controllers\SalesAnalysis\ImportController::class, 'store'])->name('import.store');
        Route::get('import-history', [App\Http\Controllers\SalesAnalysis\ImportHistoryController::class, 'index'])->name('import_history.index');

        // 独自受注の取込（SBDIRECT_PLAN1.md。作業明細＋受注の一覧を受注番号でつなぐ。サン・ブレーンのみ）
        Route::get('direct-import', [App\Http\Controllers\SalesAnalysis\DirectImportController::class, 'create'])->name('direct_import.create');
        Route::post('direct-import/preview', [App\Http\Controllers\SalesAnalysis\DirectImportController::class, 'preview'])->name('direct_import.preview');
        Route::post('direct-import/store', [App\Http\Controllers\SalesAnalysis\DirectImportController::class, 'store'])->name('direct_import.store');
    });
};

// デバッグ用ルート
require __DIR__ . '/debug.php';
// チャット用ルート
require __DIR__ . '/chat.php';
// NSystem デモ用ルート（削除時は下記行と routes/nsystem.php を削除）
require __DIR__ . '/nsystem.php';
// サンエー印刷専用ルート（SunA。CLAUDE.md「SunA 配置ルール」参照）
require __DIR__ . '/suna.php';
// 在籍ボード外部公開ルート（EXTBOARD。社内ログイン外・メール認証。設計: z_instructions/EXTBOARD_PLAN1.md）
require __DIR__ . '/external_board.php';



// Signed attachment route (temporary signed URLs may access this without authentication)
// Re-apply the 'signed' middleware so Laravel's built-in signature validation runs
// early. The controller still performs an explicit signature check for diagnostic
// logging, but middleware will prevent invalid signatures from reaching it.
Route::get('/attachments/signed', [App\Http\Controllers\AttachmentController::class, 'stream'])
    ->name('attachments.signed');

Route::get('/', function () {
    return redirect()->route('login');
});
// Temporary public debug route to send test completion mail (remove after testing)
Route::get('/debug/events/send-test-completion', [App\Http\Controllers\EventController::class, 'sendTestCompletion'])->name('debug.events.send_test_completion');

// ポートフォリオ（ユーザーエリア。利用許可をもらったメンバーが自分の作品だけを管理する）
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'ghost'])
    ->prefix('user')
    ->name('user.')
    ->group(function () use ($registerPortfolioRoutes, $registerWeeklyScheduleRoutes) {
        $registerWeeklyScheduleRoutes();
        $registerPortfolioRoutes();
    });

// User Dashboard (default authenticated users)
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'ghost'])->group(function () use ($registerTransportApplicantRoutes) {
    // 申請（ユーザー用のタブ）と、交通費の申請（本人の分）。全ロールが使える
    // 申請を使う権限（申請者管理のスイッチ）がない人は、サーバー側でも止める
    Route::get('/user/applications', [App\Http\Controllers\Billing\UserApplicationHubController::class, 'index'])
        ->middleware(App\Http\Middleware\RequireApplicationAccess::class . ':any')->name('user.applications.index');
    Route::prefix('user/billing/transport')->name('user.billing.transport.')
        ->middleware(App\Http\Middleware\RequireApplicationAccess::class . ':transport')
        ->group(function () use ($registerTransportApplicantRoutes) {
        $registerTransportApplicantRoutes();
    });

    // ...既存コード...
    // チャットルームメッセージ送信
    Route::post('/chat/rooms/{id}/messages', [App\Http\Controllers\Chat\ChatController::class, 'sendRoomMessage'])->name('chat.rooms.messages.send');
    // カレンダー画面
    Route::get('/calendar', [App\Http\Controllers\CalendarController::class, 'index'])->name('calendar.index');
    // カレンダー個人イベント API（ジョブ・日報等）
    Route::get('/calendar/events/range', [App\Http\Controllers\CalendarEventsController::class, 'range'])->name('calendar.events.range');
    // カレンダーからのイベント時間変更用
    Route::put('/events/{id}/calendar', [App\Http\Controllers\EventController::class, 'update_from_calendar'])->name('events.update_from_calendar');

    // 予定（イベント）API
    Route::get('/events', [App\Http\Controllers\EventController::class, 'index'])->name('events.index');
    // store/update are handled by the resource route declared below to avoid duplicate route names
    Route::delete('/events/{event}', [App\Http\Controllers\EventController::class, 'destroy'])->name('events.destroy');

    // 案件打合せ・外出フォーム（ClientEvent）
    Route::get('/events/client-event/create', [App\Http\Controllers\Events\ClientEventController::class, 'create'])->name('events.client-event.create');
    Route::post('/events/client-event', [App\Http\Controllers\Events\ClientEventController::class, 'store'])->name('events.client-event.store');
    Route::get('/events/client-event/{event}/edit', [App\Http\Controllers\Events\ClientEventController::class, 'edit'])->name('events.client-event.edit');
    Route::put('/events/client-event/{event}', [App\Http\Controllers\Events\ClientEventController::class, 'update'])->name('events.client-event.update');

    // 社内予定フォーム（InternalEvent）
    Route::get('/events/internal-event/create', [App\Http\Controllers\Events\InternalEventController::class, 'create'])->name('events.internal-event.create');
    Route::post('/events/internal-event', [App\Http\Controllers\Events\InternalEventController::class, 'store'])->name('events.internal-event.store');
    Route::get('/events/internal-event/{event}/edit', [App\Http\Controllers\Events\InternalEventController::class, 'edit'])->name('events.internal-event.edit');
    Route::put('/events/internal-event/{event}', [App\Http\Controllers\Events\InternalEventController::class, 'update'])->name('events.internal-event.update');

    // ユーザー割り当てジョブ一覧・詳細 (旧: assigned-projects, 新: assigned-jobs)
    Route::prefix('user/assigned-projects')->name('user.assigned-projects.')->group(function () {
        Route::get('/', [App\Http\Controllers\User\AssignedProjectController::class, 'index'])->name('index');
        Route::get('/{id}', [App\Http\Controllers\User\AssignedProjectController::class, 'show'])->name('show');
    });
    // 新しいルート名 assigned-jobs を追加 (既存コントローラを再利用)
    Route::prefix('user/assigned-jobs')->name('user.assigned-jobs.')->group(function () {
        Route::get('/', [App\Http\Controllers\User\AssignedProjectController::class, 'index'])->name('index');
        Route::get('/{id}', [App\Http\Controllers\User\AssignedProjectController::class, 'show'])->name('show');
    });

    // チャット画面: トップ-level /chat はチャットルーム一覧にリダイレクト
    Route::get('/chat', function () {
        return redirect()->route('chat.rooms.index');
    })->name('chat.index');
    // AIチャット（Bot）ページ
    Route::get('/bot/chat', function () {
        return Inertia::render('Bot/ChatBot');
    })->name('bot.chat');
    // Bot API proxy to OpenAI
    Route::post('/bot/chat', [App\Http\Controllers\Bot\BotController::class, 'chat'])->name('bot.chat.api');
    // Bot file upload & stream
    Route::post('/bot/files', [App\Http\Controllers\Bot\BotFileController::class, 'upload'])->name('bot.files.upload');
    Route::post('/bot/files/delete', [App\Http\Controllers\Bot\BotFileController::class, 'delete'])->name('bot.files.delete');
    Route::get('/bot/attachments', [App\Http\Controllers\Bot\BotFileController::class, 'stream'])->name('bot.files.stream');

    // Bot export (conversation -> file)
    Route::post('/bot/export', [App\Http\Controllers\BotExportController::class, 'export'])->name('bot.export');
    Route::get('/bot/export/download/{filename}', [App\Http\Controllers\BotExportController::class, 'download'])->name('bot.export.download');

    // AI conversation history
    Route::get('/bot/history', [App\Http\Controllers\Bot\AiHistoryController::class, 'index'])->name('bot.history.index');
    Route::get('/bot/history/{id}', [App\Http\Controllers\Bot\AiHistoryController::class, 'show'])->name('bot.history.show');
    Route::get('/bot/history/{id}/json', [App\Http\Controllers\Bot\AiHistoryController::class, 'showJson'])->name('bot.history.show.json');
    Route::post('/bot/history', [App\Http\Controllers\Bot\AiHistoryController::class, 'store'])->name('bot.history.store');
    Route::delete('/bot/history/{id}', [App\Http\Controllers\Bot\AiHistoryController::class, 'destroy'])->name('bot.history.destroy');
    Route::put('/bot/history/{id}', [App\Http\Controllers\Bot\AiHistoryController::class, 'update'])->name('bot.history.update');

    // Fetch latest summary for a conversation (used by frontend SummaryPanel)
    Route::get('/bot/conversations/{id}/summary', [App\Http\Controllers\Bot\BotController::class, 'summary'])->name('bot.conversations.summary');

    // 使い方ガイド
    Route::prefix('guide')->name('guide.')->group(function () {
        Route::get('/', [App\Http\Controllers\GuideController::class, 'index'])->name('index');
        Route::get('/user', [App\Http\Controllers\GuideController::class, 'user'])->name('user');
        Route::get('/coordinator', [App\Http\Controllers\GuideController::class, 'coordinator'])->name('coordinator');
        Route::get('/leader', [App\Http\Controllers\GuideController::class, 'leader'])->name('leader');
        Route::get('/admin', [App\Http\Controllers\GuideController::class, 'admin'])->name('admin');
        Route::get('/proof-coordinator', [App\Http\Controllers\GuideController::class, 'proofCoordinator'])->name('proof_coordinator');
        Route::get('/schedule', [App\Http\Controllers\GuideController::class, 'schedule'])->name('schedule');
    });

    // スクリプトツール
    Route::prefix('scripts')->name('scripts.')->group(function () {
        Route::get('/', [App\Http\Controllers\ScriptController::class, 'index'])->name('index');
        Route::get('/{script:slug}', [App\Http\Controllers\ScriptController::class, 'show'])->name('show');
    });

    // 更新ログ
    Route::get('/changelogs', [App\Http\Controllers\ChangelogController::class, 'index'])->name('changelogs.index');
    Route::get('/changelogs/{changelog}', [App\Http\Controllers\ChangelogController::class, 'show'])->name('changelogs.show');

    // Ziggy用: 明示的にuser.dashboardルートを追加
    Route::get('/dashboard', [App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');
    Route::get('/user/dashboard', [App\Http\Controllers\DashboardController::class, 'index'])->name('user.dashboard');

    // 在席管理（イルカ）
    Route::get('/presence', [App\Http\Controllers\UserPresenceController::class, 'index'])->name('presence.index');
    Route::get('/presence/statuses', [App\Http\Controllers\UserPresenceController::class, 'statuses'])->name('presence.statuses');
    Route::post('/presence/self/clear', [App\Http\Controllers\UserPresenceController::class, 'clearSelf'])->name('presence.clear_self');
    Route::get('/presence/status-update', [App\Http\Controllers\UserPresenceController::class, 'statusUpdatePage'])->name('presence.status_update');

    // 在席ボード管理（Admin・Leader）— {user} ワイルドカードより前に定義が必須
    Route::get('/presence/board-settings', [App\Http\Controllers\PresenceBoardSettingsController::class, 'index'])->name('presence.board_settings');
    Route::post('/presence/board-settings', [App\Http\Controllers\PresenceBoardSettingsController::class, 'update'])->name('presence.board_settings.update');
    Route::post('/presence/board-settings/statuses', [App\Http\Controllers\PresenceBoardSettingsController::class, 'updateStatuses'])->name('presence.board_settings.statuses');
    Route::post('/presence/board-settings/statuses/create', [App\Http\Controllers\PresenceBoardSettingsController::class, 'createStatus'])->name('presence.board_settings.statuses.create');
    Route::delete('/presence/board-settings/statuses/{statusOrder}', [App\Http\Controllers\PresenceBoardSettingsController::class, 'deleteStatus'])->name('presence.board_settings.statuses.delete');

    Route::post('/presence/{user}', [App\Http\Controllers\UserPresenceController::class, 'update'])->name('presence.update');

    Route::prefix('personal-todo')->name('personal_todo.')->group(function () {
        Route::get('/', [App\Http\Controllers\User\PersonalTodoController::class, 'index'])->name('index');
        Route::get('/lists', [App\Http\Controllers\User\PersonalTodoController::class, 'lists'])->name('lists');
        Route::get('/settings', [App\Http\Controllers\User\PersonalTodoController::class, 'settings'])->name('settings');
        Route::get('/data', [App\Http\Controllers\User\PersonalTodoController::class, 'data'])->name('data');
        Route::get('/items/{item}', [App\Http\Controllers\User\PersonalTodoController::class, 'show'])->whereNumber('item')->name('items.show');
        Route::patch('/items/{item}/meta', [App\Http\Controllers\User\PersonalTodoController::class, 'meta'])->whereNumber('item')->name('items.meta');
        Route::post('/lists', [App\Http\Controllers\User\PersonalTodoController::class, 'storeList'])->name('lists.store');
        Route::put('/lists/{list}', [App\Http\Controllers\User\PersonalTodoController::class, 'updateList'])->whereNumber('list')->name('lists.update');
        Route::post('/lists/reorder', [App\Http\Controllers\User\PersonalTodoController::class, 'reorder'])->name('lists.reorder');
        Route::put('/settings', [App\Http\Controllers\User\PersonalTodoController::class, 'updateSettings'])->name('settings.update');
    });
    Route::prefix('personal-absence-plans')->name('personal_absence.')->group(function () {
        Route::get('/', [App\Http\Controllers\User\PersonalAbsencePlanController::class, 'index'])->name('index');
        Route::get('/defaults', [App\Http\Controllers\User\PersonalAbsencePlanController::class, 'defaults'])->name('defaults');
        Route::post('/', [App\Http\Controllers\User\PersonalAbsencePlanController::class, 'store'])->name('store');
        Route::put('/{plan}', [App\Http\Controllers\User\PersonalAbsencePlanController::class, 'update'])->whereNumber('plan')->name('update');
        Route::delete('/{plan}', [App\Http\Controllers\User\PersonalAbsencePlanController::class, 'destroy'])->whereNumber('plan')->name('destroy');
    });
    Route::get('/personal-calendar/scratchpad', [App\Http\Controllers\User\PersonalScratchpadController::class, 'show'])->name('personal_calendar.scratchpad.show');
    Route::put('/personal-calendar/scratchpad', [App\Http\Controllers\User\PersonalScratchpadController::class, 'update'])->name('personal_calendar.scratchpad.update');
    Route::prefix('personal-calendar/items')->name('personal_calendar.items.')->group(function () {
        Route::get('/', [App\Http\Controllers\User\PersonalCalendarController::class, 'index'])->name('index');
        Route::post('/', [App\Http\Controllers\User\PersonalCalendarController::class, 'store'])->name('store');
        Route::put('/{item}', [App\Http\Controllers\User\PersonalCalendarController::class, 'update'])->whereNumber('item')->name('update');
        Route::patch('/{item}/complete', [App\Http\Controllers\User\PersonalCalendarController::class, 'complete'])->whereNumber('item')->name('complete');
        Route::delete('/{item}', [App\Http\Controllers\User\PersonalCalendarController::class, 'destroy'])->whereNumber('item')->name('destroy');
    });
    // 情報出版の仕事・案件ハブ。閲覧・追加と分類管理の権限はControllerで分離する。
    Route::get('/user/work/broad-projects/quick-options', [App\Http\Controllers\User\QuickBroadProjectController::class, 'options'])->name('user.work.broad_projects.quick_options');
    Route::post('/user/work/broad-projects/quick-create', [App\Http\Controllers\User\QuickBroadProjectController::class, 'store'])->name('user.work.broad_projects.quick_store');
    Route::get('/user/work/broad-projects/clients', [App\Http\Controllers\User\WorkHubBroadProjectController::class, 'clients'])->name('user.work.broad_projects.clients');
    Route::get('/user/work/broad-projects', [App\Http\Controllers\User\WorkHubBroadProjectController::class, 'index'])->name('user.work.broad_projects.index');
    Route::post('/user/work/broad-projects', [App\Http\Controllers\User\WorkHubBroadProjectController::class, 'store'])->name('user.work.broad_projects.store');

    Route::put('/user/work/broad-projects/{broadProject}', [App\Http\Controllers\User\WorkHubBroadProjectController::class, 'update'])->name('user.work.broad_projects.update');
    Route::post('/user/work/broad-projects/{broadProject}/move', [App\Http\Controllers\User\WorkHubBroadProjectController::class, 'move'])->name('user.work.broad_projects.move');
    Route::put('/user/work/broad-projects/{broadProject}/favorite', [App\Http\Controllers\User\WorkHubBroadProjectController::class, 'favorite'])->name('user.work.broad_projects.favorite');
    Route::post('/user/work/broad-projects/reorder', [App\Http\Controllers\User\WorkHubBroadProjectController::class, 'reorder'])->name('user.work.broad_projects.reorder');

    foreach (['coordinator', 'leader'] as $role) {
        Route::middleware($role)->prefix($role.'/broad-projects')->name($role.'.broad_projects.')->group(function () {
            $controller = App\Http\Controllers\SuperAdmin\BroadProjectController::class;
            Route::get('clients', [$controller, 'clients'])->name('clients');
            Route::get('/', [$controller, 'index'])->name('index');
            Route::post('/', [$controller, 'store'])->name('store');
            Route::put('{broadProject}', [$controller, 'update'])->name('update');
            Route::post('{broadProject}/move', [$controller, 'move'])->name('move');
            Route::put('{broadProject}/favorite', [$controller, 'favorite'])->name('favorite');
            Route::post('reorder', [$controller, 'reorder'])->name('reorder');
        });
    }

    // 案件確認（ユーザー向け案件一覧・詳細）
    Route::get('/user/project-jobs/json', [App\Http\Controllers\User\ProjectJobController::class, 'projectsJson'])->name('user.project_jobs.json');
    Route::get('/user/project-jobs/{projectJob}/progress-sheets-json', [App\Http\Controllers\User\ProjectJobController::class, 'progressSheetsJson'])->name('user.project_jobs.progress_sheets_json');
    Route::get('/user/project-jobs/{projectJob}/sheets-json', [App\Http\Controllers\User\ProjectJobController::class, 'sheetsJson'])->name('user.project_jobs.sheets_json');
    Route::get('/user/project-jobs', [App\Http\Controllers\User\ProjectJobController::class, 'index'])->name('user.project_jobs.index');
    Route::get('/user/project-jobs/{projectJob}', [App\Http\Controllers\User\ProjectJobController::class, 'show'])->name('user.project_jobs.show');

    // 校正機能（サン・ブレーン専用）
    Route::middleware('company_type:sunbrain')->group(function () {
        // 校正状況（ユーザー自身の依頼のみ）
        Route::get('/user/proof/status', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'userProofStatus'])->name('user.proof.status');

        // 校正ジョブ（ユーザー）
        Route::get('/user/proof-jobs', [\App\Http\Controllers\User\ProofJobController::class, 'index'])->name('user.proof_jobs.index');
        Route::get('/user/proof-jobs/{proofRequest}', [\App\Http\Controllers\User\ProofJobController::class, 'show'])->name('user.proof_jobs.show');
        Route::get('/user/proof-jobs/{proofRequest}/set', [\App\Http\Controllers\User\ProofJobController::class, 'setPage'])->name('user.proof_jobs.set_page');
        Route::match(['post', 'put'], '/user/proof-jobs/{proofRequest}/set', [\App\Http\Controllers\User\ProofJobController::class, 'set'])->name('user.proof_jobs.set');
        Route::post('/user/proof-jobs/{proofRequest}/complete', [\App\Http\Controllers\User\ProofJobController::class, 'complete'])->name('user.proof_jobs.complete');
    });

    // ユーザー設定
    Route::get('/user/settings',      [App\Http\Controllers\User\UserSettingController::class, 'index'])->name('user.settings.index');
    Route::get('/user/settings/edit', [App\Http\Controllers\User\UserSettingController::class, 'edit'])->name('user.settings.edit');
    Route::put('/user/settings',      [App\Http\Controllers\User\UserSettingController::class, 'update'])->name('user.settings.update');

    // 日ごと勤務形態設定
    // 週間日程設定（日別の勤務形態）。実データは user_monthly_schedules に月次 JSON で保存する
    Route::post('/user/daily-worktypes', [App\Http\Controllers\User\UserWorktypeScheduleController::class, 'store'])->name('user.daily_worktypes.store');

    // 日ごと休憩設定
    Route::post('/user/daily-breaks', [App\Http\Controllers\User\UserDailyBreakController::class, 'store'])->name('user.daily_breaks.store');

    // Coordinator JobBox - accessible at /coordinator/jobbox
    Route::get('/coordinator/jobbox', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'global'])
        ->middleware('coordinator')
        ->name('coordinator.jobbox');

    // User-scoped jobbox: show messages where the assignment's user_id == auth id
    Route::get('/user/jobbox', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'user'])
        ->name('user.jobbox.index');

    // JobBox: mark an assignment as completed (accessible by any authenticated user for their own assignments)
    Route::post('/coordinator/jobbox/assignments/{assignment}/complete', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'completeAssignment'])
        ->name('user.jobbox.assignments.complete');

    // MyJobBox: user-scoped JobBox page (personal messages/assignments)
    Route::get('/myjobbox', [\App\Http\Controllers\User\MyProjectJobController::class, 'index'])->name('user.myjobbox.index');
    Route::get('/myjobbox/unified-preview', [\App\Http\Controllers\User\UnifiedMyJobBoxController::class, 'index'])->name('user.myjobbox.unified_preview');
    Route::post('/myjobbox/unified-preview', [\App\Http\Controllers\User\UnifiedMyJobBoxController::class, 'store'])->name('user.myjobbox.unified_store');
    Route::post('/myjobbox/work-assignments/{assignment}/continue', [\App\Http\Controllers\User\WorkJobDetailController::class, 'continueAssignment'])->whereNumber('assignment')->name('user.myjobbox.work_assignments.continue');
    Route::post('/myjobbox/work-entries/{entry}/continue', [\App\Http\Controllers\User\WorkJobDetailController::class, 'continueEntry'])->whereNumber('entry')->name('user.myjobbox.entries.continue');
    Route::post('/myjobbox/work-entries/{entry}/proof-request', [\App\Http\Controllers\User\WorkJobDetailController::class, 'requestProof'])->whereNumber('entry')->name('user.myjobbox.entries.proof_request');
    Route::post('/myjobbox/work-entries/{entry}/complete', [\App\Http\Controllers\User\WorkJobDetailController::class, 'complete'])->whereNumber('entry')->name('user.myjobbox.entries.complete');
    Route::put('/myjobbox/work-entries/{entry}/details', [\App\Http\Controllers\User\WorkJobDetailController::class, 'saveDetails'])->whereNumber('entry')->name('user.myjobbox.entries.details');
    Route::get('/myjobbox/work-entries/{entry}', [\App\Http\Controllers\User\WorkJobDetailController::class, 'show'])->whereNumber('entry')->name('user.myjobbox.entries.show');
    Route::put('/myjobbox/work-entries/{entry}', [\App\Http\Controllers\User\WorkJobDetailController::class, 'update'])->whereNumber('entry')->name('user.myjobbox.entries.update');
    Route::delete('/myjobbox/work-entries/{entry}', [\App\Http\Controllers\User\WorkJobDetailController::class, 'destroy'])->whereNumber('entry')->name('user.myjobbox.entries.destroy');
    Route::get('/myjobbox/past-data', [\App\Http\Controllers\User\MyProjectJobController::class, 'pastData'])->name('user.myjobbox.past_data');
    Route::get('/myjobbox/requests/{assignment}/prefill', [\App\Http\Controllers\User\MyProjectJobController::class, 'receivedPrefill'])->whereNumber('assignment')->name('user.myjobbox.received_prefill');
    Route::get('/myjobbox/pending-requests', [\App\Http\Controllers\User\MyProjectJobController::class, 'pendingRequests'])->name('user.myjobbox.pending_requests');
    Route::post('/myjobbox/assignments/{assignment}/complete', [\App\Http\Controllers\User\MyProjectJobController::class, 'completeAssignment'])->name('myjobbox.assignments.complete');
    Route::get('/myjobbox/assignments/{assignment}/chain', [\App\Http\Controllers\User\MyProjectJobController::class, 'chainAssignments'])->name('user.myjobbox.assignments.chain');
    Route::get('/myjobbox/{assignment}', [\App\Http\Controllers\User\MyProjectJobController::class, 'showAssignment'])->name('user.myjobbox.show');
    Route::delete('/myjobbox/{assignment}', [\App\Http\Controllers\User\MyProjectJobController::class, 'destroyAssignment'])->name('user.myjobbox.destroy');

    // 週間プランナー掲示板（User向け）
    Route::get('/user/project-jobs/{projectJob}/week-posts', [App\Http\Controllers\User\ProjectScheduleWeekPostController::class, 'index'])->name('user.project_jobs.week_posts.index');
    Route::post('/user/project-jobs/{projectJob}/week-posts', [App\Http\Controllers\User\ProjectScheduleWeekPostController::class, 'store'])->name('user.project_jobs.week_posts.store');

    // 進行管理表（User 閲覧・担当者登録）
    Route::get('/user/progress-sheets/{sheet}', [\App\Http\Controllers\User\ProgressSheetController::class, 'show'])->name('user.progress_sheets.show');
    Route::get('/user/progress-sheets/{sheet}/print', [\App\Http\Controllers\User\ProgressSheetController::class, 'printView'])->name('user.progress_sheets.print');
    Route::get('/user/project-jobs/{projectJob}/mginbon-progress', [\App\Http\Controllers\User\MGinbonProgressController::class, 'show'])
        ->name('user.project_jobs.mginbon_progress.show');
    Route::post('/user/project-jobs/{projectJob}/mginbon-progress/register', [\App\Http\Controllers\User\MGinbonProgressController::class, 'register'])
        ->name('user.project_jobs.mginbon_progress.register');
    Route::post('/user/progress-sheets/{sheet}/cells/{cell}/assign', [\App\Http\Controllers\User\ProgressSheetController::class, 'assign'])->name('progress_sheets.cells.assign');
    Route::delete('/user/progress-sheets/{sheet}/cells/{cell}/assign', [\App\Http\Controllers\User\ProgressSheetController::class, 'unassign'])->name('progress_sheets.cells.unassign');
    Route::get('/user/progress-cells/my-assignments', [\App\Http\Controllers\User\ProgressCellController::class, 'myAssignments'])->name('user.progress_cells.my_assignments');
    Route::post('/user/progress-cells/{cell}/complete', [\App\Http\Controllers\User\ProgressCellController::class, 'complete'])->name('user.progress_cells.complete');

    // 項目リスト候補（User向け：マイジョブ作成用）
    Route::get('/user/project-jobs/{projectJob}/item-entries/suggestions', [\App\Http\Controllers\User\ItemEntrySuggestController::class, 'suggestions'])->name('user.item_entries.suggestions');

    // 工程シート（User 閲覧・セル更新）
    Route::get('/user/workflow-sheets/{sheet}', [\App\Http\Controllers\User\WorkflowSheetController::class, 'show'])->name('user.workflow_sheets.show');
    Route::put('/user/workflow-sheets/{sheet}/cells', [\App\Http\Controllers\User\WorkflowCellController::class, 'update'])->name('user.workflow_sheets.cells.update');
    Route::post('/user/workflow-sheets/{sheet}/cells/register', [\App\Http\Controllers\User\WorkflowCellController::class, 'register'])->name('user.workflow_sheets.cells.register');
    Route::post('/user/workflow-cells/{cell}/complete', [\App\Http\Controllers\User\WorkflowCellController::class, 'complete'])->name('user.workflow_cells.complete');

    // チーム切り替え
    Route::put('/current-team', [App\Http\Controllers\CurrentTeamController::class, 'update'])->name('current-team.update');

    // 日報機能（作成、保存、表示、編集、更新、削除）
    // past-data は静的ルートなので resource より前に定義する
    Route::get('diaries/work-reminder', [App\Http\Controllers\DiaryController::class, 'workReminderApi'])->name('diaries.work_reminder');
    Route::get('diaries/past-data', [App\Http\Controllers\DiaryController::class, 'pastData'])->name('diaries.past_data');
    Route::resource('diaries', App\Http\Controllers\DiaryController::class)
        ->only(['create', 'store', 'show', 'edit', 'update', 'destroy', 'index']);

    // Diary comment update/delete (authenticated users can edit/delete their own comment)
    Route::patch('diary-comments/{comment}', [App\Http\Controllers\DiaryCommentController::class, 'update'])->name('diary_comments.update');
    Route::delete('diary-comments/{comment}', [App\Http\Controllers\DiaryCommentController::class, 'destroy'])->name('diary_comments.destroy');

    // Attachment deletion (authenticated users) - allow frontend to call DELETE /attachments/{id}
    Route::delete('attachments/{attachment}', [App\Http\Controllers\AttachmentController::class, 'destroy'])->name('attachments.destroy');
    // Also allow deletion by POST/DELETE with path/attachment_id in body for clients that only have path
    Route::delete('attachments', [App\Http\Controllers\AttachmentController::class, 'destroyByPath'])->name('attachments.destroy_by_path');
    // SPA-friendly attachment stream (use web middleware so StartSession runs)
    Route::get('/attachments/stream', [App\Http\Controllers\AttachmentController::class, 'stream'])->name('attachments.stream');

    // Unified diary interactions (管理者/リーダーの既読・コメント操作を統合するためのエンドポイント)
    // Keep /interactions as the canonical user-facing index. Provide /entries as a
    // backward-compatible redirect to avoid breaking older links.
    Route::prefix('diaryinteractions')->name('diaryinteractions.')->group(function () {
        Route::get('/interactions', [App\Http\Controllers\Diaries\DiaryInteractionController::class, 'index'])->name('interactions.index');
        // backward-compatible redirect from /entries -> /interactions
        Route::get('/entries', function () {
            return redirect()->route('diaryinteractions.interactions.index');
        })->name('entries.index');
        Route::post('/mark-read-all', [App\Http\Controllers\Diaries\DiaryInteractionController::class, 'markReadAll'])->name('mark_read_all');
        // Show a single event in the diary interactions context (read-only view)
        Route::get('/events/{event}', [App\Http\Controllers\EventController::class, 'showForInteraction'])->name('diaryinteractions.events.show');
    });

    // Coordinator 専用イベント詳細（タブメニューをCoordinatorのまま維持、編集・削除無効）
    Route::get('/coordinator/events/{event}', [App\Http\Controllers\EventController::class, 'showForCoordinator'])->name('coordinator.events.show');

    // イベント機能（作成、保存、表示、編集、更新）
    // New route for job-specific create page (frontend navigates here for job creation)
    Route::get('/events/create-job', [App\Http\Controllers\EventController::class, 'createJob'])->name('events.create_job');

    Route::resource('events', App\Http\Controllers\EventController::class)->only([
        'create',
        'store',
        'show',
        'edit',
        'update'
    ]);

    // Mark an event (that is linked to a project_job_assignment) as completed
    Route::post('/events/{event}/complete', [App\Http\Controllers\EventController::class, 'complete'])->name('events.complete');

    // Test: send a fake job-completion mail to user_id=1
    Route::get('/events/send-test-completion', [App\Http\Controllers\EventController::class, 'sendTestCompletion'])->name('events.send_test_completion');

    // Allow authenticated users (owners) to delete their project memos via a non-coordinator route
    Route::delete('project_memos/{memo}', [App\Http\Controllers\Coordinator\ProjectMemosController::class, 'destroy'])->name('project_memos.destroy');

    // チャットルーム作成
    Route::get('/chat/rooms', [App\Http\Controllers\Chat\ChatController::class, 'indexRooms'])->name('chat.rooms.index');
    Route::get('/chat/rooms/create', [App\Http\Controllers\Chat\ChatController::class, 'createRoom'])->name('chat.rooms.create');
    Route::post('/chat/rooms', [App\Http\Controllers\Chat\ChatController::class, 'storeRoom'])->name('chat.rooms.store');

    // User-facing jobbox routes (read-only, for assigned users)
    Route::get('project_jobs/{projectJob}/jobbox', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'index'])->name('user.project_jobs.jobbox.index');
    Route::get('project_jobs/{projectJob}/jobbox/{message}', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'show'])->name('user.project_jobs.jobbox.show');
    Route::post('project_jobs/{projectJob}/jobbox/reply', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'reply'])->name('user.project_jobs.jobbox.reply');
    // JobBox JSON API (SPA session auth — must be in web.php, not api.php)
    Route::get('/api/jobbox/{id}', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'apiShow'])->name('api.jobbox.show');
    Route::post('/api/jobbox/{id}/read', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'apiMarkRead'])->name('api.jobbox.read');
    // User self-assignment routes
    Route::post('project_jobs/{projectJob}/assignments/user', [App\Http\Controllers\User\ProjectJobAssignmentController::class, 'store'])->name('user.project_jobs.assignments.store');
    Route::patch('project_jobs/{projectJob}/assignments/{assignment}/user', [App\Http\Controllers\User\ProjectJobAssignmentController::class, 'update'])->name('user.project_jobs.assignments.update');
    Route::get('project_jobs/assignments/create-user', [\App\Http\Controllers\ProjectJobs\ProjectJobAssignmentUserController::class, 'create'])
        ->name('user.project_jobs.assignments.create');
    Route::get('/project_jobs/assignments/edit-user', [\App\Http\Controllers\ProjectJobs\ProjectJobAssignmentUserController::class, 'edit'])
        ->name('user.project_jobs.assignments.edit');
    Route::get('/project_jobs/assignments/{assignment}/schedule', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'schedule'])
        ->name('user.project_jobs.assignments.schedule');
    Route::put('/project_jobs/assignments/{assignment}/schedule', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'storeSchedule'])
        ->name('user.project_jobs.assignments.schedule.store');
    Route::get('/chat/rooms/{id}', [App\Http\Controllers\Chat\ChatController::class, 'showRoom'])->name('chat.rooms.show');


    // Workload setting: show lists (stages, sizes, statuses, difficulties) scoped by company
    Route::get('workload-setting', [App\Http\Controllers\WorkloadSettingController::class, 'index'])
        ->name('workload_setting.index');

    // Workload setting edit and save (type = stages|work_item_types|sizes|statuses|difficulties)
    Route::get('workload-setting/edit/{type}', [App\Http\Controllers\WorkloadSettingController::class, 'edit'])
        ->name('workload_setting.edit');
    Route::post('workload-setting/{type}', [App\Http\Controllers\WorkloadSettingController::class, 'store'])
        ->name('workload_setting.store');



    // Job Requests (Inbox) - minimal CRUD + accept
    Route::get('/job_requests', [App\Http\Controllers\JobRequestsController::class, 'index'])->name('job_requests.index');
    Route::get('/job_requests/{jobRequest}', [App\Http\Controllers\JobRequestsController::class, 'show'])->name('job_requests.show');
    Route::post('/job_requests', [App\Http\Controllers\JobRequestsController::class, 'store'])->name('job_requests.store');
    Route::post('/job_requests/{jobRequest}/accept', [App\Http\Controllers\JobRequestsController::class, 'accept'])->name('job_requests.accept');
    // Messages (mailbox)
    Route::get('/messages', [App\Http\Controllers\MessageController::class, 'index'])->name('messages.index');
    Route::get('/messages/create', [App\Http\Controllers\MessageController::class, 'create'])->name('messages.create');
    Route::get('/messages/{message}', [App\Http\Controllers\MessageController::class, 'show'])->name('messages.show');
    Route::post('/messages', [App\Http\Controllers\MessageController::class, 'store'])->name('messages.store');
    Route::post('/messages/{message}/read', [App\Http\Controllers\MessageController::class, 'markRead'])->name('messages.read');
    // Accept a job request using messages flow (transitional endpoint)
    Route::post('/messages/job_requests/{jobRequest}/accept', [App\Http\Controllers\MessageController::class, 'acceptJobRequest'])->name('messages.job_requests.accept');
    // Move message to trash for the current user
    Route::post('/messages/{message}/trash', [App\Http\Controllers\MessageController::class, 'trash'])->name('messages.trash');
    // Permanently remove a message for the current user (only if already in trash)
    Route::delete('/messages/{message}', [App\Http\Controllers\MessageController::class, 'destroy'])->name('messages.destroy');
    // lightweight user search for message compose autocomplete
    Route::get('/users/search', [App\Http\Controllers\UserController::class, 'search'])->name('users.search');
});

// Admin Routes (Adminのみアクセス可能)
// More specific admin routes that must enforce company ownership (clients, etc.) are protected separately.
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () use ($registerSalesAnalysisRoutes, $registerPortfolioRoutes) {
        // Ziggy用: 明示的にadmin.dashboardルートを追加
        Route::get('/dashboard', [App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');

        Route::get('department-work-display', [App\Http\Controllers\Admin\DepartmentWorkDisplayController::class, 'index'])->name('department_work_display.index');
        Route::post('department-work-display', [App\Http\Controllers\Admin\DepartmentWorkDisplayController::class, 'update'])->name('department_work_display.update');

        // 申請者管理（Admin / SuperAdmin）: 申請の種類のカード → ユーザーごとのスイッチ（在席ボード管理と同じ構造）
        Route::get('applicants', [App\Http\Controllers\Admin\ApplicantController::class, 'index'])->name('applicants.index');
        Route::get('applicants/{feature}', [App\Http\Controllers\Admin\ApplicantController::class, 'show'])->name('applicants.show');
        Route::post('applicants/{feature}', [App\Http\Controllers\Admin\ApplicantController::class, 'update'])->name('applicants.update');

        // 案件総覧
        Route::get('project-jobs', [App\Http\Controllers\Admin\ProjectJobController::class, 'index'])->name('project_jobs.index');
        Route::get('project-jobs/{projectJob}', [App\Http\Controllers\Admin\ProjectJobController::class, 'show'])->name('project_jobs.show');

        // CSV一括登録（リソースルートより前に配置）
        Route::get('users/csv/upload', [App\Http\Controllers\Admin\UserController::class, 'csvUpload'])->name('users.csv.upload');
        Route::post('users/csv/preview', [App\Http\Controllers\Admin\UserController::class, 'csvPreview'])->name('users.csv.preview');
        Route::post('users/csv/store', [App\Http\Controllers\Admin\UserController::class, 'csvStore'])->name('users.csv.store');
        Route::get('users/csv/sample', [App\Http\Controllers\Admin\UserController::class, 'csvSampleDownload'])->name('users.csv.sample');

        // ユーザー並び替え保存（リソースルートより前に配置）
        Route::put('users/reorder', [App\Http\Controllers\Admin\UserController::class, 'reorder'])->name('users.reorder');

        // ユーザー管理
        Route::resource('users', App\Http\Controllers\Admin\UserController::class);

        // クライアント管理（Admin用）
        Route::get('clients/csv/upload', [App\Http\Controllers\ClientController::class, 'csvUpload'])->name('clients.csv.upload');
        Route::post('clients/csv/preview', [App\Http\Controllers\ClientController::class, 'csvPreview'])->name('clients.csv.preview');
        Route::post('clients/csv/store', [App\Http\Controllers\ClientController::class, 'csvStore'])->name('clients.csv.store');
        Route::get('clients/csv/sample', [App\Http\Controllers\ClientController::class, 'csvSampleDownload'])->name('clients.csv.sample');
        Route::get('clients/json', [App\Http\Controllers\ClientController::class, 'clientsJson'])->name('clients.json');
        Route::post('clients/check-duplicate', [App\Http\Controllers\ClientController::class, 'checkDuplicate'])->name('clients.check_duplicate');
        Route::get('clients/duplicate-check', [App\Http\Controllers\ClientController::class, 'duplicateCheckPage'])->name('clients.duplicate_check');
        Route::post('clients/batch-merge', [App\Http\Controllers\ClientController::class, 'batchMerge'])->name('clients.batch_merge');
        Route::post('clients/{client}/merge', [App\Http\Controllers\ClientController::class, 'merge'])->name('clients.merge');
        Route::post('clients/{client}/dormant', [App\Http\Controllers\ClientController::class, 'dormant'])->name('clients.dormant');
        Route::post('clients/{client}/share-to-my-company', [App\Http\Controllers\ClientController::class, 'shareToMyCompany'])->name('clients.share_to_my_company');
        Route::post('clients/{client}/toggle-dept', [App\Http\Controllers\ClientController::class, 'toggleDeptAdmin'])->name('clients.toggle_dept');
        Route::post('clients/{client}/toggle-company', [App\Http\Controllers\ClientController::class, 'toggleCompany'])->name('clients.toggle_company');
        Route::resource('clients', App\Http\Controllers\ClientController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);

        // 会社管理 (会社作成/管理は SuperAdmin 側に一本化しました)
        // 会社管理: 管理者は自社の閲覧・編集のみ許可 (作成/削除はできない)
        Route::resource('companies', App\Http\Controllers\Admin\CompanyController::class)
            ->only(['index', 'show', 'edit', 'update']);

        // チーム管理
        Route::resource('teams', App\Http\Controllers\Admin\TeamController::class);
        // ユニットチーム作成 (画面と保存)
        Route::get('teams/units/create', [App\Http\Controllers\Admin\UnitController::class, 'create'])->name('teams.units.create');
        Route::post('units', [App\Http\Controllers\Admin\UnitController::class, 'store'])->name('units.store');
        // 特別チーム管理（会社横断）
        Route::resource('special-teams', App\Http\Controllers\Admin\SpecialTeamController::class)
            ->names('special_teams');
        // 管理者向け 日報一覧・閲覧 (centralized diary interactions)
        // Provide an admin-scoped diaries index route so admin links using
        // route('admin.diaries.index') resolve correctly in Ziggy.
        Route::get('diaries', [App\Http\Controllers\DiaryController::class, 'index'])->name('diaries.index');
        Route::get('diaryinteractions', [App\Http\Controllers\Diaries\DiaryInteractionController::class, 'index'])->name('diaryinteractions.index');
        Route::get('diaryinteractions/{diary}', [App\Http\Controllers\Diaries\DiaryInteractionController::class, 'show'])->name('diaryinteractions.show');
        Route::post('diaryinteractions/{diary}/mark-read', [App\Http\Controllers\Diaries\DiaryInteractionController::class, 'markRead'])->name('diaryinteractions.mark_read');
        // 日付単位で「全部既読にする」
        Route::post('diaryinteractions/mark-read-all', [App\Http\Controllers\Diaries\DiaryInteractionController::class, 'markReadAll'])->name('diaryinteractions.mark_read_all');
        // AI settings admin
        Route::get('/ai', [\App\Http\Controllers\Admin\AiSettingController::class, 'index'])->name('ai.index');
        Route::get('/ai/create', [\App\Http\Controllers\Admin\AiSettingController::class, 'create'])->name('ai.create');
        Route::post('/ai', [\App\Http\Controllers\Admin\AiSettingController::class, 'store'])->name('ai.store');
        Route::get('/ai/{id}/edit', [\App\Http\Controllers\Admin\AiSettingController::class, 'edit'])->name('ai.edit');
        Route::put('/ai/{id}', [\App\Http\Controllers\Admin\AiSettingController::class, 'update'])->name('ai.update');
        // AI presets management
        Route::get('/ai-presets', [\App\Http\Controllers\Admin\AiPresetsController::class, 'index'])->name('ai.presets.index');
        Route::post('/ai-presets', [\App\Http\Controllers\Admin\AiPresetsController::class, 'store'])->name('ai.presets.store');
        Route::put('/ai-presets/{ai_preset}', [\App\Http\Controllers\Admin\AiPresetsController::class, 'update'])->name('ai.presets.update');
        Route::delete('/ai-presets/{ai_preset}', [\App\Http\Controllers\Admin\AiPresetsController::class, 'destroy'])->name('ai.presets.destroy');
        // 勤務形態設定
        Route::get('worktypes', [App\Http\Controllers\Admin\WorktypeController::class, 'index'])->name('worktypes.index');
        Route::get('worktypes/edit', [App\Http\Controllers\Admin\WorktypeController::class, 'edit'])->name('worktypes.edit');
        Route::post('worktypes/update', [App\Http\Controllers\Admin\WorktypeController::class, 'update'])->name('worktypes.update');
        // 勤務時間管理
        Route::get('work-records', [App\Http\Controllers\WorkRecordController::class, 'index'])->name('work_records.index');

        // Admin: Workload Analyzer (company-wide)
        Route::get('workload-analyzer', [App\Http\Controllers\Leader\WorkloadAnalyzerController::class, 'index'])->name('workload_analyzer.index');
        Route::get('workload-analyzer/archive', [App\Http\Controllers\Leader\WorkloadAnalyzerController::class, 'archive'])->name('workload_analyzer.archive');
        // Read-only V3 management analysis. Static routes precede the legacy {user} route.
        Route::get('workload-analyzer/results', [App\Http\Controllers\Management\WorkloadAnalysisController::class, 'analysisPage'])->name('workload_analyzer.results');
        Route::get('workload-analyzer/details', [App\Http\Controllers\Management\WorkloadAnalysisController::class, 'detailPage'])->name('workload_analyzer.details');
        Route::get('workload-analyzer/analysis', [App\Http\Controllers\Management\WorkloadAnalysisController::class, 'analysis'])->name('workload_analyzer.analysis');
        Route::get('workload-analyzer/person-schedule', [App\Http\Controllers\Management\WorkloadAnalysisController::class, 'index'])->name('workload_analyzer.person_schedule');
        // Register static routes before the parameterized {user} route
        Route::get('workload-analyzer/category-rank', [App\Http\Controllers\Leader\WorkloadAnalyzerController::class, 'index'])->name('workload_analyzer.category_rank');
        Route::get('workload-analyzer/guide', [App\Http\Controllers\Management\WorkloadAnalysisController::class, 'guidePage'])->name('workload_analyzer.guide');
        Route::get('workload-analyzer/settings', [App\Http\Controllers\Leader\WorkloadAnalyzerController::class, 'settings'])->name('workload_analyzer.settings');
        Route::post('workload-analyzer/settings', [App\Http\Controllers\Leader\WorkloadAnalyzerController::class, 'saveSettings'])->name('workload_analyzer.settings.save');
        Route::get('workload-analyzer/{user}', [App\Http\Controllers\Leader\WorkloadAnalyzerController::class, 'show'])->name('workload_analyzer.show');

        // 代表者 Admin のみ: Admin 権限管理
        Route::middleware('representative')->group(function () {
            Route::get('admin-permissions', [App\Http\Controllers\SuperAdmin\AdminPermissionController::class, 'index'])->name('admin_permissions.index');
            Route::get('admin-permissions/{adminuser}/edit', [App\Http\Controllers\SuperAdmin\AdminPermissionController::class, 'edit'])->name('admin_permissions.edit');
            Route::put('admin-permissions/{adminuser}', [App\Http\Controllers\SuperAdmin\AdminPermissionController::class, 'update'])->name('admin_permissions.update');
        });

        // Admin: Leader 権限管理
        Route::get('leader-permissions', [App\Http\Controllers\Admin\LeaderPermissionController::class, 'index'])->name('leader_permissions.index');
        Route::get('leader-permissions/{leaderuser}/edit', [App\Http\Controllers\Admin\LeaderPermissionController::class, 'edit'])->name('leader_permissions.edit');
        Route::put('leader-permissions/{leaderuser}', [App\Http\Controllers\Admin\LeaderPermissionController::class, 'update'])->name('leader_permissions.update');

        // 会議設定（Admin用）
        Route::resource('meeting-definitions', App\Http\Controllers\Admin\MeetingDefinitionController::class)
            ->names('meeting_definitions');

        // 在席ボード管理（Admin用）
        Route::get('presence/board-settings', [App\Http\Controllers\PresenceBoardSettingsController::class, 'index'])->name('presence.board_settings');

        // 部署管理（Admin用 — SuperAdmin作成の部署も含む）
        Route::get('departments', [App\Http\Controllers\Admin\DepartmentController::class, 'index'])->name('departments.index');
        Route::post('departments', [App\Http\Controllers\Admin\DepartmentController::class, 'store'])->name('departments.store');
        Route::post('departments/{department}/area', [App\Http\Controllers\Admin\DepartmentController::class, 'updateArea'])->name('departments.area.update');
        Route::post('departments/{department}/create-team', [App\Http\Controllers\Admin\DepartmentController::class, 'createTeam'])->name('departments.create_team');
        Route::delete('departments/{department}', [App\Http\Controllers\Admin\DepartmentController::class, 'destroy'])->name('departments.destroy');
        // 部署フィールド設定
        Route::get('departments/{department}/field-config', [App\Http\Controllers\Admin\DepartmentController::class, 'fieldConfig'])->name('departments.field_config');
        Route::post('departments/{department}/field-config', [App\Http\Controllers\Admin\DepartmentController::class, 'updateFieldConfig'])->name('departments.field_config.update');

        // 日報権限チーム管理
        Route::resource('diary-teams', App\Http\Controllers\Admin\DiaryTeamController::class)
            ->names([
                'index'   => 'diary_teams.index',
                'create'  => 'diary_teams.create',
                'store'   => 'diary_teams.store',
                'edit'    => 'diary_teams.edit',
                'update'  => 'diary_teams.update',
                'destroy' => 'diary_teams.destroy',
            ])
            ->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);

        // ポートフォリオ（SB の Admin が使う。SuperAdmin も admin エリア経由。利用メンバー設定のルートは SuperAdmin のみ操作可）
        $registerPortfolioRoutes(true);
        $registerSalesAnalysisRoutes();
    });


// DiaryManager Routes (diary_team_leaders に登録されたユーザーのみ)
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'diary_manager'])
    ->prefix('diary-manager')
    ->name('diary_manager.')
    ->group(function () {
        Route::get('diaryinteractions', [App\Http\Controllers\DiaryManager\DiaryInteractionController::class, 'index'])
            ->name('diaryinteractions.index');
        Route::get('diaryinteractions/{diary}', [App\Http\Controllers\DiaryManager\DiaryInteractionController::class, 'show'])
            ->name('diaryinteractions.show');
        Route::post('diaryinteractions/{diary}/mark-read', [App\Http\Controllers\DiaryManager\DiaryInteractionController::class, 'markRead'])
            ->name('diaryinteractions.mark_read');
        Route::post('diaryinteractions/mark-read-all', [App\Http\Controllers\DiaryManager\DiaryInteractionController::class, 'markReadAll'])
            ->name('diaryinteractions.mark_read_all');
    });

// SuperAdmin Routes (SuperAdminのみアクセス可能)
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'superadmin'])
    ->prefix('superadmin')
    ->name('superadmin.')
    ->group(function () use ($registerSalesAnalysisRoutes) {
        // Ziggy用: 明示的にsuperadmin.dashboardルートを追加
        Route::get('/dashboard', [App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');

        Route::get('broad-projects/clients', [App\Http\Controllers\SuperAdmin\BroadProjectController::class, 'clients'])->name('broad_projects.clients');
        Route::get('broad-projects', [App\Http\Controllers\SuperAdmin\BroadProjectController::class, 'index'])->name('broad_projects.index');
        Route::post('broad-projects', [App\Http\Controllers\SuperAdmin\BroadProjectController::class, 'store'])->name('broad_projects.store');
        Route::put('broad-projects/{broadProject}', [App\Http\Controllers\SuperAdmin\BroadProjectController::class, 'update'])->name('broad_projects.update');
        Route::post('broad-projects/{broadProject}/move', [App\Http\Controllers\SuperAdmin\BroadProjectController::class, 'move'])->name('broad_projects.move');
        Route::put('broad-projects/{broadProject}/favorite', [App\Http\Controllers\SuperAdmin\BroadProjectController::class, 'favorite'])->name('broad_projects.favorite');
        Route::post('broad-projects/reorder', [App\Http\Controllers\SuperAdmin\BroadProjectController::class, 'reorder'])->name('broad_projects.reorder');

        // デモページ管理
        Route::prefix('demo-pages')->name('demo_pages.')->group(function () {
            Route::get('/', [\App\Http\Controllers\SuperAdmin\DemoPagesController::class, 'index'])->name('index');
            Route::get('/{demoPage}', [\App\Http\Controllers\SuperAdmin\DemoPagesController::class, 'show'])->name('show');
            Route::patch('/{demoPage}', [\App\Http\Controllers\SuperAdmin\DemoPagesController::class, 'update'])->name('update');
            Route::patch('/{demoPage}/password', [\App\Http\Controllers\SuperAdmin\DemoPagesController::class, 'updatePassword'])->name('update_password');
            Route::post('/{demoPage}/emails', [\App\Http\Controllers\SuperAdmin\DemoPagesController::class, 'storeEmail'])->name('emails.store');
            Route::delete('/{demoPage}/emails/{email}', [\App\Http\Controllers\SuperAdmin\DemoPagesController::class, 'destroyEmail'])->name('emails.destroy');
        });

        // ユーザー管理
        // existing users resource (general)
        Route::resource('users', App\Http\Controllers\SuperAdmin\UserController::class);
        Route::get('membership', [App\Http\Controllers\SuperAdmin\UserController::class, 'editMembership'])
            ->name('membership.edit');
        Route::put('membership', [App\Http\Controllers\SuperAdmin\UserController::class, 'updateMembership'])
            ->name('membership.update');
        // adminusers: superadmin が管理する "admin" ユーザー用 CRUD (単一定義)
        Route::resource('adminusers', App\Http\Controllers\SuperAdmin\AdminUserController::class);

        // CSV routes for adminusers
        Route::get('adminusers/csv/upload', [App\Http\Controllers\SuperAdmin\AdminUserController::class, 'csvUpload'])->name('adminusers.csv.upload');
        Route::post('adminusers/csv/preview', [App\Http\Controllers\SuperAdmin\AdminUserController::class, 'csvPreview'])->name('adminusers.csv.preview');
        Route::post('adminusers/csv/store', [App\Http\Controllers\SuperAdmin\AdminUserController::class, 'csvStore'])->name('adminusers.csv.store');

        // 役職称号管理
        Route::get('position-titles', [App\Http\Controllers\SuperAdmin\PositionTitleController::class, 'index'])->name('position_titles.index');
        Route::get('position-titles/edit', [App\Http\Controllers\SuperAdmin\PositionTitleController::class, 'edit'])->name('position_titles.edit');
        Route::put('position-titles', [App\Http\Controllers\SuperAdmin\PositionTitleController::class, 'update'])->name('position_titles.update');

        // Admin 権限管理
        Route::get('admin-permissions', [App\Http\Controllers\SuperAdmin\AdminPermissionController::class, 'index'])->name('admin_permissions.index');
        Route::get('admin-permissions/{adminuser}/edit', [App\Http\Controllers\SuperAdmin\AdminPermissionController::class, 'edit'])->name('admin_permissions.edit');
        Route::put('admin-permissions/{adminuser}', [App\Http\Controllers\SuperAdmin\AdminPermissionController::class, 'update'])->name('admin_permissions.update');

        // オンデマンドの表示の設定
        Route::get('ondemand-access', [App\Http\Controllers\Ondemand\AccessController::class, 'index'])->name('ondemand_access.index');

        // サンエー印刷の表示設定(見積・売上分析)
        Route::middleware('suna_superadmin_company')->group(function () {
            Route::get('suna-estimate-access', [\App\Http\Controllers\SunA\Sales\EstimateMemberController::class, 'index'])->name('suna_estimate_access.index');
            Route::put('suna-estimate-access', [\App\Http\Controllers\SunA\Sales\EstimateMemberController::class, 'update'])->name('suna_estimate_access.update');
            Route::get('suna-sales/permissions', [\App\Http\Controllers\SunA\Sales\ReportPermissionController::class, 'index'])->name('suna.sales.permissions.index');
            Route::put('suna-sales/permissions', [\App\Http\Controllers\SunA\Sales\ReportPermissionController::class, 'update'])->name('suna.sales.permissions.update');
        });

        // 売上分析 利用許可設定（SuperAdmin限定。対象はAdmin/Clerkのみ）
        Route::get('sales-analysis-permissions', [App\Http\Controllers\SuperAdmin\SalesAnalysisPermissionController::class, 'index'])->name('sales_analysis_permissions.index');
        Route::put('sales-analysis-permissions/{user}', [App\Http\Controllers\SuperAdmin\SalesAnalysisPermissionController::class, 'update'])->name('sales_analysis_permissions.update');

        // 会社管理
        Route::resource('companies', App\Http\Controllers\SuperAdmin\CompanyController::class);
        Route::post('companies/reorder', [App\Http\Controllers\SuperAdmin\CompanyController::class, 'reorder'])->name('superadmin.companies.reorder');

        // チーム管理
        Route::resource('teams', App\Http\Controllers\SuperAdmin\TeamController::class);

        // AI settings for SuperAdmin
        Route::get('/ai', [\App\Http\Controllers\SuperAdmin\AiSettingController::class, 'index'])->name('ai.index');
        Route::get('/ai/create', [\App\Http\Controllers\SuperAdmin\AiSettingController::class, 'create'])->name('ai.create');
        Route::post('/ai', [\App\Http\Controllers\SuperAdmin\AiSettingController::class, 'store'])->name('ai.store');
        Route::get('/ai/{id}/edit', [\App\Http\Controllers\SuperAdmin\AiSettingController::class, 'edit'])->name('ai.edit');
        Route::put('/ai/{id}', [\App\Http\Controllers\SuperAdmin\AiSettingController::class, 'update'])->name('ai.update');
        // AI presets management (SuperAdmin)
        Route::get('/ai-presets', [\App\Http\Controllers\SuperAdmin\AiPresetsController::class, 'index'])->name('ai.presets.index');
        Route::post('/ai-presets', [\App\Http\Controllers\SuperAdmin\AiPresetsController::class, 'store'])->name('ai.presets.store');
        Route::put('/ai-presets/{ai_preset}', [\App\Http\Controllers\SuperAdmin\AiPresetsController::class, 'update'])->name('ai.presets.update');
        Route::delete('/ai-presets/{ai_preset}', [\App\Http\Controllers\SuperAdmin\AiPresetsController::class, 'destroy'])->name('ai.presets.destroy');
        // SuperAdmin: Workload Analyzer (global)
        Route::get('workload-analyzer', [App\Http\Controllers\Leader\WorkloadAnalyzerController::class, 'index'])->name('workload_analyzer.index');
        // Read-only V3 management analysis. Static routes precede the legacy {user} route.
        Route::get('workload-analyzer/results', [App\Http\Controllers\Management\WorkloadAnalysisController::class, 'analysisPage'])->name('workload_analyzer.results');
        Route::get('workload-analyzer/details', [App\Http\Controllers\Management\WorkloadAnalysisController::class, 'detailPage'])->name('workload_analyzer.details');
        Route::get('workload-analyzer/analysis', [App\Http\Controllers\Management\WorkloadAnalysisController::class, 'analysis'])->name('workload_analyzer.analysis');
        Route::get('workload-analyzer/person-schedule', [App\Http\Controllers\Management\WorkloadAnalysisController::class, 'index'])->name('workload_analyzer.person_schedule');
        Route::get('workload-analyzer/archive', [App\Http\Controllers\Leader\WorkloadAnalyzerController::class, 'archive'])->name('workload_analyzer.archive');
        Route::get('workload-analyzer/category-rank', [App\Http\Controllers\Leader\WorkloadAnalyzerController::class, 'index'])->name('workload_analyzer.category_rank');
        Route::get('workload-analyzer/guide', [App\Http\Controllers\Management\WorkloadAnalysisController::class, 'guidePage'])->name('workload_analyzer.guide');

        // SuperAdmin: スクリプト管理
        Route::get('scripts', [App\Http\Controllers\SuperAdmin\ScriptManagementController::class, 'index'])->name('scripts.index');
        Route::post('scripts/assign', [App\Http\Controllers\SuperAdmin\ScriptManagementController::class, 'assign'])->name('scripts.assign');

        $registerSalesAnalysisRoutes();
    });



// Ziggy用: 明示的にleader.dashboardルートを追加
// Leader Routes (AdminとLeaderのみアクセス可能)
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'leader', 'deny_general'])
    ->prefix('leader')
    ->name('leader.')
    ->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');
        // クライアント管理（Leader用）
        Route::get('clients/csv/upload', [App\Http\Controllers\ClientController::class, 'csvUpload'])->name('clients.csv.upload');
        Route::post('clients/csv/preview', [App\Http\Controllers\ClientController::class, 'csvPreview'])->name('clients.csv.preview');
        Route::post('clients/csv/store', [App\Http\Controllers\ClientController::class, 'csvStore'])->name('clients.csv.store');
        Route::get('clients/csv/sample', [App\Http\Controllers\ClientController::class, 'csvSampleDownload'])->name('clients.csv.sample');
        Route::get('clients/json', [App\Http\Controllers\ClientController::class, 'clientsJson'])->name('clients.json');
        Route::post('clients/check-duplicate', [App\Http\Controllers\ClientController::class, 'checkDuplicate'])->name('clients.check_duplicate');
        Route::get('clients/duplicate-check', [App\Http\Controllers\ClientController::class, 'duplicateCheckPage'])->name('clients.duplicate_check');
        Route::post('clients/batch-merge', [App\Http\Controllers\ClientController::class, 'batchMerge'])->name('clients.batch_merge');
        Route::post('clients/{client}/merge', [App\Http\Controllers\ClientController::class, 'merge'])->name('clients.merge');
        Route::post('clients/{client}/dormant', [App\Http\Controllers\ClientController::class, 'dormant'])->name('clients.dormant');
        Route::post('clients/{client}/toggle-department', [App\Http\Controllers\ClientController::class, 'toggleDepartment'])->name('clients.toggle_department');
        Route::post('clients/{client}/share-to-my-company', [App\Http\Controllers\ClientController::class, 'shareToMyCompany'])->name('clients.share_to_my_company');
        Route::post('clients/{client}/toggle-dept', [App\Http\Controllers\ClientController::class, 'toggleDeptAdmin'])->name('clients.toggle_dept');
        Route::resource('clients', App\Http\Controllers\ClientController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
        // Leader diary interactions (leader can view diaries for departments/units they lead)
        Route::get('diaryinteractions', [App\Http\Controllers\Diaries\DiaryInteractionController::class, 'index'])->name('diaryinteractions.index');
        Route::get('diaryinteractions/{diary}', [App\Http\Controllers\Diaries\DiaryInteractionController::class, 'show'])->name('diaryinteractions.show');
        Route::post('diaryinteractions/{diary}/mark-read', [App\Http\Controllers\Diaries\DiaryInteractionController::class, 'markRead'])->name('diaryinteractions.mark_read');
        // 日付単位で「全部既読にする」(リーダー用)
        Route::post('diaryinteractions/mark-read-all', [App\Http\Controllers\Diaries\DiaryInteractionController::class, 'markReadAll'])->name('diaryinteractions.mark_read_all');
        // Leader: Workload Analyzer (show company/department/team members and analysis placeholders)
        Route::get('workload-analyzer', [App\Http\Controllers\Leader\WorkloadAnalyzerController::class, 'index'])->name('workload_analyzer.index');
        Route::get('workload-analyzer/archive', [App\Http\Controllers\Leader\WorkloadAnalyzerController::class, 'archive'])->name('workload_analyzer.archive');
        // Read-only V3 management analysis. Static routes precede the legacy {user} route.
        Route::get('workload-analyzer/results', [App\Http\Controllers\Management\WorkloadAnalysisController::class, 'analysisPage'])->name('workload_analyzer.results');
        Route::get('workload-analyzer/details', [App\Http\Controllers\Management\WorkloadAnalysisController::class, 'detailPage'])->name('workload_analyzer.details');
        Route::get('workload-analyzer/analysis', [App\Http\Controllers\Management\WorkloadAnalysisController::class, 'analysis'])->name('workload_analyzer.analysis');
        Route::get('workload-analyzer/person-schedule', [App\Http\Controllers\Management\WorkloadAnalysisController::class, 'index'])->name('workload_analyzer.person_schedule');
        // ensure static routes are registered before the parameterized {user} route
        Route::get('workload-analyzer/category-rank', [App\Http\Controllers\Leader\WorkloadAnalyzerController::class, 'index'])->name('workload_analyzer.category_rank');
        Route::get('workload-analyzer/guide', [App\Http\Controllers\Management\WorkloadAnalysisController::class, 'guidePage'])->name('workload_analyzer.guide');
        Route::get('workload-analyzer/settings', [App\Http\Controllers\Leader\WorkloadAnalyzerController::class, 'settings'])->name('workload_analyzer.settings');
        Route::post('workload-analyzer/settings', [App\Http\Controllers\Leader\WorkloadAnalyzerController::class, 'saveSettings'])->name('workload_analyzer.settings.save');
        Route::get('workload-analyzer/{user}', [App\Http\Controllers\Leader\WorkloadAnalyzerController::class, 'show'])->name('workload_analyzer.show');
        // 勤務時間管理
        Route::get('work-records', [App\Http\Controllers\WorkRecordController::class, 'index'])->name('work_records.index');

        // ユニットチーム管理（Leader用）
        Route::get('teams/create', [App\Http\Controllers\Leader\UnitController::class, 'create'])->name('teams.create');
        Route::post('teams', [App\Http\Controllers\Leader\UnitController::class, 'store'])->name('units.store');
        Route::resource('teams', App\Http\Controllers\Leader\TeamController::class)->only(['index', 'show', 'edit', 'update', 'destroy']);

        // 勤務項目設定（Leader用 prefix）
        Route::get('workload-setting', [App\Http\Controllers\WorkloadSettingController::class, 'index'])
            ->name('workload_setting.index');
        Route::get('workload-setting/edit/{type}', [App\Http\Controllers\WorkloadSettingController::class, 'edit'])
            ->name('workload_setting.edit');
        Route::post('workload-setting/{type}', [App\Http\Controllers\WorkloadSettingController::class, 'store'])
            ->name('workload_setting.store');

        // 部署フィールド設定（Leader用 — 自部署のみ）
        Route::get('department-field-config', [App\Http\Controllers\Leader\DepartmentFieldConfigController::class, 'edit'])->name('department_field_config.edit');
        Route::post('department-field-config', [App\Http\Controllers\Leader\DepartmentFieldConfigController::class, 'update'])->name('department_field_config.update');

        // 派遣・業務委託管理
        Route::get('dispatch-management', [App\Http\Controllers\Leader\DispatchManagementController::class, 'index'])->name('dispatch_management.index');
        Route::get('dispatch-management/{dispatchUser}/edit', [App\Http\Controllers\Leader\DispatchManagementController::class, 'edit'])->name('dispatch_management.edit');
        Route::put('dispatch-management/{dispatchUser}', [App\Http\Controllers\Leader\DispatchManagementController::class, 'update'])->name('dispatch_management.update');

        // 部署リーダー用ユーザー管理
        Route::get('user-management', [App\Http\Controllers\Leader\UserManagementController::class, 'index'])->name('user_management.index');
        Route::get('user-management/create', [App\Http\Controllers\Leader\UserManagementController::class, 'create'])->name('user_management.create');
        Route::post('user-management', [App\Http\Controllers\Leader\UserManagementController::class, 'store'])->name('user_management.store');
        Route::post('user-management/bulk-update', [App\Http\Controllers\Leader\UserManagementController::class, 'bulkUpdate'])->name('user_management.bulk_update');
        Route::get('user-management/{user}/edit', [App\Http\Controllers\Leader\UserManagementController::class, 'edit'])->name('user_management.edit');
        Route::put('user-management/{user}', [App\Http\Controllers\Leader\UserManagementController::class, 'update'])->name('user_management.update');

        // 全 Leader: Leader 権限管理（スコープはコントローラで制御）
        Route::get('leader-permissions', [App\Http\Controllers\Admin\LeaderPermissionController::class, 'index'])->name('leader_permissions.index');
        Route::get('leader-permissions/{leaderuser}/edit', [App\Http\Controllers\Admin\LeaderPermissionController::class, 'edit'])->name('leader_permissions.edit');
        Route::put('leader-permissions/{leaderuser}', [App\Http\Controllers\Admin\LeaderPermissionController::class, 'update'])->name('leader_permissions.update');

        // 案件総覧（部署リーダー: 部署内全案件を読み取り専用で閲覧）
        Route::get('project-jobs', [App\Http\Controllers\Leader\ProjectJobController::class, 'index'])->name('project_jobs.index');
        Route::get('project-jobs/{projectJob}', [App\Http\Controllers\Leader\ProjectJobController::class, 'show'])->name('project_jobs.show');

        // 会議設定（Leader用）
        Route::resource('meeting-definitions', App\Http\Controllers\Leader\MeetingDefinitionController::class)
            ->names('meeting_definitions');

        // 在席ボード管理（Leader用）
        Route::get('presence/board-settings', [App\Http\Controllers\PresenceBoardSettingsController::class, 'index'])->name('presence.board_settings');

        // 営業担当管理（Leader用）
        Route::get('sales-reps', [\App\Http\Controllers\Leader\SalesRepController::class, 'index'])->name('sales_reps.index');
        Route::post('sales-reps', [\App\Http\Controllers\Leader\SalesRepController::class, 'store'])->name('sales_reps.store');
        Route::post('sales-reps/bulk',    [\App\Http\Controllers\Leader\SalesRepController::class, 'bulkStore'])->name('sales_reps.bulkStore');
        Route::post('sales-reps/reorder', [\App\Http\Controllers\Leader\SalesRepController::class, 'reorder'])->name('sales_reps.reorder');
        Route::patch('sales-reps/{salesRep}', [\App\Http\Controllers\Leader\SalesRepController::class, 'update'])->name('sales_reps.update');
        Route::delete('sales-reps/{salesRep}', [\App\Http\Controllers\Leader\SalesRepController::class, 'destroy'])->name('sales_reps.destroy');

        // お知らせ管理（Leader用）
        Route::get('announcements', [App\Http\Controllers\Leader\AnnouncementController::class, 'index'])->name('announcements.index');
        Route::get('announcements/create', [App\Http\Controllers\Leader\AnnouncementController::class, 'create'])->name('announcements.create');
        Route::post('announcements', [App\Http\Controllers\Leader\AnnouncementController::class, 'store'])->name('announcements.store');
        Route::get('announcements/{announcement}', [App\Http\Controllers\Leader\AnnouncementController::class, 'show'])->name('announcements.show');
        Route::get('announcements/{announcement}/edit', [App\Http\Controllers\Leader\AnnouncementController::class, 'edit'])->name('announcements.edit');
        Route::put('announcements/{announcement}', [App\Http\Controllers\Leader\AnnouncementController::class, 'update'])->name('announcements.update');
        Route::delete('announcements/{announcement}', [App\Http\Controllers\Leader\AnnouncementController::class, 'destroy'])->name('announcements.destroy');
        Route::post('announcements/{announcement}/send', [App\Http\Controllers\Leader\AnnouncementController::class, 'send'])->name('announcements.send');
    });

// クライアント管理（Admin用）は上の admin グループに統合済み（重複削除）
// Coordinator Routes (AdminとCoordinatorのみアクセス可能)
// Clerk Routes (Clerk / Admin / SuperAdmin / 部署リーダーのみアクセス可能)
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'clerk'])
    ->prefix('clerk')
    ->name('clerk.')
    ->group(function () use ($registerSalesAnalysisRoutes, $registerTransportManageRoutes) {
        Route::get('/dashboard', [App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');

        // 申請ハブ（両社共通。交通費、サンエー印刷の総務は年末調整などの申請の種類も）
        Route::get('applications', [App\Http\Controllers\Billing\ApplicationHubController::class, 'index'])->name('applications.index');

        // 交通費（総務・経理の受理・請求済み・月次集計）。両社共通（会社ごとに絞り込み）
        Route::prefix('billing/transport')->name('billing.transport.')->group(function () use ($registerTransportManageRoutes) {
            $registerTransportManageRoutes();
            Route::get('{expense}/excel', [App\Http\Controllers\Billing\Transport\ExpenseController::class, 'exportExcel'])->name('excel');
            Route::get('{expense}/pdf', [App\Http\Controllers\Billing\Transport\ExpenseController::class, 'exportPdf'])->name('pdf');
        });

        // お知らせ管理（送信側）
        Route::get('announcements', [App\Http\Controllers\Clerk\AnnouncementController::class, 'index'])->name('announcements.index');
        Route::get('announcements/create', [App\Http\Controllers\Clerk\AnnouncementController::class, 'create'])->name('announcements.create');
        Route::post('announcements', [App\Http\Controllers\Clerk\AnnouncementController::class, 'store'])->name('announcements.store');
        Route::get('announcements/{announcement}', [App\Http\Controllers\Clerk\AnnouncementController::class, 'show'])->name('announcements.show');
        Route::get('announcements/{announcement}/edit', [App\Http\Controllers\Clerk\AnnouncementController::class, 'edit'])->name('announcements.edit');
        Route::put('announcements/{announcement}', [App\Http\Controllers\Clerk\AnnouncementController::class, 'update'])->name('announcements.update');
        Route::delete('announcements/{announcement}', [App\Http\Controllers\Clerk\AnnouncementController::class, 'destroy'])->name('announcements.destroy');
        Route::post('announcements/{announcement}/send', [App\Http\Controllers\Clerk\AnnouncementController::class, 'send'])->name('announcements.send');

        // カレンダー（会社単位で共有）
        Route::get('calendar', [App\Http\Controllers\Clerk\ClerkCalendarController::class, 'index'])->name('calendar');
        Route::get('reminders', [App\Http\Controllers\Clerk\ClerkCalendarReminderController::class, 'index'])->name('reminders.index');
        Route::get('reminders/create', [App\Http\Controllers\Clerk\ClerkCalendarReminderController::class, 'create'])->name('reminders.create');
        Route::post('reminders', [App\Http\Controllers\Clerk\ClerkCalendarReminderController::class, 'store'])->name('reminders.store');
        Route::get('reminders/{reminder}/edit', [App\Http\Controllers\Clerk\ClerkCalendarReminderController::class, 'edit'])->name('reminders.edit');
        Route::put('reminders/{reminder}', [App\Http\Controllers\Clerk\ClerkCalendarReminderController::class, 'update'])->name('reminders.update');
        Route::patch('reminders/{reminder}/active', [App\Http\Controllers\Clerk\ClerkCalendarReminderController::class, 'toggle'])->name('reminders.toggle');
        Route::delete('reminders/{reminder}', [App\Http\Controllers\Clerk\ClerkCalendarReminderController::class, 'destroy'])->name('reminders.destroy');
        Route::get('calendar/settings/schedule-rules', [App\Http\Controllers\Clerk\ClerkScheduleRuleController::class, 'index'])->name('calendar.schedule_rules.index');
        Route::get('calendar/settings/schedule-rules/create', [App\Http\Controllers\Clerk\ClerkScheduleRuleController::class, 'create'])->name('calendar.schedule_rules.create');
        Route::post('calendar/settings/schedule-rules/preview', [App\Http\Controllers\Clerk\ClerkScheduleRuleController::class, 'preview'])->name('calendar.schedule_rules.preview');
        Route::post('calendar/settings/schedule-rules', [App\Http\Controllers\Clerk\ClerkScheduleRuleController::class, 'store'])->name('calendar.schedule_rules.store');
        Route::get('calendar/settings/schedule-rules/{scheduleRule}/edit', [App\Http\Controllers\Clerk\ClerkScheduleRuleController::class, 'edit'])->name('calendar.schedule_rules.edit');
        Route::put('calendar/settings/schedule-rules/{scheduleRule}', [App\Http\Controllers\Clerk\ClerkScheduleRuleController::class, 'update'])->name('calendar.schedule_rules.update');
        Route::patch('calendar/settings/schedule-rules/{scheduleRule}/active', [App\Http\Controllers\Clerk\ClerkScheduleRuleController::class, 'toggle'])->name('calendar.schedule_rules.toggle');
        Route::delete('calendar/settings/schedule-rules/{scheduleRule}', [App\Http\Controllers\Clerk\ClerkScheduleRuleController::class, 'destroy'])->name('calendar.schedule_rules.destroy');
        Route::get('calendar/settings', [App\Http\Controllers\Clerk\ClerkCalendarHolidayController::class, 'settings'])->name('calendar.settings');
        Route::get('calendar/settings/holidays', [App\Http\Controllers\Clerk\ClerkCalendarHolidayController::class, 'index'])->name('calendar.holidays.index');
        Route::post('calendar/settings/holidays', [App\Http\Controllers\Clerk\ClerkCalendarHolidayController::class, 'store'])->name('calendar.holidays.store');
        Route::put('calendar/settings/holidays/{holiday}', [App\Http\Controllers\Clerk\ClerkCalendarHolidayController::class, 'update'])->name('calendar.holidays.update');
        Route::delete('calendar/settings/holidays/{holiday}', [App\Http\Controllers\Clerk\ClerkCalendarHolidayController::class, 'destroy'])->name('calendar.holidays.destroy');
        Route::get('calendar/holidays', [App\Http\Controllers\Clerk\ClerkCalendarHolidayController::class, 'data'])->name('calendar.holidays.data');
        Route::get('calendar/events', [App\Http\Controllers\Clerk\ClerkEventController::class, 'index'])->name('calendar.events.index');
        Route::post('calendar/events', [App\Http\Controllers\Clerk\ClerkEventController::class, 'store'])->name('calendar.events.store');
        Route::get('calendar/events/csv-export', [App\Http\Controllers\Clerk\ClerkEventController::class, 'csvExport'])->name('calendar.events.csv_export');
        Route::post('calendar/events/csv-import', [App\Http\Controllers\Clerk\ClerkEventController::class, 'csvImport'])->name('calendar.events.csv_import');
        Route::put('calendar/events/{event}', [App\Http\Controllers\Clerk\ClerkEventController::class, 'update'])->name('calendar.events.update');
        Route::delete('calendar/events/{event}', [App\Http\Controllers\Clerk\ClerkEventController::class, 'destroy'])->name('calendar.events.destroy');
        Route::get('calendar/week-posts', [App\Http\Controllers\Clerk\ClerkWeekPostController::class, 'index'])->name('calendar.week_posts.index');
        Route::post('calendar/week-posts', [App\Http\Controllers\Clerk\ClerkWeekPostController::class, 'store'])->name('calendar.week_posts.store');
        Route::delete('calendar/week-posts/{post}', [App\Http\Controllers\Clerk\ClerkWeekPostController::class, 'destroy'])->name('calendar.week_posts.destroy');
        Route::patch('calendar/events/{event}/complete', [App\Http\Controllers\Clerk\ClerkEventController::class, 'complete'])->name('calendar.events.complete');
        Route::get('calendar/colors', [App\Http\Controllers\Clerk\ClerkCalendarColorController::class, 'index'])->name('calendar.colors.index');
        Route::patch('calendar/colors/{colorKey}', [App\Http\Controllers\Clerk\ClerkCalendarColorController::class, 'update'])->name('calendar.colors.update');
        Route::post('calendar/colors/reorder', [App\Http\Controllers\Clerk\ClerkCalendarColorController::class, 'reorder'])->name('calendar.colors.reorder');

        $registerSalesAnalysisRoutes();
    });

// お知らせ受信（全認証ユーザー）
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])
    ->prefix('announcements')
    ->name('announcements.')
    ->group(function () {
        Route::get('/', [App\Http\Controllers\AnnouncementController::class, 'index'])->name('index');
        Route::get('/{recipient}', [App\Http\Controllers\AnnouncementController::class, 'show'])->name('show');
    });

// ジョブ通知（全認証ユーザー）
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])
    ->prefix('job-notifications')
    ->name('job-notifications.')
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\JobNotificationController::class, 'index'])->name('index');
        Route::post('/{jobNotification}/read', [\App\Http\Controllers\JobNotificationController::class, 'markRead'])->name('markRead');
        Route::get('/{jobNotification}', [\App\Http\Controllers\JobNotificationController::class, 'show'])->name('show');
    });

Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'coordinator', 'deny_general'])
    ->prefix('coordinator')
    ->name('coordinator.')
    ->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');

        // MGinbon（銀本制作進行管理）
        Route::get('/mginbon', [App\Http\Controllers\Coordinator\MGinbonLedgerController::class, 'index'])
            ->name('mginbon.index');
        Route::get('/mginbon/aggregations', [App\Http\Controllers\Coordinator\MGinbonAggregationController::class, 'index'])
            ->name('mginbon.aggregations.index');
        Route::post('/mginbon/search/preview-count', [App\Http\Controllers\Coordinator\MGinbonSearchController::class, 'previewCount'])
            ->middleware('throttle:30,1')->name('mginbon.search.preview_count');
        Route::get('/mginbon/filename-bulk/options', [App\Http\Controllers\Coordinator\MGinbonFilenameBulkController::class, 'options'])
            ->name('mginbon.filename_bulk.options');
        Route::post('/mginbon/filename-bulk/preview', [App\Http\Controllers\Coordinator\MGinbonFilenameBulkController::class, 'preview'])
            ->middleware('throttle:30,1')->name('mginbon.filename_bulk.preview');
        Route::post('/mginbon/filename-bulk', [App\Http\Controllers\Coordinator\MGinbonFilenameBulkController::class, 'store'])
            ->middleware('throttle:10,1')->name('mginbon.filename_bulk.store');
        Route::get('/mginbon/saved-searches', [App\Http\Controllers\Coordinator\MGinbonSavedSearchController::class, 'index'])->name('mginbon.saved_searches.index');
        Route::post('/mginbon/saved-searches', [App\Http\Controllers\Coordinator\MGinbonSavedSearchController::class, 'store'])->name('mginbon.saved_searches.store');
        Route::patch('/mginbon/saved-searches/{savedSearch}', [App\Http\Controllers\Coordinator\MGinbonSavedSearchController::class, 'update'])->name('mginbon.saved_searches.update');
        Route::delete('/mginbon/saved-searches/{savedSearch}', [App\Http\Controllers\Coordinator\MGinbonSavedSearchController::class, 'destroy'])->name('mginbon.saved_searches.destroy');
        Route::get('/mginbon/search-histories', [App\Http\Controllers\Coordinator\MGinbonSearchHistoryController::class, 'index'])->name('mginbon.search_histories.index');
        Route::post('/mginbon/search-histories', [App\Http\Controllers\Coordinator\MGinbonSearchHistoryController::class, 'store'])->name('mginbon.search_histories.store');
        Route::delete('/mginbon/search-histories', [App\Http\Controllers\Coordinator\MGinbonSearchHistoryController::class, 'clear'])->name('mginbon.search_histories.clear');
        Route::get('/mginbon/export.csv', App\Http\Controllers\Coordinator\MGinbonCsvExportController::class)
            ->name('mginbon.export.csv');
        Route::get('/mginbon/annual-import', [App\Http\Controllers\Coordinator\MGinbonAnnualImportController::class, 'create'])
            ->name('mginbon.annual_import.create');
        Route::post('/mginbon/annual-import/preview', [App\Http\Controllers\Coordinator\MGinbonAnnualImportController::class, 'preview'])
            ->name('mginbon.annual_import.preview');
        Route::post('/mginbon/annual-import', [App\Http\Controllers\Coordinator\MGinbonAnnualImportController::class, 'store'])
            ->name('mginbon.annual_import.store');
        Route::get('/mginbon/value-masters', [App\Http\Controllers\Coordinator\MGinbonValueMasterController::class, 'index'])
            ->name('mginbon.value_masters.index');
        Route::post('/mginbon/value-masters/items', [App\Http\Controllers\Coordinator\MGinbonValueMasterController::class, 'store'])
            ->name('mginbon.value_masters.items.store');
        Route::patch('/mginbon/value-masters/items/{item}', [App\Http\Controllers\Coordinator\MGinbonValueMasterController::class, 'update'])
            ->name('mginbon.value_masters.items.update');
        Route::delete('/mginbon/value-masters/items/{item}', [App\Http\Controllers\Coordinator\MGinbonValueMasterController::class, 'destroy'])
            ->name('mginbon.value_masters.items.destroy');
        Route::post('/mginbon/value-masters/{valueList}/reorder', [App\Http\Controllers\Coordinator\MGinbonValueMasterController::class, 'reorder'])
            ->name('mginbon.value_masters.reorder');
        Route::post('/mginbon/value-masters/copy', [App\Http\Controllers\Coordinator\MGinbonValueMasterController::class, 'copy'])
            ->name('mginbon.value_masters.copy');
        Route::get('/mginbon/reports/text-input', [App\Http\Controllers\Coordinator\MGinbonReportController::class, 'textInput'])
            ->name('mginbon.reports.text_input');
        Route::put('/mginbon/projects/{project}/project-link', [App\Http\Controllers\Coordinator\MGinbonProjectLinkController::class, 'update'])
            ->name('mginbon.projects.project_link');
        Route::post('/mginbon/projects/{project}/project-link/create', [App\Http\Controllers\Coordinator\MGinbonProjectLinkController::class, 'create'])
            ->name('mginbon.projects.project_link.create');
        Route::get('/mginbon/items/{item}', [App\Http\Controllers\Coordinator\MGinbonItemController::class, 'show'])
            ->name('mginbon.items.show');
        Route::put('/mginbon/items/{item}', [App\Http\Controllers\Coordinator\MGinbonItemController::class, 'update'])
            ->name('mginbon.items.update');
        Route::patch('/mginbon/items/{item}/intake-check', [App\Http\Controllers\Coordinator\MGinbonItemController::class, 'updateIntakeCheck'])
            ->name('mginbon.items.intake_check.update');
        Route::patch('/mginbon/items/{item}/date-cell', [App\Http\Controllers\Coordinator\MGinbonCellController::class, 'updateDate'])
            ->name('mginbon.items.date_cell.update');
        Route::patch('/mginbon/items/{item}/page-count', [App\Http\Controllers\Coordinator\MGinbonCellController::class, 'updatePageCount'])
            ->name('mginbon.items.page_count.update');
        Route::post('/mginbon/items/{item}/assign-stage', [App\Http\Controllers\Coordinator\MGinbonWorkPackageController::class, 'store'])
            ->name('mginbon.items.assign_stage');
        Route::get('/mginbon/actor-mappings', [App\Http\Controllers\Coordinator\MGinbonActorMappingController::class, 'index'])
            ->name('mginbon.actor_mappings.index');
        Route::put('/mginbon/actor-mappings', [App\Http\Controllers\Coordinator\MGinbonActorMappingController::class, 'update'])
            ->name('mginbon.actor_mappings.update');
        Route::get('/mginbon/import-preview', [App\Http\Controllers\Coordinator\MGinbonImportPreviewController::class, 'index'])
            ->name('mginbon.import_preview');

        // 外注先管理
        Route::post('subcontractors/check-duplicate', [App\Http\Controllers\Coordinator\SubcontractorController::class, 'checkDuplicate'])->name('subcontractors.check_duplicate');
        Route::resource('subcontractors', App\Http\Controllers\Coordinator\SubcontractorController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);

        // クライアント管理（Coordinator用）
        Route::get('clients/csv/upload', [App\Http\Controllers\ClientController::class, 'csvUpload'])->name('clients.csv.upload');
        Route::post('clients/csv/preview', [App\Http\Controllers\ClientController::class, 'csvPreview'])->name('clients.csv.preview');
        Route::post('clients/csv/store', [App\Http\Controllers\ClientController::class, 'csvStore'])->name('clients.csv.store');
        Route::get('clients/csv/sample', [App\Http\Controllers\ClientController::class, 'csvSampleDownload'])->name('clients.csv.sample');
        // クライアント検索JSON（案件作成モーダル用・統合先選択用）
        Route::get('clients/json', [App\Http\Controllers\ClientController::class, 'clientsJson'])->name('clients.json');
        Route::post('clients/check-duplicate', [App\Http\Controllers\ClientController::class, 'checkDuplicate'])->name('clients.check_duplicate');
        Route::get('clients/duplicate-check', [App\Http\Controllers\ClientController::class, 'duplicateCheckPage'])->name('clients.duplicate_check');
        Route::post('clients/batch-merge', [App\Http\Controllers\ClientController::class, 'batchMerge'])->name('clients.batch_merge');
        Route::get('clients/{client}/last-job-config', [App\Http\Controllers\ClientController::class, 'lastJobConfig'])->name('clients.last_job_config');
        Route::post('clients/{client}/merge', [App\Http\Controllers\ClientController::class, 'merge'])->name('clients.merge');
        Route::post('clients/{client}/dormant', [App\Http\Controllers\ClientController::class, 'dormant'])->name('clients.dormant');
        Route::post('clients/{client}/toggle-department', [App\Http\Controllers\ClientController::class, 'toggleDepartment'])->name('clients.toggle_department');
        Route::post('clients/{client}/share-to-my-company', [App\Http\Controllers\ClientController::class, 'shareToMyCompany'])->name('clients.share_to_my_company');
        Route::post('clients/{client}/toggle-dept', [App\Http\Controllers\ClientController::class, 'toggleDeptAdmin'])->name('clients.toggle_dept');
        Route::resource('clients', App\Http\Controllers\ClientController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);

        // Project_job CRUD
        Route::get('project_jobs', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'index'])->name('project_jobs.index');
        Route::get('project_jobs/create', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'create'])->name('project_jobs.create');
        // 案件 CSV 一括登録（静的パスなので {projectJob} より前に定義）
        Route::get('project-jobs/csv/sample', [\App\Http\Controllers\Coordinator\ProjectJobCsvController::class, 'downloadSample'])->name('project_jobs.csv.sample');
        Route::post('project-jobs/csv/analyze', [\App\Http\Controllers\Coordinator\ProjectJobCsvController::class, 'analyzeCsv'])->name('project_jobs.csv.analyze');
        Route::post('project-jobs/csv/import', [\App\Http\Controllers\Coordinator\ProjectJobCsvController::class, 'importCsv'])->name('project_jobs.csv.import');
        Route::post('project-jobs/csv/client-create', [\App\Http\Controllers\Coordinator\ProjectJobCsvController::class, 'apiClientCreate'])->name('project_jobs.csv.client_create');
        // 案件一括作成（静的パスなので {projectJob} より前に定義）
        Route::get('project-jobs/bulk-create', [App\Http\Controllers\Coordinator\BulkProjectJobController::class, 'index'])->name('project_jobs.bulk_create.index');
        Route::get('project-jobs/bulk-create/sample', [App\Http\Controllers\Coordinator\BulkProjectJobController::class, 'downloadSample'])->name('project_jobs.bulk_create.sample');
        Route::post('project-jobs/bulk-create/preview', [App\Http\Controllers\Coordinator\BulkProjectJobController::class, 'preview'])->name('project_jobs.bulk_create.preview');
        Route::post('project-jobs/bulk-create/store', [App\Http\Controllers\Coordinator\BulkProjectJobController::class, 'store'])->name('project_jobs.bulk_create.store');
        // テンプレートから案件1件作成
        Route::post('project-jobs/from-template', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'storeFromTemplate'])->name('project_jobs.store_from_template');
        // 案件テンプレートCRUD（静的パスなので {projectJob} より前に定義）
        Route::get('project-job-templates', [App\Http\Controllers\Coordinator\ProjectJobTemplateController::class, 'index'])->name('project_job_templates.index');
        Route::post('project-job-templates', [App\Http\Controllers\Coordinator\ProjectJobTemplateController::class, 'store'])->name('project_job_templates.store');
        Route::put('project-job-templates/{template}', [App\Http\Controllers\Coordinator\ProjectJobTemplateController::class, 'update'])->name('project_job_templates.update');
        Route::delete('project-job-templates/{template}', [App\Http\Controllers\Coordinator\ProjectJobTemplateController::class, 'destroy'])->name('project_job_templates.destroy');
        // Static assignment routes must come before {projectJob} parameterized routes
        Route::get('project_jobs/past-assignments', [App\Http\Controllers\Coordinator\ProjectJobAssignmentsController::class, 'pastData'])->name('project_jobs.past_assignments');
        Route::get('project_jobs/assignment-select', [App\Http\Controllers\Coordinator\ProjectJobAssignmentsController::class, 'selectProject'])->name('project_jobs.assignment_select');
        Route::get('project_jobs/calendar', [App\Http\Controllers\Coordinator\ProjectJobsCalendarController::class, 'index'])->name('project_jobs.calendar');
        Route::post('project_jobs/check-duplicate', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'checkDuplicate'])->name('project_jobs.check_duplicate');
        Route::post('project_jobs/ocr/analyze', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'analyzeOcr'])->name('project_jobs.ocr.analyze');
        Route::post('project_jobs', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'store'])->name('project_jobs.store');
        Route::post('project_jobs/{projectJob}/complete', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'complete'])->name('project_jobs.complete');
        Route::post('project_jobs/{projectJob}/uncomplete', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'uncomplete'])->name('project_jobs.uncomplete');
        Route::post('project_jobs/{projectJob}/favorite', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'toggleFavorite'])->name('project_jobs.favorite');
        Route::get('project_jobs/{projectJob}/proof-reservations', [\App\Http\Controllers\ProofCoordinator\ProofReservationController::class, 'sent'])->name('proof_reservations.sent');
        Route::post('project_jobs/{projectJob}/proof-reservations/check-duplicate', [\App\Http\Controllers\ProofCoordinator\ProofReservationController::class, 'checkDuplicate'])->name('proof_reservations.check_duplicate');
        Route::post('project_jobs/{projectJob}/proof-reservations', [\App\Http\Controllers\ProofCoordinator\ProofReservationController::class, 'store'])->name('proof_reservations.store');
        Route::post('project_jobs/{projectJob}/clone', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'clone'])->name('project_jobs.clone');
        Route::post('project_jobs/{projectJob}/share', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'share'])->name('project_jobs.share');
        Route::post('project_jobs/{projectJob}/image', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'storeImage'])->name('project_jobs.image.store');
        Route::delete('project_jobs/{projectJob}/image', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'deleteImage'])->name('project_jobs.image.destroy');
        Route::patch('project_jobs/{projectJob}/ocr-apply', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'applyOcrResult'])->name('project_jobs.ocr.apply');
        // メンバー予定表（静的サブパスなので {projectJob} の前に定義）
        Route::get('project_jobs/{projectJob}/member-schedule', [App\Http\Controllers\Coordinator\ProjectJobMemberScheduleController::class, 'index'])->name('project_jobs.member_schedule');
        Route::get('project_jobs/{projectJob}/member-schedule/data', [App\Http\Controllers\Coordinator\ProjectJobMemberScheduleController::class, 'data'])->name('project_jobs.member_schedule.data');
        Route::get('project_jobs/{projectJob}/subcontractors', [App\Http\Controllers\Coordinator\ProjectJobSubcontractorController::class, 'edit'])->name('project_jobs.subcontractors.edit');
        Route::put('project_jobs/{projectJob}/subcontractors', [App\Http\Controllers\Coordinator\ProjectJobSubcontractorController::class, 'update'])->name('project_jobs.subcontractors.update');
        Route::get('project_jobs/{projectJob}', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'show'])->name('project_jobs.show');
        Route::get('project_jobs/{projectJob}/edit', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'edit'])->name('project_jobs.edit');
        Route::put('project_jobs/{projectJob}', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'update'])->name('project_jobs.update');
        Route::delete('project_jobs/{projectJob}', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'destroy'])->name('project_jobs.destroy');
        // Project job assignment (JobAssign)
        Route::get('project_jobs/{projectJob}/assignments',[App\Http\Controllers\Coordinator\ProjectJobAssignmentsController::class, 'index'])->name('project_jobs.assignments.index');
        Route::get('project_jobs/{projectJob}/assignments/create', [App\Http\Controllers\Coordinator\ProjectJobAssignmentsController::class, 'create'])->name('project_jobs.assignments.create');
        // 複合ジョブ作成（static routeは {assignment} より前に定義する）
        Route::get('project_jobs/{projectJob}/assignments/composite/create', [App\Http\Controllers\Coordinator\CompositeJobAssignmentController::class, 'create'])->name('project_jobs.assignments.composite.create');
        Route::post('project_jobs/{projectJob}/assignments/composite', [App\Http\Controllers\Coordinator\CompositeJobAssignmentController::class, 'store'])->name('project_jobs.assignments.composite.store');
        Route::get('project_jobs/{projectJob}/assignments/{assignment}/edit', [App\Http\Controllers\Coordinator\ProjectJobAssignmentsController::class, 'edit'])->name('project_jobs.assignments.edit');
        // Show (read-only) view for a single assignment
        Route::get('project_jobs/{projectJob}/assignments/{assignment}', [App\Http\Controllers\Coordinator\ProjectJobAssignmentsController::class, 'show'])->name('project_jobs.assignments.show');
        Route::post('project_jobs/{projectJob}/assignments', [App\Http\Controllers\Coordinator\ProjectJobAssignmentsController::class, 'store'])->name('project_jobs.assignments.store');
        Route::put('project_jobs/{projectJob}/assignments/{assignment}', [App\Http\Controllers\Coordinator\ProjectJobAssignmentsController::class, 'update'])->name('project_jobs.assignments.update');
        Route::delete('project_jobs/{projectJob}/assignments/{assignment}', [App\Http\Controllers\Coordinator\ProjectJobAssignmentsController::class, 'destroy'])->name('project_jobs.assignments.destroy');

        Route::get(
            'project_jobs/{projectJob}/schedule',
            [App\Http\Controllers\Coordinator\ProjectJobController::class, 'schedule']
        )
            ->name('project_jobs.schedule');

        // PoC: ProjectSchedules (Gantt)
        Route::get('project_schedules', [App\Http\Controllers\Coordinator\ProjectSchedulesController::class, 'index'])->name('project_schedules.index');
        Route::get('project_schedules/create', [App\Http\Controllers\Coordinator\ProjectSchedulesController::class, 'create'])->name('project_schedules.create');
        Route::post('project_schedules', [App\Http\Controllers\Coordinator\ProjectSchedulesController::class, 'store'])->name('project_schedules.store');
        Route::patch('project_schedules/{project_schedule}', [App\Http\Controllers\Coordinator\ProjectSchedulesController::class, 'update'])->name('project_schedules.update');
        Route::delete('project_schedules/{project_schedule}', [App\Http\Controllers\Coordinator\ProjectSchedulesController::class, 'destroy'])->name('project_schedules.destroy');
        Route::patch('project_schedules/{project_schedule}/uncomplete', [App\Http\Controllers\Coordinator\ProjectSchedulesController::class, 'uncomplete'])->name('project_schedules.uncomplete');
        Route::post('project_schedules/bulk_update', [App\Http\Controllers\Coordinator\ProjectSchedulesController::class, 'bulkUpdate'])->name('project_schedules.bulk_update');
        Route::get('project_schedules/csv_export', [App\Http\Controllers\Coordinator\ProjectSchedulesController::class, 'csvExport'])->name('project_schedules.csv_export');
        Route::post('project_schedules/csv_import', [App\Http\Controllers\Coordinator\ProjectSchedulesController::class, 'csvImport'])->name('project_schedules.csv_import');

        // Calendar PoC for ProjectSchedules
        Route::get('project_schedules/calendar', [App\Http\Controllers\Coordinator\ProjectSchedulesCalendarController::class, 'index'])->name('project_schedules.calendar');
        Route::patch('project_schedules/{project_schedule}/calendar', [App\Http\Controllers\Coordinator\ProjectSchedulesCalendarController::class, 'update'])->name('project_schedules.calendar.update');

        // ProjectSchedule comments (memos) - minimal PoC routes
        Route::get('project_schedules/{project_schedule}/comments/create', [App\Http\Controllers\Coordinator\ProjectScheduleCommentsController::class, 'create'])->name('project_schedule_comments.create');
        Route::post('project_schedules/{project_schedule}/comments', [App\Http\Controllers\Coordinator\ProjectScheduleCommentsController::class, 'store'])->name('project_schedule_comments.store');
        Route::match(['put', 'patch'], 'project_schedules/comments/{comment}', [App\Http\Controllers\Coordinator\ProjectScheduleCommentsController::class, 'update'])->name('project_schedule_comments.update');
        Route::get('project_schedules/comments/{comment}', [App\Http\Controllers\Coordinator\ProjectScheduleCommentsController::class, 'show'])->name('project_schedule_comments.show');

        // Project-level memos (date-based notes) - new resource
        Route::get('project_memos', [App\Http\Controllers\Coordinator\ProjectMemosController::class, 'index'])->name('project_memos.index');
        Route::post('project_memos', [App\Http\Controllers\Coordinator\ProjectMemosController::class, 'store'])->name('project_memos.store');
        Route::match(['put', 'patch'], 'project_memos/{memo}', [App\Http\Controllers\Coordinator\ProjectMemosController::class, 'update'])->name('project_memos.update');
        Route::get('project_memos/{memo}', [App\Http\Controllers\Coordinator\ProjectMemosController::class, 'show'])->name('project_memos.show');
        Route::delete('project_memos/{memo}', [App\Http\Controllers\Coordinator\ProjectMemosController::class, 'destroy'])->name('project_memos.destroy');

        // 週間プランナー掲示板（週別投稿）
        Route::get('project_jobs/{projectJob}/week-posts', [App\Http\Controllers\Coordinator\ProjectScheduleWeekPostController::class, 'index'])->name('project_jobs.week_posts.index');
        Route::post('project_jobs/{projectJob}/week-posts', [App\Http\Controllers\Coordinator\ProjectScheduleWeekPostController::class, 'store'])->name('project_jobs.week_posts.store');

        // 連携設定（G-01）: 進行表ごとの連携設定 CRUD
        Route::get('progress-sheets/{sheet}/link-settings', [App\Http\Controllers\Coordinator\ProgressSheetItemController::class, 'index'])->name('progress_sheets.link_settings.index');
        Route::post('progress-sheets/{sheet}/link-settings', [App\Http\Controllers\Coordinator\ProgressSheetItemController::class, 'store'])->name('progress_sheets.link_settings.store');
        Route::put('progress-sheets/{sheet}/link-settings/{item}', [App\Http\Controllers\Coordinator\ProgressSheetItemController::class, 'update'])->name('progress_sheets.link_settings.update');
        Route::delete('progress-sheets/{sheet}/link-settings/{item}', [App\Http\Controllers\Coordinator\ProgressSheetItemController::class, 'destroy'])->name('progress_sheets.link_settings.destroy');
        Route::get('progress-sheets/{sheet}/link-settings/propose', [App\Http\Controllers\Coordinator\ProgressSheetItemController::class, 'propose'])->name('progress_sheets.link_settings.propose');
        Route::post('progress-sheets/{sheet}/link-settings/import', [App\Http\Controllers\Coordinator\ProgressSheetItemController::class, 'importFromSheet'])->name('progress_sheets.link_settings.import');
        Route::post('progress-sheets/{sheet}/link-settings/recalculate', [App\Http\Controllers\Coordinator\ProgressSheetItemController::class, 'recalculate'])->name('progress_sheets.link_settings.recalculate');
        // 連携設定（G-01）: カレンダー用・案件単位で calendar_linked 項目を返す
        Route::get('project_jobs/{projectJob}/link-settings', [App\Http\Controllers\Coordinator\ProgressSheetItemController::class, 'indexForCalendar'])->name('project_jobs.link_settings.index');

        // Project_team_members リソースルート
        Route::resource('project_team_members', App\Http\Controllers\Coordinator\ProjectTeamMembersController::class)->names([
            'create' => 'project_team_members.create',
            'store' => 'project_team_members.store',
            'show' => 'project_team_members.show',
            'edit' => 'project_team_members.edit',
            'update' => 'project_team_members.update',
            'destroy' => 'project_team_members.destroy',
        ]);

        // Coordinator Work Items (Workflows / tasks)
        // (work-items routes removed - lookups are provided by assignment controllers)
        // JobBox (job-assignment related messages)
        Route::get('project_jobs/{projectJob}/jobbox', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'index'])->name('project_jobs.jobbox.index');
        Route::get('project_jobs/{projectJob}/jobbox/{message}', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'show'])->name('project_jobs.jobbox.show');
        Route::get('project_jobs/{projectJob}/jobbox/{message}/edit', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'edit'])->name('project_jobs.jobbox.edit');
        Route::put('project_jobs/{projectJob}/jobbox/{message}', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'update'])->name('project_jobs.jobbox.update');
        Route::post('project_jobs/{projectJob}/jobbox', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'store'])->name('project_jobs.jobbox.store');
        Route::delete('project_jobs/{projectJob}/jobbox/{message}', [\App\Http\Controllers\ProjectJobs\JobBoxController::class, 'destroy'])->name('project_jobs.jobbox.destroy');
        // Project job analysis (ジョブ分析)
        Route::get('project_jobs/{projectJob}/analysis', [App\Http\Controllers\Coordinator\ProjectJobController::class, 'analysis'])->name('project_jobs.analysis');

        // ── 進行管理テンプレート ────────────────────────────────────
        Route::get('progress-templates', [App\Http\Controllers\Coordinator\ProgressTemplateController::class, 'index'])->name('progress_templates.index');
        Route::get('progress-templates/create', [App\Http\Controllers\Coordinator\ProgressTemplateController::class, 'create'])->name('progress_templates.create');
        Route::post('progress-templates', [App\Http\Controllers\Coordinator\ProgressTemplateController::class, 'store'])->name('progress_templates.store');
        Route::get('progress-templates/{template}', [App\Http\Controllers\Coordinator\ProgressTemplateController::class, 'show'])->name('progress_templates.show');
        Route::get('progress-templates/{template}/edit', [App\Http\Controllers\Coordinator\ProgressTemplateController::class, 'edit'])->name('progress_templates.edit');
        Route::put('progress-templates/{template}', [App\Http\Controllers\Coordinator\ProgressTemplateController::class, 'update'])->name('progress_templates.update');
        Route::delete('progress-templates/{template}', [App\Http\Controllers\Coordinator\ProgressTemplateController::class, 'destroy'])->name('progress_templates.destroy');

        // ── 管理シートテンプレート ────────────────────────────────
        Route::get('management-templates', [App\Http\Controllers\Coordinator\ManagementTemplateController::class, 'index'])->name('management_templates.index');
        Route::get('management-templates/create', [App\Http\Controllers\Coordinator\ManagementTemplateController::class, 'create'])->name('management_templates.create');
        Route::post('management-templates', [App\Http\Controllers\Coordinator\ManagementTemplateController::class, 'store'])->name('management_templates.store');
        Route::get('management-templates/{template}/edit', [App\Http\Controllers\Coordinator\ManagementTemplateController::class, 'edit'])->name('management_templates.edit');
        Route::put('management-templates/{template}', [App\Http\Controllers\Coordinator\ManagementTemplateController::class, 'update'])->name('management_templates.update');
        Route::delete('management-templates/{template}', [App\Http\Controllers\Coordinator\ManagementTemplateController::class, 'destroy'])->name('management_templates.destroy');

        // ── 進行管理シート ────────────────────────────────────────
        Route::post('project_jobs/{projectJob}/progress-sheets', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'store'])->name('project_jobs.progress_sheets.store');
        Route::put('project_jobs/{projectJob}/progress-sheets/reorder', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'reorderSheets'])->name('project_jobs.progress_sheets.reorder');
        Route::get('progress-sheets/{sheet}', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'show'])->name('progress_sheets.show');
        Route::put('progress-sheets/{sheet}', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'update'])->name('progress_sheets.update');
        Route::delete('progress-sheets/{sheet}', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'destroy'])->name('progress_sheets.destroy');
        Route::post('progress-sheets/{sheet}/register-template', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'registerAsTemplate'])->name('progress_sheets.register_template');

        // ── 行管理 ────────────────────────────────────────────────
        Route::post('progress-sheets/{sheet}/rows', [App\Http\Controllers\Coordinator\ProgressRowController::class, 'store'])->name('progress_sheets.rows.store');
        Route::put('progress-sheets/{sheet}/rows/{row}', [App\Http\Controllers\Coordinator\ProgressRowController::class, 'update'])->name('progress_sheets.rows.update');
        Route::delete('progress-sheets/{sheet}/rows/{row}', [App\Http\Controllers\Coordinator\ProgressRowController::class, 'destroy'])->name('progress_sheets.rows.destroy');
        Route::post('progress-sheets/{sheet}/rows/import', [App\Http\Controllers\Coordinator\ProgressRowController::class, 'import'])->name('progress_sheets.rows.import');
        Route::post('progress-sheets/{sheet}/rows/{row}/make-group', [App\Http\Controllers\Coordinator\ProgressRowController::class, 'makeGroup'])->name('progress_sheets.rows.make_group');
        Route::post('progress-sheets/{sheet}/rows/{row}/duplicate', [App\Http\Controllers\Coordinator\ProgressRowController::class, 'duplicate'])->name('progress_sheets.rows.duplicate');
        Route::put('progress-sheets/{sheet}/rows-reorder', [App\Http\Controllers\Coordinator\ProgressRowController::class, 'reorder'])->name('progress_sheets.rows.reorder');

        // ── セル一括更新 ──────────────────────────────────────────
        Route::put('progress-sheets/{sheet}/cells', [App\Http\Controllers\Coordinator\ProgressCellController::class, 'bulkUpdate'])->name('progress_sheets.cells.update');
        Route::post('progress-sheets/{sheet}/cells/link-job', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'linkJob'])->name('progress_sheets.cells.link_job');
        Route::delete('progress-sheets/{sheet}/cells/unlink-job', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'unlinkJob'])->name('progress_sheets.cells.unlink_job');

        // ── アサインメント完了管理（管理者用）─────────────────────
        Route::post('progress-sheets/assignments/{assignment}/complete', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'completeAssignment'])->name('progress_sheets.assignments.complete');
        Route::post('progress-sheets/assignments/{assignment}/uncomplete', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'uncompleteAssignment'])->name('progress_sheets.assignments.uncomplete');
        Route::post('progress-sheets/assignments/{assignment}/proof-complete', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'proofDirectComplete'])->name('progress_sheets.assignments.proof_complete');
        // ── V2 セル操作 ───────────────────────────────────────────
        Route::post('progress-cells/{cell}/complete', [App\Http\Controllers\Coordinator\ProgressCellController::class, 'complete'])->name('progress_cells.complete');
        Route::patch('progress-cells/{cell}/deadline', [App\Http\Controllers\Coordinator\ProgressCellController::class, 'deadline'])->name('progress_cells.deadline');
        Route::patch('progress-cells/{cell}/note', [App\Http\Controllers\Coordinator\ProgressCellController::class, 'note'])->name('progress_cells.note');
        Route::post('progress-sheets/{sheet}/cell-skip', [App\Http\Controllers\Coordinator\ProgressCellController::class, 'skipByPosition'])->name('progress_sheets.cell_skip');
        Route::post('progress-sheets/{sheet}/cell-note', [App\Http\Controllers\Coordinator\ProgressCellController::class, 'noteByPosition'])->name('progress_sheets.cell_note');

        // ── V2 シート変換 ─────────────────────────────────────────
        Route::get('progress-sheets/{sheet}/convert-preview', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'convertPreview'])->name('progress_sheets.convert_preview');
        Route::put('progress-sheets/{sheet}/convert-to-v2', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'convertToV2'])->name('progress_sheets.convert_to_v2');

        // ── V2 共有リンク ─────────────────────────────────────────
        Route::post('progress-sheets/{sheet}/share', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'share'])->name('progress_sheets.share');
        Route::delete('progress-sheets/{sheet}/share', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'unshare'])->name('progress_sheets.unshare');

        // ── V-16 印刷 ─────────────────────────────────────────────
        Route::get('progress-sheets/{sheet}/print', [App\Http\Controllers\Coordinator\ProgressSheetController::class, 'printView'])->name('progress_sheets.print');

        // ── 進行表一覧 ─────────────────────────────────────────────
        Route::get('progress-sheet-list', [App\Http\Controllers\Coordinator\ProgressSheetListController::class, 'index'])->name('progress_sheet_list.index');
        Route::get('progress-sheet-list/create-projects-json', [App\Http\Controllers\Coordinator\ProgressSheetListController::class, 'createProjectsJson'])->name('progress_sheet_list.create_projects_json');
        Route::post('progress-sheet-list/favorite/{sheet}', [App\Http\Controllers\Coordinator\ProgressSheetListController::class, 'toggleFavorite'])->name('progress_sheet_list.favorite');
        Route::get('workflow-sheet-list', [App\Http\Controllers\Coordinator\WorkflowSheetListController::class, 'index'])->name('workflow_sheet_list.index');
        Route::get('workflow-sheet-list/create-projects-json', [App\Http\Controllers\Coordinator\WorkflowSheetListController::class, 'createProjectsJson'])->name('workflow_sheet_list.create_projects_json');
        Route::post('workflow-sheet-list/favorite/{sheet}', [App\Http\Controllers\Coordinator\WorkflowSheetListController::class, 'toggleFavorite'])->name('workflow_sheet_list.favorite');

        // ── V-12 進行レポート ───────────────────────────────────────
        Route::get('progress-report', [App\Http\Controllers\Coordinator\ProgressReportController::class, 'index'])->name('progress_report.index');

        // ── Coordinator 設定 ───────────────────────────────────────
        Route::get('settings', [App\Http\Controllers\Coordinator\CoordinatorSettingController::class, 'index'])->name('settings.index');
        Route::get('settings/data', [App\Http\Controllers\Coordinator\CoordinatorSettingController::class, 'show'])->name('settings.data');
        Route::put('settings', [App\Http\Controllers\Coordinator\CoordinatorSettingController::class, 'update'])->name('settings.update');

        // ── オペレーターカレンダー ─────────────────────────────────
        Route::prefix('operator-calendar')->name('operator_calendar.')->group(function () {
            Route::get('/',     [App\Http\Controllers\Coordinator\OperatorCalendarController::class, 'index'])->name('index');
            Route::get('/data', [App\Http\Controllers\Coordinator\OperatorCalendarController::class, 'data'])->name('data');
            Route::get('/all',  [App\Http\Controllers\Coordinator\OperatorCalendarController::class, 'all'])->name('all');

            Route::post('/members',          [App\Http\Controllers\Coordinator\OperatorCalendarController::class, 'storeMember'])->name('members.store');
            Route::put('/members/reorder',   [App\Http\Controllers\Coordinator\OperatorCalendarController::class, 'reorderMembers'])->name('members.reorder');
            Route::delete('/members/{user}', [App\Http\Controllers\Coordinator\OperatorCalendarController::class, 'destroyMember'])->name('members.destroy');

            Route::post('/reservations', [App\Http\Controllers\Coordinator\OperatorCalendarController::class, 'store'])->name('reservations.store');
            Route::put('/reservations/{operatorReservation}', [App\Http\Controllers\Coordinator\OperatorCalendarController::class, 'update'])->name('reservations.update');
            Route::delete('/reservations/{operatorReservation}', [App\Http\Controllers\Coordinator\OperatorCalendarController::class, 'destroy'])->name('reservations.destroy');

            Route::patch('/color-assignments/{colorKey}', [App\Http\Controllers\Coordinator\OperatorCalendarController::class, 'updateColorAssignment'])->name('color_assignments.update');

            Route::get('/notifications', [App\Http\Controllers\Coordinator\OperatorCalendarController::class, 'notifications'])->name('notifications.index');
            Route::put('/notifications/{operatorReservationNotification}/read', [App\Http\Controllers\Coordinator\OperatorCalendarController::class, 'markNotificationRead'])->name('notifications.read');
            Route::post('/requests', [App\Http\Controllers\Coordinator\OperatorCalendarController::class, 'storeRequest'])->name('requests.store');
            Route::put('/requests/{operatorReservationRequest}/respond', [App\Http\Controllers\Coordinator\OperatorCalendarController::class, 'respondRequest'])->name('requests.respond');
        });

        // ── 項目リスト ─────────────────────────────────────────────
        Route::get('project_jobs/{projectJob}/item-entries', [App\Http\Controllers\Coordinator\ItemEntryController::class, 'index'])->name('item_entries.index');
        Route::put('project_jobs/{projectJob}/item-entries', [App\Http\Controllers\Coordinator\ItemEntryController::class, 'update'])->name('item_entries.update');
        Route::get('project_jobs/{projectJob}/item-entries/suggestions', [App\Http\Controllers\Coordinator\ItemEntryController::class, 'suggestions'])->name('item_entries.suggestions');

        // ── 工程シート ─────────────────────────────────────────────
        Route::post('project_jobs/{projectJob}/workflow-sheets', [App\Http\Controllers\Coordinator\WorkflowSheetController::class, 'store'])->name('project_jobs.workflow_sheets.store');
        Route::put('project_jobs/{projectJob}/workflow-sheets/reorder', [App\Http\Controllers\Coordinator\WorkflowSheetController::class, 'reorder'])->name('project_jobs.workflow_sheets.reorder');
        Route::get('workflow-sheets/{sheet}', [App\Http\Controllers\Coordinator\WorkflowSheetController::class, 'show'])->name('workflow_sheets.show');
        Route::put('workflow-sheets/{sheet}', [App\Http\Controllers\Coordinator\WorkflowSheetController::class, 'update'])->name('workflow_sheets.update');
        Route::delete('workflow-sheets/{sheet}', [App\Http\Controllers\Coordinator\WorkflowSheetController::class, 'destroy'])->name('workflow_sheets.destroy');
        Route::post('workflow-sheets/{sheet}/rows', [App\Http\Controllers\Coordinator\WorkflowRowController::class, 'store'])->name('workflow_sheets.rows.store');
        Route::post('workflow-sheets/{sheet}/rows/import', [App\Http\Controllers\Coordinator\WorkflowRowController::class, 'import'])->name('workflow_sheets.rows.import');
        Route::put('workflow-sheets/{sheet}/rows/{row}', [App\Http\Controllers\Coordinator\WorkflowRowController::class, 'update'])->name('workflow_sheets.rows.update');
        Route::delete('workflow-sheets/{sheet}/rows/{row}', [App\Http\Controllers\Coordinator\WorkflowRowController::class, 'destroy'])->name('workflow_sheets.rows.destroy');
        Route::put('workflow-sheets/{sheet}/rows/reorder', [App\Http\Controllers\Coordinator\WorkflowRowController::class, 'reorder'])->name('workflow_sheets.rows.reorder');
        Route::put('workflow-sheets/{sheet}/cells', [App\Http\Controllers\Coordinator\WorkflowCellController::class, 'bulkUpdate'])->name('workflow_sheets.cells.update');
        Route::post('workflow-sheets/{sheet}/cells/register', [App\Http\Controllers\Coordinator\WorkflowCellController::class, 'register'])->name('workflow_sheets.cells.register');
        Route::post('workflow-cells/{cell}/complete', [App\Http\Controllers\Coordinator\WorkflowCellController::class, 'complete'])->name('workflow_cells.complete');
        Route::post('workflow-cells/{cell}/unregister', [App\Http\Controllers\Coordinator\WorkflowCellController::class, 'unregister'])->name('workflow_cells.unregister');
        Route::get('workflow-sheets/{sheet}/print', [App\Http\Controllers\Coordinator\WorkflowSheetController::class, 'printView'])->name('workflow_sheets.print');
        Route::post('workflow-sheets/{sheet}/register-template', [App\Http\Controllers\Coordinator\WorkflowSheetController::class, 'registerAsTemplate'])->name('workflow_sheets.register_template');
        Route::post('workflow-sheets/{sheet}/share', [App\Http\Controllers\Coordinator\WorkflowSheetController::class, 'share'])->name('workflow_sheets.share');
        Route::delete('workflow-sheets/{sheet}/share', [App\Http\Controllers\Coordinator\WorkflowSheetController::class, 'unshare'])->name('workflow_sheets.unshare');

        // ── 工程シートテンプレート ──────────────────────────────────
        Route::get('workflow-templates', [App\Http\Controllers\Coordinator\WorkflowTemplateController::class, 'index'])->name('workflow_templates.index');
        Route::post('workflow-templates', [App\Http\Controllers\Coordinator\WorkflowTemplateController::class, 'store'])->name('workflow_templates.store');
        Route::put('workflow-templates/{template}', [App\Http\Controllers\Coordinator\WorkflowTemplateController::class, 'update'])->name('workflow_templates.update');
        Route::delete('workflow-templates/{template}', [App\Http\Controllers\Coordinator\WorkflowTemplateController::class, 'destroy'])->name('workflow_templates.destroy');

        // ── ゴーストユーザー管理 ────────────────────────────────────
        Route::get('ghost-users', [App\Http\Controllers\Coordinator\GhostUserController::class, 'index'])->name('ghost_users.index');
        Route::get('ghost-users/guide', [App\Http\Controllers\Coordinator\GhostUserController::class, 'guide'])->name('ghost_users.guide');
        Route::post('ghost-users', [App\Http\Controllers\Coordinator\GhostUserController::class, 'store'])->name('ghost_users.store');
        Route::delete('ghost-users/{ghostUserId}', [App\Http\Controllers\Coordinator\GhostUserController::class, 'destroy'])->name('ghost_users.destroy');
        Route::post('ghost-users/{ghostUserId}/switch', [App\Http\Controllers\Coordinator\GhostUserController::class, 'switch'])->name('ghost_users.switch');

        // 営業担当管理（Coordinator用）
        Route::get('sales-reps/api/list', [\App\Http\Controllers\Coordinator\SalesRepController::class, 'apiList'])->name('sales_reps.api.list');
        Route::post('sales-reps/api/create', [\App\Http\Controllers\Coordinator\SalesRepController::class, 'apiCreate'])->name('sales_reps.api.create');
        Route::get('sales-reps', [\App\Http\Controllers\Coordinator\SalesRepController::class, 'index'])->name('sales_reps.index');
        Route::post('sales-reps', [\App\Http\Controllers\Coordinator\SalesRepController::class, 'store'])->name('sales_reps.store');
        Route::post('sales-reps/bulk',    [\App\Http\Controllers\Coordinator\SalesRepController::class, 'bulkStore'])->name('sales_reps.bulkStore');
        Route::post('sales-reps/reorder', [\App\Http\Controllers\Coordinator\SalesRepController::class, 'reorder'])->name('sales_reps.reorder');
        Route::patch('sales-reps/{salesRep}', [\App\Http\Controllers\Coordinator\SalesRepController::class, 'update'])->name('sales_reps.update');
        Route::delete('sales-reps/{salesRep}', [\App\Http\Controllers\Coordinator\SalesRepController::class, 'destroy'])->name('sales_reps.destroy');
    });

// ゴーストセッション復帰（ghost ユーザーが呼ぶため coordinator middleware 外）
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])
    ->post('/coordinator/ghost/exit', [App\Http\Controllers\Coordinator\GhostUserController::class, 'exit'])
    ->name('coordinator.ghost.exit');



// デバッグ・テスト用ページのルート例
// 今後も任意のVueページをテスト表示したい場合は、下記のようにInertia::renderでページ名を指定してください。
// 例: /debug/create → resources/js/Pages/Diaries/CreateDebug.vue
// 例: /debug/other  → resources/js/Pages/OtherDebug.vue


// 進行管理表 共有URL（認証不要・公開）
Route::get('/shared/progress-sheets/{token}', [App\Http\Controllers\Shared\ProgressSheetController::class, 'show'])->name('shared.progress_sheets.show');
Route::get('/shared/progress-sheets/{token}/print', [App\Http\Controllers\Shared\ProgressSheetController::class, 'printView'])->name('shared.progress_sheets.print');

// 管理シート 共有URL（認証不要・公開）
Route::get('/shared/workflow-sheets/{token}', [App\Http\Controllers\Shared\WorkflowSheetController::class, 'show'])->name('shared.workflow_sheets.show');

Route::get('/debug/create', function () {
    return Inertia::render('Diaries/CreateDebug');
})->name('debug.create');

// (temporary debug routes removed)

// =====================================================
// ProofCoordinator Routes（校正窓口 / Admin / SuperAdmin）
// サン・ブレーン専用（company_type: sunbrain）
// =====================================================
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'company_type:sunbrain', 'proof_coordinator'])
    ->prefix('proof-coordinator')
    ->name('proof_coordinator.')
    ->group(function () {
        Route::get('dashboard', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'dashboard'])->name('dashboard');
        Route::get('inbox', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'inbox'])->name('inbox');
        Route::get('inbox/{proofRequest}/assign', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'assignPage'])->name('inbox.assign_page');
        Route::post('inbox/{proofRequest}/assign', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'assignStore'])->name('inbox.assign_store');
        Route::post('inbox/{proofRequest}/accept', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'accept'])->name('inbox.accept');
        Route::get('assignments', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'assignments'])->name('assignments');
        Route::get('assignments/{proofRequest}', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'show'])->name('assignments.show');
        Route::get('assignments/{proofRequest}/edit', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'edit'])->name('assignments.edit');
        Route::put('assignments/{proofRequest}/assignment', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'assignmentUpdate'])->name('assignments.assignment_update');
        Route::delete('assignments/{proofRequest}/events/{event}', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'destroyEvent'])->name('assignments.event_destroy');
        Route::put('assignments/{proofRequest}/assign', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'assign'])->name('assignments.assign');
        Route::put('assignments/{proofRequest}/start', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'start'])->name('assignments.start');
        Route::put('assignments/{proofRequest}/complete', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'complete'])->name('assignments.complete');
        Route::put('assignments/{proofRequest}/uncomplete', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'uncomplete'])->name('assignments.uncomplete');
        Route::get('reservations', [\App\Http\Controllers\ProofCoordinator\ProofReservationController::class, 'index'])->name('reservations.index');
        Route::get('reservations/{reservation}', [\App\Http\Controllers\ProofCoordinator\ProofReservationController::class, 'show'])->name('reservations.show');
        Route::post('reservations/{reservation}/calendar', [\App\Http\Controllers\ProofCoordinator\ProofReservationController::class, 'registerCalendar'])->name('reservations.register_calendar');
        Route::patch('reservations/{reservation}/status', [\App\Http\Controllers\ProofCoordinator\ProofReservationController::class, 'updateStatus'])->name('reservations.update_status');
        Route::get('calendar', [\App\Http\Controllers\ProofCoordinator\CalendarController::class, 'index'])->name('calendar');
        Route::get('calendar/data', [\App\Http\Controllers\ProofCoordinator\CalendarController::class, 'data'])->name('calendar.data');
        Route::get('calendar/picker-data', [\App\Http\Controllers\ProofCoordinator\CalendarController::class, 'pickerData'])->name('calendar.picker_data');
        Route::post('schedules', [\App\Http\Controllers\ProofCoordinator\CalendarController::class, 'store'])->name('schedules.store');
        Route::put('schedules/{proofSchedule}', [\App\Http\Controllers\ProofCoordinator\CalendarController::class, 'update'])->name('schedules.update');
        Route::delete('schedules/{proofSchedule}', [\App\Http\Controllers\ProofCoordinator\CalendarController::class, 'destroy'])->name('schedules.destroy');
        Route::get('jobs', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'jobManagement'])->name('jobs');
        Route::get('workload', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'workload'])->name('workload');
        Route::get('history', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'history'])->name('history');
        Route::get('team', [\App\Http\Controllers\ProofCoordinator\ProofTeamController::class, 'index'])->name('team.index');
        Route::post('team', [\App\Http\Controllers\ProofCoordinator\ProofTeamController::class, 'store'])->name('team.store');
        Route::post('team/reorder', [\App\Http\Controllers\ProofCoordinator\ProofTeamController::class, 'reorder'])->name('team.reorder');
        Route::delete('team/{proofTeamMember}', [\App\Http\Controllers\ProofCoordinator\ProofTeamController::class, 'destroy'])->name('team.destroy');
        // 単発派遣管理
        Route::post('dispatchers/check-duplicate', [\App\Http\Controllers\ProofCoordinator\ProofDispatcherController::class, 'checkDuplicate'])->name('dispatchers.check_duplicate');
        Route::put('dispatchers/{dispatcher}/toggle', [\App\Http\Controllers\ProofCoordinator\ProofDispatcherController::class, 'toggle'])->name('dispatchers.toggle');
        Route::resource('dispatchers', \App\Http\Controllers\ProofCoordinator\ProofDispatcherController::class)
            ->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);
        // 管理シート（校正）
        Route::get('workflow-sheets', [\App\Http\Controllers\ProofCoordinator\WorkflowSheetProofController::class, 'index'])->name('workflow_sheets.index');
        Route::get('workflow-sheets/{sheet}', [\App\Http\Controllers\ProofCoordinator\WorkflowSheetProofController::class, 'show'])->name('workflow_sheets.show');
        Route::get('workflow-sheets/{sheet}/assign', [\App\Http\Controllers\ProofCoordinator\WorkflowSheetProofController::class, 'assignPage'])->name('workflow_sheets.assign_page');
        Route::post('workflow-sheets/{sheet}/assign', [\App\Http\Controllers\ProofCoordinator\WorkflowSheetProofController::class, 'assignStore'])->name('workflow_sheets.assign_store');
        // 進行表（校正）
        Route::get('progress-sheets/{sheet}', [\App\Http\Controllers\ProofCoordinator\ProgressSheetProofController::class, 'show'])->name('progress_sheets.show');
        Route::get('progress-sheets/{sheet}/assign', [\App\Http\Controllers\ProofCoordinator\ProgressSheetProofController::class, 'assignPage'])->name('progress_sheets.assign_page');
        Route::post('progress-sheets/{sheet}/assign', [\App\Http\Controllers\ProofCoordinator\ProgressSheetProofController::class, 'assignStore'])->name('progress_sheets.assign_store');
    });

// =====================================================
// Prepress Routes（製版部署専用）
// サン・ブレーン専用（company_type: sunbrain）
// =====================================================
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'company_type:sunbrain'])
    ->prefix('prepress')
    ->name('prepress.')
    ->group(function () {
        Route::get('dashboard', [\App\Http\Controllers\Prepress\PrepressDashboardController::class, 'index'])->name('dashboard');

        // 伝票ボード
        Route::get('board', [\App\Http\Controllers\Prepress\BoardController::class, 'index'])->name('board');
        Route::patch('board/color-assignments/{colorKey}', [\App\Http\Controllers\Prepress\BoardController::class, 'updateColorAssignment'])->name('board.colorAssignment.update');
        Route::post('board/color-assignments/reorder', [\App\Http\Controllers\Prepress\BoardController::class, 'reorderColorAssignments'])->name('board.colorAssignment.reorder');
        Route::patch('board/{ticket}/status', [\App\Http\Controllers\Prepress\BoardController::class, 'updateStatus'])->name('board.updateStatus');
        Route::patch('board/{ticket}/color', [\App\Http\Controllers\Prepress\BoardController::class, 'updateColor'])->name('board.updateColor');
        Route::patch('board/{ticket}/meta', [\App\Http\Controllers\Prepress\BoardController::class, 'updateMeta'])->name('board.updateMeta');
        Route::patch('board/{ticket}/stage-checks/{stage}', [\App\Http\Controllers\Prepress\BoardController::class, 'updateStageCheck'])->name('board.updateStageCheck');
        Route::patch('board/{ticket}/archive', [\App\Http\Controllers\Prepress\BoardController::class, 'archiveFromCompleted'])->name('board.archiveFromCompleted');
        // 伝票登録モーダル用 API
        Route::get('api/clients', [\App\Http\Controllers\Prepress\BoardController::class, 'apiClients'])->name('api.clients');
        Route::post('api/clients', [\App\Http\Controllers\Prepress\BoardController::class, 'apiClientCreate'])->name('api.clientCreate');
        Route::get('api/project-jobs', [\App\Http\Controllers\Prepress\BoardController::class, 'apiProjectJobs'])->name('api.projectJobs');

        // 伝票管理
        Route::get('tickets', [\App\Http\Controllers\Prepress\TicketController::class, 'index'])->name('tickets.index');
        Route::get('tickets/create', [\App\Http\Controllers\Prepress\TicketController::class, 'create'])->name('tickets.create');
        Route::get('tickets/csv/sample', [\App\Http\Controllers\Prepress\TicketController::class, 'downloadSample'])->name('tickets.csv.sample');
        Route::post('tickets/analyze-csv', [\App\Http\Controllers\Prepress\TicketController::class, 'analyzeCsv'])->name('tickets.analyzeCsv');
        Route::post('tickets/import-csv',  [\App\Http\Controllers\Prepress\TicketController::class, 'importCsv'])->name('tickets.importCsv');
        Route::post('tickets', [\App\Http\Controllers\Prepress\TicketController::class, 'store'])->name('tickets.store');
        Route::get('tickets/{ticket}', [\App\Http\Controllers\Prepress\TicketController::class, 'show'])->name('tickets.show');
        Route::get('tickets/{ticket}/edit', [\App\Http\Controllers\Prepress\TicketController::class, 'edit'])->name('tickets.edit');
        Route::patch('tickets/{ticket}', [\App\Http\Controllers\Prepress\TicketController::class, 'update'])->name('tickets.update');
        Route::patch('tickets/{ticket}/status', [\App\Http\Controllers\Prepress\TicketController::class, 'updateStatus'])->name('tickets.updateStatus');
        Route::post('tickets/{ticket}/image', [\App\Http\Controllers\Prepress\TicketController::class, 'updateImage'])->name('tickets.updateImage');
        Route::delete('tickets/{ticket}', [\App\Http\Controllers\Prepress\TicketController::class, 'destroy'])->name('tickets.destroy');

        // 伝票OCR解析 API
        Route::post('ocr/analyze', [\App\Http\Controllers\Prepress\TicketOcrController::class, 'analyze'])->name('ocr.analyze');
        Route::post('ocr/clients/{client}/attach-department', [\App\Http\Controllers\Prepress\TicketOcrController::class, 'attachClientToDepartment'])->name('ocr.attach_department');

        // 営業担当管理
        Route::get('sales-reps', [\App\Http\Controllers\Prepress\SalesRepController::class, 'index'])->name('sales_reps.index');
        Route::post('sales-reps', [\App\Http\Controllers\Prepress\SalesRepController::class, 'store'])->name('sales_reps.store');
        Route::post('sales-reps/bulk',    [\App\Http\Controllers\Prepress\SalesRepController::class, 'bulkStore'])->name('sales_reps.bulkStore');
        Route::post('sales-reps/reorder', [\App\Http\Controllers\Prepress\SalesRepController::class, 'reorder'])->name('sales_reps.reorder');
        Route::patch('sales-reps/{salesRep}', [\App\Http\Controllers\Prepress\SalesRepController::class, 'update'])->name('sales_reps.update');
        Route::delete('sales-reps/{salesRep}', [\App\Http\Controllers\Prepress\SalesRepController::class, 'destroy'])->name('sales_reps.destroy');
        Route::get('api/sales-reps',  [\App\Http\Controllers\Prepress\SalesRepController::class, 'apiList'])->name('api.salesReps');
        Route::post('api/sales-reps', [\App\Http\Controllers\Prepress\SalesRepController::class, 'apiCreate'])->name('api.salesRepCreate');
    });

// 全ロール共通（読み取り専用）
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])
    ->prefix('proof')
    ->name('proof.')
    ->group(function () {
        Route::get('calendar', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'calendarPublic'])->name('calendar');
        Route::get('calendar/data', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'calendarUserData'])->name('calendar.data');
        Route::get('status', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'statusPublic'])->name('status');
    });

// 校正依頼作成・削除（全ロール）
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])
    ->group(function () {
        Route::post('proof-requests', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'store'])->name('proof_requests.store');
        Route::patch('proof-requests/{proofRequest}/deadline', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'updateDeadline'])->name('proof_requests.update_deadline');
        Route::delete('proof-requests/{proofRequest}', [\App\Http\Controllers\ProofCoordinator\ProofRequestController::class, 'destroy'])->name('proof_requests.destroy');
    });

// --- デバッグ用API/認証チェックページ ---
// /debug/api でAPI/認証の動作確認ができるVueページ（resources/js/Debug/ApiDebug.vue）
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/debug/api', function () {
        return Inertia::render('Debug/ApiDebug');
    })->name('debug.api');
});

// ── チームルーム ──────────────────────────────────────────────────────────
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])
    ->prefix('team-rooms')
    ->name('team-rooms.')
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\TeamRoom\TeamRoomController::class, 'index'])->name('index');
        Route::get('/{team}', [\App\Http\Controllers\TeamRoom\TeamRoomController::class, 'show'])->name('show');

        // スケジュール（イベント）— JSON API
        Route::get('/{team}/events', [\App\Http\Controllers\TeamRoom\TeamEventController::class, 'index'])->name('events.index');
        Route::post('/{team}/events', [\App\Http\Controllers\TeamRoom\TeamEventController::class, 'store'])->name('events.store');
        Route::get('/{team}/events/csv-export', [\App\Http\Controllers\TeamRoom\TeamEventController::class, 'csvExport'])->name('events.csv_export');
        Route::post('/{team}/events/csv-import', [\App\Http\Controllers\TeamRoom\TeamEventController::class, 'csvImport'])->name('events.csv_import');
        Route::put('/{team}/events/{event}', [\App\Http\Controllers\TeamRoom\TeamEventController::class, 'update'])->name('events.update');
        Route::delete('/{team}/events/{event}', [\App\Http\Controllers\TeamRoom\TeamEventController::class, 'destroy'])->name('events.destroy');
        Route::patch('/{team}/events/{event}/complete', [\App\Http\Controllers\TeamRoom\TeamEventController::class, 'complete'])->name('events.complete');

        // カレンダーの色設定（チームごと。メンバー全員が変更できる）と、祝日（会社の休日カレンダーの読み取り）
        Route::get('/{team}/calendar/colors', [\App\Http\Controllers\TeamRoom\TeamCalendarController::class, 'colors'])->name('calendar.colors.index');
        Route::patch('/{team}/calendar/colors/{colorKey}', [\App\Http\Controllers\TeamRoom\TeamCalendarController::class, 'updateColor'])->name('calendar.colors.update');
        Route::post('/{team}/calendar/colors/reorder', [\App\Http\Controllers\TeamRoom\TeamCalendarController::class, 'reorderColors'])->name('calendar.colors.reorder');
        Route::get('/{team}/calendar/holidays', [\App\Http\Controllers\TeamRoom\TeamCalendarController::class, 'holidays'])->name('calendar.holidays');

        // ボード
        Route::post('/{team}/board', [\App\Http\Controllers\TeamRoom\TeamBoardController::class, 'store'])->name('board.store');
        Route::put('/{team}/board/columns', [\App\Http\Controllers\TeamRoom\TeamBoardController::class, 'updateColumns'])->name('board.columns.update');
        Route::post('/{team}/board/cards', [\App\Http\Controllers\TeamRoom\TeamBoardCardController::class, 'store'])->name('board.cards.store');
        Route::patch('/{team}/board/cards/reorder', [\App\Http\Controllers\TeamRoom\TeamBoardCardController::class, 'reorder'])->name('board.cards.reorder');
        Route::get('/{team}/board/cards/{card}', [\App\Http\Controllers\TeamRoom\TeamBoardCardController::class, 'show'])->name('board.cards.show');
        Route::get('/{team}/board/cards/{card}/edit', [\App\Http\Controllers\TeamRoom\TeamBoardCardController::class, 'edit'])->name('board.cards.edit');
        Route::put('/{team}/board/cards/{card}', [\App\Http\Controllers\TeamRoom\TeamBoardCardController::class, 'update'])->name('board.cards.update');
        Route::delete('/{team}/board/cards/{card}', [\App\Http\Controllers\TeamRoom\TeamBoardCardController::class, 'destroy'])->name('board.cards.destroy');
        Route::patch('/{team}/board/cards/{card}/color', [\App\Http\Controllers\TeamRoom\TeamBoardCardController::class, 'updateColor'])->name('board.cards.updateColor');

        // 会議記録
        Route::get('/{team}/minutes', [\App\Http\Controllers\TeamRoom\TeamMeetingMinuteController::class, 'index'])->name('minutes.index');
        Route::get('/{team}/minutes/create', [\App\Http\Controllers\TeamRoom\TeamMeetingMinuteController::class, 'create'])->name('minutes.create');
        Route::post('/{team}/minutes', [\App\Http\Controllers\TeamRoom\TeamMeetingMinuteController::class, 'store'])->name('minutes.store');
        Route::get('/{team}/minutes/{minute}', [\App\Http\Controllers\TeamRoom\TeamMeetingMinuteController::class, 'show'])->name('minutes.show');
        Route::get('/{team}/minutes/{minute}/edit', [\App\Http\Controllers\TeamRoom\TeamMeetingMinuteController::class, 'edit'])->name('minutes.edit');
        Route::put('/{team}/minutes/{minute}', [\App\Http\Controllers\TeamRoom\TeamMeetingMinuteController::class, 'update'])->name('minutes.update');
        Route::delete('/{team}/minutes/{minute}', [\App\Http\Controllers\TeamRoom\TeamMeetingMinuteController::class, 'destroy'])->name('minutes.destroy');
        Route::post('/{team}/minutes/{minute}/comments', [\App\Http\Controllers\TeamRoom\TeamMeetingCommentController::class, 'store'])->name('minutes.comments.store');
        Route::delete('/{team}/minutes/{minute}/comments/{comment}', [\App\Http\Controllers\TeamRoom\TeamMeetingCommentController::class, 'destroy'])->name('minutes.comments.destroy');

        // 週間掲示板
        Route::get('/{team}/week-posts', [\App\Http\Controllers\TeamRoom\TeamWeekPostController::class, 'index'])->name('week_posts.index');
        Route::post('/{team}/week-posts', [\App\Http\Controllers\TeamRoom\TeamWeekPostController::class, 'store'])->name('week_posts.store');
        Route::delete('/{team}/week-posts/{post}', [\App\Http\Controllers\TeamRoom\TeamWeekPostController::class, 'destroy'])->name('week_posts.destroy');

        // 係・当番表
        Route::get('/{team}/duty-tables/create', [\App\Http\Controllers\TeamRoom\TeamDutyTableController::class, 'create'])->name('duty-tables.create');
        Route::post('/{team}/duty-tables/preview', [\App\Http\Controllers\TeamRoom\TeamDutyTableController::class, 'preview'])->name('duty-tables.preview');
        Route::post('/{team}/duty-tables', [\App\Http\Controllers\TeamRoom\TeamDutyTableController::class, 'store'])->name('duty-tables.store');
        Route::delete('/{team}/duty-tables/{dutyTable}', [\App\Http\Controllers\TeamRoom\TeamDutyTableController::class, 'destroy'])->name('duty-tables.destroy');

        // メモ・連絡
        Route::get('/{team}/memo-posts', [\App\Http\Controllers\TeamRoom\TeamMemoPostController::class, 'index'])->name('memo-posts.index');
        Route::post('/{team}/memo-posts', [\App\Http\Controllers\TeamRoom\TeamMemoPostController::class, 'store'])->name('memo-posts.store');
        Route::put('/{team}/memo-posts/{memoPost}', [\App\Http\Controllers\TeamRoom\TeamMemoPostController::class, 'update'])->name('memo-posts.update');
        Route::delete('/{team}/memo-posts/{memoPost}', [\App\Http\Controllers\TeamRoom\TeamMemoPostController::class, 'destroy'])->name('memo-posts.destroy');
    });

// ── 案件のカレンダー: 色設定（案件ごと）・祝日（会社の休日カレンダーの読み取り）。権限は、コントローラーで判定する ──
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])
    ->prefix('project-jobs/{projectJob}/calendar')
    ->name('project_jobs.calendar.')
    ->group(function () {
        Route::get('/colors', [\App\Http\Controllers\ProjectCalendarController::class, 'colors'])->name('colors.index');
        Route::patch('/colors/{colorKey}', [\App\Http\Controllers\ProjectCalendarController::class, 'updateColor'])->name('colors.update');
        Route::post('/colors/reorder', [\App\Http\Controllers\ProjectCalendarController::class, 'reorderColors'])->name('colors.reorder');
        Route::get('/holidays', [\App\Http\Controllers\ProjectCalendarController::class, 'holidays'])->name('holidays');
    });

// セッション Keep-Alive 用 ping エンドポイント
Route::middleware(['auth:sanctum', config('jetstream.auth_session')])->get('/ping', function () {
    return response()->noContent();
})->name('ping');

// ラベルマスタ CRUD API（全ログインユーザー）
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->prefix('label-masters')->group(function () {
    Route::get('/schools',              [\App\Http\Controllers\LabelMasterController::class, 'schoolsIndex']);
    Route::post('/schools',             [\App\Http\Controllers\LabelMasterController::class, 'schoolsStore']);
    Route::put('/schools/{school}',     [\App\Http\Controllers\LabelMasterController::class, 'schoolsUpdate']);
    Route::delete('/schools/{school}',  [\App\Http\Controllers\LabelMasterController::class, 'schoolsDestroy']);

    Route::get('/test-names',                [\App\Http\Controllers\LabelMasterController::class, 'testNamesIndex']);
    Route::post('/test-names',               [\App\Http\Controllers\LabelMasterController::class, 'testNamesStore']);
    Route::put('/test-names/{testName}',     [\App\Http\Controllers\LabelMasterController::class, 'testNamesUpdate']);
    Route::delete('/test-names/{testName}',  [\App\Http\Controllers\LabelMasterController::class, 'testNamesDestroy']);

    Route::get('/subjects',              [\App\Http\Controllers\LabelMasterController::class, 'subjectsIndex']);
    Route::post('/subjects',             [\App\Http\Controllers\LabelMasterController::class, 'subjectsStore']);
    Route::put('/subjects/{subject}',    [\App\Http\Controllers\LabelMasterController::class, 'subjectsUpdate']);
    Route::delete('/subjects/{subject}', [\App\Http\Controllers\LabelMasterController::class, 'subjectsDestroy']);

    Route::get('/item-types',               [\App\Http\Controllers\LabelMasterController::class, 'itemTypesIndex']);
    Route::post('/item-types',              [\App\Http\Controllers\LabelMasterController::class, 'itemTypesStore']);
    Route::put('/item-types/{itemType}',    [\App\Http\Controllers\LabelMasterController::class, 'itemTypesUpdate']);
    Route::delete('/item-types/{itemType}', [\App\Http\Controllers\LabelMasterController::class, 'itemTypesDestroy']);

    // 並べ替え（試験名 / アイテム / 一式宛先 共通）
    Route::post('/reorder', [\App\Http\Controllers\LabelMasterController::class, 'reorder']);

    // エリアマスタ
    Route::get('/area-masters',                [\App\Http\Controllers\LabelMasterController::class, 'areaMastersIndex']);
    Route::post('/area-masters',               [\App\Http\Controllers\LabelMasterController::class, 'areaMastersStore']);
    Route::put('/area-masters/{area}',         [\App\Http\Controllers\LabelMasterController::class, 'areaMastersUpdate']);
    Route::delete('/area-masters/{area}',      [\App\Http\Controllers\LabelMasterController::class, 'areaMastersDestroy']);

    // 一式宛先マスタ
    Route::get('/isshiki-destinations',                  [\App\Http\Controllers\LabelMasterController::class, 'isshikiIndex']);
    Route::post('/isshiki-destinations',                 [\App\Http\Controllers\LabelMasterController::class, 'isshikiStore']);
    Route::put('/isshiki-destinations/{isshiki}',        [\App\Http\Controllers\LabelMasterController::class, 'isshikiUpdate']);
    Route::delete('/isshiki-destinations/{isshiki}',     [\App\Http\Controllers\LabelMasterController::class, 'isshikiDestroy']);

    // 社内便ルートマスタ
    Route::get('/routes',                        [\App\Http\Controllers\LabelMasterController::class, 'routesIndex']);
    Route::post('/routes',                       [\App\Http\Controllers\LabelMasterController::class, 'routesStore']);
    Route::put('/routes/{route}',                [\App\Http\Controllers\LabelMasterController::class, 'routesUpdate']);
    Route::delete('/routes/{route}',             [\App\Http\Controllers\LabelMasterController::class, 'routesDestroy']);
    Route::post('/routes/{route}/stops',              [\App\Http\Controllers\LabelMasterController::class, 'stopsStore']);
    Route::post('/routes/{route}/stops/insert-at',   [\App\Http\Controllers\LabelMasterController::class, 'stopsInsertAt']);
    Route::put('/route-stops/{routeStop}',            [\App\Http\Controllers\LabelMasterController::class, 'stopsUpdate']);
    Route::delete('/route-stops/{routeStop}',         [\App\Http\Controllers\LabelMasterController::class, 'stopsDestroy']);
    Route::delete('/route-stops/{routeStop}/shift',   [\App\Http\Controllers\LabelMasterController::class, 'stopsDestroyShift']);
});

// ラベルアイテムPDF OCR 解析（全ログインユーザー）
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])
    ->post('/label-ocr/analyze', [\App\Http\Controllers\LabelOcrController::class, 'analyze'])
    ->name('label-ocr.analyze');

// SuperAdmin コンテキスト切り替え
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'superadmin'])
    ->post('/superadmin/switch-context', [App\Http\Controllers\SuperAdmin\ContextController::class, 'switch'])
    ->name('superadmin.switch_context');

// ========================================
// 予定表機能（全ロール共通）
// ========================================
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])
    ->prefix('schedule')
    ->name('schedule.')
    ->group(function () {
        // 予定表メインページ
        Route::get('/', [\App\Http\Controllers\Schedule\ScheduleController::class, 'index'])
            ->name('index');

        Route::get('/department-work', [\App\Http\Controllers\Schedule\DepartmentWorkController::class, 'index'])->name('department_work.index');
        Route::get('/department-work/records', \App\Http\Controllers\Schedule\DepartmentWorkRecordsController::class)->name('department_work.records');
        Route::get('/department-work/options', [\App\Http\Controllers\Schedule\DepartmentWorkController::class, 'options'])->name('department_work.options');
        Route::get('/department-work/mine', [\App\Http\Controllers\Schedule\DepartmentWorkController::class, 'mine'])->name('department_work.mine');
        Route::get('/department-work/analysis', [\App\Http\Controllers\Schedule\DepartmentWorkController::class, 'analysis'])->name('department_work.analysis');
        Route::get('/department-work/results', [\App\Http\Controllers\Schedule\DepartmentWorkController::class, 'analysisPage'])->name('department_work.results');
        Route::get('/department-work/details', [\App\Http\Controllers\Schedule\DepartmentWorkController::class, 'detailPage'])->name('department_work.details');
        // 作業記録の独立試用。Controller 側でも情報出版 Super Admin に限定する。
        Route::get('/work-record-trial', [\App\Http\Controllers\Schedule\WorkRecordTrialController::class, 'page'])->name('work_record_trial.page');
        Route::get('/work-record-trial/records', [\App\Http\Controllers\Schedule\WorkRecordTrialController::class, 'index'])->name('work_record_trial.index');
        Route::get('/work-record-trial/my-jobs', [\App\Http\Controllers\Schedule\WorkRecordTrialController::class, 'myJobOptions'])->name('work_record_trial.my_jobs');
        Route::post('/work-record-trial/review-day', [\App\Http\Controllers\Schedule\WorkRecordTrialController::class, 'reviewDay'])->name('work_record_trial.review_day');
        Route::post('/work-record-trial/records', [\App\Http\Controllers\Schedule\WorkRecordTrialController::class, 'store'])->name('work_record_trial.store');
        Route::put('/work-record-trial/records/{record}', [\App\Http\Controllers\Schedule\WorkRecordTrialController::class, 'update'])->name('work_record_trial.update');
        Route::delete('/work-record-trial/records/{record}', [\App\Http\Controllers\Schedule\WorkRecordTrialController::class, 'destroy'])->name('work_record_trial.destroy');
        Route::get('/department-work/guide', [\App\Http\Controllers\Schedule\DepartmentWorkController::class, 'guidePage'])->name('department_work.guide');
        Route::post('/department-work', [\App\Http\Controllers\Schedule\DepartmentWorkController::class, 'store'])->name('department_work.store');
        Route::put('/department-work/{entry}', [\App\Http\Controllers\Schedule\DepartmentWorkController::class, 'update'])->name('department_work.update');
        Route::delete('/department-work/{entry}', [\App\Http\Controllers\Schedule\DepartmentWorkController::class, 'destroy'])->name('department_work.destroy');

        // 予定イベント CRUD
        Route::post('/events', [\App\Http\Controllers\Schedule\ScheduleEventController::class, 'store'])
            ->name('events.store');
        Route::put('/events/{event}', [\App\Http\Controllers\Schedule\ScheduleEventController::class, 'update'])
            ->name('events.update');
        Route::delete('/events/{event}', [\App\Http\Controllers\Schedule\ScheduleEventController::class, 'destroy'])
            ->name('events.destroy');
        Route::get('/events/{event}', [\App\Http\Controllers\Schedule\ScheduleEventController::class, 'show'])
            ->name('events.show');
        Route::get('/events', [\App\Http\Controllers\Schedule\ScheduleEventController::class, 'range'])
            ->name('events.range');
        Route::get('/events-conflicts', [\App\Http\Controllers\Schedule\ScheduleEventController::class, 'conflicts'])
            ->name('events.conflicts');
        Route::post('/events/{event}/materialize', [\App\Http\Controllers\Schedule\ScheduleEventController::class, 'materialize'])
            ->name('events.materialize');

        // 参加者
        Route::post('/events/{event}/attendees', [\App\Http\Controllers\Schedule\ScheduleAttendeeController::class, 'store'])
            ->name('attendees.store');
        Route::put('/events/{event}/attendees/respond', [\App\Http\Controllers\Schedule\ScheduleAttendeeController::class, 'respond'])
            ->name('attendees.respond');
        Route::delete('/events/{event}/attendees/{user}', [\App\Http\Controllers\Schedule\ScheduleAttendeeController::class, 'destroy'])
            ->name('attendees.destroy');

        // ユーザー検索 (JSON)
        Route::get('/users', [\App\Http\Controllers\Schedule\ScheduleController::class, 'users'])
            ->name('users.search');

        // クライアント一覧 (JSON) — EventModal の候補取得用
        Route::get('/clients', [\App\Http\Controllers\Schedule\ScheduleController::class, 'clients'])
            ->name('clients.index');

        // 会議室一覧 (JSON)
        Route::get('/rooms', [\App\Http\Controllers\Schedule\ScheduleController::class, 'rooms'])
            ->name('rooms.index');

        // 会議室予約
        Route::post('/rooms/{room}/reservations', [\App\Http\Controllers\Schedule\ScheduleRoomReservationController::class, 'store'])
            ->name('room-reservations.store');
        Route::put('/room-reservations/{reservation}', [\App\Http\Controllers\Schedule\ScheduleRoomReservationController::class, 'update'])
            ->name('room-reservations.update');
        Route::delete('/room-reservations/{reservation}', [\App\Http\Controllers\Schedule\ScheduleRoomReservationController::class, 'destroy'])
            ->name('room-reservations.destroy');

        // オーバーレイ設定
        Route::get('/overlays', [\App\Http\Controllers\Schedule\ScheduleOverlayController::class, 'index'])
            ->name('overlays.index');
        Route::post('/overlays', [\App\Http\Controllers\Schedule\ScheduleOverlayController::class, 'store'])
            ->name('overlays.store');
        Route::delete('/overlays/{overlay}', [\App\Http\Controllers\Schedule\ScheduleOverlayController::class, 'destroy'])
            ->name('overlays.destroy');

        // 通知
        Route::get('/notifications', [\App\Http\Controllers\Schedule\ScheduleNotificationController::class, 'index'])
            ->name('notifications.index');
        Route::put('/notifications/{notification}/read', [\App\Http\Controllers\Schedule\ScheduleNotificationController::class, 'read'])
            ->name('notifications.read');
    });

// 予定表 Admin 設定（開発中: SuperAdmin のみ）
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'superadmin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        // 会議室マスタ管理
        Route::get('/meeting-rooms', [\App\Http\Controllers\Admin\MeetingRoomController::class, 'index'])
            ->name('meeting-rooms.index');
        Route::get('/meeting-rooms/create', [\App\Http\Controllers\Admin\MeetingRoomController::class, 'create'])
            ->name('meeting-rooms.create');
        Route::post('/meeting-rooms', [\App\Http\Controllers\Admin\MeetingRoomController::class, 'store'])
            ->name('meeting-rooms.store');
        Route::get('/meeting-rooms/{room}/edit', [\App\Http\Controllers\Admin\MeetingRoomController::class, 'edit'])
            ->name('meeting-rooms.edit');
        Route::put('/meeting-rooms/{room}', [\App\Http\Controllers\Admin\MeetingRoomController::class, 'update'])
            ->name('meeting-rooms.update');
        Route::delete('/meeting-rooms/{room}', [\App\Http\Controllers\Admin\MeetingRoomController::class, 'destroy'])
            ->name('meeting-rooms.destroy');

        // 予定表権限設定
        Route::get('/schedule-settings', [\App\Http\Controllers\Admin\SchedulePermissionController::class, 'edit'])
            ->name('schedule-settings.edit');
        Route::put('/schedule-settings', [\App\Http\Controllers\Admin\SchedulePermissionController::class, 'update'])
            ->name('schedule-settings.update');
    });

// グループ会社設定 SuperAdmin（開発中: SuperAdmin のみ）
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'superadmin'])
    ->prefix('super-admin/company-groups')
    ->name('super-admin.company-groups.')
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\SuperAdmin\CompanyGroupController::class, 'index'])
            ->name('index');
        Route::get('/create', [\App\Http\Controllers\SuperAdmin\CompanyGroupController::class, 'create'])
            ->name('create');
        Route::post('/', [\App\Http\Controllers\SuperAdmin\CompanyGroupController::class, 'store'])
            ->name('store');
        Route::get('/{companyGroup}/edit', [\App\Http\Controllers\SuperAdmin\CompanyGroupController::class, 'edit'])
            ->name('edit');
        Route::put('/{companyGroup}', [\App\Http\Controllers\SuperAdmin\CompanyGroupController::class, 'update'])
            ->name('update');
        Route::delete('/{companyGroup}', [\App\Http\Controllers\SuperAdmin\CompanyGroupController::class, 'destroy'])
            ->name('destroy');
    });

// =====================================================
// Ondemand Routes（オンデマンド部署専用）
// サン・ブレーン専用（company_type: sunbrain）
// =====================================================
Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified', 'company_type:sunbrain'])
    ->prefix('ondemand')
    ->name('ondemand.')
    ->group(function () {
        // 見積書(サンエー版の見積シートを元にした画面。画面は api/ を相対で呼ぶ)
        Route::controller(\App\Http\Controllers\Ondemand\SheetController::class)->group(function () {
            Route::get('/', 'dashboard')->name('dashboard');
            Route::get('sheet', 'sheet')->name('sheet');
            Route::get('{script}', 'script')->where('script', 'chat\.js|interpret\.js')->name('script');
            Route::prefix('api')->name('api.')->group(function () {
                Route::get('suggest', 'suggest')->name('suggest');
                Route::post('prices', 'prices')->name('prices');
                Route::post('basis', 'basis')->name('basis');
                Route::get('similar', 'similar')->name('similar');
                Route::get('past/{id}', 'past')->whereNumber('id')->name('past');
                Route::get('saved', 'savedList')->name('saved');
                Route::get('saved/{id}', 'savedShow')->name('saved.show');
                Route::post('save', 'save')->name('save');
                Route::post('delete', 'delete')->name('delete');
            });
        });

        // 表示の設定の保存(SuperAdmin だけ。画面は superadmin.ondemand_access.index)
        Route::put('access', [\App\Http\Controllers\Ondemand\AccessController::class, 'save'])->name('access.save');

        // スケジュールボード
        // 作業明細の Excel の取り込み
        Route::controller(\App\Http\Controllers\Ondemand\ImportController::class)->prefix('import')->name('import.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('preview', 'preview')->name('preview');
            Route::post('store', 'store')->name('store');
            Route::post('undo', 'undo')->name('undo');
        });
        // 単価マスター
        Route::controller(\App\Http\Controllers\Ondemand\PriceMasterController::class)->prefix('master')->name('master.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('draft', 'draft')->name('draft');
            Route::post('status', 'status')->name('status');
            Route::post('paper-months', 'paperMonths')->name('paper_months');
            Route::post('raise', 'raise')->name('raise');
            Route::post('{master}/entries', 'storeEntry')->whereNumber('master')->name('entries.store');
            Route::delete('{master}/entries/{entry}', 'destroyEntry')->whereNumber(['master', 'entry'])->name('entries.destroy');
        });
        // 年間予定と可変カレンダー
        Route::controller(\App\Http\Controllers\Ondemand\YearlyController::class)->prefix('yearly')->name('yearly.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('register', 'register')->name('register');
            Route::post('skip', 'skip')->name('skip');
            Route::get('estimate/{ticket}', 'estimate')->whereNumber('ticket')->name('estimate');
        });
        Route::controller(\App\Http\Controllers\Ondemand\BoardController::class)->group(function () {
            Route::get('board', 'index')->name('board');
            Route::patch('board/colors/{colorKey}', 'updateColorAssignment')->name('board.color.update');
            Route::post('board/colors/reorder', 'reorderColorAssignments')->name('board.color.reorder');
        });
        Route::controller(\App\Http\Controllers\Ondemand\TicketController::class)->prefix('tickets')->name('tickets.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('create', 'create')->name('create');
            Route::get('csv/sample', 'downloadSample')->name('csv.sample');
            Route::post('csv/analyze', 'analyzeCsv')->name('csv.analyze');
            Route::post('csv/import', 'importCsv')->name('csv.import');
            Route::post('/', 'store')->name('store');
            Route::get('{ticket}/edit', 'edit')->whereNumber('ticket')->name('edit');
            Route::post('{ticket}', 'update')->whereNumber('ticket')->name('update');
            Route::patch('{ticket}', 'patch')->whereNumber('ticket')->name('patch');
            Route::post('{ticket}/image', 'updateImage')->whereNumber('ticket')->name('image');
            Route::patch('{ticket}/archive', 'archive')->whereNumber('ticket')->name('archive');
            Route::delete('{ticket}', 'destroy')->whereNumber('ticket')->name('destroy');
        });
        Route::controller(\App\Http\Controllers\Ondemand\SalesRepController::class)->prefix('sales-reps')->name('sales_reps.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('bulk', 'bulkStore')->name('bulkStore');
            Route::post('reorder', 'reorder')->name('reorder');
            Route::patch('{salesRep}', 'update')->name('update');
            Route::delete('{salesRep}', 'destroy')->name('destroy');
        });

        // 精算
        Route::controller(\App\Http\Controllers\Ondemand\SettlementController::class)->group(function () {
            Route::get('estimates', 'estimates')->name('estimates.index');
            Route::get('settlements', 'index')->name('settlements.index');
            Route::get('settlements/{code}', 'show')->where('code', '[0-9a-f\-]+')->name('settlements.show');
            Route::post('api/settlement', 'save')->name('api.settlement.save');
        });

        // 過去の案件（参考資料）
        Route::controller(\App\Http\Controllers\Ondemand\JobController::class)->group(function () {
        Route::get('clients', 'index')->name('clients.index');
        Route::get('clients/{client}', 'client')->name('clients.show');
        Route::get('clients/{client}/jobs/{job}', 'show')->name('jobs.show');
        Route::post('clients/{client}/jobs/{job}/merge', 'merge')->name('jobs.merge');
        Route::post('clients/{client}/jobs/{job}/split', 'split')->name('jobs.split');
        Route::post('clients/{client}/jobs/{job}/reset', 'reset')->name('jobs.reset');
        Route::put('clients/{client}/jobs/{job}/note', [\App\Http\Controllers\Ondemand\JobController::class, 'note'])->name('jobs.note');
        });
    });
