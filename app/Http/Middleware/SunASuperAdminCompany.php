<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Services\SunA\Sales\SunaCompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SuperAdmin の「権限管理」から、サンエー印刷の設定を開くときの会社を決める。
 * 切替中の会社がサンエー印刷ならそれ、そうでなければ最初の対象会社(SuperAdmin の会社切替は変えない)。
 */
class SunASuperAdminCompany
{
    public function handle(Request $request, Closure $next): Response
    {
        $context = (int) session('superadmin_context.company_id');
        $companyId = $context && SunaCompanyContext::isEligible($context)
            ? $context
            : Company::orderBy('id')->pluck('id')->first(fn ($id) => SunaCompanyContext::isEligible((int) $id));
        abort_unless($companyId, 404, 'サンエー印刷の会社が登録されていません。');

        $request->attributes->set('suna_company_id', (int) $companyId);
        SunaCompanyContext::set((int) $companyId);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        SunaCompanyContext::clear();
    }
}
