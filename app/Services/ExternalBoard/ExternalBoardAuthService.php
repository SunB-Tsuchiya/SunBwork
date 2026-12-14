<?php

namespace App\Services\ExternalBoard;

use App\Mail\ExternalBoardCodeMail;
use App\Models\ExternalBoardApproval;
use App\Models\ExternalBoardCode;
use App\Models\ExternalBoardSession;
use App\Models\ExternalBoardSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * 在籍ボード外部公開: メール認証（6桁コード）と記憶端末セッションの管理
 */
class ExternalBoardAuthService
{
    public const COOKIE_NAME = 'ext_board';

    /** 同一メールへのコード送信上限（VALID_MINUTES 内） */
    private const MAX_CODES_PER_EMAIL = 3;

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    /**
     * コードを発行してメール送信する。
     * 許可外ドメイン・上限超過でも呼び出し側には同じ結果（何も返さない）にし、存在有無を推測させない。
     */
    public function requestCode(string $email, ?string $ip): void
    {
        $email   = self::normalizeEmail($email);
        $setting = ExternalBoardSetting::current();

        if (! $setting->is_enabled || ! $setting->allowsEmail($email)) {
            return;
        }

        // 同一メールの送信回数制限（10分間に3回まで）
        $recent = ExternalBoardCode::where('email', $email)
            ->where('created_at', '>=', now()->subMinutes(ExternalBoardCode::VALID_MINUTES))
            ->count();
        if ($recent >= self::MAX_CODES_PER_EMAIL) {
            return;
        }

        // 以前の未使用コードは無効化（最新の1件だけ有効にする）
        ExternalBoardCode::where('email', $email)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        ExternalBoardCode::create([
            'email'      => $email,
            'code_hash'  => Hash::make($code),
            'attempts'   => 0,
            'expires_at' => now()->addMinutes(ExternalBoardCode::VALID_MINUTES),
            'ip'         => $ip,
        ]);

        try {
            // 専用アカウントの設定が揃っていればそれで、なければ通常の送信設定で送る
            $mailer = ExternalBoardCodeMail::usesDedicatedMailer()
                ? ExternalBoardCodeMail::DEDICATED_MAILER
                : config('mail.default');
            Mail::mailer($mailer)->to($email)->send(new ExternalBoardCodeMail($code, ExternalBoardCode::VALID_MINUTES));
        } catch (\Throwable $e) {
            // 送信失敗も呼び出し側には伝えない（列挙対策）。原因調査用にログのみ残す
            Log::error('ExternalBoard: 認証コードのメール送信に失敗', ['error' => $e->getMessage()]);
        }
    }

    /**
     * コードを検証し、成功したら記憶端末セッションを作成して平文トークンを返す。失敗時は null。
     */
    public function verifyCode(string $email, string $code, ?string $ip, ?string $userAgent): ?string
    {
        $email   = self::normalizeEmail($email);
        $setting = ExternalBoardSetting::current();

        if (! $setting->is_enabled || ! $setting->allowsEmail($email)) {
            return null;
        }

        $record = ExternalBoardCode::where('email', $email)
            ->whereNull('consumed_at')
            ->orderByDesc('id')
            ->first();

        if (! $record || ! $record->isUsable()) {
            return null;
        }

        // 失敗回数は先に加算（並行リクエストでの総当たりを防ぐ）
        $record->increment('attempts');

        if (! Hash::check(trim($code), $record->code_hash)) {
            return null;
        }

        $record->update(['consumed_at' => now()]);

        return $this->createSession($email, $ip, $userAgent);
    }

    /**
     * 手動承認（コードメールが届かない人向け）を登録する。同じアドレスの未使用分は取り消して1件だけ有効にする。
     */
    public function approve(string $email, ?int $approvedBy): ExternalBoardApproval
    {
        $email = self::normalizeEmail($email);
        $this->revokePendingApprovals($email);

        return ExternalBoardApproval::create([
            'email'       => $email,
            'approved_by' => $approvedBy,
            'expires_at'  => now()->addHours(ExternalBoardApproval::VALID_HOURS),
        ]);
    }

