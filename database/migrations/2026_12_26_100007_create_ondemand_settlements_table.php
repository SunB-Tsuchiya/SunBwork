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
        Schema::create('ondemand_settlements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->foreignId('sheet_id')->unique()->constrained('ondemand_sheets')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('order_number', 64)->nullable();
            $table->date('plate_date')->nullable();
            $table->boolean('confirmed')->default(false);
            $table->mediumText('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ondemand_settlements');
    }
};
