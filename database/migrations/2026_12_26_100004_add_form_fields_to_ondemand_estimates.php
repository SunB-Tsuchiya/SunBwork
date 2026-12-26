<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 見積書の様式に合わせた項目
        Schema::table('ondemand_estimates', function (Blueprint $table) {
            $table->string('contact', 100)->nullable()->after('client_name');
        });
        Schema::table('ondemand_estimate_lines', function (Blueprint $table) {
            $table->string('label', 500)->nullable()->after('position');
            $table->boolean('tax_free')->default(false)->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('ondemand_estimates', fn (Blueprint $table) => $table->dropColumn('contact'));
        Schema::table('ondemand_estimate_lines', fn (Blueprint $table) => $table->dropColumn(['label', 'tax_free']));
    }
};
