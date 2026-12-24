<?php

namespace App\Addons\H5p\Library;

use App\Models\H5pPackage;
use App\Models\Item;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * The page that plays one H5P content inside an iframe.
 *
 * Content made in Falcon uses the shared libraries, installed by an
 * administrator, and runs on Falcon's own address. A package that brought its
 * own libraries contains programs from a stranger: it runs in a sandbox
 * without access to the account of whoever opens it.
 */
final class PlayerPage
{
    public static function usesSharedLibraries(H5pPackage $package): bool
    {
        return ($package->metadata['engine'] ?? null) === ContentWriter::ENGINE;
    }

    /**
     * Address of the page for the iframe.
     */
    public static function url(Item $item, H5pPackage $package): string
    {
        if (self::usesSharedLibraries($package)) {
            return route('h5p.play', [$item, 'v' => $package->id], false);
        }

        return self::sandboxUrl($package).'/putar';
    }

    /**
     * A sandboxed page has no session, so its address is signed instead. It
     * stays the same during the day, so browsers can keep the files.
     */
    private static function sandboxUrl(H5pPackage $package): string
    {
        $expires = now()->endOfDay()->addHours(12)->getTimestamp();

        return "/h5p-kotak/{$package->id}/{$expires}/".self::sign($package, $expires);
    }

    public static function isSigned(H5pPackage $package, int $expires, string $signature): bool
    {
        return hash_equals(self::sign($package, $expires), $signature)
            && Carbon::createFromTimestamp($expires)->isFuture();
    }

    private static function sign(H5pPackage $package, int $expires): string
    {
        return hash_hmac('sha256', "h5p|{$package->id}|{$package->storage_dir}|{$expires}", (string) config('app.key'));
    }

    /**
     * @return array{data: array<string, mixed>, scripts: list<string>, styles: list<string>, missing: list<string>}
     */
    public static function data(H5pPackage $package, ?string $sandbox = null): array
    {
        $directory = Storage::disk('local')->path($package->storage_dir);
        $shared = $sandbox === null;
        $store = $shared ? LibraryStore::shared() : new LibraryStore($directory);
        $manifest = json_decode((string) @file_get_contents($directory.'/h5p.json'), true);
        $manifest = is_array($manifest) ? $manifest : [];
        $dependencies = LibraryStore::dependencies($manifest['preloadedDependencies'] ?? null);
        $main = null;

        foreach ($dependencies as $dependency) {
            if ($dependency['machineName'] === ($manifest['mainLibrary'] ?? null)) {
                $main = LibraryStore::name($dependency['machineName'], $dependency['majorVersion'], $dependency['minorVersion']);
            }
        }

        $order = $store->loadOrder($dependencies);
        $missing = $main === null ? ['library utama'] : $order['missing'];
        $dropped = array_merge(...array_column($order['libraries'], 'dropLibraryCss'));
        $scripts = $styles = $directories = [];

        foreach ($order['libraries'] as $library) {
            $folder = $library['folder'];

            // Newer packages may have the patch version in the name of the directory.
            $directories["{$library['machineName']}-{$library['majorVersion']}.{$library['minorVersion']}"] = $folder;

            foreach ($library['preloadedJs'] as $file) {
                $scripts[] = ['file' => $store->root()."/{$folder}/{$file}", 'base' => ''];
            }

            if (! in_array($library['machineName'], $dropped, true)) {
                foreach ($library['preloadedCss'] as $file) {
                    $styles[] = [
                        'file' => $store->root()."/{$folder}/{$file}",
                        'base' => ($shared ? '../libraries' : '..').rtrim("/{$folder}/".trim(dirname($file), './'), '/'),
                    ];
                }
            }
        }

        $bundles = $shared ? self::bundles() : $directory.'/_paket';
        $bundleUrl = $shared ? '/h5p-aset/bundles' : $sandbox.'/_paket';
        $contentUrl = $shared ? route('h5p.asset', [$package->item_id, 'content'], false) : $sandbox.'/content';
        $core = self::core();

        return [
            'data' => [
                'id' => $package->item_id,
                'integration' => [
                    'baseUrl' => url('/'),
                    'url' => $shared ? '/h5p-aset' : $sandbox,
                    'urlLibraries' => url($shared ? '/h5p-aset/libraries' : (string) $sandbox),
                    'libraryDirectories' => (object) $directories,
                    'siteUrl' => url('/'),
                    'postUserStatistics' => false,
                    'ajax' => ['setFinished' => '', 'contentUserData' => ''],
                    // Falcon saves the progress itself; this only makes H5P load it.
                    'saveFreq' => 1_000_000,
                    'l10n' => ['H5P' => self::texts()],
                    'contents' => [
                        'cid-'.$package->item_id => [
                            'library' => $main,
                            'jsonContent' => (string) @file_get_contents($directory.'/content/content.json'),
                            'fullScreen' => '1',
                            'exportUrl' => '',
                            'embedCode' => '',
                            'resizeCode' => '',
                            'url' => route('items.show', $package->item_id),
                            'contentUrl' => url($contentUrl),
                            'title' => $package->title,
                            'displayOptions' => ['frame' => false, 'export' => false, 'embed' => false, 'copyright' => false, 'icon' => false],
                            'metadata' => ['title' => $package->title ?? 'H5P', 'license' => $manifest['license'] ?? 'U'],
                            'contentUserData' => [['state' => false]],
                        ],
                    ],
                ],
            ],
            'styles' => [
                '/h5p-aset/bundles/'.$core['css'],
                $bundleUrl.'/'.AssetBundle::make($bundles, $styles, 'css'),
            ],
            'scripts' => [
                '/h5p-aset/bundles/'.$core['js'],
                $bundleUrl.'/'.AssetBundle::make($bundles, $scripts, 'js'),
            ],
            'missing' => $missing,
        ];
    }

