<?php

namespace App\Addons\H5p\Library;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * The H5P libraries (the code of each content type) in one directory.
 *
 * Falcon has one shared store, filled by administrators only. The same class
 * also reads the libraries that came inside an uploaded package.
 *
 * @phpstan-type Dependency array{machineName: string, majorVersion: int, minorVersion: int}
 * @phpstan-type Library array{machineName: string, title: string, majorVersion: int, minorVersion: int, patchVersion: int, runnable: bool, folder: string, preloadedJs: list<string>, preloadedCss: list<string>, dropLibraryCss: list<string>, preloadedDependencies: list<Dependency>, dynamicDependencies: list<Dependency>, editorDependencies: list<Dependency>, addTo: mixed, icon: bool}
 */
final class LibraryStore
{
    public const string DIRECTORY = 'h5p/libraries';

    private const string INDEX = 'index.json';

    /** @var array<string, Library>|null */
    private ?array $libraries = null;

    public function __construct(private readonly string $root, private readonly bool $indexed = false) {}

    public static function shared(): self
    {
        return new self(Storage::disk('local')->path(self::DIRECTORY), indexed: true);
    }

    public function root(): string
    {
        return $this->root;
    }

    public static function name(string $machineName, int $major, int $minor): string
    {
        return "{$machineName} {$major}.{$minor}";
    }

    /**
     * @return Dependency|null
     */
    public static function parse(string $name): ?array
    {
        if (preg_match('/^([\w.\-]{1,255}) (\d{1,5})\.(\d{1,5})$/', $name, $match) !== 1) {
            return null;
        }

        return ['machineName' => $match[1], 'majorVersion' => (int) $match[2], 'minorVersion' => (int) $match[3]];
    }

    /**
     * All libraries, by "machineName major.minor".
     *
     * @return array<string, Library>
     */
    public function all(): array
    {
        if ($this->libraries !== null) {
            return $this->libraries;
        }

        $index = $this->root.'/'.self::INDEX;

        if ($this->indexed && is_file($index)) {
            $stored = json_decode((string) file_get_contents($index), true);

            if (is_array($stored)) {
                /** @var array<string, Library> $stored */
                return $this->libraries = $stored;
            }
        }

        return $this->libraries = $this->scan();
    }

