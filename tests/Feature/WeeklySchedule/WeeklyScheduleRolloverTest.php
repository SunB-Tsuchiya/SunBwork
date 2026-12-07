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

    public function test_毎週月曜0時20分の定期実行に登録されている(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'weekly-schedule:rollover'));
        $this->assertNotNull($event);
        $this->assertSame('20 0 * * 1', $event->expression);
        $this->assertSame('Asia/Tokyo', (string) $event->timezone);
    }
}
