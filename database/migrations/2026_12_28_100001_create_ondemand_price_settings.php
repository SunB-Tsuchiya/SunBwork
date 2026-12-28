<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 単価の引き方の設定(会社ごと)。用紙の単価が参照する月数
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('database.estimate_connection') ?? parent::getConnection();
    }

    public function up(): void
    {
        Schema::create('ondemand_price_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->unique();
            $table->unsignedTinyInteger('paper_months');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ondemand_price_settings');
    }
};
