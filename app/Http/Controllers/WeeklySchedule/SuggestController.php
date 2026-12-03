<?php

namespace App\Http\Controllers\WeeklySchedule;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\PrepresSalesRep;
use App\Models\ProjectJob;
use App\Models\Team;
use App\Models\WeeklySchedule\WeeklyScheduleRow;
use App\Services\WeeklySchedule\WeeklyScheduleAccess as Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 週間スケジュールのオートコンプリート候補（WSCHED_PLAN1.md §7）。
 * kind=item（案件。選ぶとクライアント・営業・頁数が一括入力される）/ client / sales。
 * 検索は常に対象チームの会社で絞り込む。
 */
class SuggestController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && Access::canView($user), 403);

        $data = $request->validate([
            'kind' => ['required', 'in:item,client,sales'],
            'q' => ['nullable', 'string', 'max:100'],
            'team_id' => ['required', 'integer', 'exists:teams,id'],
        ]);
        $team = Team::findOrFail($data['team_id']);
        abort_unless(Access::isScheduleTeam($team), 403);

        $companyId = $team->company_id;
        // LIKE のワイルドカードを無効化して部分一致
        $q = addcslashes(trim($data['q'] ?? ''), '%_\\');
        $like = '%' . $q . '%';

        $items = match ($data['kind']) {
            'item' => ProjectJob::with('client:id,name')->forCompany($companyId)
                ->when($q !== '', fn ($w) => $w->where('title', 'like', $like))
                ->orderBy('completed')->orderByDesc('id')->limit(15)
                ->get(['id', 'title', 'client_id', 'sales_rep', 'sales_rep_id', 'page_count'])
                ->map(fn ($j) => [
                    'label' => $j->title,
                    'sub' => $j->client?->name,
                    'project_job_id' => $j->id,
                    'client_id' => $j->client_id,
                    'client_name' => $j->client?->name,
                    'item_name' => $j->title,
                    'sales_rep_name' => $j->sales_rep ?: null,
                    'page_count' => $j->page_count !== null ? (string) $j->page_count : null,
                ]),
            'client' => Client::forCompany($companyId)->active()
                ->when($q !== '', fn ($w) => $w->where('name', 'like', $like))
                ->orderBy('name')->limit(15)->get(['id', 'name'])
                ->map(fn ($c) => ['label' => $c->name, 'client_id' => $c->id, 'client_name' => $c->name]),
            'sales' => $this->salesNames($companyId, $q, $like),
        };

        return response()->json(['items' => $items->values()]);
    }

    /** 営業担当の候補: 営業担当マスタ・案件の営業・これまで入力済みの営業名を重複なしで */
    private function salesNames(int $companyId, string $q, string $like)
    {
        $names = PrepresSalesRep::query()
            ->when($q !== '', fn ($w) => $w->where('name', 'like', $like))
            ->pluck('name')
            ->merge(ProjectJob::forCompany($companyId)->whereNotNull('sales_rep')->where('sales_rep', '!=', '')
                ->when($q !== '', fn ($w) => $w->where('sales_rep', 'like', $like))
                ->distinct()->limit(30)->pluck('sales_rep'))
            ->merge(WeeklyScheduleRow::where('company_id', $companyId)->whereNotNull('sales_rep_name')->where('sales_rep_name', '!=', '')
                ->when($q !== '', fn ($w) => $w->where('sales_rep_name', 'like', $like))
                ->distinct()->limit(30)->pluck('sales_rep_name'))
            ->map(fn ($n) => trim($n))->filter()->unique()->sort()->take(15);

        return $names->map(fn ($n) => ['label' => $n, 'sales_rep_name' => $n]);
    }
}
