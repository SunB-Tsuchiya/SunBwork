<?php

namespace App\Http\Controllers\SalesAnalysis;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SalesAnalysis\Concerns\ResolvesSalesAnalysisCompany;
use App\Http\Controllers\SalesAnalysis\Concerns\ResolvesSalesAnalysisRoutePrefix;
use App\Services\SalesAnalysis\SalesDepartments;
use App\Services\SalesAnalysis\SalesDirectImportService;
use App\Services\SalesAnalysis\SalesOrderChannels;
use App\Services\SalesAnalysis\SalesQueryService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * 売上分析のホーム画面。ファイルの区切り（年次/半期/月次）に関係なく、
 * 部署・年度・月単位でどこまでデータが揃っているかを一覧できるようにする
 * （2026-09-03 Codexレビュー2回目 9〜13章）。
 */
class RegistrationStatusController extends Controller
{
    use ResolvesSalesAnalysisRoutePrefix, ResolvesSalesAnalysisCompany;

    public function __construct(private SalesQueryService $queryService)
    {
    }

    public function index()
    {
        $companyId = $this->salesAnalysisCompanyId();

        return Inertia::render('SalesAnalysis/RegistrationStatus', [
            'routePrefix' => $this->salesAnalysisRoutePrefix(),
            'hasCompanySelected' => $companyId !== null,
            'departmentLabels' => $companyId !== null ? SalesDepartments::labelsFor($companyId) : [],
            'enabledDepartmentKeys' => $companyId !== null ? SalesDepartments::enabledKeysFor($companyId) : [],
            'supportsOrderChannels' => $companyId !== null && SalesOrderChannels::supportsChannelsFor($companyId),
        ]);
    }

    public function data(Request $request)
    {
        $companyId = $this->requireSalesAnalysisCompanyId();

        $data = $request->validate([
            'department_key' => ['required', 'string', Rule::in(SalesDepartments::enabledKeysFor($companyId))],
        ]);

        return response()->json([
            'department_key' => $data['department_key'],
            'as_of' => now()->toDateString(),
            'years' => $this->queryService->forCompany($companyId)->registrationStatusByDepartment($data['department_key']),
        ]);
    }

    /** 「独自受注」タブ（サン・ブレーンのみ）。B は月別、A は部署別の登録状況 */
    public function direct(SalesDirectImportService $service)
    {
        $companyId = $this->requireSalesAnalysisCompanyId();
        abort_unless(SalesOrderChannels::supportsChannelsFor($companyId), 422, '独自受注は、サン・ブレーンだけが使えます。');

        return response()->json(['years' => $service->registrationStatus($companyId)]);
    }

    public function files(Request $request)
    {
        $companyId = $this->requireSalesAnalysisCompanyId();

        $data = $request->validate([
            'department_key' => ['required', 'string', Rule::in(SalesDepartments::enabledKeysFor($companyId))],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        return response()->json([
            'files' => $this->queryService->forCompany($companyId)->registrationStatusFiles($data['department_key'], (int) $data['year']),
        ]);
    }
}
