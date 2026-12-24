<?php

namespace App\Addons\H5p\Library;

/**
 * Connects the official H5P PHP library to Falcon's library store.
 */
final class Framework implements \H5PFrameworkInterface
{
    use UnusedFrameworkMethods;

    /** @var array{error: list<string>, info: list<string>} */
    private array $messages = ['error' => [], 'info' => []];

    public function __construct(private readonly LibraryStore $store) {}

    public static function core(LibraryStore $store): \H5PCore
    {
        // The official code looks for libraries in a "libraries" directory of this path.
        return new \H5PCore(new self($store), new FileStorage(dirname($store->root())), '/h5p-aset', 'id');
    }

    /**
     * @return array{name: string, version: string, h5pVersion: string}
     */
    public function getPlatformInfo()
    {
        return ['name' => 'Custom', 'version' => '1.0', 'h5pVersion' => '1.0'];
    }

    public function setErrorMessage($message, $code = null): void
    {
        $this->messages['error'][] = (string) $message;
    }

    public function setInfoMessage($message): void
    {
        $this->messages['info'][] = (string) $message;
    }

    /**
     * @return list<string>
     */
    public function getMessages($type)
    {
        $type = $type === 'error' ? 'error' : 'info';
        $messages = $this->messages[$type];
        $this->messages[$type] = [];

        return $messages;
    }

    /**
     * @param  array<string, string>  $replacements
     */
    public function t($message, $replacements = []): string
    {
        return strtr($message, array_map(fn (mixed $value): string => e((string) $value), $replacements));
    }

    public function getLibraryFileUrl($libraryFolderName, $fileName): string
    {
        return "/h5p-aset/libraries/{$libraryFolderName}/{$fileName}";
    }

    /**
     * Libraries that join in when a text asks for them, such as math formulas.
     *
     * @return list<array<string, mixed>>
     */
    public function loadAddons()
    {
        $addons = [];

        foreach ($this->store->all() as $library) {
            if ($library['addTo'] !== null && $library['addTo'] !== []) {
                $addons[$library['machineName']] = [
                    ...$this->describe($library),
                    'addTo' => json_encode($library['addTo']),
                ];
            }
        }

        return array_values($addons);
    }

    public function getWhitelist($isLibrary, $defaultContentWhitelist, $defaultLibraryWhitelist): string
    {
        return implode(' ', $isLibrary ? PackageFiles::LIBRARY : PackageFiles::CONTENT);
    }

    /**
     * @return array<string, mixed>|false
     */
    public function loadLibrary($machineName, $majorVersion, $minorVersion)
    {
        $library = $this->store->find($machineName, (int) $majorVersion, (int) $minorVersion);

        return $library === null ? false : $this->describe($library);
    }

    public function loadLibrarySemantics($machineName, $majorVersion, $minorVersion): ?string
    {
        $library = $this->store->find($machineName, (int) $majorVersion, (int) $minorVersion);
        $file = $library === null ? null : $this->store->root()."/{$library['folder']}/semantics.json";

        return $file !== null && is_file($file)
            ? (string) preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($file))
            : null;
    }

    public function alterLibrarySemantics(&$semantics, $machineName, $majorVersion, $minorVersion): void {}

    public function getOption($name, $default = null): mixed
    {
        // Falcon keeps the answers itself, so types that need an LRS may be used.
        return $name === 'enable_lrs_content_types' ? true : $default;
    }

    public function hasPermission($permission, $id = null): bool
    {
        return false;
    }

    public function mayUpdateLibraries(): bool
    {
        return false;
    }

    public function isContentSlugAvailable($slug): bool
    {
        return true;
    }

    /**
     * A library the way the official code expects it from a database.
     *
     * @param  array{machineName: string, title: string, majorVersion: int, minorVersion: int, patchVersion: int, runnable: bool, folder: string, preloadedJs: list<string>, preloadedCss: list<string>, preloadedDependencies: list<array{machineName: string, majorVersion: int, minorVersion: int}>, dynamicDependencies: list<array{machineName: string, majorVersion: int, minorVersion: int}>, editorDependencies: list<array{machineName: string, majorVersion: int, minorVersion: int}>, icon: bool}  $library
     * @return array<string, mixed>
     */
    private function describe(array $library): array
    {
        return [
            'libraryId' => LibraryStore::name($library['machineName'], $library['majorVersion'], $library['minorVersion']),
            'machineName' => $library['machineName'],
            'title' => $library['title'],
            'majorVersion' => $library['majorVersion'],
            'minorVersion' => $library['minorVersion'],
            'patchVersion' => $library['patchVersion'],
            'patchVersionInFolderName' => false,
            'runnable' => $library['runnable'],
            'preloadedJs' => implode(',', $library['preloadedJs']),
            'preloadedCss' => implode(',', $library['preloadedCss']),
            'preloadedDependencies' => $library['preloadedDependencies'],
            'dynamicDependencies' => $library['dynamicDependencies'],
            'editorDependencies' => $library['editorDependencies'],
            'hasIcon' => $library['icon'],
        ];
    }
}
