<?php

namespace Tests\Feature\WeeklySchedule;

use App\Models\Company;
use App\Models\Department;
use App\Models\Team;
use App\Models\User;
use App\Models\WeeklySchedule\WeeklyScheduleRow;
use App\Models\WeeklySchedule\WeeklyScheduleTeam;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** 週替わりの自動コピーのテスト */
class WeeklyScheduleRolloverTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;
    private Department $dept;
    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Company::create(['name' => 'T-' . uniqid(), 'code' => 'T' . uniqid(), 'company_type' => 'sunbrain']);
        $this->dept = Department::create(['name' => '情報出版', 'code' => 'D' . uniqid(), 'company_id' => $this->company->id]);
        $this->team = Team::forceCreate(['name' => 'Aチーム', 'team_type' => 'unit', 'personal_team' => false, 'company_id' => $this->company->id, 'department_id' => $this->dept->id, 'user_id' => User::factory()->create()->id]);
        WeeklyScheduleTeam::create(['team_id' => $this->team->id, 'sort_order' => 1]);
    }

    private function member(string $emp = 'regular'): User
    {
        $u = User::factory()->create(['user_role' => 'user', 'company_id' => $this->company->id, 'department_id' => $this->dept->id, 'employment_type' => $emp]);
        $this->team->users()->attach($u->id);

        return $u;
    }

    private function row(User $u, string $week, string $item, array $extra = []): WeeklyScheduleRow
    {
        return WeeklyScheduleRow::create(array_merge([
            'company_id' => $this->company->id, 'team_id' => $this->team->id, 'week_start' => $week,
            'user_id' => $u->id, 'item_name' => $item, 'sort_order' => 1,
        ], $extra));
    }

    private function items(string $week, User $u): array
    {
        return WeeklyScheduleRow::where('team_id', $this->team->id)->whereDate('week_start', $week)
            ->where('user_id', $u->id)->orderBy('sort_order')->pluck('item_name')->all();
    }

    public function test_直前の週を備考と最終更新ごとコピーし_何度実行しても重複しない(): void
    {
        $a = $this->member();
        $editor = $this->member();
        $this->row($a, '2026-11-23', '古い週');
        $src = $this->row($a, '2026-11-30', '品目1', ['note' => '9/18 校了', 'is_new' => true, 'updated_by' => $editor->id]);
        WeeklyScheduleRow::whereKey($src->id)->update(['updated_at' => '2026-12-01 10:00:00']);
        $this->row($a, '2026-11-30', '品目2', ['sort_order' => 2]);

        $this->artisan('weekly-schedule:rollover', ['--week' => '2026-12-07', '--dry-run' => true])->assertSuccessful();
        $this->assertSame([], $this->items('2026-12-07', $a));

        $this->artisan('weekly-schedule:rollover', ['--week' => '2026-12-07'])->assertSuccessful();
        $this->artisan('weekly-schedule:rollover', ['--week' => '2026-12-07'])->assertSuccessful();

        $this->assertSame(['品目1', '品目2'], $this->items('2026-12-07', $a));
        $copy = WeeklyScheduleRow::whereDate('week_start', '2026-12-07')->where('item_name', '品目1')->firstOrFail();
        $this->assertSame('9/18 校了', $copy->note);
        $this->assertTrue($copy->is_new);
        $this->assertSame($editor->id, $copy->updated_by);
        $this->assertSame('2026-12-01 10:00:00', $copy->updated_at->format('Y-m-d H:i:s'));
    }

    public function test_先に入力した人は触らず_他の人はコピーし_担当候補外はコピーしない(): void
    {
        $early = $this->member();
        $other = $this->member();
        $dispatch = $this->member('dispatch');
        $this->row($early, '2026-11-30', '前週early');
        $this->row($other, '2026-11-30', '前週other');
        $this->row($dispatch, '2026-11-30', '前週dispatch');
        $this->row($early, '2026-12-07', '先に入力');

        $this->artisan('weekly-schedule:rollover', ['--week' => '2026-12-07'])->assertSuccessful();

        $this->assertSame(['先に入力'], $this->items('2026-12-07', $early));
        $this->assertSame(['前週other'], $this->items('2026-12-07', $other));
        $this->assertSame([], $this->items('2026-12-07', $dispatch));
    }

    public function test_週の指定がなければ日本時間の今週で_月曜以外は中止(): void
    {
        $a = $this->member();
        $this->row($a, '2026-11-30', '品目');
        // 日本時間の月曜 0:20 は、UTC ではまだ日曜日
        Carbon::setTestNow(Carbon::parse('2026-12-07 00:20:00', 'Asia/Tokyo'));
        $this->artisan('weekly-schedule:rollover')->assertSuccessful();
        Carbon::setTestNow();

        $this->assertSame(['品目'], $this->items('2026-12-07', $a));
        $this->artisan('weekly-schedule:rollover', ['--week' => '2026-12-09'])->assertFailed();
    }

    public function test_定期実行は水曜0時20分の翌週分だけで_月曜には動かさない(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains((string) $e->command, 'weekly-schedule:rollover'));
        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertStringContainsString('--next', (string) $event->command);
        $this->assertSame('20 0 * * 3', $event->expression);
        $this->assertSame('Asia/Tokyo', (string) $event->timezone);
    }

    public function test_水曜の実行は来週分を作る(): void
    {
        $a = $this->member();
        $this->row($a, '2026-12-21', '今週の品目');
        Carbon::setTestNow(Carbon::parse('2026-12-23 00:20:00', 'Asia/Tokyo'));
        $this->artisan('weekly-schedule:rollover', ['--next' => true])->assertSuccessful();
        Carbon::setTestNow();

        $this->assertSame(['今週の品目'], $this->items('2026-12-28', $a));
    }

    private function otherTeam(): Team
    {
        $team = Team::forceCreate(['name' => 'Bチーム', 'team_type' => 'unit', 'personal_team' => false, 'company_id' => $this->company->id, 'department_id' => $this->dept->id, 'user_id' => User::factory()->create()->id]);
        WeeklyScheduleTeam::create(['team_id' => $team->id, 'sort_order' => 2]);

        return $team;
    }

    public function test_チームが変わると_今週以降の行は新しいチームへ移り_過去の週は元のまま(): void
    {
        $b = $this->otherTeam();
        $a = $this->member();
        $this->row($a, '2026-12-14', '過去の週');
        $this->row($a, '2026-12-21', '今週1');
        $this->row($a, '2026-12-21', '今週2', ['sort_order' => 2]);
        $this->row($a, '2026-12-28', '来週');
        // A チームから B チームへ異動
        $this->team->users()->detach($a->id);
        $b->users()->attach($a->id);

        Carbon::setTestNow(Carbon::parse('2026-12-22 10:00:00', 'Asia/Tokyo'));
        $moved = app(\App\Services\WeeklySchedule\WeeklyScheduleRollover::class)->realign(Carbon::parse('2026-12-21', 'Asia/Tokyo'));
        Carbon::setTestNow();

        $this->assertSame(3, $moved);
        $inB = fn (string $w) => WeeklyScheduleRow::where('team_id', $b->id)->whereDate('week_start', $w)->orderBy('sort_order')->pluck('item_name')->all();
        $this->assertSame(['今週1', '今週2'], $inB('2026-12-21'));
        $this->assertSame(['来週'], $inB('2026-12-28'));
        $this->assertSame([], $inB('2026-12-14'));
        $this->assertSame(['過去の週'], $this->items('2026-12-14', $a));
    }

    public function test_チームが変わった人の次週コピーは新しいチームに入る(): void
    {
        $b = $this->otherTeam();
        $a = $this->member();
        $stay = $this->member();
        $this->row($a, '2026-12-21', '移る人の品目');
        $this->row($stay, '2026-12-21', '残る人の品目');
        $this->team->users()->detach($a->id);
        $b->users()->attach($a->id);

        Carbon::setTestNow(Carbon::parse('2026-12-28 00:20:00', 'Asia/Tokyo'));
        $this->artisan('weekly-schedule:rollover')->assertSuccessful();
        Carbon::setTestNow();

        $this->assertSame(['移る人の品目'], WeeklyScheduleRow::where('team_id', $b->id)->whereDate('week_start', '2026-12-28')->pluck('item_name')->all());
        $this->assertSame(['残る人の品目'], $this->items('2026-12-28', $stay));
        // 過去の週は元のチームのまま
        $this->assertSame(['移る人の品目'], $this->items('2026-12-21', $a));
    }

    public function test_どのチームにも居ない人や複数チームの人の行は動かさない(): void
    {
        $b = $this->otherTeam();
        $left = $this->member();
        $both = $this->member();
        $b->users()->attach($both->id);
        $this->row($left, '2026-12-28', '外れた人');
        $this->row($both, '2026-12-28', '兼務の人');
        $this->team->users()->detach($left->id);

        $moved = app(\App\Services\WeeklySchedule\WeeklyScheduleRollover::class)->realign(Carbon::parse('2026-12-21', 'Asia/Tokyo'));

        $this->assertSame(0, $moved);
        $this->assertSame(['外れた人'], $this->items('2026-12-28', $left));
    }

    public function test_複数チームの人の行は二重にコピーせず_元のチームにだけ入る(): void
    {
        $b = $this->otherTeam();
        $both = $this->member();
        $b->users()->attach($both->id);
        $this->row($both, '2026-12-21', '兼務の品目', ['team_id' => $b->id]);

        $this->artisan('weekly-schedule:rollover', ['--week' => '2026-12-28'])->assertSuccessful();

        $rows = WeeklyScheduleRow::where('user_id', $both->id)->whereDate('week_start', '2026-12-28')->get();
        $this->assertCount(1, $rows);
        $this->assertSame($b->id, $rows->first()->team_id);
    }
}
