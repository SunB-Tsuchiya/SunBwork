<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // スケジュールボードの伝票(製版の伝票とは別に持つ)
        Schema::create('ondemand_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('sheet_code', 32)->nullable();
            $table->string('jobcode', 100)->nullable();
            $table->string('title');
            $table->string('client_name')->nullable();
            $table->string('sales_rep', 100)->nullable();
            $table->foreignId('sales_rep_id')->nullable()->constrained('prepress_sales_reps')->nullOnDelete();
            $table->foreignId('worker_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('memo')->nullable();
            $table->date('submission_date')->nullable();
            $table->date('delivery_date')->nullable();
            $table->string('status', 20)->default('scheduled');
            $table->string('image_path')->nullable();
            $table->string('original_filename')->nullable();
            $table->string('card_color', 20)->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status']);
        });

        // 担当者ごとのカードの色
        Schema::create('ondemand_color_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('color_key', 20);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['company_id', 'color_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ondemand_color_assignments');
        Schema::dropIfExists('ondemand_tickets');
    }
};
