<?php

namespace App\Jobs;

use App\Addons\H5p\Library\ContentTypes;
use App\Addons\H5p\Library\HubClient;
use App\Addons\H5p\Library\LibraryInstaller;
use App\Addons\H5p\Library\LibraryStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Downloads the official H5P content types, one per job, so a slow connection
 * never runs into the queue's time limit.
 *
 * @phpstan-type Progress array{running: bool, done: int, total: int, current: string|null, failed: list<string>, error: string|null}
 */
class InstallH5pLibraries implements ShouldQueue
{
    use Queueable;

    private const string PROGRESS_KEY = 'h5p:install';

    public int $tries = 1;

    public int $timeout = 88;

    /**
     * @param  list<string>|null  $remaining  null to look up what is missing or outdated first
     */
    public function __construct(private ?array $remaining = null) {}

    public static function start(): void
    {
        self::report(['running' => true, 'done' => 0, 'total' => 0, 'current' => null, 'failed' => [], 'error' => null]);
        self::dispatch();
    }

    /**
     * @return Progress
     */
    public static function progress(): array
    {
        /** @var Progress */
        return Cache::get(self::PROGRESS_KEY)
            ?? ['running' => false, 'done' => 0, 'total' => 0, 'current' => null, 'failed' => [], 'error' => null];
    }

    /**
     * The official types that are not installed yet or have a newer version.
     *
     * @return list<string>
     */
    public static function outdated(HubClient $hub, LibraryStore $store): array
    {
        $ids = [];

        foreach ($hub->versions(fresh: true) as $id => $version) {
            $installed = $store->latest($id);

            if ($installed === null || version_compare(LibraryStore::version($installed), $version, '<')) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public function handle(HubClient $hub): void
    {
        $store = LibraryStore::shared();
        $progress = self::progress();

        if ($this->remaining === null) {
            try {
                $this->remaining = self::outdated($hub, $store);
            } catch (Throwable $exception) {
                report($exception);
                self::report([...$progress, 'running' => false, 'error' => 'H5P Hub tidak dapat dihubungi. Periksa koneksi internet server, atau unggah paket .h5p di bawah.']);

                return;
            }

            $progress['total'] = count($this->remaining);
        }

        $id = array_shift($this->remaining);

        if ($id !== null) {
            self::report([...$progress, 'current' => ContentTypes::title($id)]);

            try {
                $path = $hub->download($id);

                try {
                    (new LibraryInstaller($store))->install($path);
                } finally {
                    File::delete($path);
                }
            } catch (Throwable $exception) {
                report($exception);
                $progress['failed'][] = ContentTypes::title($id);
            }

            $progress['done']++;
        }

        self::report([...$progress, 'running' => $this->remaining !== [], 'current' => null]);

        if ($this->remaining !== []) {
            self::dispatch($this->remaining);
        }
    }

    public function failed(): void
    {
        self::report([...self::progress(), 'running' => false, 'error' => 'Pemasangan terhenti. Tekan tombol pasang lagi untuk melanjutkan.']);
    }

    /**
     * @param  Progress  $progress
     */
    private static function report(array $progress): void
    {
        // Forgotten after a while, so a stopped server never shows "installing" forever.
        Cache::put(self::PROGRESS_KEY, $progress, $progress['running'] ? now()->addMinutes(10) : now()->addDay());
    }
}
