<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ondemand_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year_from');
            $table->unsignedSmallInteger('year_to');
            $table->unsignedInteger('file_count');
            $table->unsignedInteger('line_count');
            // 参照に使うのは有効な1件だけ。直前の1件は戻せるように残す
            $table->boolean('is_active')->default(false);
            $table->timestamps();
            $table->index(['company_id', 'is_active']);
        });

        Schema::create('ondemand_history_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('ondemand_imports')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('source_year');
            $table->unsignedInteger('source_row_number');
            $table->string('order_number', 64)->nullable();
            $table->string('client_name')->nullable();
            $table->text('product_name')->nullable();
            $table->text('part_name')->nullable();
            $table->string('category', 100)->nullable();
            $table->string('item_name', 191)->nullable();
            $table->string('progress', 100)->nullable();
            $table->text('remarks')->nullable();
            $table->string('format_size', 100)->nullable();
            $table->decimal('color_count', 6, 2)->nullable();
            $table->decimal('quantity', 14, 2)->nullable();
            $table->decimal('unit_price', 14, 4)->nullable();
            $table->decimal('line_amount', 14, 2)->nullable();
            $table->decimal('order_amount', 14, 2)->nullable();
            $table->date('plate_date')->nullable();

            $table->index(['import_id', 'category', 'item_name', 'plate_date'], 'ondemand_history_price_idx');
            $table->index(['import_id', 'source_year', 'order_number'], 'ondemand_history_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ondemand_history_lines');
        Schema::dropIfExists('ondemand_imports');
    }
};
