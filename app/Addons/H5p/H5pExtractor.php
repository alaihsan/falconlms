<?php

namespace App\Addons\H5p;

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
    private const int MAX_FILES = 2000;

    private const int MAX_UNCOMPRESSED_BYTES = 200 * 1024 * 1024;

    /** @var list<string> */
    private const array BLOCKED_EXTENSIONS = [
        'php', 'phtml', 'php3', 'php4', 'php5', 'phar', 'sh', 'bash', 'exe', 'bat', 'cmd', 'com', 'msi', 'htaccess',
    ];

    /**
     * @return array{
     *     main_library: string,
     *     title: string|null,
     *     storage_dir: string,
     *     archive_path: string,
     *     original_name: string,
     *     size: int,
     *     metadata: array<string, mixed>,
     * }
     */
    public static function extract(UploadedFile $file): array
    {
        $realPath = $file->getRealPath();

        if ($realPath === false) {
            throw ValidationException::withMessages(['h5p_file' => __('Invalid H5P package.')]);
        }

        $zip = new ZipArchive;

        if ($zip->open($realPath) !== true) {
            throw ValidationException::withMessages(['h5p_file' => __('The file is not a valid H5P package.')]);
        }

        try {
            if ($zip->numFiles === 0 || $zip->numFiles > self::MAX_FILES) {
                throw ValidationException::withMessages(['h5p_file' => __('Invalid H5P package.')]);
            }

            $h5pJsonRaw = $zip->getFromName('h5p.json');

            if (! is_string($h5pJsonRaw)) {
                throw ValidationException::withMessages(['h5p_file' => __('This archive is missing h5p.json.')]);
            }

            $meta = json_decode($h5pJsonRaw, true);

            if (! is_array($meta) || empty($meta['mainLibrary']) || ! is_string($meta['mainLibrary'])) {
                throw ValidationException::withMessages(['h5p_file' => __('The h5p.json manifest is invalid.')]);
            }

            $totalBytes = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);

                if ($stat === false) {
                    continue;
                }

                $entry = $stat['name'];

                // Reject zip-slip path traversal or Windows separators.
                if (
                    str_starts_with($entry, '/')
                    || str_contains($entry, '\\')
                    || str_contains($entry, '..')
                    || str_contains($entry, "\0")
                ) {
                    throw ValidationException::withMessages(['h5p_file' => __('The H5P package contains unsafe file paths.')]);
                }

                $totalBytes += (int) $stat['size'];

                if ($totalBytes > self::MAX_UNCOMPRESSED_BYTES) {
                    throw ValidationException::withMessages(['h5p_file' => __('The H5P package is too large when extracted.')]);
                }

                if (! str_ends_with($entry, '/')) {
                    $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                    $base = strtolower(basename($entry));

                    if ($base === '.htaccess' || in_array($ext, self::BLOCKED_EXTENSIONS, true)) {
                        throw ValidationException::withMessages(['h5p_file' => __('The H5P package contains unsupported executable files.')]);
                    }
                }
            }

            $uuid = Str::uuid()->toString();
            $storageDir = 'h5p/packages/'.$uuid;
            $archivePath = 'h5p/archives/'.$uuid.'.h5p';
            $disk = Storage::disk('local');
            $disk->makeDirectory($storageDir);

            $archiveStream = fopen($realPath, 'rb');

            if ($archiveStream !== false) {
                try {
                    $disk->put($archivePath, $archiveStream);
                } finally {
                    fclose($archiveStream);
                }
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->getNameIndex($i);

                if ($entry === false || str_ends_with($entry, '/')) {
                    continue;
                }

                $stream = $zip->getStream($entry);

                if ($stream === false) {
                    continue;
                }

                try {
                    $disk->put($storageDir.'/'.$entry, $stream);
                } finally {
                    fclose($stream);
                }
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
                'size' => (int) $file->getSize(),
                'metadata' => [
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
}
