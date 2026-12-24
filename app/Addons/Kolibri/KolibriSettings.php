<?php

namespace App\Addons\Kolibri;

use App\Addons\AddonManager;
use App\Support\Settings;

/**
 * Where the school's Kolibri server is and what teachers may pick from it.
 */
final class KolibriSettings
{
    private const string KEY = 'kolibri';

    /**
     * @return array{server: string|null, link: string|null, indonesian_only: bool, channels: list<string>|null}
     */
    public static function all(): array
    {
        $saved = Settings::get(self::KEY);
        $saved = is_array($saved) ? $saved : [];
        $channels = $saved['channels'] ?? null;

        return [
            'server' => self::text($saved['server'] ?? null),
            'link' => self::text($saved['link'] ?? null),
            'indonesian_only' => (bool) ($saved['indonesian_only'] ?? true),
            // Null until an administrator chooses: every Indonesian channel.
            'channels' => is_array($channels) ? array_values(array_filter($channels, is_string(...))) : null,
        ];
    }

    /**
     * @param  array{server: string, link: string|null, indonesian_only: bool, channels: list<string>|null}  $settings
     */
    public static function save(array $settings): void
    {
        Settings::put([self::KEY => $settings]);
    }

    /**
     * Whether teachers can pick content now.
     */
    public static function isReady(): bool
    {
        return self::all()['server'] !== null && app(AddonManager::class)->isInstalled(KolibriAddon::ID);
    }

    /**
     * The page of a resource in Kolibri, for the browser of a student. Kolibri
     * opens it without an account when guests are allowed.
     */
    public static function resourceUrl(string $nodeId): ?string
    {
        $settings = self::all();
        $base = $settings['link'] ?? $settings['server'];

        return $base === null || ! self::isReady() ? null : $base.'/id/learn/#/topics/c/'.$nodeId;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
