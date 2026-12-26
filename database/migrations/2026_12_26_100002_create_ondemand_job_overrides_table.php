<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 見積用のDBがあればそちらに作る。本体DBの表への外部キーは張らない
    public function getConnection()
    {
        return config('database.estimate_connection');
    }

    public function up(): void
    {
        // 案件の結合・分割。品名（整えたもののハッシュ）ごとに、属する案件を上書きする。
        // 明細を取り込み直しても残る。
        Schema::create('ondemand_job_overrides', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->char('client_hash', 40);
            $table->char('product_hash', 40);
            $table->char('job_hash', 40);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'client_hash', 'product_hash'], 'ondemand_job_override_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ondemand_job_overrides');
    }
};
