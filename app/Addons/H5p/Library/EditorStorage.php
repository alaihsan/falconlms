<?php

namespace App\Addons\H5p\Library;

/**
 * What the official editor asks about installed libraries.
 */
final class EditorStorage implements \H5peditorStorage
{
    public function __construct(private readonly LibraryStore $store) {}

    public function getLanguage($machineName, $majorVersion, $minorVersion, $language): string|false
    {
        $library = $this->store->find($machineName, (int) $majorVersion, (int) $minorVersion);

        if ($library === null || preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/i', (string) $language) !== 1) {
            return false;
        }

        $folder = $this->store->root().'/'.$library['folder'];
        $file = "{$folder}/language/{$language}.json";

        if (is_file($file)) {
            return (string) preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($file));
        }

        return $language === 'id' ? IndonesianTexts::language($folder) : false;
    }

    /**
     * @return list<string>
     */
    public function getAvailableLanguages($machineName, $majorVersion, $minorVersion): array
    {
        $library = $this->store->find($machineName, (int) $majorVersion, (int) $minorVersion);

        if ($library === null) {
            return [];
        }

        $languages = ['en', 'id'];

        foreach (glob($this->store->root()."/{$library['folder']}/language/*.json") ?: [] as $file) {
            $code = basename($file, '.json');

            if (! str_starts_with($code, '.')) {
                $languages[] = $code;
            }
        }

        return array_values(array_unique($languages));
    }

    /**
     * @param  list<object{name: string, majorVersion: int, minorVersion: int}>|null  $libraries
     * @return list<object>
     */
    public function getLibraries($libraries = null): array
    {
        if ($libraries !== null) {
            $found = [];

            foreach ($libraries as $wanted) {
                $library = $this->store->find($wanted->name, (int) $wanted->majorVersion, (int) $wanted->minorVersion);

                if ($library !== null) {
                    $found[] = $this->describe($library, false);
                }
            }

            return $found;
        }

        $all = [];

        foreach ($this->store->all() as $library) {
            if ($library['runnable']) {
                $latest = $this->store->latest($library['machineName']);
                $all[] = $this->describe($library, $latest !== null && $latest['folder'] !== $library['folder']);
            }
        }

        return $all;
    }

    public function keepFile($fileId): void {}

    public function alterLibraryFiles(&$files, $libraries): void {}

    public static function saveFileTemporarily($data, $move_file): false
    {
        return false;
    }

    public static function markFileForCleanup($file, $content_id): void {}

    public static function removeTemporarilySavedFiles($filePath): void {}

    /**
     * @param  array{machineName: string, title: string, majorVersion: int, minorVersion: int, runnable: bool, folder: string}  $library
     */
    private function describe(array $library, bool $old): object
    {
        $settings = json_decode((string) file_get_contents($this->store->root()."/{$library['folder']}/library.json"));

        return (object) array_filter([
            'uberName' => LibraryStore::name($library['machineName'], $library['majorVersion'], $library['minorVersion']),
            'name' => $library['machineName'],
            'title' => $library['title'],
            'majorVersion' => $library['majorVersion'],
            'minorVersion' => $library['minorVersion'],
            'runnable' => $library['runnable'] ? 1 : 0,
            'restricted' => false,
            'metadataSettings' => $settings->metadataSettings ?? null,
            'isOld' => $old ?: null,
        ], fn (mixed $value): bool => $value !== null);
    }
}
