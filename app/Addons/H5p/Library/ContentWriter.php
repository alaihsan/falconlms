<?php

namespace App\Addons\H5p\Library;

use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Turns the result of the editor (or an uploaded package) into content that
 * is played with the shared libraries. All parameters pass through H5P's own
 * validator, which removes everything the content type does not define.
 *
 * @phpstan-type PackageMeta array{main_library: string, title: string|null, storage_dir: string, archive_path: string|null, original_name: string, size: int, metadata: array<string, mixed>}
 */
final class ContentWriter
{
    /** Marks packages that use the shared libraries instead of their own. */
    public const string ENGINE = 'library';

    private const int MAX_DEPTH = 60;

    public function __construct(private readonly LibraryStore $store) {}

    /**
     * Save what a teacher made in the editor.
     *
     * @param  array{library: string, params: string}  $content
     * @return PackageMeta
     */
    public function fromEditor(string $title, array $content, User $author, ?Item $item = null): array
    {
        $decoded = json_decode($content['params']);
        $library = LibraryStore::parse($content['library']);

        if (! $decoded instanceof stdClass || ! ($decoded->params ?? null) instanceof stdClass || $library === null) {
            throw $this->invalid('Isi konten H5P belum lengkap.');
        }

        $installed = $this->store->resolve($library);

        if ($installed === null || ! $installed['runnable']) {
            throw $this->invalid('Jenis konten ini belum terpasang di server.');
        }

        $filtered = $this->filter($library, $decoded->params);

        if ($filtered['errors'] !== []) {
            throw $this->invalid('Konten tidak dapat disimpan: '.$filtered['errors'][0]);
        }

        $metadata = $this->metadata($decoded->metadata ?? null, $title, $author);
        $directory = 'h5p/packages/'.Str::uuid();

        try {
            $this->copyFiles($filtered['params'], $directory, $author, $item);
            $size = $this->write($directory, $library, $filtered, $metadata);
        } catch (\Throwable $exception) {
            Storage::disk('local')->deleteDirectory($directory);

            throw $exception;
        }

        return [
            'main_library' => $library['machineName'],
            'title' => $title,
            'storage_dir' => $directory,
            // The .h5p file is made when somebody downloads it.
            'archive_path' => null,
            'original_name' => (Str::slug($title) ?: 'aktivitas-h5p').'.h5p',
            'size' => $size,
            'metadata' => [
                'engine' => self::ENGINE,
                'language' => 'id',
                'license' => is_string($metadata['license'] ?? null) ? $metadata['license'] : 'U',
                'authors' => $metadata['authors'],
            ],
        ];
    }

    /**
     * Switch an extracted package to the shared libraries when all of them
     * are installed. Returns false when it must keep using its own.
     */
    public function adopt(string $directory): bool
    {
        $disk = Storage::disk('local');
        $manifest = json_decode((string) $disk->get($directory.'/h5p.json'), true);
        $params = json_decode((string) $disk->get($directory.'/content/content.json'));

        if (! is_array($manifest) || ! $params instanceof stdClass) {
            return false;
        }

        $library = null;

        foreach (LibraryStore::dependencies($manifest['preloadedDependencies'] ?? null) as $dependency) {
            if ($dependency['machineName'] === ($manifest['mainLibrary'] ?? null)) {
                $library = $dependency;
            }
        }

        if ($library === null || $this->store->resolve($library) === null) {
            return false;
        }

        // Web pages inside the content may only be opened in the sandbox.
        foreach ($disk->allFiles($directory.'/content') as $file) {
            if (! PackageFiles::allowed($file, PackageFiles::CONTENT)) {
                return false;
            }
        }

        $filtered = $this->filter($library, $params);

        if ($filtered['errors'] !== []) {
            return false;
        }

        foreach ($disk->directories($directory) as $child) {
            if (basename($child) !== 'content') {
                $disk->deleteDirectory($child);
            }
        }

        $disk->delete(array_values(array_diff($disk->files($directory), [$directory.'/h5p.json'])));

        $this->write($directory, $library, $filtered, array_diff_key($manifest, array_flip([
            'mainLibrary', 'preloadedDependencies', 'dynamicDependencies', 'editorDependencies', 'embedTypes',
        ])));

        return true;
    }

    /**
     * Run H5P's validator on the parameters of a content type.
     *
     * @param  array{machineName: string, majorVersion: int, minorVersion: int}  $library
     * @return array{params: stdClass, dependencies: array<string, list<array{machineName: string, majorVersion: int, minorVersion: int}>>, errors: list<string>}
     */
    public function filter(array $library, stdClass $params): array
    {
        self::forgetDraftMarks($params);
        $core = Framework::core($this->store);
        /** @var array<string, mixed> $content */
        $content = [
            'id' => null,
            'slug' => '',
            'title' => '',
            'library' => $library,
            'params' => json_encode($params, JSON_THROW_ON_ERROR),
        ];
        /** @var mixed $result the JSON of the parameters (the official annotation says something else) */
        $result = $core->filterParameters($content);
        $filtered = is_string($result) ? json_decode($result) : null;
        /** @var list<string> $errors */
        $errors = array_map(fn (string $error): string => html_entity_decode(strip_tags($error), ENT_QUOTES), $core->h5pF->getMessages('error'));

        if (! $filtered instanceof stdClass) {
            $errors[] = 'isi konten tidak terbaca.';
            $filtered = new stdClass;
        }

        /** @var list<array{weight: int, type: string, library: array<string, mixed>}> $byWeight */
        $byWeight = array_values((array) data_get($content, 'dependencies', []));
        usort($byWeight, fn (array $a, array $b): int => $a['weight'] <=> $b['weight']);
        $dependencies = ['preloaded' => [], 'dynamic' => [], 'editor' => []];

        foreach ($byWeight as $dependency) {
            $dependencies[$dependency['type']][] = [
                'machineName' => (string) $dependency['library']['machineName'],
                'majorVersion' => (int) $dependency['library']['majorVersion'],
                'minorVersion' => (int) $dependency['library']['minorVersion'],
            ];
        }

        return ['params' => $filtered, 'dependencies' => $dependencies, 'errors' => $errors];
    }

