<?php

namespace App\Addons\H5p\Library;

use App\Addons\H5p\H5pStudioBuilder;
use App\Models\H5pPackage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use stdClass;
use ZipArchive;

/**
 * Makes a complete .h5p file, with all libraries inside, that also opens in
 * other H5P applications.
 */
final class PackageExporter
{
    public function __construct(private readonly LibraryStore $store) {}

    public function canExport(H5pPackage $package): bool
    {
        if ($package->archive_path !== null && ! H5pStudioBuilder::isStudio($package)) {
            return true;
        }

        if (H5pStudioBuilder::isStudio($package)) {
            return H5pStudioBuilder::standard($package, $this->store) !== null;
        }

        return PlayerPage::usesSharedLibraries($package);
    }

    /**
     * @return string path of a temporary file, to be deleted after sending
     */
    public function export(H5pPackage $package): string
    {
        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $files = [];

        if (H5pStudioBuilder::isStudio($package)) {
            [$library, $params] = H5pStudioBuilder::standard($package, $this->store)
                ?? throw new RuntimeException('The libraries of this activity are not installed.');
            $filtered = (new ContentWriter($this->store))->filter($library, $params);
            $content = $filtered['params'];
            $manifest = [
                'title' => $package->title ?? 'H5P',
                'language' => 'id',
                'mainLibrary' => $library['machineName'],
                'embedTypes' => ['iframe'],
                'license' => 'U',
                'authors' => $package->metadata['authors'] ?? [],
                'preloadedDependencies' => $filtered['dependencies']['preloaded'],
                'dynamicDependencies' => $filtered['dependencies']['dynamic'],
                'editorDependencies' => $filtered['dependencies']['editor'],
            ];
        } else {
            $directory = Storage::disk('local')->path($package->storage_dir);
            $manifest = json_decode((string) file_get_contents($directory.'/h5p.json'), true, flags: JSON_THROW_ON_ERROR);
            $content = json_decode((string) file_get_contents($directory.'/content/content.json'), flags: JSON_THROW_ON_ERROR);

            foreach (Storage::disk('local')->allFiles($package->storage_dir.'/content') as $file) {
                $name = substr($file, strlen($package->storage_dir) + 1);

                if ($name !== 'content/content.json') {
                    $files[$name] = Storage::disk('local')->path($file);
                }
            }
        }

        foreach ($this->withDependencies([
            ...LibraryStore::dependencies($manifest['preloadedDependencies'] ?? null),
            ...LibraryStore::dependencies($manifest['dynamicDependencies'] ?? null),
            ...LibraryStore::dependencies($manifest['editorDependencies'] ?? null),
        ]) as $folder) {
            foreach (File::allFiles($this->store->root().'/'.$folder) as $file) {
                $files[$folder.'/'.str_replace('\\', '/', $file->getRelativePathname())] = $file->getPathname();
            }
        }

        // The format lists these only in the libraries themselves.
        unset($manifest['editorDependencies']);

        File::makeDirectory(Storage::disk('local')->path('h5p/tmp'), 0755, true, true);
        $target = Storage::disk('local')->path('h5p/tmp/'.Str::uuid().'.h5p');
        $zip = new ZipArchive;

        if ($zip->open($target, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('The .h5p file cannot be written.');
        }

        $zip->addFromString('h5p.json', json_encode($manifest, $flags));
        $zip->addFromString('content/content.json', json_encode($content ?? new stdClass, $flags));

        foreach ($files as $name => $path) {
            $zip->addFile($path, $name);
        }

        if (! $zip->close()) {
            throw new RuntimeException('The .h5p file cannot be written.');
        }

        return $target;
    }

    /**
     * The directories of these libraries and everything they need.
     *
     * @param  list<array{machineName: string, majorVersion: int, minorVersion: int}>  $dependencies
     * @return list<string>
     */
    private function withDependencies(array $dependencies): array
    {
        $folders = [];

        while (($dependency = array_shift($dependencies)) !== null) {
            $library = $this->store->find($dependency['machineName'], $dependency['majorVersion'], $dependency['minorVersion']);

            if ($library !== null && ! isset($folders[$library['folder']])) {
                $folders[$library['folder']] = true;
                array_push($dependencies, ...$library['preloadedDependencies'], ...$library['dynamicDependencies'], ...$library['editorDependencies']);
            }
        }

        return array_map(strval(...), array_keys($folders));
    }
}
