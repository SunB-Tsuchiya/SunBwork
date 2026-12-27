<?php

namespace Tests\Feature\SunA\Sales;

use App\Models\Company;
use App\Models\Department;
use App\Models\SunA\Sales\EstimateMember;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class EstimateAccessTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // 実データのある実績DBには、テストから絶対につながない
        config(['database.connections.estimates.database' => '']);
        $this->withoutVite();
    }

    public function test_許可した人だけが使え_対象はサンエー印刷の人だけ(): void
    {
        $sanei = $this->company('TEST_SA1', 'general');
        $other = $this->company('TEST_SB_X', 'sunbrain');
        $member = $this->user($sanei);
        $outsider = $this->user($other);
        $admin = $this->user($sanei, 'admin');
        $root = $this->user($sanei, 'superadmin');
        session(['superadmin_context.company_id' => $sanei->id]);

        $this->actingAs($member)->get(route('suna.sales.estimates.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('superadmin.suna_estimate_access.index'))->assertForbidden();

        $this->actingAs($root)->withSession(['superadmin_context.company_id' => $sanei->id])
            ->get(route('superadmin.suna_estimate_access.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('SunA/Sales/EstimateMembers', false)->has('users', 2));
        // 他社の人は受け付けない
        $items = [['user_id' => $member->id, 'enabled' => true], ['user_id' => $outsider->id, 'enabled' => true]];
        $this->actingAs($root)->withSession(['superadmin_context.company_id' => $sanei->id])
            ->putJson(route('superadmin.suna_estimate_access.update'), ['items' => $items])->assertOk()->assertJson(['changed' => 1]);
        $this->assertSame(0, EstimateMember::where('user_id', $outsider->id)->count());

        $this->actingAs($member)->get(route('suna.sales.estimates.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('SunA/Sales/Estimates/Index', false)->where('ready', false)->where('auth.sunaEstimateAccess', true));
        $this->actingAs($member)->get(route('suna.sales.estimates.history'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('rows', null));
        $this->actingAs($member)->get(route('suna.sales.estimates.sheet'))->assertOk()->assertSee('まだ登録されていません');
        $this->actingAs($member)->getJson(route('suna.sales.estimates.options'))->assertForbidden();
        $this->actingAs($outsider)->get(route('suna.sales.estimates.index'))->assertForbidden();
    }

    public function test_SuperAdminは権限管理から売上分析の利用設定を開ける(): void
    {
        $sanei = $this->company('TEST_SA2', 'general');
        $root = $this->user($sanei, 'superadmin');

        $this->actingAs($root)->withSession(['superadmin_context.company_id' => $sanei->id])
            ->get(route('superadmin.suna.sales.permissions.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('SunA/Sales/Permissions', false)->where('routePrefix', 'superadmin')->where('fromSuperAdmin', true));
    }

    private function company(string $code, string $type): Company
    {
        return Company::create(['name' => '架空会社'.$code, 'code' => $code, 'company_type' => $type]);
    }

    private function user(Company $company, string $role = 'user'): User
    {
        $department = Department::firstOrCreate(['company_id' => $company->id, 'name' => '架空部署'], ['code' => 'D'.$company->id]);
        $user = User::factory()->create(['company_id' => $company->id, 'department_id' => $department->id]);
        $user->forceFill(['user_role' => $role])->save();

        return $user;
    }
}
