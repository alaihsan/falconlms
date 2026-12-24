<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Everything Falcon serves comes from its own server (no CDN), so the
     * Content Security Policy can be strict. It is only sent in production
     * because the Vite dev server injects scripts from another port.
     */
    private const string CONTENT_SECURITY_POLICY = "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; "
        ."img-src 'self' data: blob:; media-src 'self' blob:; font-src 'self' data:; connect-src 'self'; "
        ."frame-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'";

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $this->add($response, 'X-Frame-Options', 'SAMEORIGIN');
        $this->add($response, 'X-Content-Type-Options', 'nosniff');
        $this->add($response, 'Referrer-Policy', 'same-origin');
        $this->add($response, 'Permissions-Policy', 'camera=(self), microphone=(self), geolocation=()');

        if (app()->isProduction()) {
            // File downloads set their own, stricter policy (see AttachmentController).
            $this->add($response, 'Content-Security-Policy', self::CONTENT_SECURITY_POLICY);

            if ($request->isSecure()) {
                $this->add($response, 'Strict-Transport-Security', 'max-age=31536000');
            }
        }

        return $response;
    }

    /**
     * A page's own header wins. Sending both would apply the strictest mix of the two.
     */
    private function add(Response $response, string $name, string $value): void
    {
        if (! $response->headers->has($name)) {
            $response->headers->set($name, $value);
        }
    }
}
