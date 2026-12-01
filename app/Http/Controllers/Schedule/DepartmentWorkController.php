<?php

namespace App\Http\Controllers\Schedule;

use App\Http\Controllers\Controller;
use App\Models\PersonalWorkEntry;
use App\Models\BroadProject;
use App\Models\ProjectJob;
use App\Models\ProjectJobAssignment;
use App\Models\ProgressCell;
use App\Models\User;
use App\Services\PersonalWorkSchedule;
use App\Services\WorkloadTrialAnalysis;
use App\Support\PersonalWorkActivities;
use App\Support\PersonalWorkPoints;
use App\Support\PersonalWorkRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Carbon\Carbon;
use Inertia\Inertia;

class DepartmentWorkController extends Controller
{
    public function __construct(private PersonalWorkSchedule $schedule, private WorkloadTrialAnalysis $trial) {}

    /** Read access is separate from the existing trial write permission. */
    protected function readContext(Request $request): array
    {
        $viewer = $request->user();
        abort_unless($this->schedule->available($viewer), 403);

        return [$viewer, null, []];
    }

    public function analysisPage(Request $request)
    {
        [, , $contextProps] = $this->readContext($request);
        if ($request->routeIs('schedule.*')) {
            return redirect()->route('superadmin.workload_analyzer.results', $request->query());
        }
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? now()->toDateString();

        return Inertia::render('Schedule/WorkAnalysis', ['initialDate' => $date, ...$contextProps]);
    }

    public function detailPage(Request $request)
    {
        [, , $contextProps] = $this->readContext($request);
        if ($request->routeIs('schedule.*')) {
            return redirect()->route('superadmin.workload_analyzer.details', $request->query());
        }
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? now()->toDateString();

        return Inertia::render('Schedule/WorkDetailAnalysis', ['initialDate' => $date, ...$contextProps]);
    }

    public function guidePage(Request $request)
    {
        [, , $contextProps] = $this->readContext($request);
        if ($request->routeIs('schedule.*')) {
            return redirect()->route('superadmin.workload_analyzer.guide', $request->query());
        }
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? now()->toDateString();

        return Inertia::render('Schedule/WorkloadGuide', ['initialDate' => $date, ...$contextProps]);
    }

