<?php

namespace Tests\Feature\SalesAnalysis;

use App\Models\Company;
use App\Models\Sales\SalesActiveMonth;
use App\Models\Sales\SalesImport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\BuildsSalesWorkbook;
use Tests\Concerns\RefreshesSalesDatabase;
use Tests\TestCase;

/**
 * Phase 20: サン・ブレーンの受注経路分離（サンエー印刷経由/独自受注）。
 * ファイル名だけがサーバー側の正本であり、フォーム送信値は無視される（PLAN Phase20 20.3）。
 */
class SalesOrderChannelImportTest extends TestCase
{
    use RefreshesSalesDatabase;
    use BuildsSalesWorkbook;

    /**
     * RefreshesSalesDatabase::setUp()が作成したテスト会社をサン・ブレーンとして扱う。
     * トレイトのsetUp()を隠さないよう、独自にsetUp()を定義せず各テストの先頭で呼ぶ。
     */
    private function markCompanyAsSunbrain(): void
    {
        Company::find($this->salesTestCompanyId())->update(['code' => 'SUNBRAIN']);
    }

    private function orderRow(string $orderNumber, string $plateDate, float $amount = 1000): array
    {
        return [
            'order_number' => $orderNumber,
            'client_name' => 'A社',
            'product_name' => '商品A',
            'category' => '組版',
            'item_name' => '新規',
            'format_size' => 'A4',
            'color_count' => 1,
            'quantity' => 1,
            'unit_price' => $amount,
            'line_amount' => $amount,
            'order_amount_component' => $amount,
            'plate_date' => $plateDate,
        ];
    }

    private function upload(User $user, string $filename, array $rows, string $title, array $formOverrides = []): array
    {
        $path = $this->makeSalesWorkbook($title, $rows);

        try {
            $file = new UploadedFile($path, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

            // サン・ブレーンではファイル名がサーバー側の正本のため、フォーム値はダミーのままでも
            // 確定結果はファイル名解析値になる（フォーム側のUX自動入力とは独立している）。
            return $this->actingAs($user)->post(route('superadmin.sales_analysis.import.preview'), array_merge([
                'file' => $file,
                'department_key' => 'planning',
                'source_type' => 'monthly',
                'source_year' => 2026,
                'source_month' => 8,
            ], $formOverrides))->json();
        } finally {
            @unlink($path);
        }
    }

    public function test_standard_filename_is_confirmed_with_standard_channel()
    {
        $this->markCompanyAsSunbrain();
        $superadmin = User::factory()->create(['user_role' => 'superadmin']);

        $preview = $this->upload(
            $superadmin,
            '企画_2026年08月.xlsx',
            [$this->orderRow('9100001', '2026/08/10')],
            $this->monthlyTitle('企画', 2026, 8)
        );

        $this->assertTrue($preview['valid']);
        $this->assertSame('standard', $preview['order_channel']);

        $store = $this->actingAs($superadmin)->post(route('superadmin.sales_analysis.import.store'), [
            'preview_token' => $preview['preview_token'],
        ])->json();

        $this->assertSame('standard', $store['order_channel']);
        $import = SalesImport::where('id', $store['import_id'])->first();
        $this->assertSame('standard', $import->order_channel);

        $active = SalesActiveMonth::where('company_id', $this->salesTestCompanyId())
            ->where('department_key', 'planning')->where('sales_year', 2026)->where('sales_month', 8)
            ->where('order_channel', 'standard')->first();
        $this->assertNotNull($active);
    }

    /** 独自受注は受注の一覧と組み合わせる専用画面（SBDIRECT_PLAN1.md）で取り込む。ここでは保存せず案内する */
    public function test_direct_file_is_rejected_with_guidance_to_the_direct_import_screen()
    {
        $this->markCompanyAsSunbrain();
        $superadmin = User::factory()->create(['user_role' => 'superadmin']);

        $preview = $this->upload($superadmin, '企画_2026年08月_独自.xlsx', [$this->orderRow('9100002', '2026/08/10')], $this->monthlyTitle('企画', 2026, 8));

        $this->assertFalse($preview['valid']);
        $this->assertNull($preview['preview_token']);
        $this->assertStringContainsString('独自受注の読み込み', $preview['errors'][0]);
    }

    public function test_same_order_number_is_rejected_in_another_month_of_the_same_channel()
    {
        $this->markCompanyAsSunbrain();
        $superadmin = User::factory()->create(['user_role' => 'superadmin']);

        $first = $this->upload($superadmin, '企画_2026年08月.xlsx', [$this->orderRow('9100020', '2026/08/10')], $this->monthlyTitle('企画', 2026, 8));
        $this->actingAs($superadmin)->post(route('superadmin.sales_analysis.import.store'), ['preview_token' => $first['preview_token']]);

        $duplicate = $this->upload($superadmin, '企画_2026年09月.xlsx', [$this->orderRow('9100020', '2026/09/10')], $this->monthlyTitle('企画', 2026, 9));
        $this->assertFalse($duplicate['valid']);
    }

    public function test_malformed_filename_is_rejected_without_manual_fallback()
    {
        $this->markCompanyAsSunbrain();
        $superadmin = User::factory()->create(['user_role' => 'superadmin']);

        $response = $this->upload($superadmin, '企画_2026年08月_独自版.xlsx', [$this->orderRow('9100030', '2026/08/10')], $this->monthlyTitle('企画', 2026, 8));

        $this->assertFalse($response['valid']);
        $this->assertNotEmpty($response['errors']);
    }

    public function test_non_sunbrain_company_ignores_direct_suffix_and_always_uses_standard()
    {
        // 会社コードをSUNBRAIN以外に戻す（非対象会社の既存挙動を変えないことの回帰確認）
        Company::find($this->salesTestCompanyId())->update(['code' => 'OTHER_' . uniqid()]);
        $superadmin = User::factory()->create(['user_role' => 'superadmin']);

        // ファイル名に「_独自」が付いていても、経路非対応会社ではstandard固定のまま
        $preview = $this->upload($superadmin, '企画_2026年08月_独自.xlsx', [$this->orderRow('9100040', '2026/08/10')], $this->monthlyTitle('企画', 2026, 8));

        $this->assertTrue($preview['valid']);
        $this->assertSame('standard', $preview['order_channel']);
        $this->assertFalse($preview['supports_order_channels']);
    }
}
