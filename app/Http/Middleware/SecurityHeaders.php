<?php

namespace App\\Http\\Middleware;

use Closure;
use Illuminate\\Http\\Request;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // Allow the first-party Quran recitation page to request microphone access.
        // The previous microphone=() policy explicitly denied getUserMedia() site-wide.
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(self), geolocation=()');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
