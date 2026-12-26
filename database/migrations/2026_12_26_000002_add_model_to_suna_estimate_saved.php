<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 保存した見積に、どのモデル(見積用DBの suna_est_models.id)で作ったかを残す。
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suna_estimate_saved', function (Blueprint $table) {
            $table->unsignedInteger('model_id')->default(1)->after('user_id')->comment('参照した実績のモデル');
        });
    }

    public function down(): void
    {
        Schema::table('suna_estimate_saved', function (Blueprint $table) {
            $table->dropColumn('model_id');
        });
    }
};
