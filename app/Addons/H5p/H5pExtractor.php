<?php

namespace App\Addons\H5p;

use App\Addons\H5p\Library\ContentWriter;
use App\Addons\H5p\Library\LibraryStore;
use App\Addons\H5p\Library\PackageFiles;
use App\Support\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Validates and safely extracts an uploaded .h5p archive onto the private disk.
 */
final class H5pExtractor
{
    /** @var list<string> */
    private const array BLOCKED_EXTENSIONS = [
        'php', 'phtml', 'php3', 'php4', 'php5', 'phar', 'sh', 'bash', 'exe', 'bat', 'cmd', 'com', 'msi', 'htaccess',
    ];

    /**
     * @return array{
     *     main_library: string,
     *     title: string|null,
     *     storage_dir: string,
     *     archive_path: string|null,
     *     original_name: string,
     *     size: int,
     *     metadata: array<string, mixed>,
     * }
     */
    public static function extract(UploadedFile $file): array
    {
        $realPath = $file->getRealPath();

        if ($realPath === false) {
            throw self::invalid(__('Invalid H5P package.'));
        }

        $zip = new ZipArchive;

        if ($zip->open($realPath) !== true) {
            throw self::invalid(__('The file is not a valid H5P package.'));
        }

        try {
            $names = PackageFiles::names($zip)
                ?? throw self::invalid(__('The H5P package contains unsafe file paths or is too large.'));

            $h5pJsonRaw = $zip->getFromName('h5p.json');

            if (! is_string($h5pJsonRaw)) {
                throw self::invalid(__('This archive is missing h5p.json.'));
            }

            $meta = json_decode($h5pJsonRaw, true);

            if (! is_array($meta) || empty($meta['mainLibrary']) || ! is_string($meta['mainLibrary'])) {
                throw self::invalid(__('The h5p.json manifest is invalid.'));
            }

            foreach ($names as $name) {
                if (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::BLOCKED_EXTENSIONS, true)) {
                    throw self::invalid(__('The H5P package contains unsupported executable files.'));
                }
            }

            if (! in_array('content/content.json', $names, true)) {
                throw self::invalid(__('This archive is missing content/content.json.'));
            }

            $uuid = Str::uuid()->toString();
            $storageDir = 'h5p/packages/'.$uuid;
            $disk = Storage::disk('local');

            foreach ($names as $name) {
                $stream = PackageFiles::allowed($name, PackageFiles::SANDBOX) ? $zip->getStream($name) : false;

                if ($stream !== false) {
                    $disk->put($storageDir.'/'.$name, $stream);
                    fclose($stream);
                }
            }

            $archivePath = null;

            // With the shared libraries it can be edited in Studio, and runs without a sandbox.
            if (! (new ContentWriter(LibraryStore::shared()))->adopt($storageDir)) {
                $missing = self::missingLibraries($disk->path($storageDir), $meta);

                if ($missing !== []) {
                    $disk->deleteDirectory($storageDir);

                    throw self::invalid(__('This package needs H5P libraries that are not installed: :names. Ask the administrator to install them in Add-ons › H5P.', [
                        'names' => implode(', ', array_slice($missing, 0, 5)),
                    ]));
                }

                $archivePath = 'h5p/archives/'.$uuid.'.h5p';
                $disk->putFileAs('h5p/archives', $file, $uuid.'.h5p');
            }

            $authors = [];

            if (isset($meta['authors']) && is_array($meta['authors'])) {
                foreach ($meta['authors'] as $author) {
                    if (is_array($author) && isset($author['name']) && is_string($author['name'])) {
                        $authors[] = trim($author['name']);
                    }
                }
            }

            return [
                'main_library' => $meta['mainLibrary'],
                'title' => isset($meta['title']) && is_string($meta['title']) ? trim($meta['title']) : null,
                'storage_dir' => $storageDir,
                'archive_path' => $archivePath,
                'original_name' => Uploads::cleanName($file->getClientOriginalName()),
                'size' => array_sum(array_map(fn (string $path): int => $disk->size($path), $disk->allFiles($storageDir))) + ($archivePath === null ? 0 : (int) $file->getSize()),
                'metadata' => [
                    'engine' => $archivePath === null ? ContentWriter::ENGINE : 'package',
                    'language' => isset($meta['language']) && is_string($meta['language']) ? $meta['language'] : 'id',
                    'mainLibrary' => $meta['mainLibrary'],
                    'license' => isset($meta['license']) && is_string($meta['license']) ? $meta['license'] : null,
                    'authors' => array_values(array_filter($authors)),
                ],
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * Libraries a package needs but does not bring itself.
     *
     * @param  array<array-key, mixed>  $manifest
     * @return list<string>
     */
    private static function missingLibraries(string $directory, array $manifest): array
    {
        $dependencies = LibraryStore::dependencies($manifest['preloadedDependencies'] ?? null);

        if (! in_array($manifest['mainLibrary'], array_column($dependencies, 'machineName'), true)) {
            return [(string) $manifest['mainLibrary']];
        }

        return (new LibraryStore($directory))->loadOrder($dependencies)['missing'];
    }

    private static function invalid(string $message): ValidationException
    {
        return ValidationException::withMessages(['h5p_file' => $message]);
    }
}
