<?php

namespace Tests\Feature\WeeklySchedule;

use App\Models\Company;
use App\Models\Department;
use App\Models\Team;
use App\Models\User;
use App\Models\WeeklySchedule\WeeklyScheduleRow;
use App\Models\WeeklySchedule\WeeklyScheduleTeam;
use App\Services\WeeklySchedule\WeeklyScheduleAccess as Access;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * 週間スケジュールの権限テスト（WSCHED_PLAN1.md §2）。テスト専用 DB のトランザクション内で完結する。
 */
class WeeklyScheduleAccessTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;
    private Department $dept;
    private Team $deptTeam;
    private Team $teamA;
    private Team $teamB;

    protected function setUp(): void
    {
        parent::setUp();
        config(['weekly_schedule.superadmin_only' => false]);
        $this->company = Company::create(['name' => 'T-' . uniqid(), 'code' => 'T' . uniqid(), 'company_type' => 'sunbrain']);
        $this->dept = Department::create(['name' => '情報出版', 'code' => 'D' . uniqid(), 'company_id' => $this->company->id]);
        $this->deptTeam = $this->makeTeam('情報出版', 'department');
        $this->teamA = $this->makeTeam('Aチーム', 'unit');
        $this->teamB = $this->makeTeam('Bチーム', 'unit');
        WeeklyScheduleTeam::create(['team_id' => $this->teamA->id, 'sort_order' => 1]);
        WeeklyScheduleTeam::create(['team_id' => $this->teamB->id, 'sort_order' => 2]);
    }

    private function makeTeam(string $name, string $type): Team
    {
        return Team::forceCreate([
            'name' => $name, 'team_type' => $type, 'personal_team' => false,
            'company_id' => $this->company->id, 'department_id' => $this->dept->id,
            'user_id' => User::factory()->create()->id,
        ]);
    }

    private function member(Team $team, string $role = 'user', string $emp = 'regular', int $sort = 0): User
    {
        $u = User::factory()->create([
            'user_role' => $role, 'company_id' => $this->company->id,
            'department_id' => $this->dept->id, 'employment_type' => $emp, 'sort_order' => $sort,
        ]);
        $team->users()->attach($u->id);

        return $u->fresh();
    }

    private function row(Team $team, User $owner): WeeklyScheduleRow
    {
        return WeeklyScheduleRow::create([
            'company_id' => $this->company->id, 'team_id' => $team->id, 'week_start' => '2026-11-30',
            'user_id' => $owner->id, 'item_name' => 'テスト品目',
        ])->load('team');
    }

    public function test_閲覧は情報出版の正社員と契約社員とAdminのみ(): void
    {
        $this->assertTrue(Access::canView($this->member($this->teamA)));
        $this->assertTrue(Access::canView($this->member($this->teamA, 'user', 'contract')));
        $this->assertFalse(Access::canView($this->member($this->teamA, 'user', 'dispatch')));
        $this->assertFalse(Access::canView($this->member($this->teamA, 'user', 'outsource')));

        $admin = User::factory()->create(['user_role' => 'admin', 'company_id' => $this->company->id]);
        $this->assertTrue(Access::canView($admin->fresh()));
        $general = Company::create(['name' => 'G-' . uniqid(), 'code' => 'G' . uniqid(), 'company_type' => 'general']);
        $genAdmin = User::factory()->create(['user_role' => 'admin', 'company_id' => $general->id]);
        $this->assertFalse(Access::canView($genAdmin->fresh()));

        // 別部署の正社員は見えない
        $otherDept = Department::create(['name' => '製版', 'code' => 'D' . uniqid(), 'company_id' => $this->company->id]);
        $other = User::factory()->create(['user_role' => 'user', 'company_id' => $this->company->id, 'department_id' => $otherDept->id, 'employment_type' => 'regular']);
        $this->assertFalse(Access::canView($other->fresh()));
    }

    public function test_メンバーは自分の行だけ編集できる(): void
    {
        $me = $this->member($this->teamA);
        $mate = $this->member($this->teamA);
        $this->assertTrue(Access::canEditRow($me, $this->row($this->teamA, $me)));
        $this->assertFalse(Access::canEditRow($me, $this->row($this->teamA, $mate)));
        // 他チームの行は（自分が担当でない限り）編集不可
        $this->assertFalse(Access::canEditRow($me, $this->row($this->teamB, $this->member($this->teamB))));
    }

    public function test_チームのリーダーとサブリーダーは自チームの全行を編集できる(): void
    {
        $leader = $this->member($this->teamA);
        $sub = $this->member($this->teamA);
        $this->teamA->forceFill(['leader_id' => $leader->id])->save();
        $this->teamA->subLeaders()->attach($sub->id);
        $mate = $this->member($this->teamA);

        foreach ([$leader, $sub] as $u) {
            $this->assertTrue(Access::canEditRow($u, $this->row($this->teamA, $mate)));
            $this->assertFalse(Access::canEditRow($u, $this->row($this->teamB, $this->member($this->teamB))));
        }
    }

    public function test_情報出版のリーダーとサブリーダーは全チームを編集できる(): void
    {
        $head = $this->member($this->deptTeam);
        $this->deptTeam->forceFill(['leader_id' => $head->id])->save();
        $sub = $this->member($this->deptTeam);
        $this->deptTeam->subLeaders()->attach($sub->id);

        foreach ([$head, $sub] as $u) {
            $this->assertTrue(Access::isScheduleAdmin($u));
            $this->assertTrue(Access::canEditRow($u, $this->row($this->teamA, $this->member($this->teamA))));
            $this->assertTrue(Access::canEditRow($u, $this->row($this->teamB, $this->member($this->teamB))));
        }
    }

    public function test_Adminは閲覧のみで編集できない(): void
    {
        $admin = User::factory()->create(['user_role' => 'admin', 'company_id' => $this->company->id])->fresh();
        $row = $this->row($this->teamA, $this->member($this->teamA));
        $this->assertTrue(Access::canView($admin));
        $this->assertFalse(Access::canEditRow($admin, $row));
    }

    public function test_行の追加は担当が自分に固定される(): void
    {
        $me = $this->member($this->teamA);
        $mate = $this->member($this->teamA);
        $leader = $this->member($this->teamA);
        $this->teamA->forceFill(['leader_id' => $leader->id])->save();
        $dispatch = $this->member($this->teamA, 'user', 'dispatch');

        $this->assertTrue(Access::canCreateFor($me, $this->teamA, $me->id));
        $this->assertFalse(Access::canCreateFor($me, $this->teamA, $mate->id));
        $this->assertTrue(Access::canCreateFor($leader, $this->teamA, $mate->id));
        // 派遣・外注は担当にできない／チーム外の人も担当にできない
        $this->assertFalse(Access::canCreateFor($leader, $this->teamA, $dispatch->id));
        $this->assertFalse(Access::canCreateFor($leader, $this->teamA, $this->member($this->teamB)->id));
        // 対象外チームには追加できない
        $this->assertFalse(Access::canCreateFor($leader, $this->deptTeam, $leader->id));
    }

    public function test_担当候補はユーザー設定の並び順で_0は末尾(): void
    {
        $c = $this->member($this->teamA, 'user', 'regular', 0);
        $b = $this->member($this->teamA, 'user', 'regular', 20);
        $a = $this->member($this->teamA, 'user', 'regular', 10);
        $this->member($this->teamA, 'user', 'dispatch', 5);

        $this->assertSame([$a->id, $b->id, $c->id], Access::assignees($this->teamA)->pluck('id')->all());
    }

    public function test_画面は権限のある人だけ開けて_担当者ごとの塊と並び順で返る(): void
    {
        $b = $this->member($this->teamA, 'user', 'regular', 20);
        $a = $this->member($this->teamA, 'user', 'regular', 10);
        $this->row($this->teamA, $b);
        $this->row($this->teamA, $a);
        $this->row($this->teamA, $a);

        $this->actingAs($a)->get(route('user.weekly_schedule.index', ['team' => $this->teamA->id, 'week' => '2026-12-02']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('WeeklySchedule/Index', false)
                ->where('routePrefix', 'user')
                ->where('week.start', '2026-11-30')   // 水曜を指定しても月曜に丸める
                ->where('week.end', '2026-12-04')
                ->where('table.groups.0.user_id', $a->id) // sort_order の小さい順
                ->has('table.groups.0.rows', 2)
                ->where('table.groups.0.rows.0.can_edit', true)
                ->where('table.groups.1.rows.0.can_edit', false));

        // 派遣社員・別部署は 403
        $dispatch = $this->member($this->teamA, 'user', 'dispatch');
        $this->actingAs($dispatch)->get(route('user.weekly_schedule.index'))->assertForbidden();
    }

    public function test_暫定公開設定の間はSuperAdminだけが見られる(): void
    {
        config(['weekly_schedule.superadmin_only' => true]);
        $member = $this->member($this->teamA);
        $admin = User::factory()->create(['user_role' => 'admin', 'company_id' => $this->company->id])->fresh();
        $super = User::factory()->create(['user_role' => 'superadmin', 'company_id' => $this->company->id])->fresh();

        $this->assertFalse(Access::canView($member));
        $this->assertFalse(Access::canView($admin));
        $this->assertTrue(Access::canView($super));
        $this->actingAs($member)->get(route('user.weekly_schedule.index'))->assertForbidden();
        $this->actingAs($super)->get(route('superadmin.weekly_schedule.index'))->assertOk();
        // タブ表示用の共有 prop も SuperAdmin だけ true
        $this->actingAs($member)->get(route('user.dashboard'))->assertInertia(fn ($p) => $p->where('auth.canAccessWeeklySchedule', false));
    }
}
