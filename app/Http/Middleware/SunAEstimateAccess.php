<?php

namespace App\Http\Middleware;

use App\Support\SunA\Sales\EstimateAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** サンエー印刷の見積のルート保護。使い方: ->middleware('suna_estimate') */
class SunAEstimateAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(EstimateAccess::canUse($request->user()), 403, '見積を使う権限がありません。必要な場合は、管理者に相談してください。');

        return $next($request);
    }
}
