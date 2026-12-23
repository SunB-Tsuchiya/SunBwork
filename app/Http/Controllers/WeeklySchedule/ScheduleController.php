<?php

namespace App\Http\Controllers\WeeklySchedule;

use App\Http\Controllers\Controller;
use App\Http\Requests\WeeklySchedule\RowRequest;
use App\Models\Team;
use App\Models\User;
use App\Models\WeeklySchedule\WeeklyScheduleRow;
use App\Services\WeeklySchedule\WeeklyScheduleAccess as Access;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * 週間スケジュール（WSCHED_PLAN1.md）。画面は Pages/WeeklySchedule/Index.vue。
 * 週の起点は月曜日。日付は JST（Asia/Tokyo）で扱う。
 */
class ScheduleController extends Controller
{
    /** 週の起点（月曜）を JST で解決する。指定が無い・不正なら今週 */
    public static function resolveWeekStart(?string $week): Carbon
    {
        try {
            $base = $week && preg_match('/^\d{4}-\d{2}-\d{2}$/', $week)
                ? Carbon::createFromFormat('Y-m-d', $week, 'Asia/Tokyo')
                : Carbon::now('Asia/Tokyo');
        } catch (\Throwable) {
            $base = Carbon::now('Asia/Tokyo');
        }

        return $base->startOfWeek(Carbon::MONDAY)->startOfDay();
    }

    /** 閲覧権限を確認し、画面で使うチーム一覧を返す。チーム変更に追従するため、今週以降の行を現在のチームへ付け替えておく */
    private function authorizeView(Request $request): Collection
    {
        $user = $request->user();
        abort_unless($user && Access::canView($user), 403);
        app(\App\Services\WeeklySchedule\WeeklyScheduleRollover::class)->realign(self::resolveWeekStart(null));

        return Access::visibleTeams($user);
    }

    /** 1行を画面へ返す形に整える */
    public static function formatRow(User $actor, WeeklyScheduleRow $r): array
    {
        $r->loadMissing(['team', 'updatedByUser:id,name']);

        return [
            'id' => $r->id,
            'user_id' => $r->user_id,
            'client_name' => $r->client_name,
            'client_id' => $r->client_id,
            'item_name' => $r->item_name,
            'project_job_id' => $r->project_job_id,
            'is_new' => (bool) $r->is_new,
            'sales_rep_name' => $r->sales_rep_name,
            'page_count' => $r->page_count,
            'note' => $r->note,
            'sort_order' => $r->sort_order,
            // 最終更新（JST 表示）。更新済チェックの代わり
            'updated_at' => $r->updated_at?->copy()->timezone('Asia/Tokyo')->format('n/j H:i'),
            'updated_by_name' => $r->updatedByUser?->name,
            'can_edit' => Access::canEditRow($actor, $r),
        ];
    }

    /** 1チーム分の表データ（担当者ごとの塊）を組み立てる */
    public static function buildTeamTable(User $actor, Team $team, Carbon $weekStart): array
    {
        $assignees = Access::assignees($team);
        $rows = WeeklyScheduleRow::with(['team', 'updatedByUser:id,name'])
            ->where('team_id', $team->id)
            ->whereDate('week_start', $weekStart->toDateString())
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->groupBy('user_id');

        $canManage = Access::canManageTeam($actor, $team);
        $format = fn (WeeklyScheduleRow $r) => self::formatRow($actor, $r);

        $groups = [];
        foreach ($assignees as $a) {
            $groups[] = [
                'user_id' => $a->id,
                'name' => $a->name,
                'former' => false,
                'can_add' => Access::canCreateFor($actor, $team, $a->id),
                'rows' => ($rows->get($a->id) ?? collect())->map($format)->values()->all(),
            ];
        }
        // チームから外れた（または派遣・外注になった）人の既存行は消さず、末尾に残す
        $known = $assignees->pluck('id')->all();
        $names = User::whereIn('id', $rows->keys()->diff($known))->pluck('name', 'id');
        foreach ($rows as $uid => $list) {
            if (in_array($uid, $known, true)) {
                continue;
            }
            $groups[] = [
                'user_id' => $uid,
                'name' => $names[$uid] ?? '（不明）',
                'former' => true,
                'can_add' => false,
                'rows' => $list->map($format)->values()->all(),
            ];
        }

        return [
            'team' => ['id' => $team->id, 'name' => $team->name],
            'can_manage' => $canManage,
            'groups' => $groups,
        ];
    }

