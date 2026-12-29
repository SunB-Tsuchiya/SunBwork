<?php

namespace Tests\Feature\SalesAnalysis;

use App\Models\Company;
use App\Models\Sales\SalesActiveMonth;
use App\Models\Sales\SalesImport;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesOrderDetail;
use App\Models\User;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\RefreshesSalesDatabase;
use Tests\TestCase;

/**
 * 売上分析の「合計／サンエー印刷経由／独自受注」の切り替え（SBDIRECT_PLAN1.md §10）。どの画面の数字も、選んだ経路だけになること。
 *
 * 2025年5月（企画）: 経由 A社 1000・B社 200 ／ 独自 A社 30・C社 4 ／ 独自・部署未定 D社 5000
 * 2024年5月（企画）: 経由 A社 900 ／ 独自 A社 10
 */
class SalesOrderChannelSwitchTest extends TestCase
{
    use RefreshesSalesDatabase {
        RefreshesSalesDatabase::setUp as private setUpSalesDatabase;
    }

    private const EXPECTED = ['all' => 1234, 'standard' => 1200, 'direct' => 34];

    protected function setUp(): void
    {
        $this->setUpSalesDatabase();
        Carbon::setTestNow('2025-06-15 10:00:00');
        Company::find($this->salesTestCompanyId())->update(['code' => 'SUNBRAIN']);
        $this->actingAs(User::factory()->create(['user_role' => 'superadmin']));

        $this->register('planning', 'standard', 2025, ['A社' => 1000, 'B社' => 200]);
        $this->register('planning', 'direct', 2025, ['A社' => 30, 'C社' => 4]);
        $this->register('unassigned', 'direct', 2025, ['D社' => 5000]);
        $this->register('planning', 'standard', 2024, ['A社' => 900]);
        $this->register('planning', 'direct', 2024, ['A社' => 10]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function register(string $department, string $channel, int $year, array $clients): void
    {
        $import = SalesImport::create([
            'company_id' => $this->salesTestCompanyId(), 'department_key' => $department, 'order_channel' => $channel, 'source_type' => 'monthly',
            'source_year' => $year, 'source_month' => 5, 'version' => 1, 'original_filename' => 'x.xlsx', 'file_sha256' => hash('sha256', uniqid('', true)),
            'status' => 'completed', 'imported_by' => 1, 'imported_at' => now(), 'order_count' => count($clients), 'detail_count' => count($clients), 'total_amount' => array_sum($clients),
        ]);
        foreach ($clients as $name => $amount) {
            $order = SalesOrder::create([
                'sales_import_id' => $import->id, 'order_number' => uniqid(), 'client_name' => $name, 'product_name' => "{$name}の商品",
                'plate_date' => "{$year}-05-10", 'sales_year' => $year, 'sales_month' => 5, 'order_amount' => $amount,
            ]);
            SalesOrderDetail::create([
                'sales_order_id' => $order->id, 'source_row_number' => 3, 'client_name' => $name, 'product_name' => 'p', 'category' => '組版', 'item_name' => '新規',
                'line_amount' => $amount, 'order_amount_component' => $amount, 'plate_date' => "{$year}-05-10",
            ]);
        }
        SalesActiveMonth::create(['company_id' => $this->salesTestCompanyId(), 'department_key' => $department, 'order_channel' => $channel, 'sales_year' => $year, 'sales_month' => 5, 'sales_import_id' => $import->id, 'activated_by' => 1, 'activated_at' => now()]);
    }

    private function api(string $name, array $query, ?string $channel = null)
    {
        return $this->getJson(route("superadmin.sales_analysis.api.{$name}", $query + ['department_key' => 'planning'] + ($channel === null ? [] : ['order_channel' => $channel])));
    }

    private function sum(array $rows): float
    {
        return (float) array_sum(array_column($rows, 'amount'));
    }

    public function test_every_screen_shows_only_the_selected_channel(): void
    {
        $period = ['start_year' => 2025, 'start_month' => 1, 'end_year' => 2025, 'end_month' => 12];
        foreach (self::EXPECTED as $channel => $expected) {
            $get = fn (string $name, array $query) => $this->api($name, $query, $channel)->assertOk()->json();
            $results = [
                '月次' => $get('summary', ['year' => 2025, 'month' => 5])['monthly']['current']['total_amount'],
                '月次の推移' => $get('trend', ['year' => 2025, 'month' => 5, 'months' => 6])['trend'][5]['total_amount'],
                '月次の得意先' => $this->sum($get('clients', ['year' => 2025, 'month' => 5])['rows']),
                '月次の分類' => $this->sum($get('categories', ['year' => 2025, 'month' => 5])['rows']),
                '年次' => $get('annual_summary', ['year' => 2025])['kpi']['period_amount'],
                '年次の得意先' => $this->sum($get('annual_clients', ['year' => 2025])['rows']),
                '年次の項目' => $this->sum($get('annual_items', ['year' => 2025])['rows']),
                '期別' => $get('fiscal_year_summary', ['fiscal_year' => 2025])['kpi']['period_amount'],
                '期別の得意先' => $this->sum($get('fiscal_year_clients', ['fiscal_year' => 2025])['rows']),
                '同月' => collect($get('same_month_comparison', ['month' => 5, 'years' => 5])['yearly'])->firstWhere('year', 2025)['amount'],
                '得意先分析' => $this->sum($get('client_analysis.ranking_panel', $period)['rows']),
                '商品分析' => $this->sum($get('product_analysis.ranking_panel', $period)['rows']),
            ];
            foreach ($results as $screen => $actual) {
                $this->assertEquals($expected, $actual, "{$screen}（{$channel}）");
            }
        }
    }

    public function test_default_is_the_total_and_year_over_year_uses_the_same_channel(): void
    {
        $this->assertEquals(1234, $this->api('annual_summary', ['year' => 2025])->json('kpi.period_amount'));

        $direct = $this->api('annual_summary', ['year' => 2025], 'direct')->json();
        $this->assertEquals(10, $direct['kpi']['prior_period_amount']);   // 前年も独自だけ
        $this->assertFalse($direct['supports_order_channels']);
        $this->assertSame('complete', $direct['monthly'][4]['registration']);

        // ランキングの経路内訳は、合計のときだけ付く
        $this->assertNull($this->api('annual_clients', ['year' => 2025], 'direct')->json('rows.0.direct_amount'));
        $this->assertNotNull($this->api('annual_clients', ['year' => 2025])->json('rows.0.direct_amount'));
    }

    public function test_attention_points_follow_the_channel(): void
    {
        $new = fn (?string $c) => array_column($this->api('attention', ['year' => 2025], $c)->assertOk()->json('new.rows'), 'label');
        $this->assertSame(['B社', 'C社'], $new('all'));
        $this->assertSame(['B社'], $new('standard'));
        $this->assertSame(['C社'], $new('direct'));
    }

    public function test_unassigned_orders_are_shown_only_in_all_departments(): void
    {
        $all = $this->api('annual_summary', ['year' => 2025, 'department_key' => 'all'])->json('kpi');
        $this->assertEquals([6234, 5000, 1], [$all['period_amount'], $all['unassigned_amount'], $all['unassigned_count']]);

        $this->assertEquals(0, $this->api('annual_summary', ['year' => 2025, 'department_key' => 'all'], 'standard')->json('kpi.unassigned_count'));
        $this->assertEquals(0, $this->api('annual_summary', ['year' => 2025])->json('kpi.unassigned_count'));
        $this->assertEquals(5000, $this->api('fiscal_year_summary', ['fiscal_year' => 2025, 'department_key' => 'all'])->json('kpi.unassigned_amount'));
    }

    public function test_top_orders_are_listed_per_channel_only_in_the_total_view(): void
    {
        $orders = fn (array $rows) => array_map(fn ($o) => [$o['client_name'], $o['amount']], $rows);

        $planning = $this->api('annual_summary', ['year' => 2025])->json('top_orders');
        $this->assertEquals([['A社', 1000], ['B社', 200]], $orders($planning['standard']));
        $this->assertEquals([['A社', 30], ['C社', 4]], $orders($planning['direct']));
        $this->assertSame([2025, 5], [$planning['direct'][0]['year'], $planning['direct'][0]['month']]);

        // 全部署では、部署にまたがる同じ受注番号を足して1件にする（部署未定も含む）
        $number = $planning['direct'][0]['order_number'];
        $this->register('ondemand', 'direct', 2025, ['A社' => 70]);
        SalesOrder::where('order_amount', 70)->update(['order_number' => $number]);
        $all = $this->api('annual_summary', ['year' => 2025, 'department_key' => 'all'])->json('top_orders');
        $this->assertEquals([['D社', 5000], ['A社', 100], ['C社', 4]], $orders($all['direct']));

        // 期別（2025年度）も同じ。上位5件まで
        $this->register('production', 'standard', 2025, ['a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'e' => 5, 'f' => 6]);
        $this->assertEquals([6, 5, 4, 3, 2], array_column($this->api('fiscal_year_summary', ['fiscal_year' => 2025, 'department_key' => 'production'])->json('top_orders.standard'), 'amount'));

        // 1つの経路だけを見ているときは出さない
        $this->assertNull($this->api('annual_summary', ['year' => 2025], 'direct')->json('top_orders'));
        // 登録のない年でもエラーにならない
        $this->assertSame(['standard' => [], 'direct' => []], $this->api('annual_summary', ['year' => 2020])->assertOk()->json('top_orders'));
    }

    public function test_side_by_side_can_compare_the_two_channels_of_the_same_year(): void
    {
        $period = fn (?string $c) => ['type' => 'year', 'year' => 2025] + ($c ? ['channel' => $c] : []);
        $res = $this->api('side_by_side_comparison', ['period_a' => $period('standard'), 'period_b' => $period('direct')])->assertOk()->json();

        $this->assertEquals([1200, 34, -1166], [$res['period_a']['amount'], $res['period_b']['amount'], $res['diff']['amount']]);
        $clients = collect($res['clients']['rows'])->keyBy('client_name');
        $this->assertEquals([1000, 30], [$clients['A社']['amount_a'], $clients['A社']['amount_b']]);
        $this->assertEquals([1200, 34], [$res['categories'][0]['amount_a'], $res['categories'][0]['amount_b']]);
        $this->assertSame(['standard', 'direct', false], [$res['channel_a'], $res['channel_b'], $res['supports_order_channels']]);

        // 指定なしは、これまでどおり合計どうし
        $this->assertEquals(1234, $this->api('side_by_side_comparison', ['period_a' => $period(null), 'period_b' => $period(null)])->json('period_a.amount'));
        $this->api('side_by_side_comparison', ['period_a' => $period('x'), 'period_b' => $period(null)])->assertStatus(422);
    }

    public function test_excel_has_the_same_numbers_and_says_which_channel(): void
    {
        $res = $this->get(route('superadmin.sales_analysis.annual_analysis.export', ['department_key' => 'planning', 'year' => 2025, 'order_channel' => 'direct']))->assertOk();
        $this->assertStringContainsString('独自受注', rawurldecode($res->headers->get('Content-Disposition')));

        $path = tempnam(sys_get_temp_dir(), 'ch') . '.xlsx';
        file_put_contents($path, $res->getContent());
        $rows = collect(IOFactory::load($path)->getSheetByName('概要')->toArray(null, false, false, false))->pluck(1, 0);
        unlink($path);
        $this->assertSame('独自受注だけ', $rows['受注経路']);
        $this->assertEquals(34, $rows['期間売上']);

        $total = $this->get(route('superadmin.sales_analysis.annual_analysis.export', ['department_key' => 'planning', 'year' => 2025]))->assertOk();
        $this->assertStringNotContainsString('独自受注', rawurldecode($total->headers->get('Content-Disposition')));
    }

    public function test_unknown_channel_is_rejected_and_other_companies_ignore_the_choice(): void
    {
        $this->api('annual_summary', ['year' => 2025], 'bogus')->assertStatus(422);

        Company::find($this->salesTestCompanyId())->update(['code' => 'OTHER']);
        cache()->flush();
        $this->assertEquals(1234, $this->api('annual_summary', ['year' => 2025], 'direct')->assertOk()->json('kpi.period_amount'));
    }
}
