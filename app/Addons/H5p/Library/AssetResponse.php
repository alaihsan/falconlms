<?php

namespace App\Addons\H5p\Library;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sends one file of a library or a content, if it is inside the directory and of an allowed type.
 */
final class AssetResponse
{
    /** @var array<string, string> */
    private const array MIME_TYPES = [
        'json' => 'application/json; charset=UTF-8',
        'js' => 'text/javascript; charset=UTF-8',
        'mjs' => 'text/javascript; charset=UTF-8',
        'css' => 'text/css; charset=UTF-8',
        'html' => 'text/html; charset=UTF-8',
        'htm' => 'text/html; charset=UTF-8',
        'xml' => 'text/xml; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'bmp' => 'image/bmp',
        'webp' => 'image/webp',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'ogv' => 'video/ogg',
        'mp3' => 'audio/mpeg',
        'm4a' => 'audio/mp4',
        'wav' => 'audio/wav',
        'ogg' => 'audio/ogg',
        'vtt' => 'text/vtt; charset=UTF-8',
        'webvtt' => 'text/vtt; charset=UTF-8',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
        'eot' => 'application/vnd.ms-fontobject',
        'gltf' => 'model/gltf+json',
        'glb' => 'model/gltf-binary',
        'wasm' => 'application/wasm',
        'pdf' => 'application/pdf',
    ];

    /**
     * @param  list<string>  $extensions
     */
    public static function make(string $root, string $path, array $extensions, string $cacheControl): BinaryFileResponse
    {
        abort_unless(PackageFiles::isSafePath($path) && PackageFiles::allowed($path, $extensions), 404);

        $base = realpath($root);
        $file = realpath($root.'/'.$path);

        abort_if($base === false || $file === false || ! is_file($file) || ! str_starts_with($file, $base.DIRECTORY_SEPARATOR), 404);

        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $headers = [
            'Content-Type' => self::MIME_TYPES[$extension] ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $cacheControl,
        ];

        // Drawings and documents can contain scripts when they are opened on their own.
        if (! in_array($extension, ['js', 'mjs', 'css', 'html', 'htm'], true)) {
            $headers['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox";
        }

        $response = response()->file($file, $headers);
        $response->isNotModified(request());

        return $response;
    }
}
