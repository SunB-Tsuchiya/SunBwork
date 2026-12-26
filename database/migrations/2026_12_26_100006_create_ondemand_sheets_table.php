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
        Schema::create('ondemand_sheets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('code', 32)->unique();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('meta');
            $table->mediumText('model');
            $table->timestamps();
            $table->index(['company_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ondemand_sheets');
    }
};
