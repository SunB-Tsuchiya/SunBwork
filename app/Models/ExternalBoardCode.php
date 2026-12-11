<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 在籍ボード外部公開: メール認証のワンタイムコード */
class ExternalBoardCode extends Model
{
    public const MAX_ATTEMPTS = 5;
    public const VALID_MINUTES = 10;

    protected $fillable = [
        'email', 'code_hash', 'attempts', 'expires_at', 'consumed_at', 'ip',
    ];

    protected $hidden = ['code_hash'];

    protected $casts = [
        'attempts'    => 'integer',
        'expires_at'  => 'datetime',
        'consumed_at' => 'datetime',
    ];

    /** 使用可能か（未使用・未期限・試行回数内） */
    public function isUsable(): bool
    {
        return $this->consumed_at === null
            && $this->expires_at->isFuture()
            && $this->attempts < self::MAX_ATTEMPTS;
    }
}
