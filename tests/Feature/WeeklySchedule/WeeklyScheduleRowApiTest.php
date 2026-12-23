<?php

namespace Tests\Feature\WeeklySchedule;

use App\Models\Client;
use App\Models\Company;
use App\Models\Department;
use App\Models\Team;
use App\Models\User;
use App\Models\WeeklySchedule\WeeklyScheduleRow;
use App\Models\WeeklySchedule\WeeklyScheduleTeam;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** 週間スケジュールの行 API（追加・更新・削除・コピー・並べ替え・候補）のテスト */
class WeeklyScheduleRowApiTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;
    private Team $team;
    private Department $dept;

    protected function setUp(): void
    {
        parent::setUp();
        config(['weekly_schedule.superadmin_only' => false]);
        $this->company = Company::create(['name' => 'T-' . uniqid(), 'code' => 'T' . uniqid(), 'company_type' => 'sunbrain']);
        $this->dept = Department::create(['name' => '情報出版', 'code' => 'D' . uniqid(), 'company_id' => $this->company->id]);
        $this->team = Team::forceCreate([
            'name' => 'Aチーム', 'team_type' => 'unit', 'personal_team' => false,
            'company_id' => $this->company->id, 'department_id' => $this->dept->id,
            'user_id' => User::factory()->create()->id,
        ]);
        WeeklyScheduleTeam::create(['team_id' => $this->team->id, 'sort_order' => 1]);
    }

    private function member(string $role = 'user'): User
    {
        $u = User::factory()->create([
            'user_role' => $role, 'company_id' => $this->company->id,
            'department_id' => $this->dept->id, 'employment_type' => 'regular',
        ]);
        $this->team->users()->attach($u->id);

        return $u->fresh();
    }

    private function row(User $owner, int $sort = 1, array $extra = []): WeeklyScheduleRow
    {
        return WeeklyScheduleRow::create(array_merge([
            'company_id' => $this->company->id, 'team_id' => $this->team->id, 'week_start' => '2026-11-30',
            'user_id' => $owner->id, 'item_name' => '品目' . $sort, 'sort_order' => $sort,
        ], $extra));
    }

    public function test_メンバーは自分の担当でだけ行を追加できる(): void
    {
        $me = $this->member();
        $mate = $this->member();
        $payload = ['team_id' => $this->team->id, 'week_start' => '2026-12-02', 'user_id' => $me->id, 'item_name' => '新規'];

        $res = $this->actingAs($me)->postJson(route('user.weekly_schedule.rows.store'), $payload)->assertCreated();
        $this->assertSame('2026-11-30', WeeklyScheduleRow::find($res->json('row.id'))->week_start->toDateString()); // 月曜に丸める
        $this->assertSame($this->company->id, WeeklyScheduleRow::find($res->json('row.id'))->company_id);

        $this->actingAs($me)->postJson(route('user.weekly_schedule.rows.store'), array_merge($payload, ['user_id' => $mate->id]))->assertForbidden();
    }

    public function test_更新は自分の行だけで_担当の付け替えは管理者のみ(): void
    {
        $me = $this->member();
        $mate = $this->member();
        $mine = $this->row($me);
        $theirs = $this->row($mate);

        $this->actingAs($me)->putJson(route('user.weekly_schedule.rows.update', ['row' => $mine->id]), ['note' => "9/18 校了\n要確認", 'is_new' => true])
            ->assertOk()->assertJsonPath('row.note', "9/18 校了\n要確認")->assertJsonPath('row.is_new', true);
        $this->assertSame($me->id, $mine->fresh()->updated_by);

        $this->actingAs($me)->putJson(route('user.weekly_schedule.rows.update', ['row' => $theirs->id]), ['note' => 'x'])->assertForbidden();
        // 担当の付け替えはチームの管理者だけ
        $this->actingAs($me)->putJson(route('user.weekly_schedule.rows.update', ['row' => $mine->id]), ['user_id' => $mate->id])->assertForbidden();
    }

    public function test_リーダーは担当を付け替えられ_末尾に入る(): void
    {
        $leader = $this->member();
        $this->team->forceFill(['leader_id' => $leader->id])->save();
        $a = $this->member();
        $b = $this->member();
        $row = $this->row($a);
        $this->row($b, 5);

        $this->actingAs($leader)->putJson(route('user.weekly_schedule.rows.update', ['row' => $row->id]), ['user_id' => $b->id])->assertOk();
        $this->assertSame($b->id, $row->fresh()->user_id);
        $this->assertSame(6, $row->fresh()->sort_order);
    }

    public function test_削除_コピー_並べ替え(): void
    {
        $me = $this->member();
        $mate = $this->member();
        $r1 = $this->row($me, 1);
        $r2 = $this->row($me, 2);
        $theirs = $this->row($mate, 1);

        // コピーは元の行の直後に入り、後ろの行がずれる
        $copy = $this->actingAs($me)->postJson(route('user.weekly_schedule.rows.duplicate', ['row' => $r1->id]))->assertCreated()->json('row');
        $this->assertSame(2, $copy['sort_order']);
        $this->assertSame(3, $r2->fresh()->sort_order);

        // 並べ替え
        $this->actingAs($me)->postJson(route('user.weekly_schedule.rows.reorder'), ['ids' => [$r2->id, $copy['id'], $r1->id]])->assertOk();
        $this->assertSame([1, 2, 3], [$r2->fresh()->sort_order, WeeklyScheduleRow::find($copy['id'])->sort_order, $r1->fresh()->sort_order]);

        // 他人の行は並べ替え・削除・コピーできない／担当が混ざった並べ替えは不可
        $this->actingAs($me)->postJson(route('user.weekly_schedule.rows.reorder'), ['ids' => [$r1->id, $theirs->id]])->assertStatus(422);
        $this->actingAs($me)->deleteJson(route('user.weekly_schedule.rows.destroy', ['row' => $theirs->id]))->assertForbidden();
        $this->actingAs($me)->postJson(route('user.weekly_schedule.rows.duplicate', ['row' => $theirs->id]))->assertForbidden();

        $this->actingAs($me)->deleteJson(route('user.weekly_schedule.rows.destroy', ['row' => $r1->id]))->assertOk();
        $this->assertNull(WeeklyScheduleRow::find($r1->id));
    }

    public function test_Adminは見られるが書き込めない(): void
    {
        $admin = User::factory()->create(['user_role' => 'admin', 'company_id' => $this->company->id])->fresh();
        $row = $this->row($this->member());

        $this->actingAs($admin)->get(route('user.weekly_schedule.index'))->assertOk();
        $this->actingAs($admin)->putJson(route('user.weekly_schedule.rows.update', ['row' => $row->id]), ['note' => 'x'])->assertForbidden();
        $this->actingAs($admin)->deleteJson(route('user.weekly_schedule.rows.destroy', ['row' => $row->id]))->assertForbidden();
    }

    public function test_候補はクライアントと営業が出る(): void
    {
        $me = $this->member();
        $client = Client::create(['name' => 'テスト出版社' . uniqid()]);
        $client->companies()->attach($this->company->id);
        $this->row($me, 1, ['sales_rep_name' => '早野テスト']);

        $this->actingAs($me)->getJson(route('user.weekly_schedule.suggest', ['kind' => 'client', 'q' => 'テスト出版社', 'team_id' => $this->team->id]))
            ->assertOk()->assertJsonPath('items.0.client_id', $client->id);
        $this->actingAs($me)->getJson(route('user.weekly_schedule.suggest', ['kind' => 'sales', 'q' => '早野テ', 'team_id' => $this->team->id]))
            ->assertOk()->assertJsonPath('items.0.sales_rep_name', '早野テスト');
        // 閲覧権限の無い人は 403
        $outsider = User::factory()->create(['user_role' => 'user', 'company_id' => $this->company->id, 'employment_type' => 'regular'])->fresh();
        $this->actingAs($outsider)->getJson(route('user.weekly_schedule.suggest', ['kind' => 'client', 'team_id' => $this->team->id]))->assertForbidden();
    }

    public function test_前週からコピーは未入力の人の分だけで_入力済みの人は触らず_備考もコピーする(): void
    {
        $leader = $this->member();
        $this->team->forceFill(['leader_id' => $leader->id])->save();
        $me = $this->member();
        $mate = $this->member();
        $early = $this->member();
        // 前週（11/23）の行。間に空の週があっても「直前に行があった週」から取る
        $mk = fn ($u, $item, $note, $week = '2026-11-23') => WeeklyScheduleRow::create([
            'company_id' => $this->company->id, 'team_id' => $this->team->id, 'week_start' => $week,
            'user_id' => $u->id, 'client_name' => 'C', 'item_name' => $item, 'note' => $note, 'sort_order' => 1,
        ]);
        $mk($me, '自分の品目', '9/18 校了');
        $mk($mate, '他人の品目', 'x');
        $mk($early, '先走りの前週', 'y');
        // 先に今週の内容を書き換えている人（元の行と品目が違う）
        $mk($early, '書き換え済み', 'z', '2026-12-07');
        $payload = ['team_id' => $this->team->id, 'week_start' => '2026-12-07'];

        // 画面の確認表示: 誰の分が入るか（入力済みの人は含まれない）
        $this->actingAs($leader)->get(route('user.weekly_schedule.index', ['team' => $this->team->id, 'week' => '2026-12-07']))
            ->assertOk()->assertInertia(fn ($page) => $page->component('WeeklySchedule/Index', false)
                ->where('copy.source_week', '2026-11-23')->has('copy.names', 2));

        // メンバーは自分の分だけ
        $this->actingAs($me)->postJson(route('user.weekly_schedule.copy_previous'), $payload)->assertOk()->assertJsonPath('copied', 1);
        $copied = WeeklyScheduleRow::whereDate('week_start', '2026-12-07')->where('user_id', $me->id)->first();
        $this->assertSame('9/18 校了', $copied->note);
        // 2回目は何も起きない（自分はもう入力済み）
        $this->actingAs($me)->postJson(route('user.weekly_schedule.copy_previous'), $payload)->assertOk()->assertJsonPath('copied', 0);
        // リーダーは残りの未入力の人（mate）の分。入力済みの early は触らない
        $this->actingAs($leader)->postJson(route('user.weekly_schedule.copy_previous'), $payload)->assertOk()->assertJsonPath('copied', 1);
        $this->assertSame(['書き換え済み'], WeeklyScheduleRow::whereDate('week_start', '2026-12-07')->where('user_id', $early->id)->pluck('item_name')->all());
        $this->assertSame(3, WeeklyScheduleRow::whereDate('week_start', '2026-12-07')->count());
        // 削除した行は復活しない（me は行が1つでもある限り対象外）
        WeeklyScheduleRow::whereDate('week_start', '2026-12-07')->where('user_id', $me->id)->update(['item_name' => '直した品目']);
        $this->actingAs($leader)->postJson(route('user.weekly_schedule.copy_previous'), $payload)->assertOk()->assertJsonPath('copied', 0);
    }

    public function test_印刷ページは全チームと1チームを返す(): void
    {
        $me = $this->member();
        $this->row($me);
        $this->actingAs($me)->get(route('user.weekly_schedule.print', ['team' => 'all', 'week' => '2026-11-30']))
            ->assertOk()->assertInertia(fn ($page) => $page->component('WeeklySchedule/Print', false)->has('tables', 1)->where('week.start', '2026-11-30'));
        $this->actingAs($me)->get(route('user.weekly_schedule.print', ['team' => $this->team->id]))->assertOk();
        $this->actingAs($me)->get(route('user.weekly_schedule.print', ['team' => 999999]))->assertNotFound();
    }
}
