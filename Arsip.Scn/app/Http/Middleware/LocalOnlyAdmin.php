<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Kunci halaman & API admin biar cuma bisa dibuka dari laptop lokal, bukan dari tunnel publik. */
class LocalOnlyAdmin
{
    public static function isTunnelRequest(Request $request): bool
    {
        $host = strtolower($request->getHost());
        $isLocalHost = in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
        $hasProxyHeader = $request->headers->has('CF-Connecting-IP')
            || $request->headers->has('CF-Ray')
            || $request->headers->has('X-Forwarded-For')
            || $request->headers->has('X-Forwarded-Host')
            || $request->headers->has('X-Real-IP');

        return ! $isLocalHost || $hasProxyHeader;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (self::isTunnelRequest($request)) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Portal Admin hanya dapat diakses langsung dari laptop lokal.',
                    'code' => 'ADMIN_LOCAL_ONLY',
                ], 403);
            }

            return response('Portal Admin hanya dapat diakses langsung dari laptop lokal (127.0.0.1).', 403);
        }

        return $next($request);
    }
}
