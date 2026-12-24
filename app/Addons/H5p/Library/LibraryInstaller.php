<?php

namespace App\Addons\H5p\Library;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * Copies the libraries inside an .h5p file to the shared store.
 *
 * Libraries are programs that run in the browser of everyone who opens the
 * content, so only administrators (or the server's console) may call this.
 */
final class LibraryInstaller
{
    public function __construct(private readonly LibraryStore $store) {}

    /**
     * @return int how many libraries were new or newer
     */
    public function install(string $path): int
    {
        return (int) Cache::lock('h5p:libraries', 120)->block(60, fn (): int => $this->extract($path));
    }

    private function extract(string $path): int
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Berkas ini bukan paket H5P yang valid.');
        }

        try {
            $names = PackageFiles::names($zip)
                ?? throw new RuntimeException('Paket H5P ini berisi jalur berkas yang tidak aman atau terlalu besar.');
            $byFolder = [];

            foreach ($names as $name) {
                [$folder, $file] = array_pad(explode('/', $name, 2), 2, null);

                if ($file !== null && $folder !== 'content') {
                    $byFolder[$folder][] = $file;
                }
            }

            $installed = 0;

            foreach ($byFolder as $folder => $files) {
                $json = in_array('library.json', $files, true) ? $zip->getFromName($folder.'/library.json') : false;
                $library = is_string($json) ? LibraryStore::read($json, (string) $folder) : null;

                if ($library !== null && $this->isNewer($library)) {
                    $this->copy($zip, (string) $folder, $files, $library);
                    $installed++;
                }
            }

            if ($byFolder === []) {
                throw new RuntimeException('Paket H5P ini tidak membawa pustaka.');
            }

            if ($installed > 0) {
                $this->store->refresh();
            }

            return $installed;
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  array{machineName: string, majorVersion: int, minorVersion: int, patchVersion: int}  $library
     */
    private function isNewer(array $library): bool
    {
        $current = $this->store->find($library['machineName'], $library['majorVersion'], $library['minorVersion']);

        return $current === null || $library['patchVersion'] > $current['patchVersion'];
    }

    /**
     * @param  list<string>  $files
     * @param  array{machineName: string, majorVersion: int, minorVersion: int}  $library
     */
    private function copy(ZipArchive $zip, string $folder, array $files, array $library): void
    {
        $target = $this->store->root()."/{$library['machineName']}-{$library['majorVersion']}.{$library['minorVersion']}";
        $temporary = $this->store->root().'/'.uniqid('.baru-', true);

        try {
            foreach ($files as $file) {
                if (! PackageFiles::allowed($file, PackageFiles::LIBRARY)) {
                    continue;
                }

                $stream = $zip->getStream($folder.'/'.$file);

                if ($stream === false) {
                    throw new RuntimeException('Paket H5P ini rusak.');
                }

                File::makeDirectory(dirname($temporary.'/'.$file), 0755, true, true);
                file_put_contents($temporary.'/'.$file, $stream);
                fclose($stream);
            }

            // Replaced in one step, so nobody opens a half-copied library.
            $old = $temporary.'-lama';

            if (is_dir($target)) {
                File::moveDirectory($target, $old);
            }

            File::moveDirectory($temporary, $target);
            File::deleteDirectory($old);
        } finally {
            File::deleteDirectory($temporary);
        }
    }
}
