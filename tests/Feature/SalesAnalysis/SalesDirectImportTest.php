<?php

namespace Tests\Feature\SalesAnalysis;

use App\Models\Company;
use App\Models\Sales\SalesActiveMonth;
use App\Models\Sales\SalesAuditLog;
use App\Models\Sales\SalesDirectFile;
use App\Models\Sales\SalesDirectLine;
use App\Models\Sales\SalesDirectOrder;
use App\Models\Sales\SalesImport;
use App\Models\Sales\SalesOrder;
use App\Models\User;
use App\Services\SalesAnalysis\SalesQueryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\BuildsSalesWorkbook;
use Tests\Concerns\RefreshesSalesDatabase;
use Tests\TestCase;

/**
 * 独自受注の取込（SBDIRECT_PLAN1.md）。作業明細（A）と受注の一覧（B）を受注番号でつなぐ。すべて架空のデータ。
 *
 * 2025年の基本データ（B の受注額 / A にある部署と受注金額）:
 *   101: 1000（1月） 企画 600            → 企画 1000
 *   102: 2000（2月） オンデマンド 0      → オンデマンド 2000
 *   103: 3000（2月） 企画 0・オンデマンド 0 → 部署未定 3000
 *   104: 4000（3月） 企画 300・オンデマンド 100 → 企画 3000・オンデマンド 1000
 *   105: 500（3月）  A にない            → 部署未定 500
 *   合計 10,500（5件）
 *   999: A（企画）にだけある             → 売上に入れない
 */
class SalesDirectImportTest extends TestCase
{
    use BuildsSalesWorkbook;
    use RefreshesSalesDatabase {
        RefreshesSalesDatabase::setUp as private setUpSalesDatabase;
    }

    private const LEDGER_HEADERS = ['No', '受注No.', '得意先', '品名', '営業担当', 'MZ', '加工形式', '製造区分', '数量', 'サイズ', '受注額', '受注日', '納品情報', '予定在庫', '出荷日', '工程', '状況', '進捗'];

    private User $user;

    /** @var array<int, string> */
    private array $tmp = [];

    protected function setUp(): void
    {
        $this->setUpSalesDatabase();
        Carbon::setTestNow('2026-06-15 10:00:00');
        Company::find($this->salesTestCompanyId())->update(['code' => 'SUNBRAIN']);
        $this->user = User::factory()->create(['user_role' => 'superadmin']);
    }

    protected function tearDown(): void
    {
        array_map('unlink', $this->tmp);
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── ファイルの組み立て ─────────────────────────────────────

    /** @param array<int, array{0: string, 1: float, 2: string}> $orders [受注番号, 受注額, 出荷日(yy/mm/dd)] */
    private function ledger(int $year, array $orders, array $headers = self::LEDGER_HEADERS): UploadedFile
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->fromArray($headers, null, 'A1');
        foreach ($orders as $i => [$number, $amount, $shipped]) {
            $sheet->fromArray([(string) ($i + 1), $number, 'B名の得意先', '品名' . $number, '担当者の名前', '', '冊子', '生産品', 10, 'A4', $amount, $shipped, '1', 0, $shipped, '承認', '本伝', '順調'], null, 'A' . ($i + 2), true);
        }
        $path = $this->tmp[] = tempnam(sys_get_temp_dir(), 'ledger') . '.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, "SB独自_{$year}.xlsx", null, null, true);
    }

    /** @param array<string, array<int, float>> $orders 受注番号 => 各行の金額（受注金額は最後の行にだけ合計を入れる） */
    private function lines(string $department, int $year, array $orders, ?string $titleDepartment = null): UploadedFile
    {
        $rows = [];
        foreach ($orders as $number => $amounts) {
            foreach ($amounts as $i => $amount) {
                $rows[] = [
                    'order_number' => (string) $number, 'client_name' => '株式会社A名の得意先', 'product_name' => '品名' . $number,
                    'category' => '組版', 'item_name' => '新規', 'format_size' => 'A4', 'color_count' => 1, 'quantity' => 1,
                    'unit_price' => $amount, 'line_amount' => $amount,
                    'order_amount_component' => $i === count($amounts) - 1 ? array_sum($amounts) : 0, 'plate_date' => '',
                ];
            }
        }
        $path = $this->tmp[] = $this->makeSalesWorkbook($this->annualTitle($titleDepartment ?? $department, $year), $rows);

        return new UploadedFile($path, "{$department}_{$year}年_独自.xlsx", null, null, true);
    }

    private function preview(array $files)
    {
        return $this->actingAs($this->user)->post(route('superadmin.sales_analysis.direct_import.preview'), ['files' => $files], ['Accept' => 'application/json']);
    }

