<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Key and value settings kept in the database, so they can be changed from
 * the browser without editing files on the server.
 *
 * Read once per process, deliberately not through the shared cache: the
 * installer runs with another cache store than the rest of Falcon, so a
 * cached value could stay stale. The table only has a handful of rows.
 */
final class Settings
{
    private const string MEMO = 'falcon.settings';

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        if (app()->bound(self::MEMO)) {
            return app(self::MEMO);
        }

        try {
            $values = DB::table('settings')
                ->pluck('value', 'key')
                ->map(fn (mixed $value): mixed => json_decode((string) $value, true))
                ->all();
        } catch (Throwable) {
            // Before installation, or while the database is down.
            return [];
        }

        app()->instance(self::MEMO, $values);

        return $values;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function put(array $values): void
    {
        $now = now();

        DB::table('settings')->upsert(
            array_map(fn (string $key): array => [
                'key' => $key,
                'value' => json_encode($values[$key]),
                'created_at' => $now,
                'updated_at' => $now,
            ], array_keys($values)),
            ['key'],
            ['value', 'updated_at'],
        );

        app()->forgetInstance(self::MEMO);
    }
}