    /**
     * 有効な手動承認があれば使い切って記憶端末セッションを作り、平文トークンを返す。なければ null。
     */
    public function consumeApproval(string $email, ?string $ip, ?string $userAgent): ?string
    {
        $email   = self::normalizeEmail($email);
        $setting = ExternalBoardSetting::current();

        if (! $setting->is_enabled || ! $setting->allowsEmail($email)) {
            return null;
        }

        $approval = ExternalBoardApproval::where('email', $email)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->orderByDesc('id')
            ->first();

        if (! $approval) {
            return null;
        }

        // 同時アクセスでも1回しか使えないよう、未使用の行だけを更新する
        $claimed = ExternalBoardApproval::whereKey($approval->id)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['used_at' => now(), 'used_ip' => $ip]);

        return $claimed === 1 ? $this->createSession($email, $ip, $userAgent) : null;
    }

    /** 未使用の手動承認を取り消す（アドレス省略時は全件） */
    private function revokePendingApprovals(?string $email = null): void
    {
        ExternalBoardApproval::whereNull('used_at')
            ->whereNull('revoked_at')
            ->when($email, fn ($q) => $q->where('email', $email))
            ->update(['revoked_at' => now()]);
    }

    private function createSession(string $email, ?string $ip, ?string $userAgent): string
    {
        $setting = ExternalBoardSetting::current();
        $token   = Str::random(64);
        ExternalBoardSession::create([
            'email'        => $email,
            'token_hash'   => ExternalBoardSession::hashToken($token),
            'expires_at'   => now()->addDays($setting->session_days),
            'last_used_at' => now(),
            'ip'           => $ip,
            'user_agent'   => $userAgent ? Str::limit($userAgent, 250, '') : null,
        ]);

        return $token;
    }

    /**
     * クッキーのトークンから有効なセッションを返す（無効なら null）。
     * 無効条件: 外部公開OFF・失効済み・期限切れ・一括失効より前の作成・許可ドメイン外
     */
    public function findValidSession(?string $token): ?ExternalBoardSession
    {
        if (! $token || strlen($token) !== 64) {
            return null;
        }

        $setting = ExternalBoardSetting::current();
        if (! $setting->is_enabled) {
            return null;
        }

        $session = ExternalBoardSession::where('token_hash', ExternalBoardSession::hashToken($token))->first();
        if (! $session || $session->revoked_at !== null || $session->expires_at->isPast()) {
            return null;
        }
        if ($setting->revoked_before && $session->created_at->lte($setting->revoked_before)) {
            return null;
        }
        if (! $setting->allowsEmail($session->email)) {
            return null;
        }

        return $session;
    }

    /** 利用のたびに期限を延長（スライディング） */
    public function touch(ExternalBoardSession $session, ?string $ip): void
    {
        $setting = ExternalBoardSetting::current();
        $session->forceFill([
            'last_used_at' => now(),
            'expires_at'   => now()->addDays($setting->session_days),
            'ip'           => $ip ?? $session->ip,
        ])->save();
    }

    /** 全端末を一括失効（これ以前に作られたセッションを全て無効にする） */
    public function revokeAll(): void
    {
        ExternalBoardSetting::current()->update(['revoked_before' => now()]);
        $this->revokePendingApprovals();
    }

    /**
     * 記憶用クッキーを作る。パスは APP_URL のベースパス配下（さくら本番は /members）。
     * HttpOnly / SameSite=Lax。HTTPS のときだけ Secure。
     */
    public function makeCookie(string $token, Request $request): Cookie
    {
        $days = ExternalBoardSetting::current()->session_days;
        $path = parse_url((string) config('app.url'), PHP_URL_PATH) ?: '/';

        return cookie(
            self::COOKIE_NAME,
            $token,
            $days * 24 * 60,
            $path,
            null,
            $request->isSecure(),
            true,
            false,
            'lax',
        );
    }

    /** 記憶用クッキーの削除用 */
    public function forgetCookie(): Cookie
    {
        $path = parse_url((string) config('app.url'), PHP_URL_PATH) ?: '/';

        return cookie()->forget(self::COOKIE_NAME, $path);
    }
}
