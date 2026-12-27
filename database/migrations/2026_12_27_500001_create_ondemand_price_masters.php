<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 単価マスター。項目(区分×項目×判型)ごとに、得意先・部数の区切り・適用開始日で単価を持つ
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('database.estimate_connection') ?? parent::getConnection();
    }

    public function up(): void
    {
        Schema::create('ondemand_price_masters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->char('work_hash', 40);
            $table->string('category')->default('');
            $table->string('item_name', 500);
            $table->string('format_size')->default('');
            $table->string('status', 20)->default('unchecked');
            $table->string('steady', 10)->default('mid');
            $table->unsignedInteger('line_count')->default(0);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'work_hash'], 'ondemand_price_masters_work');
        });
        Schema::create('ondemand_price_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('master_id')->constrained('ondemand_price_masters')->cascadeOnDelete();
            $table->string('client_key', 191)->default('');
            $table->string('client_name')->default('');
            $table->smallInteger('band')->default(-1);
            $table->decimal('price', 14, 4);
            $table->date('valid_from');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['master_id', 'client_key', 'band', 'valid_from'], 'ondemand_price_entries_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ondemand_price_entries');
        Schema::dropIfExists('ondemand_price_masters');
    }
};
