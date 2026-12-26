<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 見積書の上部の仕様欄と「概算」の表示
        Schema::table('ondemand_estimates', function (Blueprint $table) {
            $table->string('size_label', 100)->nullable()->after('copies');
            $table->string('color_label', 100)->nullable()->after('size_label');
            $table->boolean('rough')->default(false)->after('person');
        });
    }

    public function down(): void
    {
        Schema::table('ondemand_estimates', fn (Blueprint $table) => $table->dropColumn(['size_label', 'color_label', 'rough']));
    }
};
