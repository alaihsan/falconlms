<?php

namespace App\Addons\H5p\Library;

use App\Support\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Fetches the official content types from the H5P Hub (the source WordPress,
 * Moodle and Drupal use as well). Nothing about the school is sent.
 */
final class HubClient
{
    private const string UUID_KEY = 'h5p_hub_uuid';

    private const string TYPES_KEY = 'h5p:hub:types';

    /**
     * The latest version of every official content type.
     *
     * @return array<string, string>
     */
    public function versions(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget(self::TYPES_KEY);
        }

        return Cache::remember(self::TYPES_KEY, now()->addHours(12), function (): array {
            $response = $this->request()->post(config('falcon.h5p.hub').'/content-types/', $this->identity());
            $this->ensureOk($response->successful());
            $versions = [];

            foreach ((array) $response->json('contentTypes') as $type) {
                if (is_array($type) && is_string($type['id'] ?? null) && is_array($type['version'] ?? null)
                    && $this->isSupported($type['coreApiVersionNeeded'] ?? null)) {
                    $versions[$type['id']] = implode('.', [
                        (int) ($type['version']['major'] ?? 0),
                        (int) ($type['version']['minor'] ?? 0),
                        (int) ($type['version']['patch'] ?? 0),
                    ]);
                }
            }

            $this->ensureOk($versions !== []);

            return $versions;
        });
    }

    /**
     * Download the package of one content type to a temporary file.
     */
    public function download(string $id): string
    {
        $directory = storage_path('app/private/h5p/tmp');
        File::makeDirectory($directory, 0755, true, true);
        $path = $directory.'/'.uniqid('hub-', true).'.h5p';

        try {
            $response = $this->request()->timeout(85)->sink($path)
                ->post(config('falcon.h5p.hub').'/content-types/'.rawurlencode($id), $this->identity());
            $this->ensureOk($response->successful());
        } catch (\Throwable $exception) {
            File::delete($path);

            throw $exception;
        }

        return $path;
    }

    private function request(): PendingRequest
    {
        return Http::asForm()->connectTimeout(10)->timeout(30)
            ->withUserAgent('H5P-client')
            ->retry(2, 1000, fn (\Throwable $e): bool => $e instanceof ConnectionException
                || ($e instanceof RequestException && $e->response->serverError()), throw: false);
    }

    /**
     * An anonymous number, given by the Hub, that every request must have.
     *
     * @return array<string, string>
     */
    private function identity(): array
    {
        $uuid = Settings::get(self::UUID_KEY);
        $site = [
            'platform_name' => 'Custom',
            'platform_version' => '1.0',
            'h5p_version' => $this->coreVersion(),
            'core_api_version' => $this->coreVersion(),
            'disabled' => '0',
            'local_id' => hash('crc32b', (string) config('app.key')),
            'type' => 'local',
        ];

        if (! is_string($uuid) || $uuid === '') {
            $response = $this->request()->post(config('falcon.h5p.registration'), ['uuid' => '', ...$site]);
            $uuid = $response->json('uuid');
            $this->ensureOk($response->successful() && is_string($uuid) && $uuid !== '');
            Settings::put([self::UUID_KEY => $uuid]);
        }

        return ['uuid' => (string) $uuid, ...$site];
    }

    private function coreVersion(): string
    {
        return \H5PCore::$coreApi['majorVersion'].'.'.\H5PCore::$coreApi['minorVersion'];
    }

    private function isSupported(mixed $needed): bool
    {
        return ! is_array($needed) || version_compare(
            (int) ($needed['major'] ?? 0).'.'.(int) ($needed['minor'] ?? 0),
            $this->coreVersion(),
            '<=',
        );
    }

    private function ensureOk(bool $ok): void
    {
        if (! $ok) {
            throw new RuntimeException('H5P Hub tidak dapat dihubungi. Periksa koneksi internet server.');
        }
    }
}