    public function index(Request $request)
    {
        $teams = $this->authorizeView($request);
        $user = $request->user();

        $team = $teams->firstWhere('id', (int) $request->query('team')) ?? $teams->first();
        $weekStart = self::resolveWeekStart($request->query('week'));
        $thisWeek = self::resolveWeekStart(null);

        return Inertia::render('WeeklySchedule/Index', [
            'routePrefix' => Str::before($request->route()->getName(), '.weekly_schedule.'),
            'teams' => $teams->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->values(),
            'table' => $team ? self::buildTeamTable($user, $team, $weekStart) : null,
            // 「前週からコピー」の確認表示用（誰の分が、どの週から入るか）
            'copy' => $team ? (function () use ($user, $team, $weekStart) {
                $plan = $this->copyPlan($user, $team, $weekStart);

                return ['source_week' => $plan['source_week'], 'names' => $plan['names']];
            })() : ['source_week' => null, 'names' => []],
            'week' => [
                'start' => $weekStart->toDateString(),
                'end' => $weekStart->copy()->addDays(4)->toDateString(), // 月〜金
                'prev' => $weekStart->copy()->subWeek()->toDateString(),
                'next' => $weekStart->copy()->addWeek()->toDateString(),
                'this' => $thisWeek->toDateString(),
                'is_this_week' => $weekStart->equalTo($thisWeek),
            ],
        ]);
    }

    /** その担当者の並びの末尾（sort_order）を返す */
    private function nextSortOrder(int $teamId, string $weekStart, int $userId): int
    {
        return (int) WeeklyScheduleRow::where('team_id', $teamId)
            ->whereDate('week_start', $weekStart)->where('user_id', $userId)->max('sort_order') + 1;
    }

    /** 行の追加。担当はメンバーなら自分に固定（WeeklyScheduleAccess::canCreateFor） */
    public function store(RowRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $team = Team::findOrFail($data['team_id']);
        abort_unless(Access::canView($user) && Access::canCreateFor($user, $team, (int) $data['user_id']), 403);

        $weekStart = self::resolveWeekStart($data['week_start'])->toDateString();
        $row = WeeklyScheduleRow::create(array_merge($data, [
            'company_id' => $team->company_id,
            'week_start' => $weekStart,
            'client_name' => $data['client_name'] ?? '',
            'item_name' => $data['item_name'] ?? '',
            'sort_order' => $this->nextSortOrder($team->id, $weekStart, (int) $data['user_id']),
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]));

        return response()->json(['row' => self::formatRow($user, $row)], 201);
    }

    /** 行の更新（送られた項目だけ）。担当の付け替えはチームの管理者のみ */
    public function update(RowRequest $request, WeeklyScheduleRow $row): JsonResponse
    {
        $user = $request->user();
        $row->loadMissing('team');
        abort_unless(Access::canView($user) && Access::canEditRow($user, $row), 403);

        $data = $request->validated();
        if (isset($data['user_id']) && (int) $data['user_id'] !== (int) $row->user_id) {
            abort_unless(Access::canManageTeam($user, $row->team) && Access::canCreateFor($user, $row->team, (int) $data['user_id']), 403);
            $data['sort_order'] = $this->nextSortOrder($row->team_id, $row->week_start->toDateString(), (int) $data['user_id']);
        }
        if (array_key_exists('client_name', $data)) {
            $data['client_name'] = $data['client_name'] ?? '';
        }
        if (array_key_exists('item_name', $data)) {
            $data['item_name'] = $data['item_name'] ?? '';
        }
        $row->fill($data);
        $row->updated_by = $user->id;
        $row->save();   // 変更が無くても更新者を残したい場合は touch が必要だが、保存時のみ更新日時が動く

        return response()->json(['row' => self::formatRow($user, $row->fresh())]);
    }

    public function destroy(Request $request, WeeklyScheduleRow $row): JsonResponse
    {
        $user = $request->user();
        $row->loadMissing('team');
        abort_unless(Access::canView($user) && Access::canEditRow($user, $row), 403);
        $row->delete();

        return response()->json(['ok' => true]);
    }

    /** 行のコピー（同じ週・同じ担当の、元の行の直後に挿入） */
    public function duplicate(Request $request, WeeklyScheduleRow $row): JsonResponse
    {
        $user = $request->user();
        $row->loadMissing('team');
        abort_unless(Access::canView($user) && Access::canEditRow($user, $row), 403);

        $copy = \DB::transaction(function () use ($row, $user) {
            // 元の行より後ろを 1 つずつずらして、直後に入れる
            WeeklyScheduleRow::where('team_id', $row->team_id)->whereDate('week_start', $row->week_start->toDateString())
                ->where('user_id', $row->user_id)->where('sort_order', '>', $row->sort_order)->increment('sort_order');

            return WeeklyScheduleRow::create(array_merge(
                $row->only(['company_id', 'team_id', 'user_id', 'client_name', 'client_id', 'item_name', 'project_job_id', 'is_new', 'sales_rep_name', 'page_count', 'note']),
                ['week_start' => $row->week_start->toDateString(), 'sort_order' => $row->sort_order + 1, 'created_by' => $user->id, 'updated_by' => $user->id]
            ));
        });

        return response()->json(['row' => self::formatRow($user, $copy)], 201);
    }

