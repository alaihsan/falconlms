<?php

namespace App\Addons\H5p\Library;

use ZipArchive;

/**
 * What may be inside an .h5p file, following the lists of H5P itself.
 */
final class PackageFiles
{
    public const array CONTENT = [
        'json', 'png', 'jpg', 'jpeg', 'gif', 'bmp', 'tif', 'tiff', 'webp', 'eot', 'ttf', 'woff', 'woff2', 'otf',
        'webm', 'mp4', 'ogv', 'ogg', 'mp3', 'm4a', 'wav', 'txt', 'pdf', 'rtf', 'doc', 'docx', 'xls', 'xlsx',
        'ppt', 'pptx', 'odt', 'ods', 'odp', 'csv', 'diff', 'patch', 'md', 'textile', 'vtt', 'webvtt', 'gltf', 'glb',
    ];

    public const array LIBRARY = [...self::CONTENT, 'js', 'css', 'svg', 'xml'];

    /** Pages are only played in the sandbox, never on Falcon's own origin. */
    public const array SANDBOX = [...self::LIBRARY, 'html', 'htm', 'swf', 'mjs', 'map', 'wasm'];

    private const int MAX_FILES = 10000;

    private const int MAX_BYTES = 500 * 1024 * 1024;

    /**
     * @param  list<string>  $extensions
     */
    public static function allowed(string $path, array $extensions): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $extensions, true);
    }

    public static function isSafePath(string $path): bool
    {
        return $path !== ''
            && ! str_starts_with($path, '/')
            && preg_match('#[\\\\\x00-\x1f:]#', $path) !== 1
            && ! in_array('..', explode('/', $path), true);
    }

    /**
     * The file names of an archive, or null when it is unsafe or too large.
     *
     * @return list<string>|null
     */
    public static function names(ZipArchive $zip): ?array
    {
        if ($zip->numFiles === 0 || $zip->numFiles > self::MAX_FILES) {
            return null;
        }

        $names = [];
        $bytes = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);

            if ($entry === false || ! self::isSafePath($entry['name'])) {
                return null;
            }

            $bytes += (int) $entry['size'];

            if ($bytes > self::MAX_BYTES) {
                return null;
            }

            if (! str_ends_with($entry['name'], '/')) {
                $names[] = $entry['name'];
            }
        }

        return $names;
    }
}
