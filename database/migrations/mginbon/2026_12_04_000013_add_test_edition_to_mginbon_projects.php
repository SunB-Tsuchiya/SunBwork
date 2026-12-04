<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mginbon')->table('mginbon_projects', function (Blueprint $table) {
            $table->boolean('is_test')->default(false);
        });
        Schema::connection('mginbon')->table('mginbon_projects', function (Blueprint $table) {
            $table->unique(['year', 'is_test']);
            $table->dropUnique(['year']);
        });
    }

    public function down(): void
    {
        if (DB::connection('mginbon')->table('mginbon_projects')->where('is_test', true)->exists()) {
            throw new \RuntimeException('テスト版が存在するため年度区分を元に戻せません。');
        }

        Schema::connection('mginbon')->table('mginbon_projects', function (Blueprint $table) {
            $table->unique(['year']);
            $table->dropUnique(['year', 'is_test']);
        });
        Schema::connection('mginbon')->table('mginbon_projects', function (Blueprint $table) {
            $table->dropColumn('is_test');
        });
    }
};
