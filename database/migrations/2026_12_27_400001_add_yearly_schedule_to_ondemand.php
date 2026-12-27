<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ondemand_tickets', function (Blueprint $table) {
            // 年間予定から入れた伝票。受注番号を入れたら印を外す
            $table->boolean('is_forecast')->default(false);
            $table->decimal('forecast_amount', 14, 2)->nullable();
        });

        // 年間予定の予測1件ごとの扱い。明細のIDは取り込み直すと変わるので、案件と前回の日付で覚える
        Schema::create('ondemand_forecast_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->char('client_hash', 40);
            $table->char('job_hash', 40);
            $table->date('base_date');
            $table->string('status', 20);
            $table->unsignedBigInteger('ticket_id')->nullable()->index();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'client_hash', 'job_hash', 'base_date'], 'ondemand_forecast_marks_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ondemand_forecast_marks');
        Schema::table('ondemand_tickets', fn (Blueprint $table) => $table->dropColumn(['is_forecast', 'forecast_amount']));
    }
};