    /**
     * @param  array{machineName: string, majorVersion: int, minorVersion: int}  $library
     * @param  array{params: stdClass, dependencies: array<string, list<array{machineName: string, majorVersion: int, minorVersion: int}>>}  $filtered
     * @param  array<array-key, mixed>  $metadata
     */
    private function write(string $directory, array $library, array $filtered, array $metadata): int
    {
        $disk = Storage::disk('local');
        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        $disk->put($directory.'/content/content.json', json_encode($filtered['params'], $flags));
        $disk->put($directory.'/h5p.json', json_encode([
            ...$metadata,
            'mainLibrary' => $library['machineName'],
            'embedTypes' => ['iframe'],
            'preloadedDependencies' => $filtered['dependencies']['preloaded'],
            'dynamicDependencies' => $filtered['dependencies']['dynamic'],
            'editorDependencies' => $filtered['dependencies']['editor'],
        ], $flags));

        return array_sum(array_map(fn (string $file): int => $disk->size($file), $disk->allFiles($directory)));
    }

    /**
     * @return array<string, mixed>
     */
    private function metadata(mixed $raw, string $title, User $author): array
    {
        $core = Framework::core($this->store);
        $validator = new \H5PContentValidator($core->h5pF, $core);
        $clean = $raw instanceof stdClass ? $validator->validateMetadata((array) $raw) : [];
        /** @var array<string, mixed> $clean */
        $clean = json_decode(json_encode($clean, JSON_THROW_ON_ERROR), true);
        unset($clean['title'], $clean['a11yTitle'], $clean['extraTitle'], $clean['contentType']);
        $authors = is_array($clean['authors'] ?? null) ? array_values($clean['authors']) : [];

        return [
            ...array_filter($clean, fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []),
            'title' => $title,
            'language' => 'id',
            'license' => $clean['license'] ?? 'U',
            'authors' => $authors === [] ? [['name' => $author->name, 'role' => 'Author']] : $authors,
        ];
    }

    /**
     * Copy every file the parameters point to into the new package.
     */
    private function copyFiles(mixed $value, string $directory, User $author, ?Item $item, int $depth = 0): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw $this->invalid('Susunan konten H5P terlalu dalam.');
        }

        if ($value instanceof stdClass && is_string($value->path ?? null)) {
            $value->path = $this->copyFile(html_entity_decode($value->path, ENT_QUOTES), $directory, $author, $item);
        }

        if (is_array($value) || $value instanceof stdClass) {
            foreach ((array) $value as $child) {
                $this->copyFiles($child, $directory, $author, $item, $depth + 1);
            }
        }
    }

    private function copyFile(string $path, string $directory, User $author, ?Item $item): string
    {
        if ($path === '' || preg_match('#^(https?:)?//#i', $path) === 1) {
            return $path;
        }

        $disk = Storage::disk('local');
        $source = null;

        if (preg_match('#^\.\./(\d+)/(.+)$#', $path, $match) === 1) {
            // Copied and pasted from another H5P content.
            $other = Item::query()->find((int) $match[1]);
            $path = $match[2];

            if ($other !== null && Gate::forUser($author)->allows('update', $other)) {
                $source = $other->h5pPackage === null ? null : $other->h5pPackage->storage_dir.'/content/'.$path;
            }
        } elseif (PackageFiles::isSafePath($path)) {
            // Uploads get a random name, so they never hide a file of the item itself.
            $draft = self::draftDirectory($author).'/'.$path;
            $source = $disk->exists($draft) || $item?->h5pPackage === null
                ? $draft
                : $item->h5pPackage->storage_dir.'/content/'.$path;
        }

        if ($source === null || ! PackageFiles::isSafePath($path) || ! PackageFiles::allowed($path, PackageFiles::CONTENT)
            || ! $disk->exists($source)) {
            throw $this->invalid('Salah satu berkas media tidak ditemukan. Unggah ulang berkas itu lalu simpan lagi.');
        }

        if (! $disk->exists("{$directory}/content/{$path}")) {
            $disk->copy($source, "{$directory}/content/{$path}");
        }

        return $path;
    }

    /**
     * The editor marks new files with "#tmp". H5P does not remove it everywhere,
     * and its player cannot find files that still have it.
     */
    private static function forgetDraftMarks(mixed $value): void
    {
        if ($value instanceof stdClass && is_string($value->path ?? null)) {
            $value->path = (string) preg_replace('/(#tmp)+$/', '', $value->path);
        }

        if (is_array($value) || $value instanceof stdClass) {
            foreach ((array) $value as $child) {
                self::forgetDraftMarks($child);
            }
        }
    }

    /**
     * Files uploaded in the editor wait here until the content is saved.
     */
    public static function draftDirectory(User $user): string
    {
        return 'h5p/drafts/'.$user->id;
    }

    private function invalid(string $message): ValidationException
    {
        return ValidationException::withMessages(['h5p_content' => $message]);
    }
}
