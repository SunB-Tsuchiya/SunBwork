<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// サンエー印刷の見積を使える人(SuperAdmin が決める。行がなければ使えない)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suna_estimate_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->index();
            $table->unsignedBigInteger('user_id')->unique();
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suna_estimate_members');
    }
};
