<?php

namespace App\Http\Controllers\Addons;

use App\Addons\H5p\Library\AssetBundle;
use App\Addons\H5p\Library\AssetResponse;
use App\Addons\H5p\Library\ContentWriter;
use App\Addons\H5p\Library\EditorStorage;
use App\Addons\H5p\Library\Framework;
use App\Addons\H5p\Library\LibraryStore;
use App\Addons\H5p\Library\PackageFiles;
use App\Addons\H5p\Library\PlayerPage;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\User;
use App\Support\StorageQuota;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The official H5P editor, for teachers and administrators. It runs in an
 * iframe on the page where they make an activity.
 */
class H5pEditorController extends Controller
{
    private const string POLICY = "default-src 'self'; script-src 'self' https://www.youtube.com https://player.vimeo.com; "
        ."style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: http: https:; media-src 'self' data: blob: http: https:; "
        ."font-src 'self' data:; connect-src 'self' data: blob:; worker-src 'self' blob:; frame-src 'self' http: https:; "
        ."object-src 'none'; base-uri 'self'; form-action 'none'; frame-ancestors 'self'";

    /** @var array<string, array<string, string>> */
    private const array UPLOADS = [
        'image' => ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif'],
        'audio' => ['mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg'],
        'video' => ['mp4' => 'video/mp4', 'webm' => 'video/webm', 'ogv' => 'video/ogg'],
        'file' => ['vtt' => 'text/vtt', 'webvtt' => 'text/vtt', 'gltf' => 'model/gltf+json', 'glb' => 'model/gltf-binary', 'pdf' => 'application/pdf'],
    ];

    public function show(Request $request): Response
    {
        $this->ensureAuthor($request);
        $data = $request->validate([
            'library' => ['required_without:item', 'nullable', 'string', 'max:300'],
            'item' => ['nullable', 'integer'],
        ]);

        $store = LibraryStore::shared();
        $item = isset($data['item']) ? Item::query()->with('h5pPackage')->findOrFail((int) $data['item']) : null;
        $params = ['params' => (object) [], 'metadata' => (object) ['defaultLanguage' => 'id']];

        if ($item !== null) {
            Gate::authorize('update', $item);
            $package = $item->h5pPackage;
            abort_if($package === null || ! PlayerPage::usesSharedLibraries($package), 404);

            $disk = Storage::disk('local');
            /** @var array<string, mixed> $manifest */
            $manifest = json_decode((string) $disk->get($package->storage_dir.'/h5p.json'), true, flags: JSON_THROW_ON_ERROR);
            $dependency = collect(LibraryStore::dependencies($manifest['preloadedDependencies'] ?? null))
                ->firstWhere('machineName', $manifest['mainLibrary']);
            abort_if($dependency === null, 404);
            $params = [
                'params' => json_decode((string) $disk->get($package->storage_dir.'/content/content.json'), flags: JSON_THROW_ON_ERROR),
                'metadata' => (object) array_diff_key($manifest, array_flip([
                    'mainLibrary', 'language', 'embedTypes', 'preloadedDependencies', 'dynamicDependencies', 'editorDependencies',
                ])),
            ];
        } else {
            $dependency = LibraryStore::parse((string) $data['library']);
        }

        $library = $dependency === null ? null : $store->resolve($dependency);
        abort_if($library === null || ! $library['runnable'], 404);

        return response()->view('h5p.editor', [
            'data' => [
                'library' => LibraryStore::name($library['machineName'], $library['majorVersion'], $library['minorVersion']),
                'params' => $params,
                'integration' => $this->integration($item),
            ],
            'core' => PlayerPage::core(),
        ])->withHeaders([
            'Content-Security-Policy' => self::POLICY,
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ]);
    }

