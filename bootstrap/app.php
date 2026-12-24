<?php

use App\Http\Controllers\Addons\H5pAssetController;
use App\Http\Controllers\Addons\H5pPlayerController;
use App\Http\Controllers\TlsCheckController;
use App\Http\Middleware\CheckAddress;
use App\Http\Middleware\EnsureAddonInstalled;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Outside the "web" group: the web server calls it without a session.
        then: function (): void {
            Route::get('_falcon/tls-check', TlsCheckController::class);
            // H5P's own code, and packages that run without access to the session.
            Route::get('h5p-aset/{area}/{path}', H5pAssetController::class)
                ->where(['area' => '[a-z]+', 'path' => '.*']);
            Route::get('h5p-kotak/{package}/{expires}/{signature}/{path}', [H5pPlayerController::class, 'sandbox'])
                ->where(['expires' => '[0-9]{1,12}', 'signature' => '[0-9a-f]{64}', 'path' => '.*'])
                ->middleware([SubstituteBindings::class, EnsureAddonInstalled::class.':h5p']);
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['sidebar_state']);

        // After TrustProxies, so requests behind a proxy are seen with their real scheme and host.
        $middleware->append([
            CheckAddress::class,
            EnsureInstalled::class,
        ]);

        // A changed or reset password signs out every session opened with the old one.
        $middleware->authenticateSessions();

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
