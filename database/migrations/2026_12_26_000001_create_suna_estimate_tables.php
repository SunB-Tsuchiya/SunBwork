<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 見積(サンエー印刷)で、画面から書き込むもの。実績は別の見積用DB(読み取り専用)にある。
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suna_estimate_saved', function (Blueprint $table) {
            $table->string('id', 30)->primary();   // 例 20261226-101500-1a2b
            $table->unsignedBigInteger('user_id')->nullable()->comment('最後に保存した人');
            $table->text('meta')->comment('一覧に出す項目(JSON)');
            $table->longText('model')->comment('画面の内容(JSON)');
            $table->timestamps();
            $table->index('updated_at');
        });
        Schema::create('suna_estimate_paper_hikes', function (Blueprint $table) {
            $table->id();
            $table->date('date')->comment('値上げの実施日');
            $table->decimal('rate', 6, 2)->comment('率(%)');
            $table->string('brand', 60)->default('')->comment('銘柄に含まれる言葉(空なら全部)');
            $table->string('memo', 100)->default('');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suna_estimate_saved');
        Schema::dropIfExists('suna_estimate_paper_hikes');
    }
};
