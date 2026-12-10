<?php

namespace App\Http\Middleware;

use Closure;

class SecureResponse
{
    public function handle($request, Closure $next)
    {
        if (app()->environment('production') && (! $request->isSecure() || ! config('session.secure'))) {
            abort(403, 'El acceso requiere HTTPS y cookies seguras.');
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('Content-Security-Policy', self::contentSecurityPolicy());
        header_remove('X-Powered-By');
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }

    /**
     * Solo recursos propios; las imágenes admiten además el servidor de teselas configurado.
     */
    private static function contentSecurityPolicy(): string
    {
        $tiles = parse_url((string) config('maps.tiles'));
        $tileOrigin = isset($tiles['scheme'], $tiles['host']) && $tiles['scheme'] === 'https'
            ? ' https://'.str_replace('{s}.', '*.', $tiles['host']).(isset($tiles['port']) ? ':'.$tiles['port'] : '')
            : '';

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self'",
            "img-src 'self' data:".$tileOrigin,
            "connect-src 'self'",
            "font-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