    /**
     * Without parameters: which types can be used. With parameters: the form
     * and the scripts of one library.
     */
    public function libraries(Request $request): JsonResponse
    {
        $this->ensureAuthor($request);
        $store = LibraryStore::shared();

        if ($request->isMethod('post')) {
            $wanted = [];

            foreach ((array) $request->input('libraries') as $name) {
                $library = is_string($name) ? LibraryStore::parse($name) : null;

                if ($library !== null) {
                    $wanted[] = (object) ['uberName' => $name, 'name' => $library['machineName'], 'majorVersion' => $library['majorVersion'], 'minorVersion' => $library['minorVersion']];
                }
            }

            return response()->json((new EditorStorage($store))->getLibraries($wanted));
        }

        $data = $request->validate([
            'machineName' => ['nullable', 'string', 'max:255'],
            'majorVersion' => ['required_with:machineName', 'integer'],
            'minorVersion' => ['required_with:machineName', 'integer'],
        ]);

        if (! isset($data['machineName'])) {
            return response()->json((new EditorStorage($store))->getLibraries());
        }

        abort_if($store->find($data['machineName'], (int) $data['majorVersion'], (int) $data['minorVersion']) === null, 404);

        return response()->json($this->editor($store)->getLibraryData(
            $data['machineName'],
            (int) $data['majorVersion'],
            (int) $data['minorVersion'],
            'id',
            '',
            '',
            'id',
        ));
    }

    public function translations(Request $request): JsonResponse
    {
        $this->ensureAuthor($request);
        $store = LibraryStore::shared();
        $storage = new EditorStorage($store);
        $translations = [];

        foreach ((array) $request->input('libraries') as $name) {
            $library = is_string($name) ? LibraryStore::parse($name) : null;
            $text = $library === null ? false : $storage->getLanguage(...[...array_values($library), $request->string('language')->toString()]);

            if ($text !== false) {
                $translations[$name] = $text;
            }
        }

        return response()->json(['success' => true, 'data' => (object) $translations]);
    }

