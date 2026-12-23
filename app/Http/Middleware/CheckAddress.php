<?php

namespace App\Http\Middleware;

use App\Support\Domains;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only answer to the school's own addresses, and move visitors of a public
 * domain to HTTPS. Local addresses keep working over HTTP.
 */
class CheckAddress
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('up', '_falcon/*')) {
            return $next($request);
        }

        $host = $request->getHost();

        abort_unless(Domains::isAllowed($host), 421, __('This address is not registered for this server.'));

        if (! $request->isSecure() && Domains::forcesHttps() && Domains::isPublic($host)) {
            // Temporary redirects, so a browser does not remember them if the certificate fails.
            return redirect()->to('https://'.$host.$request->getRequestUri(), $request->isMethodSafe() ? 302 : 307);
        }

        return $next($request);
    }
}