    public static function bundles(): string
    {
        return Storage::disk('local')->path('h5p/bundles');
    }

    /**
     * @return array{js: string, css: string}
     */
    public static function core(): array
    {
        $root = base_path('vendor/h5p/h5p-core');
        $files = fn (array $paths): array => array_map(fn (string $path): array => [
            'file' => $root.'/'.$path,
            'base' => '../core/'.dirname($path),
        ], array_values($paths));

        return [
            'js' => AssetBundle::make(self::bundles(), $files(\H5PCore::$scripts), 'js'),
            'css' => AssetBundle::make(self::bundles(), $files(\H5PCore::$styles), 'css'),
        ];
    }

    /**
     * The texts of H5P's own frame around the content.
     *
     * @return array<string, string>
     */
    public static function texts(): array
    {
        /** @var array<string, string> $texts */
        $texts = Framework::core(LibraryStore::shared())->getLocalization();

        return [
            ...$texts,
            'fullscreen' => 'Layar penuh',
            'disableFullscreen' => 'Keluar dari layar penuh',
            'close' => 'Tutup',
            'title' => 'Judul',
            'author' => 'Pembuat',
            'source' => 'Sumber',
            'license' => 'Lisensi',
            'cancelLabel' => 'Batal',
            'confirmLabel' => 'Ya',
            'confirmDialogHeader' => 'Konfirmasi',
            'confirmDialogBody' => 'Yakin ingin melanjutkan? Tindakan ini tidak dapat dibatalkan.',
            'contentChanged' => 'Isi ini berubah sejak terakhir kamu membukanya.',
            'startingOver' => 'Kamu akan mulai dari awal.',
            'copyrightInformation' => 'Informasi hak cipta',
            'offlineDialogHeader' => 'Koneksi terputus',
            'offlineDialogBody' => 'Hasil belum dapat dikirim. Periksa koneksi jaringanmu.',
            'offlineDialogRetryMessage' => 'Mencoba lagi dalam :num...',
            'offlineDialogRetryButtonLabel' => 'Coba lagi sekarang',
            'offlineSuccessfulSubmit' => 'Hasil berhasil dikirim.',
        ];
    }
}
