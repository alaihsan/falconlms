<?php

namespace App\Http\Middleware;

use App\Support\Installation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Send every page of a new server to the installer, and close the installer
 * for good once Falcon is set up.
 */
class EnsureInstalled
{
    public function __construct(private Installation $installation) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('up', '_falcon/*')) {
            return $next($request);
        }

        $installerRequest = $request->is('install', 'install/*');

        if ($this->installation->isInstalled()) {
            abort_if($installerRequest, 404);

            return $next($request);
        }

        return $installerRequest ? $next($request) : redirect('/install');
    }
}
