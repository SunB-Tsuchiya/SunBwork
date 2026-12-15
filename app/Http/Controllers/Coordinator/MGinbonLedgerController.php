<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use App\Models\MGinbon\MGinbonProject;
use App\Models\ProjectJob;
use App\Services\MGinbon\MGinbonLedgerSearch;
use App\Services\MGinbon\MGinbonProjectAccess;
use App\Services\MGinbon\MGinbonStageActorOptions;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MGinbonLedgerController extends Controller
{
    private const SUBJECT_ORDER = ['japanese', 'math', 'social', 'science'];
    private const MEDIA_ORDER = ['問題', '解答のみ', '解説解答', '解答用紙', '傾向と対策', '解答'];

    public function index(Request $request, MGinbonProjectAccess $access, MGinbonStageActorOptions $stageActorOptions, MGinbonLedgerSearch $ledgerSearch): Response|RedirectResponse
    {
        $validated = $request->validate([
            'trial' => ['sometimes', 'boolean'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'search' => ['nullable', 'string', 'max:100'],
            'media' => ['nullable', 'string', 'max:100'],
            'subject' => ['nullable', Rule::in(['', ...self::SUBJECT_ORDER])],
            'status' => ['nullable', Rule::in(['all', 'draft', 'review_required'])],
            'view' => ['nullable', Rule::in(['preparation', 'list', 'intake', 'text_proof', 'composition_outsource', 'composition_initial_order', 'school_outing_problem', 'order_form', 'text_order', 'drawing_order', 'scan_order'])],
            'per_page' => ['nullable', Rule::in([10, 25, 50, 75, 100, 'all'])],
            'find' => ['nullable', 'string', 'max:20000'],
        ]);

        $projects = MGinbonProject::edition($request->boolean('trial'))->orderByDesc('year')->get(['id', 'project_job_id', 'year', 'name', 'is_test', 'status']);
        $project = isset($validated['year'])
            ? $projects->firstWhere('year', (int) $validated['year'])
            : $projects->first();

        if (! $project) {
            abort_if($request->boolean('trial'), 404, '指定年度のテスト版がありません。');
            return redirect()->route('coordinator.mginbon.annual_import.create');
        }

        $mediaCount = $this->itemsQuery($project->id)->count();
        $hasMedia = $mediaCount > 0;
        $requestedView = (string) ($validated['view'] ?? '');
        $filters = [
            'year' => $project->year,
            ...($project->is_test ? ['trial' => 1] : []),
            'search' => trim((string) ($validated['search'] ?? '')),
            'media' => (string) ($validated['media'] ?? ''),
            'subject' => (string) ($validated['subject'] ?? ''),
            'status' => (string) ($validated['status'] ?? 'all'),
            'view' => $requestedView !== '' ? $requestedView : ($hasMedia ? 'list' : 'preparation'),
            // FileMaker 同様、既定は検索結果の全件表示。件数を指定したときだけ頁分割する
            'per_page' => (($validated['per_page'] ?? 'all') === 'all') ? 'all' : max(25, (int) $validated['per_page']),
            'find' => (string) ($validated['find'] ?? ''),
        ];
        if ($project->is_test && $filters['view'] === 'preparation') $filters['view'] = 'list';
        elseif (! $hasMedia) $filters['view'] = 'preparation';
        elseif (! $project->allowsLedgerEdits() && $filters['view'] !== 'preparation') $filters['view'] = 'list';
        $mediaOptions = $this->itemsQuery($project->id)
            ->reorder()
            ->select('media.name as media_name')
            ->distinct()
            ->orderBy('media.name')
            ->pluck('media_name')
            ->sortBy(function (string $mediaName): int {
                $index = array_search($mediaName, self::MEDIA_ORDER, true);

                return $index === false ? PHP_INT_MAX : $index;
            })
            ->values();
        $findRequests = $ledgerSearch->decode($filters['find']);
        $recordsQuery = $ledgerSearch->apply(
            $this->applyItemFilters($this->itemsQuery($project->id), $filters),
            $findRequests
        );

        /** @var LengthAwarePaginator $units */
        $units = $this->orderLedgerItems($recordsQuery)
            ->paginate($filters['per_page'] === 'all' ? 100000 : $filters['per_page'])
            ->withQueryString();

        $pageItems = $this->hydrateItems($units->getCollection());
        $matchDescriptors = $ledgerSearch->matchDescriptors($this->itemsQuery($project->id), $pageItems->pluck('id'), $findRequests);
        $pageItems->each(function ($item) use ($matchDescriptors) {
            $item->match_descriptors = $matchDescriptors[$item->id] ?? [];
        });
        $unitIds = $pageItems->pluck('unit_id')->unique()->values();
        $pageCounts = DB::connection('mginbon')->table('mginbon_page_counts as page_counts')
            ->join('mginbon_subjects as subjects', 'subjects.id', '=', 'page_counts.mginbon_subject_id')
            ->whereIn('page_counts.mginbon_production_unit_id', $unitIds)
            ->get(['page_counts.mginbon_production_unit_id', 'page_counts.page_type', 'page_counts.page_count', 'subjects.code as subject_code'])
            ->groupBy('mginbon_production_unit_id');
        $units->setCollection($pageItems->map(function ($item) use ($pageCounts) {
            $unit = (object) [
                'id' => $item->unit_id,
                'unit_type' => $item->unit_type,
                'mikuni_code' => $item->mikuni_code,
                'n_code' => $item->n_code,
                'display_name' => $item->display_name,
                'school_category' => $item->school_category,
                'n_category' => $this->compactCategoryLabel($item->n_category),
                'alpha_group' => $item->alpha_group,
                'exam_session' => $item->exam_session,
                'items' => collect([$item]),
            ];
            $unit->page_counts = $pageCounts->get($unit->id, collect())
                ->mapWithKeys(fn ($row) => [$row->page_type.':'.$row->subject_code => (int) $row->page_count]);

            return $unit;
        }));

        $summaryQuery = $this->itemsQuery($project->id);
        $filteredItemIds = $ledgerSearch->apply(
            $this->applyItemFilters($this->itemsQuery($project->id), $filters),
            $findRequests
        )->reorder()->pluck('items.id');
        $intakeTotals = DB::connection('mginbon')->table('mginbon_work_measurements as measurements')
            ->join('mginbon_item_subjects as item_subjects', 'item_subjects.id', '=', 'measurements.mginbon_item_subject_id')
            ->join('mginbon_subjects as subjects', 'subjects.id', '=', 'item_subjects.mginbon_subject_id')
            ->whereIn('item_subjects.mginbon_item_id', $filteredItemIds)
            ->when($filters['subject'] !== '', fn (Builder $query) => $query->where('subjects.code', $filters['subject']))
            ->groupBy('measurements.work_type', 'measurements.execution_type')
            ->get(['measurements.work_type', 'measurements.execution_type', DB::raw('SUM(measurements.quantity) as total')])
            ->mapWithKeys(fn ($row) => [$row->work_type.':'.$row->execution_type => (int) $row->total]);
        $summary = [
            'total' => $mediaCount,
            'filtered_total' => $units->total(),
            'review_required' => (clone $summaryQuery)->where('items.review_status', 'review_required')->count(),
            'units' => DB::connection('mginbon')->table('mginbon_production_units')
                ->where('mginbon_project_id', $project->id)->count(),
            'intake_totals' => [
                'scan:subcontracted' => $intakeTotals->get('scan:subcontracted', 0),
                'drawing:subcontracted' => $intakeTotals->get('drawing:subcontracted', 0),
                'scan:internal' => $intakeTotals->get('scan:internal', 0),
                'drawing:internal' => $intakeTotals->get('drawing:internal', 0),
            ],
        ];

        $projectJob = $project->project_job_id ? ProjectJob::find($project->project_job_id) : null;
        $actorOptions = $stageActorOptions->base($project, $projectJob, $request->user());
        $actorOptionsByStage = [];
        if ($project->is_test || $projectJob) {
            $actorOptionsByStage = $stageActorOptions->forProject($project, $projectJob, $request->user(), $actorOptions);
            $actorOptions['by_stage'] = $actorOptionsByStage;
        }

        return Inertia::render('Coordinator/MGinbon/LedgerIndex', [
            'project' => $project,
            'projects' => $projects,
            'testEditionYear' => $project->is_test ? $project->year : MGinbonProject::edition(true)->latest('year')->value('year'),
            'testEditionYear' => $project->is_test ? $project->year : MGinbonProject::edition(true)
                ->orderByRaw('CASE WHEN year = ? THEN 0 ELSE 1 END', [$project->year])->orderByDesc('year')->value('year'),
            'projectJobs' => $project->is_test ? [] : $this->projectJobOptions($request),
            'units' => $units,
            'summary' => $summary,
            'mediaOptions' => $mediaOptions,
            'subjects' => [
                ['code' => 'japanese', 'name' => '国語'],
                ['code' => 'math', 'name' => '算数'],
                ['code' => 'social', 'name' => '社会'],
                ['code' => 'science', 'name' => '理科'],
            ],
            'filters' => $filters,
            'actorOptions' => $actorOptions,
            'actorOptionsByStage' => $actorOptionsByStage,
            'projectLinkLocked' => $access->isInUse($project),
            'preparation' => [
                'school_imported' => $hasMedia,
                'school_count' => DB::connection('mginbon')->table('mginbon_production_units')
                    ->where('mginbon_project_id', $project->id)->count(),
                'project_linked' => (bool) $project->project_job_id,
                'media_imported' => $hasMedia,
                'media_count' => $mediaCount,
                'import_batch_id' => DB::connection('mginbon')->table('mginbon_import_batches')
                    ->where('mginbon_project_id', $project->id)->latest('id')->value('id'),
            ],
        ]);
    }

    private function projectJobOptions(Request $request)
    {
        $companyId = $request->user()?->user_role === 'superadmin'
            ? session('superadmin_context.company_id') : $request->user()?->company_id;
        if ($request->user()?->user_role === 'superadmin' && $companyId === null) return collect();

        return ProjectJob::query()->where('company_id', $companyId)->where('completed', false)
            ->orderByDesc('id')->get(['id', 'jobcode', 'title']);
    }

    protected function orderLedgerItems(Builder $query): Builder
    {
        $numericOrder = $query->getConnection()->getDriverName() === 'sqlite'
            ? "CASE WHEN units.mikuni_code NOT GLOB '*[^0-9]*' AND units.mikuni_code <> '' THEN CAST(units.mikuni_code AS INTEGER) ELSE 999999 END"
            : 'CASE WHEN units.mikuni_code REGEXP "^[0-9]+$" THEN CAST(units.mikuni_code AS UNSIGNED) ELSE 999999 END';

        return $query
            ->orderByRaw("CASE media.name
                WHEN '問題' THEN 10
                WHEN '解答のみ' THEN 20
                WHEN '解説解答' THEN 30
                WHEN '解答用紙' THEN 40
                WHEN '傾向と対策' THEN 50
                WHEN '解答' THEN 60
                ELSE 999
            END")
            ->orderByRaw($numericOrder)
            ->orderBy('units.mikuni_code')
            ->orderBy('units.display_name')
            ->orderBy('items.id');
    }

    protected function itemsQuery(int $projectId): Builder
    {
        return DB::connection('mginbon')->table('mginbon_items as items')
            ->join('mginbon_production_units as units', 'units.id', '=', 'items.mginbon_production_unit_id')
            ->join('mginbon_media_types as media', 'media.id', '=', 'items.mginbon_media_type_id')
            ->where('units.mginbon_project_id', $projectId)
            ->select([
                'items.id', 'items.mginbon_import_row_id', 'items.publication_status', 'items.note', 'items.updated_at',
                'items.review_status', 'units.id as unit_id', 'units.unit_type', 'units.mikuni_code',
                'units.n_code', 'units.display_name', 'units.school_category', 'units.n_category',
                'units.alpha_group', 'units.exam_session', 'media.name as media_name',
            ]);
    }

    private function unitsQuery(int $projectId): Builder
    {
        return DB::connection('mginbon')->table('mginbon_production_units as units')
            ->where('units.mginbon_project_id', $projectId)
            ->select([
                'units.id', 'units.unit_type', 'units.mikuni_code', 'units.n_code',
                'units.display_name', 'units.school_category', 'units.n_category', 'units.alpha_group',
                'units.exam_session', 'units.source_row_number', 'units.review_status',
            ]);
    }

    /** @param array<string, mixed> $filters */
    private function applyUnitFilters(Builder $query, array $filters): Builder
    {
        if ($filters['search'] !== '') {
            $search = addcslashes($filters['search'], '\\%_');
            $query->where(function (Builder $inner) use ($search) {
                $inner->where('units.display_name', 'like', "%{$search}%")
                    ->orWhere('units.mikuni_code', 'like', "%{$search}%")
                    ->orWhere('units.n_code', 'like', "%{$search}%");
            });
        }
        if ($filters['media'] !== '' || $filters['status'] !== 'all' || $filters['subject'] !== '') {
            $query->whereExists(function (Builder $inner) use ($filters) {
                $inner->selectRaw('1')->from('mginbon_items as filter_items')
                    ->join('mginbon_media_types as filter_media', 'filter_media.id', '=', 'filter_items.mginbon_media_type_id')
                    ->whereColumn('filter_items.mginbon_production_unit_id', 'units.id');
                $this->applyNestedItemFilters($inner, $filters, 'filter_items', 'filter_media');
            });
        }

        return $query;
    }

    /** @param array<string, mixed> $filters */
    protected function applyItemFilters(Builder $query, array $filters): Builder
    {
        if ($filters['search'] !== '') {
            $search = addcslashes($filters['search'], '\\%_');
            $query->where(function (Builder $inner) use ($search) {
                $inner->where('units.display_name', 'like', "%{$search}%")
                    ->orWhere('units.mikuni_code', 'like', "%{$search}%")
                    ->orWhere('units.n_code', 'like', "%{$search}%");
            });
        }
        $this->applyNestedItemFilters($query, $filters, 'items', 'media');
        return $query;
    }

    /** @param array<string, mixed> $filters */
    private function applyNestedItemFilters(Builder $query, array $filters, string $itemsAlias, string $mediaAlias): void
    {
        if ($filters['media'] !== '') $query->where("{$mediaAlias}.name", $filters['media']);
        if ($filters['status'] !== 'all') $query->where("{$itemsAlias}.review_status", $filters['status']);
        if ($filters['subject'] !== '') {
            $query->whereExists(function (Builder $inner) use ($filters, $itemsAlias) {
                $inner->selectRaw('1')->from('mginbon_item_subjects as filter_item_subjects')
                    ->join('mginbon_subjects as filter_subjects', 'filter_subjects.id', '=', 'filter_item_subjects.mginbon_subject_id')
                    ->whereColumn('filter_item_subjects.mginbon_item_id', "{$itemsAlias}.id")
                    ->where('filter_subjects.code', $filters['subject']);
            });
        }
    }

    protected function hydrateItems($items)
    {
        $itemIds = $items->pluck('id');
        if ($itemIds->isEmpty()) {
            return $items;
        }

        $subjectRows = DB::connection('mginbon')->table('mginbon_item_subjects as item_subjects')
            ->join('mginbon_subjects as subjects', 'subjects.id', '=', 'item_subjects.mginbon_subject_id')
            ->whereIn('item_subjects.mginbon_item_id', $itemIds)
            ->orderBy('subjects.sort_order')
            ->get(['item_subjects.id', 'item_subjects.mginbon_item_id', 'item_subjects.page_count', 'subjects.code', 'subjects.name']);
        $subjectIds = $subjectRows->pluck('id');

        $measurements = DB::connection('mginbon')->table('mginbon_work_measurements')
            ->whereIn('mginbon_item_subject_id', $subjectIds)
            ->get()->groupBy('mginbon_item_subject_id');
        $milestones = DB::connection('mginbon')->table('mginbon_milestones')
            ->whereIn('mginbon_item_id', $itemIds)
            ->get()->groupBy('mginbon_item_id');
        $tasks = DB::connection('mginbon')->table('mginbon_stage_tasks as tasks')
            ->join('mginbon_stage_definitions as stages', 'stages.id', '=', 'tasks.mginbon_stage_definition_id')
            ->whereIn('tasks.mginbon_item_id', $itemIds)
            ->orderBy('stages.sort_order')
            ->get([
                'tasks.id', 'tasks.mginbon_item_id', 'tasks.mginbon_item_subject_id', 'tasks.status',
                'tasks.project_job_assignment_id', 'stages.id as stage_id', 'stages.code', 'stages.name',
            ]);
        $taskIds = $tasks->pluck('id');
        $participants = DB::connection('mginbon')->table('mginbon_stage_task_participants')
            ->whereIn('mginbon_stage_task_id', $taskIds)
            ->orderByDesc('id')->get()->groupBy('mginbon_stage_task_id');
        $packages = DB::connection('mginbon')->table('mginbon_work_package_tasks as package_tasks')
            ->join('mginbon_work_packages as packages', 'packages.id', '=', 'package_tasks.mginbon_work_package_id')
            ->whereIn('package_tasks.mginbon_stage_task_id', $taskIds)
            ->whereIn('packages.status', ['planned', 'assigned', 'in_progress', 'completed'])
            ->orderByDesc('packages.id')
            ->get([
                'package_tasks.mginbon_stage_task_id', 'packages.id', 'packages.user_id',
                'packages.subcontractor_id', 'packages.project_job_assignment_id', 'packages.status',
                'packages.assigned_at', 'packages.completed_at',
            ])->groupBy('mginbon_stage_task_id')->map->first();
        $userNames = \App\Models\User::query()->whereIn('id', $packages->pluck('user_id')->filter()->unique())
            ->pluck('name', 'id');
        $subcontractorNames = \App\Models\Subcontractor::query()
            ->whereIn('id', $packages->pluck('subcontractor_id')->filter()->unique())
            ->pluck('name', 'id');
        $tasks = $tasks->groupBy('mginbon_item_subject_id');

        $subjectsByItem = $subjectRows->groupBy('mginbon_item_id');

        return $items->map(function ($item) use ($subjectsByItem, $measurements, $milestones, $tasks, $participants, $packages, $userNames, $subcontractorNames) {
            $itemMilestones = $milestones->get($item->id, collect());
            $item->shared_dates = $itemMilestones->whereNull('mginbon_item_subject_id')
                ->mapWithKeys(fn ($date) => [$date->code => $date->occurred_on]);
            $item->subjects = $subjectsByItem->get($item->id, collect())->map(function ($subject) use ($measurements, $itemMilestones, $tasks, $participants, $packages, $userNames, $subcontractorNames) {
                $subject->page_count = $subject->page_count === null ? null : (int) $subject->page_count;
                $subject->measurements = $measurements->get($subject->id, collect())->map(fn ($measurement) => [
                    'work_type' => $measurement->work_type,
                    'execution_type' => $measurement->execution_type,
                    'quantity' => (int) $measurement->quantity,
                ])->values();
                $subject->dates = $itemMilestones->where('mginbon_item_subject_id', $subject->id)
                    ->mapWithKeys(fn ($date) => [$date->code => $date->occurred_on]);
                $subject->stages = $tasks->get($subject->id, collect())
                    ->map(function ($task) use ($participants, $packages, $userNames, $subcontractorNames) {
                        $package = $packages->get($task->id);
                        $participant = $participants->get($task->id, collect())->first();
                        $actor = $package?->user_id
                            ? ($userNames[$package->user_id] ?? '担当者')
                            : ($package?->subcontractor_id
                                ? ($subcontractorNames[$package->subcontractor_id] ?? '外注先')
                                : $participant?->legacy_value);

                        return [
                            'stage_id' => $task->stage_id,
                            'code' => $task->code,
                            'name' => $task->name,
                            'status' => $task->status,
                            'actor' => $actor,
                            'target' => $package?->user_id ? 'user:'.$package->user_id
                                : ($package?->subcontractor_id ? 'subcontractor:'.$package->subcontractor_id : null),
                            'assignment_id' => $package?->project_job_assignment_id,
                            'assigned_at' => $package?->assigned_at,
                            'completed_at' => $package?->completed_at,
                            'planned' => $package?->status === 'planned',
                            'resolution_status' => $participant?->resolution_status,
                        ];
                    })->values();

                return $subject;
            })->values();

            return $item;
        });
    }

    private function compactCategoryLabel(?string $category): ?string
    {
        if ($category === null) return null;

        return preg_replace('/^α版[\s　-]*関西[４4四]校$/u', 'α版 関西', trim($category)) ?? $category;
    }
}
