<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_week_posts', function (Blueprint $table) {
            // 返信がある投稿を削除した日時（本文を消して枠だけ残す）
            $table->timestamp('removed_at')->nullable()->after('parent_id');
        });
    }

    public function down(): void
    {
        Schema::table('team_week_posts', function (Blueprint $table) {
            $table->dropColumn('removed_at');
        });
    }
};
