<?php

namespace App\Actions\Install;

use App\Enums\Role;
use App\Models\User;
use App\Support\EnvFile;
use App\Support\Installation;
use App\Support\Settings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RunInstallation
{
    public function __construct(private Installation $installation, private TestDatabase $testDatabase) {}

    /**
     * Create the tables, the first administrator and the settings.
     *
     * @param  array{school_name: string, primary_domain: string|null, custom_domains: list<string>, force_https: bool}  $settings
     * @param  array{name: string, username: string, password: string}  $admin
     * @param  array<string, mixed>|null  $database  null when the server already provides one
     */
    public function handle(array $settings, array $admin, ?array $database, string $currentUrl): void
    {
        $mutex = fopen(config('falcon.install.directory').'/install.mutex', 'c');

        if ($mutex === false || ! flock($mutex, LOCK_EX | LOCK_NB)) {
            throw ValidationException::withMessages(['install' => __('The installation is already running.')]);
        }

        try {
            $environment = [
                'APP_ENV' => 'production',
                'APP_DEBUG' => 'false',
                'APP_URL' => $settings['primary_domain'] === null
                    ? $currentUrl
                    : ($settings['force_https'] ? 'https://' : 'http://').$settings['primary_domain'],
            ];

            if ($database !== null) {
                $this->testDatabase->handle($database);
                $environment += $this->useDatabase($database);
            }

            EnvFile::set($environment);
            Artisan::call('config:clear');
            Artisan::call('migrate', ['--force' => true]);

            DB::transaction(function () use ($settings, $admin): void {
                if (User::query()->where('role', Role::Admin)->exists()) {
                    throw ValidationException::withMessages([
                        'install' => __('This database already has an administrator. Falcon is installed.'),
                    ]);
                }

                (new User)->forceFill([
                    'name' => $admin['name'],
                    'username' => $admin['username'],
                    'password' => $admin['password'],
                    'role' => Role::Admin,
                    'must_change_password' => false,
                ])->save();

                Settings::put($settings);
            });

            $this->installation->markInstalled();
        } finally {
            flock($mutex, LOCK_UN);
            fclose($mutex);
        }
    }

    /**
     * @param  array<string, mixed>  $database
     * @return array<string, string> the lines to keep in .env
     */
    private function useDatabase(array $database): array
    {
        $values = [
            'host' => (string) $database['host'],
            'port' => (string) $database['port'],
            'database' => (string) $database['database'],
            'username' => (string) $database['username'],
            'password' => (string) ($database['password'] ?? ''),
        ];

        config(['database.default' => 'pgsql']);

        foreach ($values as $key => $value) {
            config(["database.connections.pgsql.{$key}" => $value]);
        }

        DB::purge('pgsql');

        return [
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => $values['host'],
            'DB_PORT' => $values['port'],
            'DB_DATABASE' => $values['database'],
            'DB_USERNAME' => $values['username'],
            'DB_PASSWORD' => $values['password'],
        ];
    }
}
