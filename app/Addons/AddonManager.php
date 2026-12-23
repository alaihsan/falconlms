<?php

namespace App\Addons;

use App\Models\User;
use App\Support\Settings;
use InvalidArgumentException;

/**
 * Registry and lifecycle manager for Falcon LMS add-ons (Pengaya).
 *
 * Installed add-ons are persisted in the settings table under the "addons" key.
 */
class AddonManager
{
    private const string SETTINGS_KEY = 'addons';

    /** @var array<string, Addon> */
    private array $addons = [];

    /**
     * @param  iterable<Addon>  $addons
     */
    public function __construct(iterable $addons = [])
    {
        foreach ($addons as $addon) {
            $this->register($addon);
        }
    }

    public function register(Addon $addon): void
    {
        $this->addons[$addon->id()] = $addon;
    }

    /**
     * @return list<Addon>
     */
    public function all(): array
    {
        return array_values($this->addons);
    }

    public function find(string $id): ?Addon
    {
        return $this->addons[$id] ?? null;
    }

    /**
     * @return list<string>
     */
    public function installedIds(): array
    {
        $state = $this->state();

        return array_values(array_filter(
            array_keys($state),
            fn (string $id): bool => isset($this->addons[$id]),
        ));
    }

    public function isInstalled(string $id): bool
    {
        return isset($this->addons[$id]) && array_key_exists($id, $this->state());
    }

    public function install(string $id, User $actor): void
    {
        $addon = $this->find($id);

        if ($addon === null) {
            throw new InvalidArgumentException("Unknown add-on [{$id}].");
        }

        $state = $this->state();

        if (array_key_exists($id, $state)) {
            return;
        }

        $addon->onInstall();

        $state[$id] = [
            'version' => $addon->version(),
            'installed_at' => now()->toIso8601String(),
            'installed_by' => $actor->id,
        ];

        Settings::put([self::SETTINGS_KEY => $state]);
    }

    public function uninstall(string $id): void
    {
        $addon = $this->find($id);

        if ($addon === null) {
            throw new InvalidArgumentException("Unknown add-on [{$id}].");
        }

        $state = $this->state();

        if (! array_key_exists($id, $state)) {
            return;
        }

        $addon->onUninstall();

        unset($state[$id]);

        Settings::put([self::SETTINGS_KEY => $state]);
    }

    /**
     * Catalog payload for the Admin Pengaya page.
     *
     * @return list<array{
     *     id: string,
     *     name: string,
     *     description: string,
     *     version: string,
     *     category: string,
     *     author: string,
     *     features: list<string>,
     *     installed: bool,
     *     installedAt: string|null,
     * }>
     */
    public function catalog(): array
    {
        $state = $this->state();

        return array_map(function (Addon $addon) use ($state): array {
            $meta = $state[$addon->id()] ?? null;

            return [
                'id' => $addon->id(),
                'name' => $addon->name(),
                'description' => $addon->description(),
                'version' => $addon->version(),
                'category' => $addon->category(),
                'author' => $addon->author(),
                'features' => $addon->features(),
                'installed' => $meta !== null,
                'installedAt' => is_array($meta) && isset($meta['installed_at']) && is_string($meta['installed_at'])
                    ? $meta['installed_at']
                    : null,
            ];
        }, $this->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function state(): array
    {
        $raw = Settings::get(self::SETTINGS_KEY, []);

        return is_array($raw) ? $raw : [];
    }
}