    /**
     * Read the directory again after libraries were added.
     */
    public function refresh(): void
    {
        $this->libraries = $this->scan();

        if ($this->indexed) {
            File::makeDirectory($this->root, 0755, true, true);
            $temporary = $this->root.'/'.uniqid('.index-', true);
            File::put($temporary, json_encode($this->libraries, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            File::move($temporary, $this->root.'/'.self::INDEX);
        }
    }

    /**
     * @return Library|null
     */
    public function find(string $machineName, int $major, int $minor): ?array
    {
        return $this->all()[self::name($machineName, $major, $minor)] ?? null;
    }

    /**
     * @param  Dependency  $dependency
     * @return Library|null
     */
    public function resolve(array $dependency): ?array
    {
        return $this->find($dependency['machineName'], $dependency['majorVersion'], $dependency['minorVersion']);
    }

    /**
     * The newest installed version of a library.
     *
     * @return Library|null
     */
    public function latest(string $machineName): ?array
    {
        $latest = null;

        foreach ($this->all() as $library) {
            if ($library['machineName'] === $machineName
                && ($latest === null || version_compare(self::version($library), self::version($latest), '>'))) {
                $latest = $library;
            }
        }

        return $latest;
    }

    /**
     * @param  Library  $library
     */
    public static function version(array $library): string
    {
        return "{$library['majorVersion']}.{$library['minorVersion']}.{$library['patchVersion']}";
    }

    /**
     * The libraries to load on a page, in the right order, and the ones that are missing.
     *
     * @param  list<Dependency>  $dependencies
     * @return array{libraries: list<Library>, missing: list<string>}
     */
    public function loadOrder(array $dependencies): array
    {
        $ordered = [];
        $missing = [];
        $visited = [];

        $visit = function (array $dependency) use (&$visit, &$ordered, &$missing, &$visited): void {
            $name = self::name($dependency['machineName'], $dependency['majorVersion'], $dependency['minorVersion']);

            if (isset($visited[$name])) {
                return;
            }

            $visited[$name] = true;
            $library = $this->all()[$name] ?? null;

            if ($library === null) {
                $missing[] = $name;

                return;
            }

            foreach ($library['preloadedDependencies'] as $child) {
                $visit($child);
            }

            $ordered[] = $library;
        };

        foreach ($dependencies as $dependency) {
            $visit($dependency);
        }

        return ['libraries' => $ordered, 'missing' => $missing];
    }

    /**
     * Turn a list from h5p.json or library.json into clean dependencies.
     *
     * @return list<Dependency>
     */
    public static function dependencies(mixed $raw): array
    {
        $dependencies = [];

        foreach (is_array($raw) ? $raw : [] as $entry) {
            if (is_array($entry) && is_string($entry['machineName'] ?? null)
                && is_numeric($entry['majorVersion'] ?? null) && is_numeric($entry['minorVersion'] ?? null)) {
                $dependencies[] = [
                    'machineName' => $entry['machineName'],
                    'majorVersion' => (int) $entry['majorVersion'],
                    'minorVersion' => (int) $entry['minorVersion'],
                ];
            }
        }

        return $dependencies;
    }

    /**
     * @return Library|null
     */
    public static function read(string $json, string $folder, bool $icon = false): ?array
    {
        $data = json_decode((string) preg_replace('/^\xEF\xBB\xBF/', '', $json), true);

        if (! is_array($data)
            || ! is_string($data['machineName'] ?? null)
            || preg_match('/^[\w][\w.\-]{0,254}$/', $data['machineName']) !== 1
            || str_contains($data['machineName'], '..')
            || ! is_numeric($data['majorVersion'] ?? null)
            || ! is_numeric($data['minorVersion'] ?? null)) {
            return null;
        }

        $paths = function (string $key) use ($data): array {
            $files = [];

            foreach (is_array($data[$key] ?? null) ? $data[$key] : [] as $file) {
                $path = is_array($file) ? ($file['path'] ?? null) : $file;

                if (is_string($path) && trim($path) !== '' && ! str_contains($path, '..')) {
                    $files[] = trim($path);
                }
            }

            return $files;
        };

        $dropped = [];

        foreach (is_array($data['dropLibraryCss'] ?? null) ? $data['dropLibraryCss'] : [] as $entry) {
            if (is_array($entry) && is_string($entry['machineName'] ?? null)) {
                $dropped[] = $entry['machineName'];
            }
        }

        return [
            'machineName' => $data['machineName'],
            'title' => is_string($data['title'] ?? null) ? $data['title'] : $data['machineName'],
            'majorVersion' => (int) $data['majorVersion'],
            'minorVersion' => (int) $data['minorVersion'],
            'patchVersion' => is_numeric($data['patchVersion'] ?? null) ? (int) $data['patchVersion'] : 0,
            'runnable' => (bool) ($data['runnable'] ?? false),
            'folder' => $folder,
            'preloadedJs' => $paths('preloadedJs'),
            'preloadedCss' => $paths('preloadedCss'),
            'dropLibraryCss' => $dropped,
            'preloadedDependencies' => self::dependencies($data['preloadedDependencies'] ?? null),
            'dynamicDependencies' => self::dependencies($data['dynamicDependencies'] ?? null),
            'editorDependencies' => self::dependencies($data['editorDependencies'] ?? null),
            'addTo' => $data['addTo'] ?? null,
            'icon' => $icon,
        ];
    }

    /**
     * @return array<string, Library>
     */
    private function scan(): array
    {
        $libraries = [];

        foreach (glob($this->root.'/*/library.json') ?: [] as $file) {
            $folder = basename(dirname($file));
            $library = self::read((string) file_get_contents($file), $folder, is_file(dirname($file).'/icon.svg'));

            if ($library !== null) {
                $libraries[self::name($library['machineName'], $library['majorVersion'], $library['minorVersion'])] = $library;
            }
        }

        ksort($libraries);

        return $libraries;
    }
}
