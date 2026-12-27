<?php

namespace Tests\Feature\Ondemand;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ondemand\OndemandSettlement;
use App\Models\Ondemand\OndemandSheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 値はすべて架空 */
class SettlementTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Feature\Ondemand\Concerns\EnablesOndemand;

    protected function connectionsToTransact()
    {
        return [config('database.default'), ...array_filter([config('database.estimate_connection')])];
    }

    public function test_精算は見積を変えずに保存し_別の会社には見えず_見積は消せなくなる(): void
    {
        $company = Company::create(['name' => '架空会社', 'code' => 'TEST_OD', 'company_type' => 'sunbrain']);
        $user = $this->user($company);
        $sheet = OndemandSheet::create(['company_id' => $company->id, 'code' => '20261226-000000-abcd', 'meta' => '{}', 'model' => '{"plans":[{"freight":{}}],"active":0}']);
        $body = ['id' => $sheet->code, 'data' => ['order_number' => 'D-1', 'plate_date' => '2026-12-26', 'done' => true, 'rows' => [['name' => '架空項目', 'reason' => '値引き・丸め']]]];

        $page = fn (string $component) => fn ($p) => $p->component($component, false);
        $this->actingAs($user)->get(route('ondemand.estimates.index'))->assertOk()
            ->assertInertia(fn ($p) => $page('Ondemand/Estimates/Index')($p)->has('rows', 1));
        $this->actingAs($user)->get(route('ondemand.settlements.index'))->assertOk()
            ->assertInertia(fn ($p) => $page('Ondemand/Settlements/Index')($p)->has('rows', 1)->where('rows.0.status', ''));
        $this->actingAs($user)->get(route('ondemand.settlements.show', $sheet->code))->assertOk()
            ->assertInertia(fn ($p) => $page('Ondemand/Settlements/Show')($p)->where('settlement', null));
        $this->actingAs($user)->postJson(route('ondemand.api.settlement.save'), $body)->assertOk();
        $this->actingAs($user)->get(route('ondemand.settlements.show', $sheet->code))->assertOk()
            ->assertInertia(fn ($p) => $page('Ondemand/Settlements/Show')($p)->where('settlement.rows.0.reason', '値引き・丸め'));
        $this->assertTrue((bool) OndemandSettlement::firstOrFail()->confirmed);
        // 精算が確定した見積は、見積もり一覧に出ない
        $this->actingAs($user)->get(route('ondemand.estimates.index'))->assertOk()
            ->assertInertia(fn ($p) => $page('Ondemand/Estimates/Index')($p)->has('rows', 0));
        $this->assertSame('{"plans":[{"freight":{}}],"active":0}', $sheet->fresh()->model);
        $this->actingAs($user)->getJson(route('ondemand.api.saved'))->assertJsonPath('0.settled', '確定');
        $this->actingAs($user)->postJson(route('ondemand.api.delete'), ['id' => $sheet->code])->assertStatus(409);

        $other = Company::create(['name' => '別の架空会社', 'code' => 'TEST_OD2', 'company_type' => 'sunbrain']);
        $this->actingAs($this->user($other))->get(route('ondemand.settlements.show', $sheet->code))->assertNotFound();
        $this->actingAs($this->user($other))->postJson(route('ondemand.api.settlement.save'), $body)->assertNotFound();
    }

    private function user(Company $company): User
    {
        $department = Department::create(['company_id' => $company->id, 'name' => '部署'.uniqid(), 'code' => uniqid(), 'module' => 'ondemand']);

        return User::factory()->create(['user_role' => 'user', 'company_id' => $company->id, 'department_id' => $department->id]);
    }
}