    /** 同じ担当者内の並べ替え。ids の順に sort_order を振り直す（自分が編集できる行だけ） */
    public function reorder(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer']]);
        $rows = WeeklyScheduleRow::with('team')->whereIn('id', $data['ids'])->get()->keyBy('id');
        abort_unless($rows->count() === count($data['ids']), 422);
        abort_unless($rows->pluck('user_id')->unique()->count() === 1
            && $rows->pluck('team_id')->unique()->count() === 1
            && $rows->map(fn ($r) => $r->week_start->toDateString())->unique()->count() === 1, 422);
        foreach ($rows as $r) {
            abort_unless(Access::canView($user) && Access::canEditRow($user, $r), 403);
        }

        \DB::transaction(function () use ($data, $rows) {
            foreach ($data['ids'] as $i => $id) {
                $rows[$id]->forceFill(['sort_order' => $i + 1])->saveQuietly();
            }
        });

        return response()->json(['ok' => true]);
    }

    /**
     * 「前週からコピー」の対象を求める（画面の確認表示と、実際のコピーで同じ規則を使う）。
     * 規則は自動コピー（WeeklyScheduleRollover）と同じ:
     *  - コピー元は、対象週より前で、全チームを通じて直前にデータがある週
     *  - 対象週に（どのチームでも）1行もない担当者の分だけ。すでに1行でもある人は触らない
     *  - コピー先はこのチーム。自分が行を追加してよい担当者（メンバーは自分、リーダーはチーム全員）に限る
     *
     * @return array{source_week: ?string, rows: Collection, names: array<int, string>}
     */
    private function copyPlan(User $actor, Team $team, Carbon $target): array
    {
        $teamIds = \App\Models\WeeklySchedule\WeeklyScheduleTeam::pluck('team_id')->all();
        $sourceWeek = WeeklyScheduleRow::whereIn('team_id', $teamIds)->whereDate('week_start', '<', $target->toDateString())->max('week_start');
        if (! $sourceWeek) {
            return ['source_week' => null, 'rows' => collect(), 'names' => []];
        }
        $sourceWeek = substr((string) $sourceWeek, 0, 10);

        $filled = WeeklyScheduleRow::whereIn('team_id', $teamIds)->whereDate('week_start', $target->toDateString())->pluck('user_id')->unique()->all();
        $candidates = Access::assignees($team)
            ->filter(fn ($a) => ! in_array($a->id, $filled, true) && Access::canCreateFor($actor, $team, $a->id));

        $rows = WeeklyScheduleRow::whereIn('team_id', $teamIds)->whereDate('week_start', $sourceWeek)
            ->whereIn('user_id', $candidates->pluck('id')->all())
            ->orderBy('user_id')->orderBy('team_id')->orderBy('sort_order')->orderBy('id')->get();
        $names = $candidates->filter(fn ($a) => $rows->contains('user_id', $a->id))->pluck('name')->values()->all();

        return ['source_week' => $sourceWeek, 'rows' => $rows, 'names' => $names];
    }

    /**
     * 前週からコピー。対象週にまだ1行もない担当者の分だけ、直前の週の内容（備考・★も）をコピーする。
     * 入力済みの人の行は変更しない（上書き・重複・削除した行の復活が起きない）。最終更新の日時・更新者は元の行のまま。
     */
    public function copyPrevious(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'week_start' => ['required', 'date_format:Y-m-d'],
        ]);
        $team = Team::findOrFail($data['team_id']);
        abort_unless(Access::canView($user) && Access::isScheduleTeam($team), 403);

        $target = self::resolveWeekStart($data['week_start']);
        $copied = 0;
        $plan = null;
        \DB::transaction(function () use ($user, $team, $target, &$copied, &$plan) {
            $plan = $this->copyPlan($user, $team, $target);
            $order = [];
            foreach ($plan['rows'] as $r) {
                $copy = $r->replicate();
                $copy->team_id = $team->id;
                $copy->week_start = $target->toDateString();
                $copy->sort_order = $order[$r->user_id] = ($order[$r->user_id] ?? 0) + 1;
                $copy->created_by = $user->id;
                // 内容は変えていないので、最終更新の日時と更新者は元のまま
                $copy->timestamps = false;
                $copy->created_at = now();
                $copy->updated_at = $r->updated_at;
                $copy->save();
                $copied++;
            }
        });

        return response()->json(['copied' => $copied, 'source_week' => $plan['source_week'], 'users' => count($plan['names'])]);
    }

    /** 印刷用ページ（team=all で全チーム、数字で1チーム）。A4縦。閲覧できるチームだけが対象 */
    public function print(Request $request)
    {
        $teams = $this->authorizeView($request);
        $user = $request->user();
        $teamParam = $request->query('team');
        if ($teamParam !== 'all') {
            $teams = $teams->where('id', (int) $teamParam)->values();
        }
        abort_if($teams->isEmpty(), 404);

        $weekStart = self::resolveWeekStart($request->query('week'));

        return Inertia::render('WeeklySchedule/Print', [
            'routePrefix' => Str::before($request->route()->getName(), '.weekly_schedule.'),
            'tables' => $teams->map(fn ($t) => self::buildTeamTable($user, $t, $weekStart))->values(),
            'week' => ['start' => $weekStart->toDateString(), 'end' => $weekStart->copy()->addDays(4)->toDateString()],
        ]);
    }
}
