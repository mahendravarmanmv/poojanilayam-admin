<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Browser protections for every admin page: no framing, no guessing of file types, no page address sent to other sites. */
class AdminSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $https = $request->isSecure() ? ['Strict-Transport-Security' => 'max-age=31536000'] : [];

        foreach ($https + [
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Content-Security-Policy' => "frame-ancestors 'none'; base-uri 'self'; object-src 'none'",
            'X-Robots-Tag' => 'noindex, nofollow',
        ] as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        // PHP adds its version number by itself; nobody needs to know it.
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
