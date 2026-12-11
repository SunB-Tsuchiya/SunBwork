<?php

namespace App\Http\Middleware;

use App\Services\ExternalBoard\ExternalBoardAuthService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * 在籍ボード外部公開: 記憶端末クッキーを検証する。
 * 有効なら利用日時と有効期限を延長し（クッキーも再発行）、無効なら 401 / 認証画面へ。
 */
class EnsureExternalBoardSession
{
    public function __construct(private readonly ExternalBoardAuthService $auth) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token   = $request->cookie(ExternalBoardAuthService::COOKIE_NAME);
        $session = $this->auth->findValidSession(is_string($token) ? $token : null);

        if (! $session) {
            if ($request->expectsJson()) {
                return response()->json(['message' => '認証が必要です。'], 401);
            }

            return redirect()->route('external.presence.index');
        }

        $this->auth->touch($session, $request->ip());
        Cookie::queue($this->auth->makeCookie($token, $request));

        $request->attributes->set('external_board_session', $session);

        return $next($request);
    }
}
