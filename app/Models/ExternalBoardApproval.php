<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 在籍ボード外部公開: 手動承認（コードなしで1回だけ入れる）
 */
class ExternalBoardApproval extends Model
{
    /** 登録から使える時間 */
    public const VALID_HOURS = 24;

    protected $fillable = [
        'email', 'approved_by', 'expires_at', 'used_at', 'revoked_at', 'used_ip',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'used_at'    => 'datetime',
        'revoked_at' => 'datetime',
    ];

    /** 一覧表示用の状態: pending / used / revoked / expired */
    public function status(): string
    {
        if ($this->used_at !== null) {
            return 'used';
        }
        if ($this->revoked_at !== null) {
            return 'revoked';
        }

        return $this->expires_at->isPast() ? 'expired' : 'pending';
    }
}