    private function import(array $files): array
    {
        $preview = $this->preview($files)->assertOk()->json();
        $this->actingAs($this->user)->postJson(route('superadmin.sales_analysis.direct_import.store'), ['preview_token' => $preview['preview_token']])->assertOk();

        return $preview;
    }

    private function baseFiles(): array
    {
        return [
            $this->ledger(2025, [['101', 1000, '25/01/10'], ['102', 2000, '25/02/10'], ['103', 3000, '25/02/20'], ['104', 4000, '25/03/01'], ['105', 500, '25/03/31']]),
            $this->lines('企画', 2025, ['101' => [200, 400], '103' => [0, 0], '104' => [300], '999' => [50]]),
            $this->lines('オンデマンド', 2025, ['102' => [0], '103' => [0], '104' => [100]]),
        ];
    }

    private function query(): SalesQueryService
    {
        return app(SalesQueryService::class)->forCompany($this->salesTestCompanyId());
    }

    /** 有効な独自の受注を「部署:番号 => 金額」で返す */
    private function directOrders(int $year = 2025): array
    {
        return SalesActiveMonth::where('order_channel', 'direct')->where('sales_active_months.sales_year', $year)
            ->join('sales_orders', fn ($j) => $j->on('sales_orders.sales_import_id', '=', 'sales_active_months.sales_import_id')->on('sales_orders.sales_month', '=', 'sales_active_months.sales_month'))
            ->orderBy('order_number')->orderBy('department_key')->get(['department_key', 'order_number', 'order_amount'])
            ->mapWithKeys(fn ($r) => ["{$r->department_key}:{$r->order_number}" => (float) $r->order_amount])->all();
    }

    // ── 結合 ─────────────────────────────────────────────

    public function test_orders_are_built_from_ledger_amounts_and_line_departments()
    {
        $preview = $this->import($this->baseFiles());

        $this->assertEquals([
            'planning:101' => 1000.0, 'ondemand:102' => 2000.0, 'unassigned:103' => 3000.0,
            'ondemand:104' => 1000.0, 'planning:104' => 3000.0, 'unassigned:105' => 500.0,
        ], $this->directOrders());

        $this->assertSame(5, $preview['years'][0]['order_count']);
        $this->assertEquals(10500, $preview['years'][0]['total_amount']);
        $this->assertSame(['999'], array_column($preview['issues']['missing_in_ledger'], 'order_number'));
        $this->assertSame(['105'], array_column($preview['issues']['ledger_only'], 'order_number'));
        $this->assertSame(['103'], array_column($preview['issues']['unassigned'], 'order_number'));

        // 月は出荷日。得意先名は A（なければ B）
        $order = SalesOrder::where('order_number', '102')->first();
        $this->assertSame('2025-02-10', $order->plate_date->format('Y-m-d'));
        $this->assertSame('株式会社A名の得意先', $order->client_name);
        $this->assertSame('B名の得意先', SalesOrder::where('order_number', '105')->first()->client_name);
    }

    public function test_annual_analysis_adds_up_and_unassigned_is_only_in_all_departments()
    {
        $this->import($this->baseFiles());

        $all = $this->query()->annualSummary('all', 2025);
        $this->assertEquals(10500, $all['kpi']['period_amount']);
        $this->assertEquals(0, $all['kpi']['unallocated_amount']);
        // 分類別の合計も売上と一致する（明細にない分は「内訳なし」）
        $this->assertEquals(10500, array_sum(array_column($all['categories'], 'amount')));
        $this->assertContains('（内訳なし）', array_column($all['categories'], 'label'));

        $byDepartment = collect(['planning', 'production', 'ondemand'])->map(fn ($k) => $this->query()->annualSummary($k, 2025))
            ->map(fn ($s) => $s['kpi']['period_amount']);
        $this->assertEquals([4000, 0, 3000], $byDepartment->all());

        // 部署未定は「登録済みの部署」に数えない
        $january = $all['monthly'][0];
        $this->assertTrue($january['coverage']['is_complete']);
        $this->assertSame(['planning', 'production', 'ondemand'], $january['coverage']['expected_departments']);
        $this->assertFalse($january['has_issue']);
    }

    public function test_registered_months_stop_at_the_latest_shipping_month()
    {
        $this->import($this->baseFiles());
        $this->assertSame([1, 2, 3], SalesActiveMonth::where('order_channel', 'direct')->where('department_key', 'production')->orderBy('sales_month')->pluck('sales_month')->all());

        // 今年（2026年6月）は、先の出荷日があっても今月まで
        $this->import([$this->ledger(2026, [['201', 100, '26/05/10'], ['202', 100, '26/08/10']])]);
        $this->assertSame(6, (int) SalesActiveMonth::where('sales_year', 2026)->max('sales_month'));
    }

    // ── 差し替え ───────────────────────────────────────────

