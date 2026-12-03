<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 週間スケジュール（情報出版。WSCHED_PLAN1.md）。SB 専用機能なので suna_ 接頭辞は付けない。
return new class extends Migration
{
    public function up(): void
    {
        // 週間スケジュールの対象チーム（鈴木/矢山/土屋チーム）。管理画面は作らず Seeder で登録する
        Schema::create('weekly_schedule_teams', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('team_id')->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('weekly_schedule_rows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('team_id');
            $table->date('week_start');                       // 月曜日
            $table->unsignedBigInteger('user_id');            // 担当
            $table->string('client_name', 255)->default('');
            $table->unsignedBigInteger('client_id')->nullable();
            $table->string('item_name', 500)->default('');    // 品目
            $table->unsignedBigInteger('project_job_id')->nullable();
            $table->boolean('is_new')->default(false);        // ★ 新規入稿案件
            $table->string('sales_rep_name', 255)->nullable();
            $table->string('page_count', 100)->nullable();    // 「36」「一式」「4教科②」など文字列
            $table->text('note')->nullable();                 // 備考（複数行）
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'team_id', 'week_start'], 'wsched_rows_team_week_idx');
            $table->index(['user_id'], 'wsched_rows_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_schedule_rows');
        Schema::dropIfExists('weekly_schedule_teams');
    }
};