    public function index(Request $request)
    {
        $viewer = $request->user();
        $context = $request->session()->get('superadmin_context.company_id');
        abort_unless($this->schedule->canViewDepartmentWork($viewer, $context === null ? null : (int) $context), 403);
        $params = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'user_id' => ['nullable', 'integer', 'min:1'],
            'score_version' => ['nullable', Rule::in(['trial_time_v2', 'trial_time_v3'])],
        ]);
        $date = $params['date'] ?? now()->toDateString();
        $holidays = array_column(app(\App\Services\ClerkCalendarHolidays::class)
            ->forCompany((int) $viewer->company_id, (int) substr($date, 0, 4)), 'date');
        $businessDay = function ($day, int $offset) use ($holidays) {
            do { $day->addDays($offset); }
            while ($day->isWeekend() || in_array($day->toDateString(), $holidays, true));
            return $day->toDateString();
        };
        $selected = Carbon::parse($date, 'Asia/Tokyo');
        if (!isset($params['date']) && ($selected->isWeekend() || in_array($date, $holidays, true))) {
            $date = $businessDay($selected->copy(), -1);
            $selected = Carbon::parse($date, 'Asia/Tokyo');
        }


        $users = (new \App\Services\DepartmentWorkDisplaySettings)->visible(
            User::where('company_id', $viewer->company_id)->where('department_id', $viewer->department_id), 'show_schedule')
            ->when(isset($params['user_id']), fn ($query) => $query->whereKey($params['user_id']))
            ->with(['assignment:id,code', 'userSetting'])
            ->ordered()->get(['id', 'name', 'company_id', 'department_id', 'assignment_id', 'sort_order']);
        abort_if(isset($params['user_id']) && $users->isEmpty(), 404);
        $userIds = $users->pluck('id')->all();
        $entries = PersonalWorkEntry::whereIn('user_id', $userIds)
            ->whereDate('work_date', $date)
            ->with(['projectJob.coordinators:id', 'projectJob:id,title,company_id,user_id,show_on_department_schedule', 'broadProject:id,name,company_id,department_id'])
            ->get()->groupBy('user_id');
        $events = $this->schedule->eventsForUsers($userIds, $date);
        $progressAssignmentIds = ProgressCell::whereIn('assignment_id', $events->pluck('project_job_assignment_id')->filter()->unique())
            ->pluck('assignment_id')->map(fn ($id) => (int) $id)->all();
        $accepted = DB::table('schedule_attendees')
            ->whereIn('user_id', $userIds)->where('status', 'accepted')
            ->whereIn('event_id', $events->pluck('id'))
            ->get(['event_id', 'user_id'])->groupBy('event_id');

        $eventByUser = collect($userIds)->mapWithKeys(fn ($id) => [$id => collect()]);
        $materializedSources = $events->filter(fn ($event) => $event->is_materialized_copy && $event->source_schedule_event_id)
            ->groupBy('user_id')->map(fn ($copies) => $copies->pluck('source_schedule_event_id')->map(fn ($id) => (int) $id));
        foreach ($events as $event) {
            if ($eventByUser->has($event->user_id)) {
                $eventByUser[$event->user_id]->push($event);
            }
            if ($event->is_company_event) {
                foreach ($accepted->get($event->id, collect()) as $attendee) {
                    if ($attendee->user_id !== $event->user_id && $eventByUser->has($attendee->user_id)
                        && ! $materializedSources->get($attendee->user_id, collect())->contains((int) $event->id)) {
                        $eventByUser[$attendee->user_id]->push($event);
                    }
                }
            }
        }

        $absences = app(\App\Services\PersonalAbsencePlans::class)->departmentItems($viewer, $users, $date);
        $people = $users->map(function (User $user) use ($viewer, $date, $entries, $eventByUser, $accepted, $progressAssignmentIds, $absences) {
            $personEvents = $eventByUser->get($user->id, collect())->unique('id')->values();
            $allEntries = $entries->get($user->id, collect());
            $personEntries = $allEntries->whereNull('source_event_id');
            $eventResults = $allEntries->whereNotNull('source_event_id')->keyBy('source_event_id');
            $occupancy = $this->schedule->occupancy($user, $date, $personEvents, $personEntries);
            $window = $this->schedule->workWindow($user, $date);
            $items = $personEvents->map(fn ($event) => $this->schedule->eventForViewer(
                $event, $viewer, $date, $user->id, $eventResults->get($event->id),
                $accepted->get($event->id, collect())->contains('user_id', $viewer->id),
                in_array((int) $event->project_job_assignment_id, $progressAssignmentIds, true)
            ))
                ->concat($personEntries->map(fn ($entry) => $this->schedule->entryForViewer($entry, $viewer, $window)))
                ->concat($absences->get($user->id, collect()))
                ->values();
            $results = $items->filter(fn ($item) => ! $item['private'] && filled($item['result_note']));
            $summary = $results->groupBy('work_category')->map(fn ($group) => [
                'count' => $group->count(),
                'quantities' => $group->filter(fn ($item) => $item['actual_quantity'] !== null && filled($item['actual_unit']))
                    ->groupBy('actual_unit')->map(fn ($unitItems) => $unitItems->sum('actual_quantity')),
            ]);
            return [
                'id' => $user->id,
                'name' => $user->name,
                'assignment' => $user->assignment?->code,
                'occupancy' => $occupancy,
                'items' => $items,
                'results' => $summary,
            ];
        });

        return response()->json([
            'date' => $date,
            'people' => $people,
            'previous_date' => $businessDay($selected->copy(), -1),
            'next_date' => $businessDay($selected->copy(), 1),
        ]);
    }

    public function options(Request $request)
    {
        $viewer = $request->user();
        abort_unless($this->schedule->personalAvailable($viewer), 403);
        $params = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'selected_id' => ['nullable', 'integer'],
            'selected_broad_id' => ['nullable', 'integer'],
            'include_completed' => ['nullable', 'boolean'],
        ]);
        $term = trim($params['q'] ?? '');
        $includeCompleted = $request->boolean('include_completed');
        $base = fn () => ProjectJob::query()
            ->where('company_id', $viewer->company_id)
            ->where(function ($query) use ($viewer) {
                $query->where('show_on_department_schedule', true)
                    ->orWhere('user_id', $viewer->id)
                    ->orWhereHas('coordinators', fn ($q) => $q->where('users.id', $viewer->id))
                    ->orWhereHas('teamMembers', fn ($q) => $q->where('user_id', $viewer->id))
                    ->orWhereHas('projectJobAssignments', fn ($q) => $q->where('user_id', $viewer->id));
            });
        $searchable = fn () => $base()->when(! $includeCompleted,
            fn ($query) => $query->where('completed', false));
        $matching = function ($query) use ($term) {
            if ($term === '') return;
            foreach (preg_split('/\s+/u', $term) as $word) {
                $like = '%'.addcslashes($word, '%_\\').'%';
                $query->where(function ($q) use ($like) {
                    $q->where('title', 'like', $like)
                        ->orWhere('jobcode', 'like', $like)
                        ->orWhereHas('client', fn ($client) => $client->where('name', 'like', $like));
                });
            }
        };
        $fields = ['id', 'title', 'jobcode', 'client_id', 'completed', 'show_on_department_schedule'];
        $load = fn ($query) => $query->with('client:id,name')->get($fields);
        $team = $load($searchable()->whereHas('teamMembers', fn ($q) => $q->where('user_id', $viewer->id))
            ->when($term !== '', $matching)->orderBy('completed')->orderByDesc('updated_at')->limit(10));

        $recentIds = PersonalWorkEntry::where('user_id', $viewer->id)->whereNotNull('project_job_id')
            ->orderByDesc('work_date')->orderByDesc('id')->limit(100)
            ->pluck('project_job_id')
            ->merge(ProjectJobAssignment::where('user_id', $viewer->id)->whereNotNull('project_job_id')
                ->orderByDesc('created_at')->limit(100)->pluck('project_job_id'))
            ->unique()->take(20)->values();
        $recent = $recentIds->isEmpty() ? collect() : $load($searchable()->whereIn('id', $recentIds)
            ->when($term !== '', $matching)->limit(20))->sortBy(fn ($project) => $recentIds->search($project->id))->values();

        $others = $term === '' ? collect() : $load($searchable()->whereNotIn('id', $team->pluck('id')->merge($recent->pluck('id')))
            ->where($matching)->orderBy('completed')->orderByDesc('updated_at')->limit(20));
        $selected = empty($params['selected_id']) ? collect() : $load($base()->whereKey($params['selected_id']));
        $projects = $selected->concat($team)->concat($recent)->concat($others)->unique('id')->take(30)
            ->map(function ($project) use ($team, $recent) {
                return [
                    'id' => $project->id,
                    'title' => $project->title,
                    'jobcode' => $project->jobcode,
                    'client_name' => $project->client?->name,
                    'completed' => (bool) $project->completed,
                    'group' => $team->contains('id', $project->id) ? 'team'
                        : ($recent->contains('id', $project->id) ? 'recent' : 'search'),
                ];
            })->values();

        $selectedBroadId = (int) ($params['selected_broad_id'] ?? 0);
        $broadProjects = app(\App\Services\BroadProjectFavorites::class)->candidates($viewer, '', $selectedBroadId, null);

        $recentTitles = PersonalWorkEntry::where('user_id', $viewer->id)
            ->whereNull('source_event_id')->whereNotNull('title')
            ->orderByDesc('work_date')->orderByDesc('id')->limit(100)
            ->get(['title', 'project_job_id'])
            ->concat(ProjectJobAssignment::where('user_id', $viewer->id)
                ->whereColumn('sender_id', 'user_id')->whereNotNull('title')
                ->orderByDesc('created_at')->limit(100)->get(['title', 'project_job_id']))
            ->map(fn ($entry) => ['title' => trim($entry->title), 'project_job_id' => $entry->project_job_id])
            ->filter(fn ($entry) => $entry['title'] !== '')
            ->unique('title')->take(15)->values();

        return response()->json([
            'projects' => $projects,
            'broad_projects' => $broadProjects,
            'recent_titles' => $recentTitles,
            'recent_units' => PersonalWorkEntry::where('user_id', $viewer->id)
                ->whereNotNull('actual_unit')->orderByDesc('updated_at')->orderByDesc('id')
                ->limit(100)->pluck('actual_unit')->map(fn ($unit) => trim($unit))
                ->filter()->unique()->take(10)->values(),
            'default_category' => $this->schedule->defaultCategory($viewer),
            'can_create_broad_project' => $this->schedule->canViewDepartmentWork($viewer, $request->session()->get('superadmin_context.company_id')),
        ]);
    }

    public function mine(Request $request)
    {
        $user = $request->user();
        $context = $request->session()->get('superadmin_context.company_id');
        abort_unless(app(\App\Services\UnifiedMyJobBox::class)->available($user, $context === null ? null : (int) $context), 403);
        $range = $request->validate([
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);
        abort_if(Carbon::parse($range['start'])->diffInDays(Carbon::parse($range['end'])) > 62, 422);
        $entries = PersonalWorkEntry::ownedWork($user)
            ->whereBetween('work_date', [$range['start'], $range['end']])
            ->where(fn ($q) => $q->whereNull('project_job_id')->orWhereHas('projectJob', fn ($p) => $p->whereNull('company_id')->orWhere('company_id', $user->company_id)))
            ->where(fn ($q) => $q->whereNull('broad_project_id')->orWhereHas('broadProject', fn ($b) => $b
                ->where('company_id', $user->company_id)->where('department_id', $user->department_id)
                ->where(fn ($b) => $b->whereNull('parent_id')->orWhereHas('parent', fn ($parent) => $parent
                    ->where('company_id', $user->company_id)->where('department_id', $user->department_id)))))
            ->with(['projectJob:id,title', 'broadProject:id,name'])
            ->orderBy('work_date')->get();

        $windows = [];
        $events = $entries->map(function (PersonalWorkEntry $entry) use ($user, &$windows) {
            $date = $entry->work_date->toDateString();
            if (! array_key_exists($date, $windows)) $windows[$date] = $this->schedule->workWindow($user, $date);
            $interval = $this->schedule->slotInterval($entry, $windows[$date]);
            if (! $interval || $interval[1] <= $interval[0]) return null;
            $day = Carbon::parse($date, 'Asia/Tokyo')->startOfDay();
            return [
                'id' => 'personal-work-'.$entry->id,
                'title' => $this->schedule->entryCalendarTitle($entry, true),
                'completed' => (bool) $entry->completed_at,
                'starts_at' => $day->copy()->addMinutes($interval[0])->format('Y-m-d\TH:i:s'),
                'ends_at' => $day->copy()->addMinutes($interval[1])->format('Y-m-d\TH:i:s'),
                'is_own' => true,
                '_source' => 'personal-work',
                '_custom_color' => PersonalWorkActivities::COLOR,
                '_custom_text_color' => PersonalWorkActivities::TEXT_COLOR,
                '_custom_border_color' => PersonalWorkActivities::BORDER_COLOR,
                '_work_entry' => [
                    'id' => $entry->id, 'edit_version' => app(\App\Services\WorkJobInput::class)->version($entry), 'work_date' => $date,
                    'work_category' => $entry->work_category, 'plan_slot' => $entry->plan_slot,
                    'activity_type' => $entry->activity_type,
                    'planned_start_time' => $entry->planned_start_time ? substr($entry->planned_start_time, 0, 5) : null,
                    'planned_end_time' => $entry->planned_end_time ? substr($entry->planned_end_time, 0, 5) : null,
                    'project_job_id' => $entry->project_job_id, 'broad_project_id' => $entry->broad_project_id,
                    'project_name_text' => $entry->project_name_text,
                    'title' => $entry->title, 'entry_visibility' => $entry->entry_visibility,
                    'actual_quantity' => $entry->actual_quantity, 'actual_unit' => $entry->actual_unit,
                    'actual_minutes' => $entry->actual_minutes, 'result_note' => $entry->result_note,
                    'diary_id' => $entry->diary_id,
                ],
            ];
        })->filter()->values();

        return response()->json(['events' => $events]);
    }

    public function analysis(Request $request)
    {
        [$viewer, $allowedUserIds] = $this->readContext($request);
        $params = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'period' => ['required', Rule::in(['day', 'week', 'month', 'quarter'])],
            'user_id' => ['nullable', 'integer', 'min:1'],
            'score_version' => ['nullable', Rule::in(['trial_time_v2', 'trial_time_v3'])],
        ]);
        $day = Carbon::createFromFormat('!Y-m-d', $params['date'], 'Asia/Tokyo');
        $start = match ($params['period']) {
            'week' => $day->copy()->startOfWeek(Carbon::SUNDAY),
            'month' => $day->copy()->startOfMonth(),
            'quarter' => $day->copy()->startOfMonth()->subMonths(2),
            default => $day->copy(),
        };
        $end = match ($params['period']) {
            'week' => $day->copy()->endOfWeek(Carbon::SATURDAY),
            'month' => $day->copy()->endOfMonth(),
            'quarter' => $day->copy()->endOfMonth(),
            default => $day->copy(),
        };
        $allUsers = User::where('company_id', $viewer->company_id)
            ->where('department_id', $viewer->department_id)
            ->when($allowedUserIds !== null, fn ($q) => $q->whereIn('id', $allowedUserIds))
            ->with(['assignment:id,code,name', 'userSetting', 'employmentSetting'])->ordered()
            ->get(['id', 'name', 'company_id', 'department_id', 'user_role', 'assignment_id', 'sort_order', 'employment_type']);
        $users = $allUsers->filter(function (User $user) {
            $default = in_array($user->employment_type ?? 'regular', ['regular', 'contract'], true);
            return ($user->employmentSetting?->ranking_included ?? $default)
                && ($user->employmentSetting?->workload_tracked ?? $default);
        })->values();
        $individual = isset($params['user_id']);
        if ($individual) {
            $users = $users->filter(fn (User $user) => (int) $user->id === (int) $params['user_id'])->values();
            abort_if($users->isEmpty(), 404);
        }

        return response()->json([
            'period' => $params['period'],
            'start' => $start->toDateString(), 'end' => $end->toDateString(),
            'excluded_count' => $allUsers->count() - $users->count(),
            'score_version' => $params['score_version'] ?? 'trial_time_v3',
            'point_rule' => [
                'points_per_hour' => PersonalWorkPoints::POINTS_PER_HOUR,
                'default_coefficient' => PersonalWorkPoints::DEFAULT_COEFFICIENT,
                'coefficients' => PersonalWorkPoints::COEFFICIENTS,
                'creation_points' => ($params['score_version'] ?? 'trial_time_v3') === 'trial_time_v3' ? 0 : WorkloadTrialAnalysis::CREATION_POINTS,
                'overtime_first_three_hours' => WorkloadTrialAnalysis::OVERTIME_BONUS_FIRST_THREE_HOURS,
                'overtime_after_three_hours' => WorkloadTrialAnalysis::OVERTIME_BONUS_AFTER_THREE_HOURS,
                'v3_overtime_bonus_minutes_per_day' => WorkloadTrialAnalysis::V3_OVERTIME_BONUS_MINUTES_PER_DAY,
                'management_points_per_active_day' => ($params['score_version'] ?? 'trial_time_v3') === 'trial_time_v3' ? 0 : WorkloadTrialAnalysis::MANAGEMENT_POINTS_PER_ACTIVE_DAY,
                'deputy_factor' => WorkloadTrialAnalysis::DEPUTY_FACTOR,
            ],
            'people' => $this->trial->analyze($viewer, $users, $start, $end, $individual, $params['score_version'] ?? 'trial_time_v3'),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($this->schedule->personalAvailable($user), 403);
        $data = $this->validatedEntry($request, $user);
        $result = app(\App\Services\WorkJobInput::class)->create($request, $data);
        return response()->json($result, $result['replayed'] ? 200 : 201);
    }

    public function update(Request $request, PersonalWorkEntry $entry)
    {
        $user = $request->user();
        $context = $request->session()->get('superadmin_context.company_id');
        $context = $context === null ? null : (int) $context;
        $reader = app(\App\Services\WorkJobReader::class);
        $reader->resolve($user, 'entry', (int) $entry->id, $context);
        abort_if($entry->source_event_id, 422);
        $version = $request->validate(['edit_version' => ['required', 'string', 'size:64']])['edit_version'];
        return DB::transaction(function () use ($request, $entry, $user, $version, $reader, $context) {
            $locked = PersonalWorkEntry::ownedWork($user)->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $reader->resolve($user, 'entry', (int) $locked->id, $context);
            abort_unless((int) $locked->user_id === (int) $user->id, 403);
            $input = app(\App\Services\WorkJobInput::class);
            abort_unless(hash_equals($input->version($locked), $version), 409, 'ほかの画面で更新されています。入力内容を控えてから再読み込みしてください。');
            $data = $this->validatedEntry($request, $user, in_array($locked->plan_slot, ['am','pm','full'], true), $locked, $locked->project_job_id ? (int) $locked->project_job_id : null);
            abort_if($locked->diary_id && $locked->work_date->toDateString() !== $data['work_date'], 422, '日報へ取り込んだ作業の日付は変更できません。');
            $locked->update($data);
            return response()->json(['id' => $locked->id, 'edit_version' => $input->version($locked->fresh())]);
        }, 3);
    }

    public function destroy(Request $request, PersonalWorkEntry $entry)
    {
        $user = $request->user();
        $context = $request->session()->get('superadmin_context.company_id');
        $context = $context === null ? null : (int) $context;
        $reader = app(\App\Services\WorkJobReader::class);
        $reader->resolve($user, 'entry', (int) $entry->id, $context);
        DB::transaction(function () use ($entry, $user, $reader, $context) {
            $locked = PersonalWorkEntry::ownedWork($user)->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $reader->resolve($user, 'entry', (int) $locked->id, $context);
            abort_if($locked->diary_id, 422, '日報へ取り込んだ記録は日報編集画面で変更してください。');
            abort_if(app(\App\Services\WorkJobReader::class)->hasEntryChildren((int) $locked->id), 422, '続きがあるため、この仕事は削除できません。');
            abort_if(\App\Models\ProofRequest::withoutGlobalScopes()->where('source_personal_work_entry_id', $locked->id)->exists(), 422, '校正依頼の元になっているため、この仕事は削除できません。');
            $locked->delete();
        });
        return response()->noContent();
    }

    /** Shared validation for ordinary and explicit continuation creation. */
    public function validatedEntry(Request $request, User $user, bool $allowLegacySlot = false, ?PersonalWorkEntry $existing = null, ?int $sourceProjectId = null): array
    {
        $data = $request->validate([
            'work_date' => ['required', 'date_format:Y-m-d'],
            'work_category' => ['required', Rule::in(['shinko', 'eigyo', 'dtp', 'kousei', 'jimu', 'other'])],
            'activity_type' => ['nullable', Rule::in(PersonalWorkActivities::codes())],
            'plan_slot' => ['required', Rule::in($allowLegacySlot ? ['am', 'pm', 'full', 'hour'] : ['hour'])],
            'planned_start_time' => ['required_if:plan_slot,hour', 'nullable', 'date_format:H:i'],
            'planned_end_time' => ['required_if:plan_slot,hour', 'nullable', 'date_format:H:i', 'after:planned_start_time'],
            'title' => ['nullable', 'string', 'max:255'],
            'project_name_text' => ['nullable', 'string', 'max:255'],
            'project_job_id' => ['nullable', 'integer', 'exists:project_jobs,id'],
            'broad_project_id' => ['nullable', 'integer', 'exists:broad_projects,id'],
            'entry_visibility' => ['required', Rule::in(['department', 'private'])],
            'actual_quantity' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'actual_unit' => ['nullable', 'string', 'max:30'],
            'result_note' => ['nullable', 'string', 'max:2000'],
        ]);
        if (isset($data['actual_quantity']) && blank($data['actual_unit'] ?? null)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['actual_unit' => '数量を入力した場合は単位も入力してください。']);
        }
        if (isset($data['actual_unit'])) $data['actual_unit'] = trim($data['actual_unit']);
        $data['actual_minutes'] = $this->schedule->plannedMinutes(
            new PersonalWorkEntry($data), $this->schedule->workWindow($user, $data['work_date'])
        );
        if (! $data['actual_minutes']) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'planned_end_time' => '開始時刻と終了時刻を指定してください。',
            ]);
        }
        if (filled($data['result_note'] ?? null)) {
            $data['result_note'] = trim($data['result_note']);
        }
        if (! PersonalWorkActivities::allows($data['work_category'], $data['activity_type'] ?? null)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['activity_type' => '作業区分に合う作業種類を選んでください。']);
        }
        if ($data['plan_slot'] !== 'hour') {
            $data['planned_start_time'] = null;
            $data['planned_end_time'] = null;
        }
        if (! empty($data['project_job_id'])) {
            $permitted = ProjectJob::whereKey($data['project_job_id'])
                ->where(function ($query) use ($user, $sourceProjectId) {
                    $query->where('company_id', $user->company_id);
                    if ($sourceProjectId) $query->orWhere(fn ($source) => $source->whereKey($sourceProjectId)->whereNull('company_id'));
                })
                ->where(function ($query) use ($user, $sourceProjectId) {
                    $query->where('show_on_department_schedule', true)
                        ->orWhere('user_id', $user->id)
                        ->orWhereHas('coordinators', fn ($q) => $q->where('users.id', $user->id))
                        ->orWhereHas('teamMembers', fn ($q) => $q->where('user_id', $user->id))
                        ->orWhereHas('projectJobAssignments', fn ($q) => $q->where('user_id', $user->id));
                    if ($sourceProjectId) $query->orWhere('id', $sourceProjectId);
                })->exists();
            if (! $permitted) abort(403);
            $data['project_name_text'] = null;
        }
        if (! empty($data['broad_project_id'])) {
            $broad = BroadProject::whereKey($data['broad_project_id'])
                ->where('company_id', $user->company_id)
                ->where('department_id', $user->department_id)
                ->first();
            if (! $broad) abort(403);
            if (! $broad->activePath() && (int) ($existing?->broad_project_id) !== (int) $broad->id) {
                throw \Illuminate\Validation\ValidationException::withMessages(['broad_project_id' => '親グループを含め、休止中の大まかな案件は選べません。']);
            }
            if (! empty($data['project_job_id'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['broad_project_id' => '案件は一つだけ選んでください。']);
            }
            $data['project_name_text'] = null;
        }
        return $data;
    }
}
