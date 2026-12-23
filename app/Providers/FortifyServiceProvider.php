<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureViews();
        $this->configureRateLimiting();
        $this->throttlePasswordConfirmation();
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'status' => $request->session()->get('status'),
        ]));

        // Fortify always registers the confirm password route, even without optional features.
        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        // Keyed by username and IP so a whole classroom logging in at once is not throttled together.
        RateLimiter::for('login', function (Request $request) {
            $username = Str::transliterate(Str::lower((string) $request->string(Fortify::username())));
            $failed = fn (): bool => Auth::guest();

            return [
                Limit::perMinute(5)->by($username.'|'.$request->ip()),
                // Failures only: many accounts tried from one address, or one account from many.
                Limit::perMinute((int) config('falcon.login.failures_per_minute_per_address'))->by('address-minute|'.$request->ip())->after($failed),
                Limit::perHour((int) config('falcon.login.failures_per_hour_per_address'))->by('address-hour|'.$request->ip())->after($failed),
                Limit::perHour((int) config('falcon.login.failures_per_hour_per_account'))->by('account|'.$username)->after($failed),
            ];
        });
    }

    /**
     * Fortify registers the password confirmation without a rate limit.
     */
    private function throttlePasswordConfirmation(): void
    {
        $this->app->booted(function (): void {
            $routes = Route::getRoutes();
            $routes->refreshNameLookups();
            $routes->getByName('password.confirm.store')?->middleware('throttle:6,1');
        });
    }
}