    public function test_files_can_arrive_in_any_order_and_be_replaced_one_at_a_time()
    {
        [$ledger, $planning, $ondemand] = $this->baseFiles();

        // A だけ: 金額も月も決まらないので、まだ売上に入らない
        $this->import([$planning]);
        $this->assertSame([], $this->directOrders());

        $this->import([$ledger, $ondemand]);
        $this->assertEquals(10500, array_sum($this->directOrders()));

        // B を差し替え: 101 の金額が変わり、102 が消える
        $this->import([$this->ledger(2025, [['101', 1500, '25/01/10']])]);
        $this->assertEquals(['planning:101' => 1500.0], $this->directOrders());
        $this->assertSame(1, SalesDirectOrder::count());
        $this->assertSame(2, SalesDirectFile::where('kind', 'ledger')->where('is_current', true)->first()->version);

        // A を差し替え: 101 の部署がオンデマンドに変わる
        $this->import([$this->lines('企画', 2025, ['999' => [1]]), $this->lines('オンデマンド', 2025, ['101' => [0]])]);
        $this->assertEquals(['ondemand:101' => 1500.0], $this->directOrders());
        $this->assertSame(2, SalesDirectLine::count());
    }

    public function test_lines_of_another_year_are_connected_by_order_number()
    {
        $this->import([$this->ledger(2024, [['301', 700, '24/12/25']]), $this->lines('企画', 2025, ['301' => [10]])]);
        $this->assertEquals(['planning:301' => 700.0], $this->directOrders(2024));

        // A（2025年）の差し替えで、出荷日の年（2024年）が作り直される
        $preview = $this->import([$this->lines('企画', 2025, ['302' => [10]])]);
        $this->assertSame([2024], array_column($preview['years'], 'year'));
        $this->assertEquals(['unassigned:301' => 700.0], $this->directOrders(2024));
    }

    public function test_standard_channel_data_is_not_touched()
    {
        $import = SalesImport::create([
            'company_id' => $this->salesTestCompanyId(), 'department_key' => 'planning', 'source_type' => 'annual', 'source_year' => 2025,
            'version' => 1, 'original_filename' => 'x.xlsx', 'file_sha256' => str_repeat('a', 64), 'status' => 'completed',
            'imported_by' => 1, 'imported_at' => now(), 'order_count' => 1, 'detail_count' => 0, 'total_amount' => 8000,
        ]);
        SalesOrder::create(['sales_import_id' => $import->id, 'order_number' => 'S1', 'client_name' => 'A', 'product_name' => 'p', 'plate_date' => '2025-01-05', 'sales_year' => 2025, 'sales_month' => 1, 'order_amount' => 8000]);
        SalesActiveMonth::create(['company_id' => $this->salesTestCompanyId(), 'department_key' => 'planning', 'sales_year' => 2025, 'sales_month' => 1, 'sales_import_id' => $import->id, 'activated_by' => 1, 'activated_at' => now()]);

        $this->import($this->baseFiles());
        $this->import($this->baseFiles());

        $month = $this->query()->monthlyTotal('planning', 2025, 1);
        $this->assertEquals(8000, $month['standard_amount']);
        $this->assertEquals(1000, $month['direct_amount']);
        $this->assertSame('complete', $month['registration']);
        // 全部署でも、部署未定があることで「一部未登録」にはしない
        $this->assertSame($import->id, SalesActiveMonth::where('order_channel', 'standard')->sole()->sales_import_id);
        // 休眠の判定の範囲は、両方の経路に登録がある月まで（経由は1月まで）
        $this->assertSame(['first' => 2025 * 12 + 1, 'last' => 2025 * 12 + 1], $this->query()->registeredRange('planning'));
    }

    // ── データ登録状況 ─────────────────────────────────────

    public function test_registration_status_shows_ledger_by_month_and_lines_by_department()
    {
        $url = route('superadmin.sales_analysis.api.registration_status.direct');
        $this->actingAs($this->user)->getJson($url)->assertOk()->assertExactJson(['years' => []]);

        $this->import($this->baseFiles());
        $this->import([$this->ledger(2023, [['9', 100, '23/02/01'], ['8', 100, '23/04/01']])]);
        $years = collect($this->getJson($url)->assertOk()->json('years'))->keyBy('year');

        // 登録のない 2024年・2026年も並ぶ（新しい順）
        $this->assertSame([2026, 2025, 2024, 2023], $years->keys()->all());

        $y = $years[2025];
        $this->assertSame(['has_sales', 'has_sales', 'has_sales', 'no_data'], array_slice(array_column($y['months'], 'state'), 0, 4));
        $this->assertSame([1, 2, 2], array_slice(array_column($y['months'], 'order_count'), 0, 3));
        $this->assertEquals(5000, $y['months'][1]['amount']);
        $this->assertSame(['planning' => true, 'production' => false, 'ondemand' => true], collect($y['lines'])->mapWithKeys(fn ($l) => [$l['key'] => $l['file'] !== null])->all());
        $this->assertSame([1, 1, 5, 2], [$y['without_lines_count'], $y['without_ledger_count'], $y['order_count'], $y['unassigned_count']]);

        // B のない年は未登録。先の月は「まだ来ていない」。受注のない途中の月は 0 件の登録済み
        $this->assertNull($years[2024]['ledger']);
        $this->assertSame(['no_data', 'future'], [$years[2026]['months'][5]['state'], $years[2026]['months'][6]['state']]);
        $this->assertEquals(['no_data' => 8, 'has_sales' => 2, 'zero' => 2], collect($years[2023]['months'])->countBy('state')->all());

        // 差し替えると、古い版も履歴に残る
        $this->import([$this->ledger(2025, [['101', 1, '25/01/10']])]);
        $ledgers = collect($this->getJson($url)->json('years'))->firstWhere('year', 2025)['files'];
        $this->assertSame([[2, true], [1, false]], collect($ledgers)->where('kind', 'ledger')->map(fn ($f) => [$f['version'], $f['is_current']])->values()->all());
    }

