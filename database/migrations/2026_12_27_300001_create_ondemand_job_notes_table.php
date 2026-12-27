<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 案件の引き継ぎメモ(過去の案件ごとに1つ)
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('database.estimate_connection') ?? parent::getConnection();
    }

    public function up(): void
    {
        Schema::create('ondemand_job_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->char('client_hash', 40);
            $table->char('job_hash', 40);
            $table->text('note');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'client_hash', 'job_hash'], 'ondemand_job_notes_job');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ondemand_job_notes');
    }
};
