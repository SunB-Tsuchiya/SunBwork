<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 在籍ボード外部公開URL用のテーブル（ワンタイムコード / 記憶端末 / 設定）
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('external_board_codes')) {
            Schema::create('external_board_codes', function (Blueprint $table) {
                $table->id();
                $table->string('email', 255)->index();       // 小文字正規化済み
                $table->string('code_hash', 255);            // Hash::make したコード
                $table->unsignedTinyInteger('attempts')->default(0); // 失敗回数（5で無効）
                $table->timestamp('expires_at');
                $table->timestamp('consumed_at')->nullable();
                $table->string('ip', 45)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('external_board_sessions')) {
            Schema::create('external_board_sessions', function (Blueprint $table) {
                $table->id();
                $table->string('email', 255)->index();
                $table->char('token_hash', 64)->unique();    // sha256。平文トークンはクッキーのみ
                $table->timestamp('expires_at');
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('external_board_settings')) {
            Schema::create('external_board_settings', function (Blueprint $table) {
                $table->id();
                $table->boolean('is_enabled')->default(true);
                $table->json('allowed_domains');
                $table->unsignedSmallInteger('session_days')->default(90);
                $table->timestamp('revoked_before')->nullable(); // これより前に作られたセッションは全て無効
                $table->timestamps();
            });
        }

        // 設定は常に1行。初期値を投入する
        if (DB::table('external_board_settings')->count() === 0) {
            DB::table('external_board_settings')->insert([
                'is_enabled'      => true,
                'allowed_domains' => json_encode(['suna.co.jp']),
                'session_days'    => 90,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('external_board_settings');
        Schema::dropIfExists('external_board_sessions');
        Schema::dropIfExists('external_board_codes');
    }
};