    // ── 止めるべきもの ──────────────────────────────────────

    public function test_problem_files_are_rejected_and_nothing_is_saved()
    {
        $cases = [
            '規則' => [new UploadedFile($this->lines('企画', 2025, ['1' => [1]])->getPathname(), '企画_2025年01月_独自.xlsx', null, null, true)],
            '表題の部署' => [$this->lines('企画', 2025, ['1' => [1]], '制作')],
            '対象年' => [$this->ledger(2025, [['1', 100, '24/12/31']])],
            '2行以上' => [$this->ledger(2025, [['1', 100, '25/01/01'], ['1', 200, '25/01/02']])],
            '出荷日が読み取れません' => [$this->ledger(2025, [['1', 100, '未定']])],
            '見出し不一致' => [$this->ledger(2025, [['1', 100, '25/01/01']], array_replace(self::LEDGER_HEADERS, [10 => '金額']))],
            '2つ選ばれています' => [$this->ledger(2025, [['1', 100, '25/01/01']]), $this->ledger(2025, [['1', 100, '25/01/01']])],
        ];
        foreach ($cases as $expected => $files) {
            $res = $this->preview($files)->assertStatus(422)->json();
            $this->assertNull($res['preview_token'], $expected);
            $this->assertStringContainsString($expected, implode("\n", $res['errors']));
        }
        $this->assertSame(0, SalesDirectFile::count());

        // 別の年と同じ受注番号＝年の違うファイルを選んだ可能性
        $this->import($this->baseFiles());
        $this->assertStringContainsString('年の違うファイル', $this->preview([$this->lines('企画', 2024, ['101' => [1]])])->assertStatus(422)->json('errors.0'));
        $this->assertStringContainsString('年の違うファイル', $this->preview([$this->ledger(2024, [['101', 1, '24/01/01']])])->assertStatus(422)->json('errors.0'));
    }

    public function test_preview_token_is_bound_to_the_user_and_expires_when_data_changes()
    {
        $token = $this->preview($this->baseFiles())->json('preview_token');
        $other = User::factory()->create(['user_role' => 'superadmin']);
        $store = fn (User $u, string $t) => $this->actingAs($u)->postJson(route('superadmin.sales_analysis.direct_import.store'), ['preview_token' => $t]);
        $store($other, $token)->assertStatus(422);

        $this->import([$this->ledger(2024, [['1', 100, '24/01/01']])]);
        $this->assertStringContainsString('別の取込', $store($this->user, $token)->assertStatus(422)->json('message'));
        $this->assertSame([], $this->directOrders());
    }

    public function test_only_sunbrain_and_permitted_users_can_use_it()
    {
        $leader = User::factory()->create(['user_role' => 'leader']);
        $this->actingAs($leader)->get(route('superadmin.sales_analysis.direct_import.create'))->assertForbidden();

        $this->actingAs($this->user)->get(route('superadmin.sales_analysis.direct_import.create'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('SalesAnalysis/DirectImport', false)->where('supported', true));

        Company::find($this->salesTestCompanyId())->update(['code' => 'OTHER']);
        cache()->flush();
        $this->preview($this->baseFiles())->assertStatus(422);
        $this->assertSame(0, SalesDirectFile::count());
    }

    public function test_personal_and_business_details_are_not_kept_where_they_are_not_needed()
    {
        $this->import($this->baseFiles());

        $this->assertStringNotContainsString('担当者の名前', SalesDirectOrder::all()->toJson(JSON_UNESCAPED_UNICODE));
        $context = json_encode(SalesAuditLog::where('target_type', 'sales_direct')->sole()->context, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('得意先', $context);
        $this->assertStringNotContainsString('品名', $context);
    }
}
