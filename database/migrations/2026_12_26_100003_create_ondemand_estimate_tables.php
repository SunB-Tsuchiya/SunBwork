<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ondemand_estimates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->date('estimate_date');
            $table->string('client_name')->nullable();
            $table->string('product_name', 500)->nullable();
            $table->unsignedInteger('copies')->nullable();
            $table->string('person', 100)->nullable();
            $table->text('memo')->nullable();
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('adjustment')->default(0);
            $table->bigInteger('total')->default(0);
            $table->bigInteger('tax')->default(0);
            $table->timestamps();
            $table->index(['company_id', 'updated_at']);
        });

        Schema::create('ondemand_estimate_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estimate_id')->constrained('ondemand_estimates')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('category', 100)->nullable();
            $table->string('item_name', 191)->nullable();
            $table->string('part_name', 500)->nullable();
            $table->string('format_size', 100)->nullable();
            $table->decimal('color_count', 6, 2)->nullable();
            $table->decimal('quantity', 14, 2)->nullable();
            $table->decimal('unit_price', 14, 4)->nullable();
            // 金額を手で入れたとき(一式など)は、台数×単価の代わりに使う
            $table->bigInteger('amount_override')->nullable();
            $table->bigInteger('amount')->default(0);
            $table->string('note', 500)->nullable();
            // 単価の根拠。手で直した単価は manual
            $table->boolean('manual')->default(false);
            $table->string('price_source', 20)->nullable();
            $table->date('price_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ondemand_estimate_lines');
        Schema::dropIfExists('ondemand_estimates');
    }
};
