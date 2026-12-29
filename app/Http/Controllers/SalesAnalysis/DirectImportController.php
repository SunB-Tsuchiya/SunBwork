<?php

namespace App\Http\Controllers\SalesAnalysis;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SalesAnalysis\Concerns\ResolvesSalesAnalysisCompany;
use App\Http\Controllers\SalesAnalysis\Concerns\ResolvesSalesAnalysisRoutePrefix;
use App\Services\SalesAnalysis\Exceptions\SalesImportConfirmException;
use App\Services\SalesAnalysis\SalesDepartments;
use App\Services\SalesAnalysis\SalesDirectImportService;
use App\Services\SalesAnalysis\SalesOrderChannels;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

/**
 * サン・ブレーンの独自受注の取込画面（SBDIRECT_PLAN1.md §6）。
 * 作業明細（企画_2026年_独自.xlsx など）と受注の一覧（SB独自_2026.xlsx）をまとめて受け取り、確認してから確定する。
 */
class DirectImportController extends Controller
{
    use ResolvesSalesAnalysisCompany, ResolvesSalesAnalysisRoutePrefix;

    /** PHP の max_file_uploads（既定20）を超えた分は、警告なく捨てられるため、先に止める */
    public const MAX_FILES = 20;

    public function __construct(private SalesDirectImportService $service)
    {
    }

    public function create()
    {
        $companyId = $this->salesAnalysisCompanyId();
        $supported = $companyId !== null && SalesOrderChannels::supportsChannelsFor($companyId);

        return Inertia::render('SalesAnalysis/DirectImport', [
            'routePrefix' => $this->salesAnalysisRoutePrefix(),
            'hasCompanySelected' => $companyId !== null,
            'supported' => $supported,
            'maxFiles' => self::MAX_FILES,
            'departmentLabels' => $supported ? SalesDepartments::labelsFor($companyId) : [],
            'status' => $supported ? $this->service->status($companyId) : [],
        ]);
    }

    public function preview(Request $request)
    {
        $companyId = $this->requireSupportedCompanyId();
        $request->validate([
            'files' => ['required', 'array', 'max:' . self::MAX_FILES],
            'files.*' => ['required', 'file', 'extensions:xlsx', 'max:10240'],
        ]);

        $this->raiseLimits();

        // 非公開領域へ一時保存し、読み終えたら必ず消す。元のファイル名はパスに使わない
        $stored = $uploads = [];
        try {
            foreach ($request->file('files') as $file) {
                $stored[] = $path = $file->store('sales_imports', 'local');
                $uploads[] = ['path' => Storage::disk('local')->path($path), 'filename' => basename($file->getClientOriginalName())];
            }
            $result = $this->service->preview($companyId, Auth::id(), $uploads);
        } finally {
            Storage::disk('local')->delete($stored);
        }

        return response()->json($result, $result['valid'] ? 200 : 422);
    }

    public function store(Request $request)
    {
        $companyId = $this->requireSupportedCompanyId();
        $data = $request->validate(['preview_token' => ['required', 'string', 'max:100']]);

        $this->raiseLimits();

        try {
            $result = $this->service->confirm($data['preview_token'], $companyId, Auth::id());
        } catch (SalesImportConfirmException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($result + ['status' => $this->service->status($companyId)]);
    }

    /** 数年分をまとめて取り込むと300MB近く使うため、この処理の間だけ上限を上げる（オンデマンドの取込と同じ） */
    private function raiseLimits(): void
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(300);
    }

    private function requireSupportedCompanyId(): int
    {
        $companyId = $this->requireSalesAnalysisCompanyId();
        abort_unless(SalesOrderChannels::supportsChannelsFor($companyId), 422, '独自受注の取込は、サン・ブレーンだけが使えます。');

        return $companyId;
    }
}
