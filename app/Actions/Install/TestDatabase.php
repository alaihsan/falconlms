<?php

namespace App\Actions\Install;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PDO;
use Throwable;

class TestDatabase
{
    /**
     * @return array<string, array<mixed>>
     */
    public static function rules(): array
    {
        return [
            'db' => ['required', 'array'],
            'db.host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_.:\/-]+$/'],
            'db.port' => ['required', 'integer', 'between:1,65535'],
            'db.database' => ['required', 'string', 'max:63', 'regex:/^[A-Za-z0-9_-]+$/'],
            'db.username' => ['required', 'string', 'max:63', 'regex:/^[A-Za-z0-9_.-]+$/'],
            'db.password' => ['nullable', 'string', 'max:200', 'not_regex:/[\r\n\0]/'],
        ];
    }

    /**
     * Point the default connection at these settings, after checking that they work.
     *
     * @param  array<string, mixed>  $db  validated values
     */
    public function handle(array $db): void
    {
        $connection = array_merge((array) config('database.connections.pgsql'), [
            'url' => null,
            'host' => (string) $db['host'],
            'port' => (int) $db['port'],
            'database' => (string) $db['database'],
            'username' => (string) $db['username'],
            'password' => (string) ($db['password'] ?? ''),
            'options' => [PDO::ATTR_TIMEOUT => 5],
        ]);

        config(['database.connections.install_check' => $connection]);

        try {
            DB::purge('install_check');
            DB::connection('install_check')->getPdo();
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'db.host' => __('Cannot connect to the database: :reason', ['reason' => $exception->getMessage()]),
            ]);
        } finally {
            DB::purge('install_check');
        }
    }
}
