<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 在籍ボード外部公開: ブラウザ記憶（長期クッキー）に対応する端末セッション */
class ExternalBoardSession extends Model
{
    protected $fillable = [
        'email', 'token_hash', 'expires_at', 'last_used_at', 'revoked_at', 'ip', 'user_agent',
    ];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'expires_at'   => 'datetime',
        'last_used_at' => 'datetime',
        'revoked_at'   => 'datetime',
    ];

    /** 平文トークンからハッシュを作る（DBにはハッシュのみ保存） */
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
