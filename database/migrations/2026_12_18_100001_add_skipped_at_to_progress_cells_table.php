<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 「この工程なし」（二校抜き・確認校から出稿など）を表す。進捗の分母から除く
        Schema::table('progress_cells', function (Blueprint $table) {
            $table->timestamp('skipped_at')->nullable()->after('completed_at');
        });
    }

    public function down(): void
    {
        Schema::table('progress_cells', function (Blueprint $table) {
            $table->dropColumn('skipped_at');
        });
    }
};
