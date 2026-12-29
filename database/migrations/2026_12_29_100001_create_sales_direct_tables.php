<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * サン・ブレーンの独自受注の取込（SBDIRECT_PLAN1.md §5）。
 * A（作業明細。部署×年）と B（受注の一覧。年ごと）を元データとして残し、受注番号でつないだ結果を
 * 既存の sales_orders（order_channel=direct）に作る。分析画面は sales_orders だけを見る。
 */
return new class extends Migration
{
    protected $connection = 'sales';

    public function up(): void
    {
        // 取り込んだファイルの記録。差し替えると古い版は is_current=false になり、その行データは消える
        Schema::connection('sales')->create('sales_direct_files', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('kind', 10); // lines=A（作業明細） / ledger=B（受注の一覧）
            $table->string('department_key', 30)->nullable(); // lines のときだけ
            $table->smallInteger('source_year');
            $table->unsignedInteger('version');
            $table->boolean('is_current')->default(true);
            $table->string('original_filename', 255);
            $table->char('file_sha256', 64);
            $table->unsignedInteger('row_count');
            $table->unsignedInteger('order_count');
            $table->unsignedBigInteger('imported_by'); // 通常DB user_id。クロスDB FKは張らない
            $table->dateTime('imported_at');
            $table->timestamps();

            $table->index(['company_id', 'kind', 'department_key', 'source_year', 'is_current'], 'sales_direct_files_target_idx');
        });

        // B: 1行=1受注。金額（受注額）と月（出荷日）の正
        Schema::connection('sales')->create('sales_direct_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_direct_file_id')->constrained('sales_direct_files')->onDelete('cascade');
            $table->unsignedBigInteger('company_id');
            $table->smallInteger('source_year');
            $table->string('order_number', 64);
            $table->string('client_name', 255)->nullable();
            $table->string('product_name', 500)->nullable();
            $table->decimal('order_amount', 15, 2);
            $table->date('ordered_on')->nullable();
            $table->date('shipped_on');
            $table->decimal('quantity', 15, 2)->nullable();
            $table->string('processing_type', 100)->nullable(); // 加工形式
            $table->string('manufacturing_type', 100)->nullable(); // 製造区分
            $table->timestamps();

            $table->unique(['company_id', 'order_number'], 'sales_direct_orders_number_unique');
            $table->index(['company_id', 'source_year'], 'sales_direct_orders_year_idx');
        });

        // A: 経由の売上Excelと同じ15列（SB下版日は空欄なので持たない）
        Schema::connection('sales')->create('sales_direct_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_direct_file_id')->constrained('sales_direct_files')->onDelete('cascade');
            $table->unsignedBigInteger('company_id');
            $table->string('department_key', 30);
            $table->smallInteger('source_year');
            $table->unsignedInteger('source_row_number');
            $table->string('order_number', 64);
            $table->string('client_name', 255)->nullable();
            $table->string('product_name', 500)->nullable();
            $table->string('part_name', 255)->nullable();
            $table->string('category', 255)->nullable();
            $table->string('item_name', 255)->nullable();
            $table->string('progress', 255)->nullable();
            $table->text('remarks')->nullable();
            $table->string('format_size', 255)->nullable();
            $table->decimal('color_count', 10, 2)->nullable();
            $table->decimal('quantity', 15, 2)->nullable();
            $table->decimal('unit_price', 15, 2)->nullable();
            $table->decimal('line_amount', 15, 2)->nullable();
            $table->decimal('order_amount_component', 15, 2)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'order_number'], 'sales_direct_lines_number_idx');
            $table->index(['company_id', 'department_key', 'source_year'], 'sales_direct_lines_target_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('sales')->dropIfExists('sales_direct_lines');
        Schema::connection('sales')->dropIfExists('sales_direct_orders');
        Schema::connection('sales')->dropIfExists('sales_direct_files');
    }
};
