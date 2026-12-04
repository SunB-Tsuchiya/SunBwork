<?php

namespace Tests\Feature;

use App\Models\MGinbon\MGinbonProject;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MGinbonFilenameBulkTest extends TestCase
{
    use DatabaseTransactions;

    private string $databasePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->databasePath = tempnam(sys_get_temp_dir(), 'mginbon_filename_bulk_');
        config()->set('database.connections.mginbon', [
            'driver' => 'sqlite', 'database' => $this->databasePath, 'prefix' => '', 'foreign_key_constraints' => true,
        ]);
        DB::purge('mginbon');
        Artisan::call('migrate', ['--database' => 'mginbon', '--path' => 'database/migrations/mginbon', '--force' => true]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('mginbon');
        @unlink($this->databasePath);
        parent::tearDown();
    }

    public function test_preview_classifies_rows_and_store_updates_only_exact_subject(): void
    {
        [$user, $project, $itemId, $japaneseItemSubjectId, $socialItemSubjectId] = $this->fixture();
        $payload = [
            'project_id' => $project->id,
            'milestone_code' => 'initial_text_proof_completed_on',
            'date' => '2026-10-02',
            'filenames' => "30812026__AASh.pdf\ninvalid.pdf\n30812025__AAKo.pdf",
            'overwrite' => false,
        ];

        $this->actingAs($user)->postJson(route('coordinator.mginbon.filename_bulk.preview'), $payload)
            ->assertOk()
            ->assertJsonPath('registrable_count', 1)
            ->assertJsonPath('rows.0.status', 'ready')
            ->assertJsonPath('rows.0.media_name', '解説解答')
            ->assertJsonPath('rows.0.subject_name', '社会')
            ->assertJsonPath('rows.1.status', 'invalid_format')
            ->assertJsonPath('rows.2.status', 'year_mismatch');

        $this->actingAs($user)->postJson(route('coordinator.mginbon.filename_bulk.store'), $payload)
            ->assertOk()->assertJsonPath('updated', 1);

        $this->assertDatabaseHas('mginbon_milestones', [
            'mginbon_item_id' => $itemId, 'mginbon_item_subject_id' => $socialItemSubjectId,
            'code' => 'initial_text_proof_completed_on', 'occurred_on' => '2026-10-02',
        ], 'mginbon');
        $this->assertDatabaseMissing('mginbon_milestones', [
            'mginbon_item_subject_id' => $japaneseItemSubjectId, 'code' => 'initial_text_proof_completed_on',
        ], 'mginbon');
        $this->assertDatabaseHas('mginbon_change_logs', [
            'mginbon_item_id' => $itemId, 'mginbon_item_subject_id' => $socialItemSubjectId, 'changed_by' => $user->id,
        ], 'mginbon');
    }

    public function test_existing_date_is_protected_until_overwrite_is_selected(): void
    {
        [$user, $project, $itemId, , $socialItemSubjectId] = $this->fixture();
        DB::connection('mginbon')->table('mginbon_milestones')->insert([
            'mginbon_item_id' => $itemId, 'mginbon_item_subject_id' => $socialItemSubjectId,
            'code' => 'reproof_shared_on', 'occurred_on' => '2026-09-30', 'source' => 'manual',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $payload = ['project_id' => $project->id, 'milestone_code' => 'reproof_shared_on', 'date' => '2026-10-02',
            'filenames' => '30812026__AASh.pdf', 'overwrite' => false];

        $this->actingAs($user)->postJson(route('coordinator.mginbon.filename_bulk.preview'), $payload)
            ->assertOk()->assertJsonPath('rows.0.status', 'existing_value')->assertJsonPath('registrable_count', 0);
        $this->actingAs($user)->postJson(route('coordinator.mginbon.filename_bulk.store'), $payload)
            ->assertOk()->assertJsonPath('updated', 0);

        $payload['overwrite'] = true;
        $this->actingAs($user)->postJson(route('coordinator.mginbon.filename_bulk.preview'), $payload)
            ->assertOk()->assertJsonPath('rows.0.status', 'overwrite_ready');
        $this->actingAs($user)->postJson(route('coordinator.mginbon.filename_bulk.store'), $payload)
            ->assertOk()->assertJsonPath('updated', 1);
        $this->assertDatabaseHas('mginbon_milestones', ['mginbon_item_subject_id' => $socialItemSubjectId,
            'code' => 'reproof_shared_on', 'occurred_on' => '2026-10-02'], 'mginbon');
    }

    public function test_duplicate_lines_are_not_registered(): void
    {
        [$user, $project] = $this->fixture();
        $payload = ['project_id' => $project->id, 'milestone_code' => 'completed_on', 'date' => '2026-10-02',
            'filenames' => "30812026__AASh.pdf\n30812026__AASh.pdf", 'overwrite' => false];
        $this->actingAs($user)->postJson(route('coordinator.mginbon.filename_bulk.preview'), $payload)
            ->assertOk()->assertJsonPath('registrable_count', 0)->assertJsonPath('rows.0.status', 'duplicate')->assertJsonPath('rows.1.status', 'duplicate');
    }

    public function test_test_edition_keeps_source_data_and_edits_isolated(): void
    {
        [$user, $source, $itemId, , $socialSubjectId] = $this->fixture();
        $source->update(['project_job_id' => null]);
        $db = DB::connection('mginbon');
        $sourceItem = $db->table('mginbon_items')->find($itemId);
        $stageId = $db->table('mginbon_stage_definitions')->insertGetId([
            'mginbon_project_id' => $source->id, 'code' => 'initial_text_proof', 'name' => '初校文字校正', 'activity_type' => 'proof',
        ]);
        $taskId = $db->table('mginbon_stage_tasks')->insertGetId([
            'mginbon_item_id' => $itemId, 'mginbon_item_subject_id' => $socialSubjectId,
            'mginbon_stage_definition_id' => $stageId, 'status' => 'completed', 'project_job_assignment_id' => 1234,
        ]);
        $packageId = $db->table('mginbon_work_packages')->insertGetId([
            'mginbon_project_id' => $source->id, 'mginbon_item_id' => $itemId, 'mginbon_stage_definition_id' => $stageId,
            'project_job_assignment_id' => 1234, 'status' => 'completed', 'completed_at' => '2026-10-01 16:00:00',
        ]);
        $db->table('mginbon_work_package_tasks')->insert(['mginbon_work_package_id' => $packageId, 'mginbon_stage_task_id' => $taskId]);

        $this->artisan('mginbon:create-test-edition', ['year' => 2026])->assertSuccessful();
        $test = MGinbonProject::edition(true)->where('year', 2026)->sole();
        $testUnit = $db->table('mginbon_production_units')->where('mginbon_project_id', $test->id)->sole();
        $testItem = $db->table('mginbon_items')->where('mginbon_production_unit_id', $testUnit->id)->sole();
        $testTask = $db->table('mginbon_stage_tasks')->where('mginbon_item_id', $testItem->id)->sole();
        $testPackage = $db->table('mginbon_work_packages')->where('mginbon_project_id', $test->id)->sole();
        $this->assertNull($test->project_job_id);
        $this->assertNotEquals($itemId, $testItem->id);
        $this->assertNotEquals($socialSubjectId, $testTask->mginbon_item_subject_id);
        $this->assertNotEquals($stageId, $testTask->mginbon_stage_definition_id);
        $this->assertNull($testTask->project_job_assignment_id);
        $this->assertNull($testPackage->project_job_assignment_id);
        $this->assertSame('2026-10-01 16:00:00', $testPackage->completed_at);
        $this->assertDatabaseHas('mginbon_work_package_tasks', [
            'mginbon_work_package_id' => $testPackage->id, 'mginbon_stage_task_id' => $testTask->id,
        ], 'mginbon');

        $this->actingAs($user)->withoutVite();
        $this->get(route('coordinator.mginbon.index', ['year' => 2026, 'view' => 'intake']))
            ->assertInertia(fn (Assert $page) => $page->where('project.id', $source->id)->where('filters.view', 'list'));
        $this->get(route('coordinator.mginbon.index', ['year' => 2026, 'trial' => 1, 'view' => 'intake']))
            ->assertInertia(fn (Assert $page) => $page->where('project.id', $test->id)->where('filters.view', 'intake')
                ->where('units.data.0.items.0.id', $testItem->id));
        $findDuplicate = json_encode([['conditions' => [['field' => 'n_code', 'value' => '!']]]]);
        $this->postJson(route('coordinator.mginbon.search.preview_count'), ['year' => 2026, 'find' => $findDuplicate])
            ->assertOk()->assertJsonPath('count', 0);
        $this->postJson(route('coordinator.mginbon.search.preview_count'), ['year' => 2026, 'trial' => 1, 'find' => $findDuplicate])
            ->assertOk()->assertJsonPath('count', 0);
        $this->postJson(route('coordinator.mginbon.projects.project_link.create', ['project' => $test->id]))->assertUnprocessable();

        $this->put(route('coordinator.mginbon.items.update', ['item' => $testItem->id]), [
            'display_name' => '編集テスト校', 'note' => 'テスト版の備考', 'review_status' => 'confirmed', 'updated_at' => $testItem->updated_at,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('mginbon_items', ['id' => $testItem->id, 'note' => 'テスト版の備考'], 'mginbon');
        $this->assertDatabaseHas('mginbon_items', ['id' => $itemId, 'note' => $sourceItem->note], 'mginbon');
        $this->assertDatabaseHas('mginbon_production_units', ['id' => $sourceItem->mginbon_production_unit_id, 'display_name' => '対象校'], 'mginbon');
        $this->assertDatabaseHas('mginbon_stage_tasks', ['id' => $taskId, 'project_job_assignment_id' => 1234], 'mginbon');

        $payload = ['project_id' => $test->id, 'milestone_code' => 'completed_on', 'date' => '2026-10-02', 'filenames' => '30812026__AASh.pdf'];
        $this->postJson(route('coordinator.mginbon.filename_bulk.store'), $payload)->assertOk()->assertJsonPath('updated', 1);
        $this->postJson(route('coordinator.mginbon.filename_bulk.store'), [...$payload, 'project_id' => $source->id])->assertUnprocessable();
        $this->assertDatabaseMissing('mginbon_milestones', ['mginbon_item_id' => $itemId, 'code' => 'completed_on'], 'mginbon');

        $query = ['year' => 2026, 'search' => '編集テスト校'];
        $this->postJson(route('coordinator.mginbon.search.preview_count'), $query)->assertJsonPath('count', 0);
        $this->postJson(route('coordinator.mginbon.search.preview_count'), [...$query, 'trial' => 1])->assertJsonPath('count', 1);
        $csv = $this->get(route('coordinator.mginbon.export.csv', [...$query, 'trial' => 1]))->assertOk();
        $this->assertStringContainsString('mginbon_2026_test_', $csv->headers->get('Content-Disposition'));
        $this->assertStringContainsString('編集テスト校', mb_convert_encoding($csv->getContent(), 'UTF-8', 'SJIS-win'));

        $this->artisan('mginbon:create-test-edition', ['year' => 2026])->expectsOutput('既存のテスト版を使用します。')->assertSuccessful();
        $this->assertDatabaseHas('mginbon_items', ['id' => $testItem->id, 'note' => 'テスト版の備考'], 'mginbon');
    }

    private function fixture(): array
    {
        $user = User::factory()->create(['user_role' => 'coordinator']);
        $project = MGinbonProject::create(['project_job_id' => 999, 'year' => 2026, 'name' => '2026年', 'status' => 'active']);
        $db = DB::connection('mginbon');
        $mediaId = $db->table('mginbon_media_types')->insertGetId(['code' => 'explanation', 'name' => '解説解答', 'created_at' => now(), 'updated_at' => now()]);
        $japaneseId = $db->table('mginbon_subjects')->insertGetId(['code' => 'japanese', 'name' => '国語', 'created_at' => now(), 'updated_at' => now()]);
        $socialId = $db->table('mginbon_subjects')->insertGetId(['code' => 'social', 'name' => '社会', 'created_at' => now(), 'updated_at' => now()]);
        $unitId = $db->table('mginbon_production_units')->insertGetId(['mginbon_project_id' => $project->id, 'unit_type' => 'school',
            'n_code' => '3081', 'display_name' => '対象校', 'created_at' => now(), 'updated_at' => now()]);
        $itemId = $db->table('mginbon_items')->insertGetId(['mginbon_production_unit_id' => $unitId, 'mginbon_media_type_id' => $mediaId,
            'created_at' => now(), 'updated_at' => now()]);
        $japaneseItemSubjectId = $db->table('mginbon_item_subjects')->insertGetId(['mginbon_item_id' => $itemId, 'mginbon_subject_id' => $japaneseId,
            'created_at' => now(), 'updated_at' => now()]);
        $socialItemSubjectId = $db->table('mginbon_item_subjects')->insertGetId(['mginbon_item_id' => $itemId, 'mginbon_subject_id' => $socialId,
            'created_at' => now(), 'updated_at' => now()]);
        return [$user, $project, $itemId, $japaneseItemSubjectId, $socialItemSubjectId];
    }
}
