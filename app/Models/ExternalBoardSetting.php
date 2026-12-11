<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 在籍ボード外部公開: 設定（常に1行） */
class ExternalBoardSetting extends Model
{
    protected $fillable = [
        'is_enabled', 'allowed_domains', 'session_days', 'revoked_before',
    ];

    protected $casts = [
        'is_enabled'      => 'boolean',
        'allowed_domains' => 'array',
        'session_days'    => 'integer',
        'revoked_before'  => 'datetime',
    ];

    /** 設定行を取得（無ければ既定値で作成） */
    public static function current(): self
    {
        return static::query()->first() ?? static::create([
            'is_enabled'      => true,
            'allowed_domains' => ['suna.co.jp'],
            'session_days'    => 90,
        ]);
    }

    /** メールアドレスが許可ドメインか（大文字小文字は区別しない） */
    public function allowsEmail(string $email): bool
    {
        $email = strtolower(trim($email));
        $at = strrpos($email, '@');
        if ($at === false) {
            return false;
        }
        $domain = substr($email, $at + 1);
        $allowed = array_map(fn ($d) => strtolower(trim($d)), $this->allowed_domains ?? []);

        return in_array($domain, $allowed, true);
    }
}
