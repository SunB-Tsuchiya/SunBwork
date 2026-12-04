<?php

namespace App\Services\MGinbon;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MGinbonTestEdition
{
    /** @return array{id: int, created: bool, items: int} */
    public function create(int $year): array
    {
        $db = DB::connection('mginbon');

        return $db->transaction(function () use ($db, $year) {
            $projects = $db->table('mginbon_projects')->where('year', $year);
            $source = (clone $projects)->where('is_test', false)->lockForUpdate()->first();
            if (! $source) {
                throw new RuntimeException("{$year}年の通常版がありません。");
            }

            $unitsQuery = $db->table('mginbon_production_units');
            $itemsQuery = $db->table('mginbon_items');
            $existingId = (clone $projects)->where('is_test', true)->value('id');
            if ($existingId) {
                $count = (clone $itemsQuery)->whereIn('mginbon_production_unit_id', (clone $unitsQuery)
                    ->where('mginbon_project_id', $existingId)->select('id'))->count();

                return ['id' => (int) $existingId, 'created' => false, 'items' => $count];
            }

            $projectId = $db->table('mginbon_projects')->insertGetId([
                ...Arr::except((array) $source, ['id', 'created_by']),
                'is_test' => true, 'name' => "{$year}年 中学入試問題集 テスト版",
                'project_job_id' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $projectIds = ['mginbon_project_id' => [$source->id => $projectId]];
            $units = $this->copy($unitsQuery, $projectIds);
            $unitIds = ['mginbon_production_unit_id' => $units];
            $items = $this->copy($itemsQuery, $unitIds, ['mginbon_import_row_id' => null]);
            if ($items === []) {
                throw new RuntimeException("{$year}年の通常版に媒体データがありません。");
            }

            $itemIds = ['mginbon_item_id' => $items];
            $subjects = $this->copy($db->table('mginbon_item_subjects'), $itemIds);
            $subjectIds = ['mginbon_item_subject_id' => $subjects];
            $stages = $this->copy($db->table('mginbon_stage_definitions'), $projectIds);
            $stageIds = ['mginbon_stage_definition_id' => $stages];
            $tasks = $this->copy($db->table('mginbon_stage_tasks'), [...$itemIds, ...$subjectIds, ...$stageIds], ['project_job_assignment_id' => null]);
            $taskIds = ['mginbon_stage_task_id' => $tasks];
            $packages = $this->copy($db->table('mginbon_work_packages'), [...$projectIds, ...$itemIds, ...$stageIds], ['project_job_assignment_id' => null]);

            $this->copy($db->table('mginbon_stage_task_participants'), $taskIds);
            $this->copy($db->table('mginbon_work_package_tasks'), ['mginbon_work_package_id' => $packages, ...$taskIds]);
            $this->copy($db->table('mginbon_milestones'), [...$itemIds, ...$subjectIds]);
            $this->copy($db->table('mginbon_work_measurements'), $subjectIds);
            $this->copy($db->table('mginbon_page_counts'), $unitIds);
            $this->copy($db->table('mginbon_legacy_actor_mappings'), $projectIds);
            $lists = $this->copy($db->table('mginbon_value_lists'), $projectIds);
            $this->copy($db->table('mginbon_value_list_items'), ['mginbon_value_list_id' => $lists]);

            return ['id' => $projectId, 'created' => true, 'items' => count($items)];
        }, 3);
    }

    /** @param array<string, array<int, int>> $references */
    private function copy(Builder $table, array $references, array $overrides = []): array
    {
        $scope = array_key_first($references);
        $rows = (clone $table)->whereIntegerInRaw($scope, array_keys($references[$scope]))->lazyById();
        $ids = [];
        foreach ($rows as $row) {
            $values = Arr::except((array) $row, ['id']);
            foreach ($references as $column => $map) {
                if ($values[$column] !== null) {
                    $values[$column] = $map[$values[$column]]
                        ?? throw new RuntimeException("複製元の関連IDが対象年度の外にあります（{$table->from}.{$column}）。");
                }
            }
            $ids[$row->id] = $table->insertGetId([...$values, ...$overrides]);
        }

        return $ids;
    }
}
