<?php

namespace Tests\Feature\Ondemand;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandImport;
use App\Models\Ondemand\OndemandTicket;
use App\Models\Ondemand\OndemandViewer;
use App\Models\User;
use App\Services\Ondemand\YearlySchedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** 値はすべて架空 */
class YearlyScheduleTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Feature\Ondemand\Concerns\EnablesOndemand;

    protected function connectionsToTransact()
    {
        return [config('database.default'), ...array_filter([config('database.estimate_connection')])];
    }

    private Company $company;

    private int $importId;

    private int $rowNumber = 0;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-27 12:00:00');
        $this->company = Company::create(['name' => '架空会社', 'code' => 'TEST_YS', 'company_type' => 'sunbrain']);
        $this->importId = OndemandImport::create([
            'company_id' => $this->company->id, 'year_from' => 2025, 'year_to' => 2026,
            'file_count' => 2, 'line_count' => 4, 'is_active' => true,
        ])->id;
        $this->line('2025-02-10', '架空入試 2025年度 受験票', 1000, 'バリアブル処理');
        $this->line('2026-02-12', '架空入試 2026年度 受験票', 1200, 'バリアブル処理');
        $this->line('2026-05-01', '架空パンフ', 500);
        $this->line('2026-12-01', '架空だより', 100);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_毎年と去年のみを分け_品名の年度と日付を1年進める(): void
    {
        $rows = collect(app(YearlySchedule::class)->build($this->company->id, 2027, CarbonImmutable::today())['rows'])->keyBy('title');

        $exam = $rows['架空入試 2027年度 受験票'];
        $this->assertSame(['2027-02-12', true, true, 'open'], [$exam['date'], $exam['yearly'], $exam['variable'], $exam['state']]);
        $this->assertSame([false, false], [$rows['架空パンフ']['yearly'], $rows['架空パンフ']['variable']]);
    }

    public function test_受験票の発送だけのものは可変にしない(): void
    {
        $this->line('2026-03-01', '架空入試 受験票発送', 300, '発送（宅急便）');
        OndemandTicket::create(['company_id' => $this->company->id, 'title' => '架空模試 受験票発送', 'delivery_date' => '2027-06-01', 'status' => 'scheduled']);
        OndemandTicket::create(['company_id' => $this->company->id, 'title' => '架空模試 受験票', 'delivery_date' => '2027-06-02', 'status' => 'scheduled']);

        $result = app(YearlySchedule::class)->build($this->company->id, 2027, CarbonImmutable::today());

        $this->assertFalse(collect($result['rows'])->firstWhere('title', '架空入試 受験票発送')['variable']);
        $this->assertSame(['架空模試 受験票'], array_column($result['extras'], 'title'));
    }

    public function test_ボードに入れると二重に登録されず_受注番号で予定の印が消える(): void
    {
        $user = $this->user('ondemand');
        $rows = app(YearlySchedule::class)->build($this->company->id, 2027, CarbonImmutable::today())['rows'];
        $body = ['year' => 2027, 'keys' => array_column($rows, 'key')];

        $this->actingAs($user)->post(route('ondemand.yearly.register'), $body)->assertRedirect();
        $this->assertSame(3, OndemandTicket::count());
        $this->actingAs($user)->post(route('ondemand.yearly.register'), $body)->assertRedirect();
        $this->assertSame(3, OndemandTicket::count());

        $ticket = OndemandTicket::where('title', 'like', '%受験票%')->sole();
        $this->assertSame([true, '2027/02/12', 'scheduled', null, 1200.0], [(bool) $ticket->is_forecast, $ticket->delivery_date->format('Y/m/d'), $ticket->status, $ticket->jobcode, (float) $ticket->forecast_amount]);
        $this->actingAs($user)->get(route('ondemand.yearly.estimate', $ticket->id))
            ->assertRedirect(route('ondemand.sheet', ['past' => OndemandHistoryLine::where('product_name', 'like', '%2026年度%')->value('id')]));

        $this->actingAs($user)->post(route('ondemand.tickets.update', $ticket->id), ['title' => $ticket->title, 'jobcode' => 'D-900', 'status' => 'scheduled', 'keep_image' => true])->assertRedirect();
        $this->assertFalse((bool) $ticket->fresh()->is_forecast);
    }

    public function test_手で登録した伝票があれば入れない_今年は来ないは戻せる(): void
    {
        $user = $this->user('ondemand');
        OndemandTicket::create(['company_id' => $this->company->id, 'title' => '架空パンフ', 'client_name' => '架空商事', 'delivery_date' => '2027-05-10', 'status' => 'scheduled']);
        $build = fn () => collect(app(YearlySchedule::class)->build($this->company->id, 2027, CarbonImmutable::today())['rows'])->keyBy('title');
        $this->assertSame('board', $build()['架空パンフ']['state']);

        $key = $build()['架空だより']['key'];
        $this->actingAs($user)->post(route('ondemand.yearly.skip'), ['key' => $key, 'skip' => true])->assertRedirect();
        $this->assertSame('skip', $build()['架空だより']['state']);
        $this->actingAs($user)->post(route('ondemand.yearly.register'), ['year' => 2027, 'keys' => [$key]]);
        $this->assertSame(1, OndemandTicket::count());
        $this->actingAs($user)->post(route('ondemand.yearly.skip'), ['key' => $key, 'skip' => false]);
        $this->assertSame('open', $build()['架空だより']['state']);
    }

    public function test_閲覧の人は見るだけで_金額は渡らない(): void
    {
        $viewer = $this->user('other');
        OndemandViewer::create(['company_id' => $this->company->id, 'user_id' => $viewer->id]);

        $this->actingAs($viewer)->get(route('ondemand.yearly.index'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Ondemand/Yearly/Index', false)->where('year', 2027)->where('canManage', false)
                ->has('rows', 3)->missing('rows.0.base.amount')->missing('rows.0.base.ref')->missing('rows.0.memo'));
        $this->actingAs($viewer)->post(route('ondemand.yearly.register'), ['year' => 2027, 'keys' => ['x']])->assertForbidden();
        $this->actingAs($viewer)->post(route('ondemand.yearly.skip'), ['key' => 'x', 'skip' => true])->assertForbidden();
        $this->actingAs($this->user('prepress'))->get(route('ondemand.yearly.index'))->assertForbidden();
    }

    private function line(string $date, string $product, int $amount, string $item = '架空品目'): void
    {
        $this->rowNumber++;
        OndemandHistoryLine::create([
            'import_id' => $this->importId, 'company_id' => $this->company->id, 'source_year' => (int) substr($date, 0, 4),
            'source_row_number' => $this->rowNumber, 'order_number' => 'D-'.$this->rowNumber, 'client_name' => '架空商事',
            'product_name' => $product, 'item_name' => $item, 'line_amount' => $amount, 'order_amount' => $amount, 'plate_date' => $date,
        ]);
    }

    private function user(string $departmentCode): User
    {
        $department = Department::firstOrCreate(
            ['company_id' => $this->company->id, 'code' => $departmentCode],
            ['name' => $departmentCode === 'ondemand' ? 'オンデマンド' : $departmentCode]
        );

        return User::factory()->create(['company_id' => $this->company->id, 'department_id' => $department->id, 'user_role' => 'user']);
    }
}
