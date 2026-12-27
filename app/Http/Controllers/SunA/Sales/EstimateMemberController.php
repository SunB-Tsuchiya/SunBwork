<?php

namespace App\Http\Controllers\SunA\Sales;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\SunA\Sales\EstimateMember;
use App\Models\User;
use App\Services\Portfolio\MemberList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** SuperAdmin の「権限管理 → サンエー見積 表示設定」。対象はサンエー印刷に登録している人だけ */
class EstimateMemberController extends Controller
{
    public function index(Request $request)
    {
        $companyId = (int) $request->attributes->get('suna_company_id');
        $users = MemberList::sort($this->targets($companyId)->with(['department:id,name', 'positionTitle:id,name,sort_order'])->get());
        $members = EstimateMember::where('company_id', $companyId)->pluck('user_id')->flip();

        return Inertia::render('SunA/Sales/EstimateMembers', [
            'users' => $users->map(fn (User $u) => MemberList::row($u) + ['enabled' => $members->has($u->id)])->values(),
            'departments' => Department::whereIn('id', $users->pluck('department_id')->filter()->unique())
                ->orderBy('sort_order')->orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request)
    {
        $companyId = (int) $request->attributes->get('suna_company_id');
        $items = $request->validate([
            'items' => ['present', 'array', 'max:2000'],
            'items.*.user_id' => ['required', 'integer'],
            'items.*.enabled' => ['required', 'boolean'],
        ])['items'];

        // サンエー印刷の人だけを受け付け、変わらない行は触らない
        $allowed = $this->targets($companyId)->pluck('id')->flip();
        $changed = 0;
        DB::transaction(function () use ($items, $allowed, $companyId, $request, &$changed) {
            foreach ($items as $item) {
                if (! $allowed->has($item['user_id'])) {
                    continue;
                }
                if ($item['enabled']) {
                    $row = EstimateMember::updateOrCreate(['user_id' => $item['user_id']], ['company_id' => $companyId]);
                    if ($row->wasRecentlyCreated) {
                        $row->update(['granted_by' => $request->user()->id]);
                        $changed++;
                    }
                } else {
                    $changed += EstimateMember::where('user_id', $item['user_id'])->delete();
                }
            }
        });

        return response()->json(['ok' => true, 'changed' => $changed]);
    }

    private function targets(int $companyId)
    {
        return User::where('company_id', $companyId)->where('user_role', '!=', 'superadmin');
    }
}
