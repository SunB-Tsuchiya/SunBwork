<?php

namespace App\Http\Controllers\Ondemand;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Ondemand\Concerns\AuthorizesOndemand;
use App\Models\Company;
use App\Models\Department;
use App\Models\Ondemand\OndemandAccessSetting;
use App\Models\Ondemand\OndemandViewer;
use App\Models\User;
use App\Services\Ondemand\Access;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** オンデマンドの表示の設定(SuperAdmin だけ) */
class AccessController extends Controller
{
    use AuthorizesOndemand;

    private const EMPLOYMENT_PRIORITY = ['regular' => 1, 'contract' => 2, 'dispatch' => 3, 'outsource' => 4];

    /** 「Admin権限管理」の画面に渡す内容。サン・ブレーンの会社がない・表が読めないときは null */
    public function settings(Request $request): ?array
    {
        // 元からある画面に載せているので、オンデマンド側の不調で画面ごと止めない
        try {
            return $this->readSettings($request);
        } catch (QueryException $e) {
            report($e);

            return null;
        }
    }

    private function readSettings(Request $request): ?array
    {
        if (! Company::where('company_type', 'sunbrain')->exists()) {
            return null;
        }
        $companyId = $this->companyId($request);
        $viewers = OndemandViewer::where('company_id', $companyId)->pluck('user_id')->flip();

        $users = $this->targets($companyId)->sortBy([
            fn ($a, $b) => (self::EMPLOYMENT_PRIORITY[$a->employment_type ?? 'regular'] ?? 99) <=> (self::EMPLOYMENT_PRIORITY[$b->employment_type ?? 'regular'] ?? 99),
            fn ($a, $b) => ($a->positionTitle?->sort_order ?? 9999) <=> ($b->positionTitle?->sort_order ?? 9999),
            fn ($a, $b) => strcmp((string) $a->name, (string) $b->name),
        ])->values()->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'department_id' => $u->department_id,
            'department_name' => $u->department?->name,
            'position_title' => $u->positionTitle?->name,
            'employment_type' => $u->employment_type ?? 'regular',
            'enabled' => $viewers->has($u->id),
        ]);

        return [
            'enabled' => (bool) OndemandAccessSetting::where('company_id', $companyId)->value('enabled'),
            'users' => $users,
            'departments' => Department::where('company_id', $companyId)->orderBy('sort_order')->orderBy('id')->get(['id', 'name']),
        ];
    }

    public function save(Request $request)
    {
        $companyId = $this->companyId($request);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'items' => ['present', 'array', 'max:2000'],
            'items.*.user_id' => ['required', 'integer'],
            'items.*.enabled' => ['required', 'boolean'],
        ]);
        // 対象の人だけを受け付け、変わらない行は触らない
        $allowed = $this->targets($companyId)->pluck('id')->flip();
        $changed = 0;
        DB::transaction(function () use ($data, $companyId, $allowed, $request, &$changed) {
            OndemandAccessSetting::updateOrCreate(
                ['company_id' => $companyId],
                ['enabled' => $data['enabled'], 'updated_by' => $request->user()->id]
            );
            foreach ($data['items'] as $item) {
                if (! $allowed->has($item['user_id'])) {
                    continue;
                }
                $key = ['company_id' => $companyId, 'user_id' => $item['user_id']];
                if ($item['enabled']) {
                    $row = OndemandViewer::firstOrCreate($key, ['granted_by' => $request->user()->id]);
                    $changed += $row->wasRecentlyCreated ? 1 : 0;
                } else {
                    $changed += OndemandViewer::where($key)->delete();
                }
            }
        });

        return response()->json(['ok' => true, 'changed' => $changed]);
    }

    private function companyId(Request $request): int
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        return $this->ondemandCompanyId($request->user());
    }

    /** 閲覧を選べる人。所属や役割でもともと使える人と SuperAdmin は除く */
    private function targets(int $companyId)
    {
        return User::with(['department:id,name', 'positionTitle'])
            ->where('company_id', $companyId)->where('is_ghost', false)->get()
            ->reject(fn (User $u) => $u->isSuperAdmin() || Access::belongs($u));
    }
}
