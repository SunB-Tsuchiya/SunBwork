<?php

namespace Tests\Feature\Ondemand;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ondemand\OndemandSheet;
use App\Models\Ondemand\OndemandTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** 値はすべて架空 */
class ScheduleBoardTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Feature\Ondemand\Concerns\EnablesOndemand;

    protected function connectionsToTransact()
    {
        return [config('database.default'), ...array_filter([config('database.estimate_connection')])];
    }

    public function test_オンデマンドの人は登録から納品済みの削除までできる(): void
    {
        Storage::fake('public');
        $company = $this->company('TEST_SB');
        $user = $this->user($company, 'ondemand');
        OndemandSheet::create(['company_id' => $company->id, 'code' => '20261226-000000-abcd', 'meta' => '{"client":"架空商事","title":"架空チラシ"}', 'model' => '{}']);

        $this->actingAs($user)->get(route('ondemand.tickets.create', ['sheet' => '20261226-000000-abcd']))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Ondemand/Tickets/Form', false)->where('prefill.title', '架空チラシ')->where('prefill.client_name', '架空商事'));
        $body = ['title' => '架空チラシ', 'jobcode' => 'D-1', 'status' => 'scheduled', 'submission_date' => '2026/12/26',
            'delivery_date' => '2027/01/08', 'sheet_code' => '20261226-000000-abcd', 'image' => UploadedFile::fake()->image('slip.png', 40, 40)];
        $this->actingAs($user)->post(route('ondemand.tickets.store'), $body)->assertRedirect(route('ondemand.board'));
        $ticket = OndemandTicket::sole();
        $this->assertStringStartsWith('ondemand/tickets/', $ticket->image_path);
        Storage::disk('public')->assertExists($ticket->image_path);

        // 伝票番号の重複は登録できない
        $this->actingAs($user)->post(route('ondemand.tickets.store'), ['title' => '別件', 'jobcode' => 'D-1', 'status' => 'scheduled'])->assertSessionHasErrors('jobcode');

        $this->actingAs($user)->get(route('ondemand.board'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Ondemand/Board', false)->where('canManage', true)->where('tickets.0.sheet_code', '20261226-000000-abcd')
                ->where('tickets.0.delivery_date', '2027/01/08')->has('colorAssignments', 11));
        $this->actingAs($user)->patchJson(route('ondemand.tickets.archive', $ticket->id))->assertStatus(422);
        $this->actingAs($user)->patchJson(route('ondemand.tickets.patch', $ticket->id), ['status' => 'delivered', 'worker_id' => $user->id, 'memo' => 'めも'])->assertOk();
        $this->actingAs($user)->patchJson(route('ondemand.tickets.archive', $ticket->id))->assertNoContent();
        $this->assertSame('deleted', $ticket->fresh()->status);
        Storage::disk('public')->assertMissing($ticket->image_path);
        // 記録は一覧に残る
        $this->actingAs($user)->get(route('ondemand.tickets.index', ['hide_completed' => 0]))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Ondemand/Tickets/Index', false)->has('tickets', 1));
        $this->actingAs($user)->get(route('ondemand.sales_reps.index'))->assertOk();
    }

    public function test_非表示の間は_選んだ人だけが使える(): void
    {
        $company = $this->company('TEST_SB3');
        \App\Models\Ondemand\OndemandAccessSetting::where('company_id', $company->id)->update(['enabled' => false]);
        $admin = $this->user($company, 'other');
        $admin->forceFill(['user_role' => 'admin'])->save();
        $member = $this->user($company, 'ondemand');
        $general = $this->user($company, 'other');
        $level = fn (User $u) => \App\Services\Ondemand\Access::level($u->fresh());

        $this->assertNull($level($admin));
        $this->assertNull($level($general));
        foreach ([$admin, $member, $general] as $u) {
            \App\Models\Ondemand\OndemandViewer::create(['company_id' => $company->id, 'user_id' => $u->id]);
        }
        $this->assertSame('manage', $level($admin));
        $this->assertSame('view', $level($general));
        $this->assertNull($level($member));
        $super = $this->user($company, 'other');
        $super->forceFill(['user_role' => 'superadmin'])->save();
        $this->actingAs($super)->withSession(['superadmin_context.company_id' => $company->id])->get(route('superadmin.ondemand_access.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('SuperAdmin/OndemandAccess/Index', false)->has('users', 2));
    }

    public function test_表で選んだClerkは_すべての操作ができる(): void
    {
        $company = $this->company('TEST_SB_CLERK');
        $clerk = $this->user($company, 'other');
        $clerk->forceFill(['user_role' => 'clerk'])->save();
        $level = fn () => \App\Services\Ondemand\Access::level($clerk->fresh());

        // 表で選んでいない Clerk は使えない
        $this->assertNull($level());

        // 表で ON にすると、表示 ON でも OFF でもすべての操作ができる
        \App\Models\Ondemand\OndemandViewer::create(['company_id' => $company->id, 'user_id' => $clerk->id]);
        $this->assertSame('manage', $level());
        $this->actingAs($clerk)->get(route('ondemand.tickets.index'))->assertOk();
        \App\Models\Ondemand\OndemandAccessSetting::where('company_id', $company->id)->update(['enabled' => false]);
        $this->assertSame('manage', $level());

        $super = $this->user($company, 'other');
        $super->forceFill(['user_role' => 'superadmin'])->save();
        $this->actingAs($super)->withSession(['superadmin_context.company_id' => $company->id])->get(route('superadmin.ondemand_access.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('SuperAdmin/OndemandAccess/Index', false)->has('users', 1)->where('users.0.full_role', 'Clerk'));
    }

    public function test_オンデマンド以外の人は見るだけで_見積の番号も渡らない(): void
    {
        $company = $this->company('TEST_SB2');
        $viewer = $this->user($company, 'other');
        \App\Models\Ondemand\OndemandViewer::create(['company_id' => $company->id, 'user_id' => $viewer->id]);
        $ticket = OndemandTicket::create(['company_id' => $company->id, 'title' => '架空案件', 'sheet_code' => '20261226-000000-abcd', 'status' => 'working']);

        $this->actingAs($viewer)->get(route('ondemand.board'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Ondemand/Board', false)->where('canManage', false)->has('tickets', 1)->missing('tickets.0.sheet_code'));

        $this->actingAs($viewer)->patchJson(route('ondemand.tickets.patch', $ticket->id), ['status' => 'done'])->assertForbidden();
        $this->actingAs($viewer)->patchJson(route('ondemand.tickets.archive', $ticket->id))->assertForbidden();
        $this->actingAs($viewer)->deleteJson(route('ondemand.tickets.destroy', $ticket->id))->assertForbidden();
        $this->actingAs($viewer)->post(route('ondemand.tickets.store'), ['title' => 'x', 'status' => 'working'])->assertForbidden();
        $this->actingAs($viewer)->get(route('ondemand.tickets.index'))->assertForbidden();
        $this->actingAs($viewer)->get(route('ondemand.tickets.create'))->assertForbidden();
        $this->actingAs($viewer)->patchJson(route('ondemand.board.color.update', 'indigo'), ['user_id' => null])->assertForbidden();
        $this->actingAs($viewer)->get(route('ondemand.sales_reps.index'))->assertForbidden();
        $this->actingAs($viewer)->post(route('ondemand.sales_reps.store'), ['name' => '架空営業'])->assertForbidden();
        $this->assertSame('working', $ticket->fresh()->status);

        // 別の会社の伝票は見えず、操作もできない
        $other = $this->user($this->company('TEST_SB3'), 'ondemand');
        $this->actingAs($other)->get(route('ondemand.board'))->assertInertia(fn ($p) => $p->component('Ondemand/Board', false)->has('tickets', 0));
        $this->actingAs($other)->patchJson(route('ondemand.tickets.patch', $ticket->id), ['status' => 'done'])->assertNotFound();
    }

    public function test_CSVで一括登録でき_重複した伝票番号は飛ばす(): void
    {
        $company = $this->company('TEST_SB4');
        $user = $this->user($company, 'ondemand');
        OndemandTicket::create(['company_id' => $company->id, 'title' => '登録済み', 'jobcode' => 'A-1', 'status' => 'working']);
        $csv = mb_convert_encoding("行番号,伝票番号,クライアント名,案件名,担当営業\r\n1,A-1,架空社,重複,\r\n2,A-2,架空社,新規,\r\n", 'SJIS-win', 'UTF-8');

        $rows = $this->actingAs($user)->postJson(route('ondemand.tickets.csv.analyze'), ['csv' => UploadedFile::fake()->createWithContent('a.csv', $csv)])
            ->assertOk()->json('rows');
        $this->assertSame([true, false], array_column($rows, 'duplicate'));
        $this->assertSame('架空社', $rows[1]['client_name']);
        $this->actingAs($user)->postJson(route('ondemand.tickets.csv.import'), ['rows' => $rows])
            ->assertOk()->assertJson(['imported' => 1, 'skipped_dup' => 1]);
    }

    public function test_ダッシュボードの在席ボードは管理者でもオンデマンドの部署を開く(): void
    {
        $company = $this->company('TEST_SB5');
        $member = $this->user($company, 'ondemand');
        $admin = $this->user($company, 'other');
        $admin->forceFill(['user_role' => 'admin'])->save();

        $this->actingAs($admin)->get(route('ondemand.dashboard'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Ondemand/Dashboard', false)->where('boardDepartmentId', $member->department_id));
    }

    public function test_部署の種類が未設定でも_部署名がオンデマンドなら使える(): void
    {
        $company = $this->company('TEST_SB6');
        $member = $this->user($company, 'other');
        Department::whereKey($member->department_id)->update(['name' => 'オンデマンド']);

        $this->actingAs($member)->get(route('ondemand.board'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Ondemand/Board', false)->where('canManage', true)
                ->has('workers', 1)->where('auth.user.isOndemandDepartment', true));
        $this->actingAs($member)->get(route('ondemand.dashboard'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Ondemand/Dashboard', false)->where('boardDepartmentId', $member->department_id));
    }

    public function test_非表示なら使えず_選んだ人は見積と精算を見るだけ_設定はSuperAdminだけ(): void
    {
        $company = $this->company('TEST_SB7');
        $member = $this->user($company, 'ondemand');
        $viewer = $this->user($company, 'other');
        $admin = $this->user($company, 'other');
        $admin->forceFill(['user_role' => 'admin'])->save();
        $root = $this->user($company, 'other');
        $root->forceFill(['user_role' => 'superadmin'])->save();
        OndemandSheet::create(['company_id' => $company->id, 'code' => '20261227-000000-abcd', 'meta' => '{}', 'model' => '{"plans":[{}],"active":0}']);

        // 選ばれていない人は使えない
        $this->actingAs($viewer)->get(route('ondemand.board'))->assertForbidden();
        $this->actingAs($admin)->putJson(route('ondemand.access.save'), ['enabled' => true, 'items' => []])->assertForbidden();

        $items = [['user_id' => $viewer->id, 'enabled' => true], ['user_id' => $member->id, 'enabled' => true]];
        $this->actingAs($root)->get(route('superadmin.ondemand_access.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('SuperAdmin/OndemandAccess/Index', false)->has('users', 2)); // 一般の人と Admin
        // もともと使える人は、閲覧の行を作らない
        $this->actingAs($root)->putJson(route('ondemand.access.save'), ['enabled' => true, 'items' => $items])->assertOk()->assertJson(['changed' => 1]);

        $this->actingAs($viewer)->get(route('ondemand.estimates.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Ondemand/Estimates/Index', false)->has('rows', 1)->where('auth.user.ondemandAccess', 'view'));
        $this->actingAs($viewer)->get(route('ondemand.settlements.show', '20261227-000000-abcd'))->assertOk();
        $this->actingAs($viewer)->getJson(route('ondemand.api.saved'))->assertOk()->assertJsonCount(1);
        $page = $this->actingAs($viewer)->get(route('ondemand.sheet'))->assertOk()->getContent();
        $this->assertStringNotContainsString('chat.js"></script>', $page);
        $this->assertStringContainsString('閲覧のみ', $page);
        $this->actingAs($viewer)->postJson(route('ondemand.api.save'), ['meta' => [], 'model' => []])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('ondemand.api.delete'), ['id' => '20261227-000000-abcd'])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('ondemand.api.settlement.save'), ['id' => '20261227-000000-abcd', 'data' => ['rows' => []]])->assertForbidden();
        $this->actingAs($viewer)->get(route('ondemand.clients.index'))->assertForbidden();
        $this->actingAs($member)->get(route('ondemand.board'))->assertOk();

        // OFF にすると、SuperAdmin と表で選んだ人だけになる
        $this->actingAs($root)->putJson(route('ondemand.access.save'), ['enabled' => false, 'items' => []])->assertOk();
        $this->actingAs($viewer)->get(route('ondemand.board'))->assertOk();
        foreach ([$member, $admin] as $user) {
            $this->actingAs($user)->get(route('ondemand.board'))->assertForbidden();
        }
        $this->actingAs($root)->get(route('ondemand.board'))->assertOk();
    }

    private function company(string $code): Company
    {
        return Company::create(['name' => '架空会社'.$code, 'code' => $code, 'company_type' => 'sunbrain']);
    }

    private function user(Company $company, string $module): User
    {
        $department = Department::create(['company_id' => $company->id, 'name' => '部署'.uniqid(), 'code' => uniqid(), 'module' => $module === 'ondemand' ? 'ondemand' : null]);

        return User::factory()->create(['user_role' => 'user', 'company_id' => $company->id, 'department_id' => $department->id]);
    }
}
