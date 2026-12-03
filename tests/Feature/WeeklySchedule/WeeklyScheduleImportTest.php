<?php

namespace Tests\Feature\WeeklySchedule;

use App\Models\Company;
use App\Models\Department;
use App\Models\Team;
use App\Models\User;
use App\Models\WeeklySchedule\WeeklyScheduleRow;
use App\Models\WeeklySchedule\WeeklyScheduleTeam;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Excel 取り込みコマンドのテスト（チーム所属での振り分け・二重登録防止・dry-run） */
class WeeklyScheduleImportTest extends TestCase
{
    use DatabaseTransactions;

    private function setUpTeams(): array
    {
        $company = Company::create(['name' => 'T-' . uniqid(), 'code' => 'T' . uniqid(), 'company_type' => 'sunbrain']);
        $dept = Department::create(['name' => '情報出版', 'code' => 'D' . uniqid(), 'company_id' => $company->id]);
        $mk = function (string $name, string $person) use ($company, $dept) {
            $team = Team::forceCreate(['name' => $name, 'team_type' => 'unit', 'personal_team' => false, 'company_id' => $company->id, 'department_id' => $dept->id, 'user_id' => User::factory()->create()->id]);
            $u = User::factory()->create(['name' => $person, 'user_role' => 'user', 'company_id' => $company->id, 'department_id' => $dept->id, 'employment_type' => 'regular']);
            $team->users()->attach($u->id);
            WeeklyScheduleTeam::create(['team_id' => $team->id, 'sort_order' => 1 + WeeklyScheduleTeam::count()]);

            return [$team, $u];
        };

        return [$mk('Aチーム', 'テスト 太郎'), $mk('Bチーム', 'テスト 花子')];
    }

    private function files(array $rows, array $map): array
    {
        $dir = sys_get_temp_dir();
        $r = tempnam($dir, 'wsr');
        $m = tempnam($dir, 'wsm');
        file_put_contents($r, json_encode($rows, JSON_UNESCAPED_UNICODE));
        file_put_contents($m, json_encode($map, JSON_UNESCAPED_UNICODE));

        return [$r, $m];
    }

    public function test_担当者の所属チームで振り分けて取り込む(): void
    {
        [[$a, $ua], [$b, $ub]] = $this->setUpTeams();
        $rows = [
            // Excel のファイル区分は無視される（B チームの人が「Aファイル」にいても B チームへ）
            ['file' => '制作', 'row' => 4, 'who' => '太郎', 'client' => '日能研', 'item' => "品目1\n続き", 'new' => true, 'sales' => '早野', 'pages' => '36', 'note' => "9/18 校了\n戻し待ち"],
            ['file' => '制作', 'row' => 6, 'who' => '花子', 'client' => 'みくに', 'item' => '品目2', 'new' => false, 'sales' => 'ー', 'pages' => '', 'note' => ''],
            ['file' => '矢山G', 'row' => 94, 'who' => '独自', 'client' => '', 'item' => '', 'new' => false, 'sales' => '', 'pages' => '', 'note' => ''],
            ['file' => '矢山G', 'row' => 8, 'who' => '誰か', 'client' => 'X', 'item' => 'Y', 'new' => false, 'sales' => '', 'pages' => '', 'note' => ''],
        ];
        [$rf, $mf] = $this->files($rows, ['太郎' => 'テスト 太郎', '花子' => 'テスト 花子']);

        // dry-run は書き込まない
        $this->artisan('weekly-schedule:import', ['rows' => $rf, '--map' => $mf, '--week' => '2026-11-30', '--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, WeeklyScheduleRow::count());

        $this->artisan('weekly-schedule:import', ['rows' => $rf, '--map' => $mf, '--week' => '2026-11-30'])
            ->expectsConfirmation('未振り分けの行は取り込まれません。続行しますか？', 'yes')->assertSuccessful();
        $ra = WeeklyScheduleRow::where('team_id', $a->id)->firstOrFail();
        $this->assertSame($ua->id, $ra->user_id);
        $this->assertSame("9/18 校了\n戻し待ち", $ra->note);
        $this->assertSame('2026-11-30', $ra->week_start->toDateString());
        $this->assertTrue($ra->is_new);
        $rb = WeeklyScheduleRow::where('team_id', $b->id)->firstOrFail();
        $this->assertNull($rb->sales_rep_name); // 「ー」は営業なし
        $this->assertNull($rb->page_count);
        $this->assertSame(2, WeeklyScheduleRow::count()); // 空行・未振り分けは入らない

        // 二重登録は中止
        $this->artisan('weekly-schedule:import', ['rows' => $rf, '--map' => $mf, '--week' => '2026-11-30', '--dry-run' => true])->assertFailed();
    }

    public function test_月曜以外の週と対応先が見つからない名前は中止(): void
    {
        $this->setUpTeams();
        [$rf, $mf] = $this->files([], ['太郎' => 'いない人']);
        $this->artisan('weekly-schedule:import', ['rows' => $rf, '--map' => $mf, '--week' => '2026-12-02'])->assertFailed();
        $this->artisan('weekly-schedule:import', ['rows' => $rf, '--map' => $mf, '--week' => '2026-11-30', '--dry-run' => true])->assertFailed();
    }
}
