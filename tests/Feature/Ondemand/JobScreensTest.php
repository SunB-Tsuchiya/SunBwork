<?php

namespace Tests\Feature\Ondemand;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandImport;
use App\Models\User;
use App\Services\Ondemand\JobCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** 値はすべて架空 */
class JobScreensTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Feature\Ondemand\Concerns\EnablesOndemand;

    protected function connectionsToTransact()
    {
        return [config('database.default'), ...array_filter([config('database.estimate_connection')])];
    }

    private Company $company;

    private int $importId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Company::create(['name' => '架空会社', 'code' => 'TEST_OD', 'company_type' => 'sunbrain']);
        $this->importId = OndemandImport::create([
            'company_id' => $this->company->id, 'year_from' => 2025, 'year_to' => 2026,
            'file_count' => 2, 'line_count' => 3, 'is_active' => true,
        ])->id;
        $this->line(2025, 'D-1', '架空テスト 春季', 100, 10, '2025-03-01');
        $this->line(2026, 'D-2', '架空テスト 夏季', 200, 12, '2026-07-01');
        $this->line(2026, 'D-3', '架空冊子', 50, 30, '2026-08-01');
    }

    public function test_オンデマンド部署と管理者だけが見られる(): void
    {
        $this->actingAs($this->user('user', 'ondemand'))->get(route('ondemand.clients.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Ondemand/Past/Index', false)->has('clients', 1)->has('jobs', 2));
        $this->actingAs($this->user('admin', null))->get(route('ondemand.sheet'))->assertOk();
        $this->actingAs($this->user('user', 'prepress'))->get(route('ondemand.sheet'))->assertForbidden();
        $this->actingAs($this->user('leader', null))->get(route('ondemand.sheet'))->assertForbidden();
    }

    public function test_引き継ぎメモは残り_下書きにも出る(): void
    {
        [$client, $job] = $this->ids('架空テスト 春季');
        $user = $this->user('user', 'ondemand');
        $first = OndemandHistoryLine::orderBy('id')->value('id');

        $this->actingAs($user)->putJson(route('ondemand.jobs.note', [$client, $job]), ['note' => '架空のメモ'])
            ->assertOk()->assertJsonPath('memo.note', '架空のメモ');
        $this->actingAs($user)->getJson(route('ondemand.api.past', $first))->assertOk()->assertJsonPath('memo', '架空のメモ');
        $this->actingAs($this->user('user', 'prepress'))->putJson(route('ondemand.jobs.note', [$client, $job]), ['note' => 'x'])->assertForbidden();
        $this->actingAs($user)->putJson(route('ondemand.jobs.note', [$client, $job]), ['note' => ''])->assertOk()->assertJsonPath('memo', null);
    }

    public function test_そろそろ来る案件は_去年の同じころにあって今回まだないもの(): void
    {
        $order = fn (string $date) => [1, $date, 100.0, ''];
        $jobs = [
            ['orders' => [$order('2026-01-20')]],                        // 去年の今ごろ → 出る
            ['orders' => [$order('2026-12-10'), $order('2026-01-15')]],  // もう来た → 出ない
            ['orders' => [$order('2025-02-01')]],                        // おととし → 出る
            ['orders' => [$order('2026-07-01')]],                        // 時期が違う → 出ない
        ];
        $found = app(\App\Services\Ondemand\PastSearch::class)->upcoming($jobs, \Carbon\CarbonImmutable::parse('2026-12-27'));

        $this->assertSame([0, 2], array_column($found, 'job'));
        $this->assertSame([1, 2], array_column($found, 'years'));
    }

    public function test_季節違いは同じ案件になり_直近の単価が付く(): void
    {
        [$client, $job] = $this->ids('架空テスト 春季');
        $oldest = OndemandHistoryLine::orderBy('id')->value('id');

        $this->actingAs($this->user('user', 'ondemand'))
            ->get(route('ondemand.jobs.show', [$client, $job, 'base' => $oldest]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Ondemand/Jobs/Show', false)
                ->has('orders', 2)
                ->where('lines.0.base_unit_price', 10)
                ->where('lines.0.unit_price', 12)
                ->where('lines.0.price_source', 'job'));
    }

    public function test_案件をまとめて_戻せる(): void
    {
        $user = $this->user('user', 'ondemand');
        [$client, $job] = $this->ids('架空テスト 春季');
        [, $other] = $this->ids('架空冊子');

        $this->actingAs($user)->post(route('ondemand.jobs.merge', [$client, $job]), ['source' => $other])->assertRedirect();
        $this->assertSame(1, $this->jobCount($client));

        $this->actingAs($user)->post(route('ondemand.jobs.reset', [$client, $job]))->assertRedirect();
        $this->assertSame(2, $this->jobCount($client));

        $this->actingAs($user)->post(route('ondemand.jobs.split', [$client, $job]), [
            'products' => [sha1(\App\Services\Ondemand\SeriesKey::product('架空テスト 夏季', 'exact'))],
        ])->assertRedirect();
        $this->assertSame(3, $this->jobCount($client));
    }

    private function jobCount(string $client): int
    {
        $catalog = app(JobCatalog::class);

        return count($catalog->jobs($catalog->client($this->company->id, $client)['orders']));
    }

    private function ids(string $product): array
    {
        $client = app(JobCatalog::class)->clientHash('架空商事');
        $orders = app(JobCatalog::class)->client($this->company->id, $client)['orders'];

        return [$client, collect($orders)->firstWhere('product', $product)['job']];
    }

    private function user(string $role, ?string $module): User
    {
        $department = Department::create([
            'company_id' => $this->company->id, 'name' => '部署'.uniqid(), 'code' => uniqid(), 'module' => $module,
        ]);

        return User::factory()->create(['user_role' => $role, 'company_id' => $this->company->id, 'department_id' => $department->id]);
    }

    private function line(int $year, string $order, string $product, int $quantity, int $price, string $date): void
    {
        OndemandHistoryLine::create([
            'import_id' => $this->importId, 'company_id' => $this->company->id, 'source_year' => $year,
            'source_row_number' => 3, 'order_number' => $order, 'client_name' => '架空商事', 'product_name' => $product,
            'category' => '架空分類', 'item_name' => '架空項目', 'format_size' => 'A4', 'color_count' => 4,
            'quantity' => $quantity, 'unit_price' => $price, 'line_amount' => $quantity * $price,
            'order_amount' => $quantity * $price, 'plate_date' => $date,
        ]);
    }
}
