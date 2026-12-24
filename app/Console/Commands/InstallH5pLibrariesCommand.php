<?php

namespace App\Console\Commands;

use App\Addons\H5p\Library\ContentTypes;
use App\Addons\H5p\Library\HubClient;
use App\Addons\H5p\Library\LibraryInstaller;
use App\Addons\H5p\Library\LibraryStore;
use App\Jobs\InstallH5pLibraries;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

#[Signature('falcon:h5p-libraries {files?* : Paket .h5p di server ini; kosongkan untuk mengunduh semua jenis resmi dari H5P Hub}')]
#[Description('Pasang atau perbarui pustaka jenis konten H5P')]
class InstallH5pLibrariesCommand extends Command
{
    public function handle(HubClient $hub): int
    {
        $store = LibraryStore::shared();
        $installer = new LibraryInstaller($store);
        /** @var list<string> $files */
        $files = $this->argument('files');
        $failed = 0;

        try {
            $sources = $files !== [] ? $files : InstallH5pLibraries::outdated($hub, $store);
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($sources as $source) {
            $this->components->task(
                $files !== [] ? basename($source) : ContentTypes::title($source),
                function () use ($files, $source, $hub, $installer, &$failed): bool {
                    try {
                        $path = $files !== [] ? $source : $hub->download($source);

                        try {
                            $installer->install($path);
                        } finally {
                            if ($files === []) {
                                File::delete($path);
                            }
                        }

                        return true;
                    } catch (Throwable $exception) {
                        $this->components->warn($exception->getMessage());
                        $failed++;

                        return false;
                    }
                },
            );
        }

        $ready = count(array_filter(ContentTypes::catalog($store), fn (array $type): bool => $type['library'] !== null));
        $this->components->info("{$ready} jenis konten H5P siap dipakai.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
