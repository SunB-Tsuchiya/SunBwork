<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Department;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** チーム編集画面でリーダーを変えたとき、旧リーダーが外せなくなる不具合の再発防止 */
class LeaderTeamLeaderChangeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_リーダーを変えると旧リーダーは一般メンバーになり_次の保存で外せる(): void
    {
        $company = Company::create(['name' => 'T-' . uniqid(), 'code' => 'T' . uniqid(), 'company_type' => 'sunbrain']);
        $dept = Department::create(['name' => '情報出版', 'code' => 'D' . uniqid(), 'company_id' => $company->id]);
        $mk = fn () => User::factory()->create(['user_role' => 'leader', 'company_id' => $company->id, 'department_id' => $dept->id]);
        [$old, $new, $member] = [$mk(), $mk(), $mk()];
        $team = Team::forceCreate(['name' => 'Aチーム', 'team_type' => 'unit', 'personal_team' => false, 'company_id' => $company->id, 'department_id' => $dept->id, 'user_id' => $old->id, 'leader_id' => $old->id]);
        $team->users()->attach($old->id, ['role' => 'owner']);
        $team->users()->attach($member->id);

        $save = fn (array $ids) => $this->actingAs($new)->put(route('leader.teams.update', ['team' => $team->id]), [
            'name' => 'Bチーム', 'company_id' => $company->id, 'department_id' => $dept->id, 'leader_id' => $new->id, 'member_ids' => $ids,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $roles = fn () => DB::table('team_user')->where('team_id', $team->id)->pluck('role', 'user_id')->all();

        // リーダー変更: 旧リーダーは消えずに一般メンバーになる（画面のメンバー欄に出る）
        $save([$member->id]);
        $this->assertEquals([$old->id => null, $new->id => 'owner', $member->id => null], $roles());

        // 次の保存でメンバー欄から外すと、登録も消える
        $save([$member->id]);
        $this->assertEquals([$new->id => 'owner', $member->id => null], $roles());
    }
}
