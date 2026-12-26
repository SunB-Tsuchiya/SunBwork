<?php

namespace App\Http\Controllers\Ondemand;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Ondemand\Concerns\AuthorizesOndemand;
use App\Models\Department;
use App\Models\Ondemand\OndemandColorAssignment;
use App\Models\Ondemand\OndemandTicket;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** スケジュールボード。見るのはサン・ブレーンの全員、操作はオンデマンドの人だけ */
class BoardController extends Controller
{
    use AuthorizesOndemand;

    public function index(Request $request)
    {
        [$companyId, $canManage] = $this->access($request->user());

        $tickets = OndemandTicket::with(['user:id,name', 'worker:id,name', 'salesRepEntry:id,name,company'])
            ->where('company_id', $companyId)
            ->where('status', '!=', OndemandTicket::STATUS_DELETED)
            ->orderByDesc('updated_at')
            ->get()
            // 見積は金額が入るので、閲覧だけの人には番号も渡さない
            ->each(fn (OndemandTicket $t) => $canManage ?: $t->makeHidden('sheet_code'));

        $this->seedColors($companyId);

        return inertia('Ondemand/Board', [
            'tickets' => $tickets,
            'statuses' => OndemandTicket::STATUS_LABELS,
            'canManage' => $canManage,
            'workers' => $this->workers($companyId),
            'colorAssignments' => OndemandColorAssignment::where('company_id', $companyId)->orderBy('sort_order')
                ->get(['id', 'color_key', 'user_id', 'sort_order']),
        ]);
    }

    public function updateColorAssignment(Request $request, string $colorKey)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $data = $request->validate(['user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('company_id', $companyId)]]);
        OndemandColorAssignment::where('company_id', $companyId)->where('color_key', $colorKey)
            ->update(['user_id' => $data['user_id'] ?? null]);

        return response()->json(['ok' => true]);
    }

    public function reorderColorAssignments(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $data = $request->validate([
            'orders' => ['required', 'array'],
            'orders.*.color_key' => ['required', 'string', 'max:20'],
            'orders.*.sort_order' => ['required', 'integer', 'min:0', 'max:200'],
        ]);
        DB::transaction(function () use ($data, $companyId) {
            foreach ($data['orders'] as $item) {
                OndemandColorAssignment::where('company_id', $companyId)->where('color_key', $item['color_key'])
                    ->update(['sort_order' => $item['sort_order']]);
            }
        });

        return response()->json(['ok' => true]);
    }

    /** @return array{0:int,1:bool} 会社IDと、操作できるかどうか */
    private function access($user): array
    {
        try {
            return [$this->ondemandCompanyId($user), true];
        } catch (HttpException $e) {
            abort_unless($e->getStatusCode() === 403 && $user->company?->company_type === 'sunbrain', $e->getStatusCode());

            return [(int) $user->company_id, false];
        }
    }

    private function workers(int $companyId)
    {
        $departments = Department::where('company_id', $companyId)->where('module', 'ondemand')->pluck('id');

        return User::whereIn('department_id', $departments)->where('is_ghost', false)->orderBy('name')->get(['id', 'name']);
    }

    private function seedColors(int $companyId): void
    {
        if (OndemandColorAssignment::where('company_id', $companyId)->exists()) {
            return;
        }
        $now = now();
        OndemandColorAssignment::insertOrIgnore(array_map(fn ($color, $i) => [
            'company_id' => $companyId, 'color_key' => $color, 'sort_order' => $i, 'created_at' => $now, 'updated_at' => $now,
        ], OndemandColorAssignment::COLORS, array_keys(OndemandColorAssignment::COLORS)));
    }
}
