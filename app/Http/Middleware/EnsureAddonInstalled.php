<?php

namespace App\Http\Middleware;

use App\Addons\AddonManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks access to an add-on's routes unless the add-on is installed.
 */
class EnsureAddonInstalled
{
    public function __construct(private AddonManager $addons) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $addonId): Response
    {
        abort_unless($this->addons->isInstalled($addonId), 404);

        return $next($request);
    }
}
