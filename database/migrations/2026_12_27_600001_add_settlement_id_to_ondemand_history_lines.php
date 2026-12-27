<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 確定した精算から通算データに足した行は、どの精算かを持つ(Excelの行は null)
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('database.estimate_connection') ?? parent::getConnection();
    }

    public function up(): void
    {
        Schema::table('ondemand_history_lines', function (Blueprint $table) {
            $table->unsignedBigInteger('settlement_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('ondemand_history_lines', fn (Blueprint $table) => $table->dropColumn('settlement_id'));
    }
};
