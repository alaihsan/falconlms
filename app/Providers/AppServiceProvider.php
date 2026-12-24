<?php

namespace App\Providers;

use App\Addons\AddonManager;
use App\Addons\Attendance\AttendanceAddon;
use App\Addons\H5p\H5pAddon;
use App\Addons\Kolibri\KolibriAddon;
use App\Models\Item;
use App\Models\Post;
use App\Models\Submission;
use App\Models\User;
use App\Support\Domains;
use App\Support\Installation;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Installation::class);
        $this->app->singleton(AddonManager::class, fn () => new AddonManager([
            new H5pAddon,
            new AttendanceAddon,
            new KolibriAddon,
        ]));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureInstallation();
    }

    /**
     * Apply what was chosen in the installer and on the settings page.
     */
    protected function configureInstallation(): void
    {
        if ($proxies = config('falcon.trusted_proxies')) {
            TrustProxies::at($proxies);
        }

        if (! app()->runningInConsole() && ! app(Installation::class)->isInstalled()) {
            // The installer must work before there is a database.
            config(['session.driver' => 'file', 'cache.default' => 'file', 'queue.default' => 'sync']);

            return;
        }

        if ($name = Settings::get('school_name')) {
            config(['app.name' => $name]);
        }

        // Links in queued jobs and commands use the primary domain.
        if (app()->runningInConsole() && ($domain = Domains::primary())) {
            URL::forceRootUrl((Domains::forcesHttps() ? 'https://' : 'http://').$domain);
        }
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Store short names instead of class names in polymorphic columns.
        Relation::enforceMorphMap([
            'user' => User::class,
            'item' => Item::class,
            'post' => Post::class,
            'submission' => Submission::class,
        ]);

        // Catch lazy loading and mass assignment mistakes while developing.
        Model::shouldBeStrict(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Falcon runs on an intranet without internet access, so the
        // "uncompromised" check (which calls an external API) is not used.
        // The rules stay friendly enough for students to remember.
        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(8)
                ->letters()
                ->numbers()
            : null,
        );
    }
}