    /**
     * Keep a picture, sound or video until the activity is saved.
     */
    public function upload(Request $request): JsonResponse
    {
        $this->ensureAuthor($request);
        /** @var User $user */
        $user = $request->user();
        $file = $request->file('file');
        $field = json_decode($request->string('field')->toString(), true);
        $type = is_array($field) && is_string($field['type'] ?? null) ? $field['type'] : '';

        if (! $file instanceof UploadedFile || ! $file->isValid() || ! isset(self::UPLOADS[$type])) {
            return $this->uploadError('Berkas gagal diunggah. Mungkin ukurannya terlalu besar.');
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $mime = self::UPLOADS[$type][$extension] ?? null;

        if ($mime === null) {
            return $this->uploadError('Jenis berkas ini tidak didukung. Gunakan: '.implode(', ', array_keys(self::UPLOADS[$type])).'.');
        }

        if ($file->getSize() > (int) config('falcon.uploads.max_kilobytes') * 1024) {
            return $this->uploadError('Berkas terlalu besar.');
        }

        $result = ['mime' => $mime];

        if ($type === 'image') {
            $size = @getimagesize((string) $file->getRealPath());

            if ($size === false) {
                return $this->uploadError('Berkas ini bukan gambar.');
            }

            [$result['width'], $result['height']] = $size;
        }

        StorageQuota::ensureRoomFor($user, [$file], 'file');
        $name = "{$type}s/".$type.'-'.Str::lower(Str::random(16)).'.'.$extension;
        $file->storeAs(ContentWriter::draftDirectory($user), $name, 'local');

        return response()->json([...$result, 'path' => $name.'#tmp']);
    }

    /**
     * A file that was uploaded in the editor but not saved yet.
     */
    public function draft(Request $request, string $path): BinaryFileResponse
    {
        $this->ensureAuthor($request);
        /** @var User $user */
        $user = $request->user();

        return AssetResponse::make(
            Storage::disk('local')->path(ContentWriter::draftDirectory($user)),
            $path,
            PackageFiles::CONTENT,
            'private, max-age=3600',
        );
    }

    private function ensureAuthor(Request $request): void
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->hasRole(Role::Student), 403);
    }

    private function uploadError(string $message): JsonResponse
    {
        return response()->json(['error' => $message]);
    }

    private function editor(LibraryStore $store): \H5peditor
    {
        // The last argument is only used by the official AJAX class, which Falcon does not use.
        // @phpstan-ignore argument.type
        return new \H5peditor(Framework::core($store), new EditorStorage($store), null);
    }

    /**
     * @return array<string, mixed>
     */
    private function integration(?Item $item): array
    {
        $core = Framework::core(LibraryStore::shared());
        $validator = new \H5PContentValidator($core->h5pF, $core);
        $coreFiles = PlayerPage::core();
        $editorRoot = base_path('vendor/h5p/h5p-editor');
        $editorFiles = fn (array $paths): array => array_map(fn (string $path): array => [
            'file' => $editorRoot.'/'.$path,
            'base' => '../editor/'.dirname($path),
        ], array_values($paths));
        // CKEditor finds its own files by the address of its script, so it stays separate.
        $scripts = array_filter(\H5peditor::$scripts, fn (string $path): bool => ! str_starts_with($path, 'ckeditor/'));

        return [
            'baseUrl' => url('/'),
            'url' => '/h5p-aset',
            'urlLibraries' => url('/h5p-aset/libraries'),
            'siteUrl' => url('/'),
            'postUserStatistics' => false,
            'saveFreq' => false,
            'ajax' => ['setFinished' => '', 'contentUserData' => ''],
            'l10n' => ['H5P' => PlayerPage::texts()],
            'hubIsEnabled' => false,
            'libraryUrl' => '/h5p-aset/core/js',
            'pluginCacheBuster' => '?ver='.$coreFiles['js'],
            'contents' => $item === null ? (object) [] : [
                'cid-'.$item->id => ['contentUrl' => route('h5p.asset', [$item, 'content'])],
            ],
            'core' => [
                'scripts' => ['/h5p-aset/bundles/'.$coreFiles['js']],
                'styles' => ['/h5p-aset/bundles/'.$coreFiles['css']],
            ],
            'editor' => [
                'filesPath' => '/h5p/studio/berkas',
                'fileIcon' => ['path' => '/h5p-aset/editor/images/binary-file.png', 'width' => 50, 'height' => 50],
                'ajaxPath' => '/h5p/studio/ajax/',
                'libraryUrl' => '/h5p-aset/editor/',
                'copyrightSemantics' => $validator->getCopyrightSemantics(),
                'metadataSemantics' => $validator->getMetadataSemantics(),
                'assets' => [
                    'css' => [
                        '/h5p-aset/bundles/'.$coreFiles['css'],
                        '/h5p-aset/bundles/'.AssetBundle::make(PlayerPage::bundles(), $editorFiles(\H5peditor::$styles), 'css'),
                        $this->bridge('editor.css'),
                    ],
                    'js' => [
                        $this->bridge('request.js'),
                        '/h5p-aset/bundles/'.$coreFiles['js'],
                        '/h5p-aset/bundles/'.AssetBundle::make(PlayerPage::bundles(), $editorFiles($scripts), 'js'),
                        // Needed by some types, but missing from the official list.
                        $this->bridge('jquery.js'),
                        '/h5p-aset/editor/libs/zebra_datepicker.min.js',
                        '/h5p-aset/editor/ckeditor/ckeditor.js',
                        '/h5p-aset/editor/language/en.js',
                        $this->bridge('editor-id.js'),
                    ],
                ],
                'deleteMessage' => 'Yakin ingin menghapus konten ini?',
                'apiVersion' => \H5PCore::$coreApi,
                'language' => 'id',
                'defaultLanguage' => 'id',
                'nodeVersionId' => $item?->id,
            ],
        ];
    }

    private function bridge(string $file): string
    {
        return "/h5p-bridge/{$file}?v=".filemtime(public_path("h5p-bridge/{$file}"));
    }
}
