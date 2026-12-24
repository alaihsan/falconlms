<?php

use App\Addons\AddonManager;
use App\Addons\H5p\H5pAddon;
use App\Addons\H5p\Library\ContentTypes;
use App\Addons\H5p\Library\ContentWriter;
use App\Addons\H5p\Library\LibraryInstaller;
use App\Addons\H5p\Library\LibraryStore;
use App\Addons\H5p\Library\PlayerPage;
use App\Jobs\InstallH5pLibraries;
use App\Models\H5pPackage;
use App\Models\Item;
use App\Models\Space;
use App\Models\User;
use App\Support\StorageQuota;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function installFakeType(string $name = 'H5P.Crossword', int $patch = 0): void
{
    (new LibraryInstaller(LibraryStore::shared()))->install((string) fakeH5pZip('pustaka.h5p', h5pLibraryFiles($name, [
        ['name' => 'question', 'type' => 'text', 'label' => 'Soal', 'widget' => 'html', 'tags' => ['strong']],
        ['name' => 'picture', 'type' => 'image', 'label' => 'Gambar', 'optional' => true],
    ], $patch))->getRealPath());
}

/**
 * @param  array<string, mixed>  $params
 * @return array{library: string, params: string}
 */
function editorResult(array $params, string $library = 'H5P.Crossword 1.0'): array
{
    return ['library' => $library, 'params' => (string) json_encode([
        'params' => (object) $params,
        'metadata' => ['title' => 'x', 'license' => 'CC BY'],
    ])];
}

function pngFile(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('peta.png', (string) base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
    ));
}

beforeEach(function () {
    Storage::fake('local');
    Queue::fake([InstallH5pLibraries::class]);
    $this->admin = User::factory()->admin()->create();
    $this->teacher = User::factory()->teacher()->create();
    $this->student = User::factory()->create();
    $this->outsider = User::factory()->create();
    $this->course = Space::factory()->withTeacher($this->teacher)->withStudents([$this->student])->create();
    app(AddonManager::class)->install(H5pAddon::ID, $this->admin);

    $this->make = function (array $content): Item {
        $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
            'type' => 'h5p', 'title' => 'TTS Ibu Kota', 'max_points' => 100, 'h5p_content' => $content, 'publish' => true,
        ])->assertSessionHasNoErrors();

        return Item::query()->latest('id')->firstOrFail();
    };
});

test('more than 50 content types are described, and installing the add-on downloads them', function () {
    expect(ContentTypes::names())->toHaveCount(53);
    Queue::assertPushed(InstallH5pLibraries::class);
});

test('only administrators install libraries, and older versions never replace newer ones', function () {
    $file = fn (int $patch): array => ['packages' => [fakeH5pZip('a.h5p', h5pLibraryFiles('H5P.Crossword', [], $patch))]];

    $this->actingAs($this->teacher)->post(route('admin.addons.h5p.libraries.install'))->assertForbidden();
    $this->actingAs($this->teacher)->post(route('admin.addons.h5p.libraries.upload'), $file(1))->assertForbidden();

    $admin = $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
    $admin->post(route('admin.addons.h5p.libraries.upload'), $file(5))->assertSessionHasNoErrors();
    $admin->post(route('admin.addons.h5p.libraries.upload'), $file(2))->assertSessionHasNoErrors();

    expect(LibraryStore::shared()->latest('H5P.Crossword')['patchVersion'] ?? null)->toBe(5);

    $admin->get(route('admin.addons.h5p.edit'))->assertInertia(fn (Assert $page) => $page
        ->has('libraries.types', 53)
        ->where('libraries.types', fn ($types) => collect($types)->firstWhere('name', 'H5P.Crossword')['version'] === '1.0'));
});

test('teachers make an activity in the editor, students play it, and the export is a complete package', function () {
    installFakeType();
    $item = ($this->make)(editorResult([
        'question' => 'Ibu <strong>kota</strong><script>alert(1)</script>',
        'unknown' => 'dibuang',
    ]));
    $package = $item->h5pPackage()->firstOrFail();
    $content = (string) Storage::disk('local')->get($package->storage_dir.'/content/content.json');

    // H5P's own validator removed everything the type does not define.
    expect($package->main_library)->toBe('H5P.Crossword')
        ->and($content)->toContain('<strong>kota</strong>')->not->toContain('<script')->not->toContain('dibuang');

    $this->actingAs($this->student)->get(route('items.show', $item))->assertInertia(fn (Assert $page) => $page
        ->where('h5p.sandboxed', false)
        ->where('h5p.mainLibrary', 'Teka-Teki Silang')
        ->where('h5p.playUrl', PlayerPage::url($item, $package)));

    $response = $this->actingAs($this->student)->get(PlayerPage::url($item, $package))->assertOk();
    expect($response->headers->all('Content-Security-Policy'))->toHaveCount(1)
        ->and((string) $response->headers->get('Content-Security-Policy'))->toContain("script-src 'self' https://www.youtube.com");

    $this->actingAs($this->outsider)->get(PlayerPage::url($item, $package))->assertForbidden();

    $file = $this->actingAs($this->teacher)->get(route('h5p.download', $item))->assertOk()->baseResponse->getFile();
    $zip = new ZipArchive;
    expect($zip->open($file->getPathname()))->toBeTrue()
        ->and($zip->locateName('h5p.json'))->not->toBeFalse()
        ->and($zip->locateName('content/content.json'))->not->toBeFalse()
        ->and($zip->locateName('H5P.Crossword-1.0/library.json'))->not->toBeFalse()
        ->and($zip->locateName('H5P.Crossword-1.0/tes.js'))->not->toBeFalse();
});

test('pictures uploaded in the editor are kept when the activity is saved and edited again', function () {
    installFakeType();

    $upload = fn (UploadedFile $file) => $this->actingAs($this->teacher)->post(route('h5p.studio.upload'), [
        'file' => $file, 'field' => json_encode(['type' => 'image']),
    ])->assertOk();

    $upload(UploadedFile::fake()->create('a.svg', 1))->assertJsonStructure(['error']);
    $upload(UploadedFile::fake()->createWithContent('a.png', 'bukan gambar'))->assertJsonStructure(['error']);
    $path = $upload(pngFile())->assertJson(['width' => 1, 'height' => 1])->json('path');

    $picture = ['path' => $path, 'mime' => 'image/png', 'width' => 1, 'height' => 1];
    $item = ($this->make)(editorResult(['question' => 'Peta', 'picture' => $picture]));
    $stored = str_replace('#tmp', '', $path);
    $dir = $item->h5pPackage()->firstOrFail()->storage_dir;
    Storage::disk('local')->assertExists("{$dir}/content/{$stored}");
    expect(Storage::disk('local')->get("{$dir}/content/content.json"))->not->toContain('#tmp');
    $this->actingAs($this->student)->get(route('h5p.asset', [$item, 'content/'.$stored]))->assertOk();

    // The draft is gone by the time of the next edit; the file comes from the item itself.
    Storage::disk('local')->deleteDirectory(ContentWriter::draftDirectory($this->teacher));
    $this->actingAs($this->teacher)->get(route('h5p.studio.editor', ['item' => $item->id]))->assertOk();
    $this->actingAs($this->teacher)->put(route('items.update', $item), [
        'title' => 'Baru', 'h5p_content' => editorResult(['question' => 'Baru', 'picture' => [...$picture, 'path' => $stored]]),
    ])->assertSessionHasNoErrors();
    $dir = $item->h5pPackage()->firstOrFail()->storage_dir;
    Storage::disk('local')->assertExists("{$dir}/content/{$stored}");

    // Files of someone else's item, or outside the package, are never copied.
    foreach (["../{$item->id}/{$stored}", '../../../../.env', 'images/tidak-ada.png'] as $bad) {
        $other = User::factory()->teacher()->create();
        $this->actingAs($other)->post(route('items.store', Space::personalLibraryFor($other)), [
            'type' => 'h5p', 'title' => 'Curi', 'h5p_content' => editorResult(['picture' => [...$picture, 'path' => $bad]]),
        ])->assertSessionHasErrors('h5p_content');
    }
});

test('the editor is closed to students and to teachers of other classes', function () {
    installFakeType();
    $item = ($this->make)(editorResult(['question' => 'a']));

    foreach ([
        route('h5p.studio.editor', ['library' => 'H5P.Crossword 1.0']),
        route('h5p.studio.libraries'),
        route('h5p.studio.editor', ['item' => $item->id]),
    ] as $url) {
        $this->actingAs($this->student)->get($url)->assertForbidden();
    }

    $this->actingAs($this->student)->post(route('h5p.studio.upload'), ['file' => pngFile()])->assertForbidden();
    $this->actingAs(User::factory()->teacher()->create())->get(route('h5p.studio.editor', ['item' => $item->id]))->assertForbidden();
    $this->actingAs($this->teacher)->get(route('h5p.studio.editor', ['library' => 'H5P.TidakAda 1.0']))->assertNotFound();
});

test('a package with its own scripts only runs in a sandbox with a signed address', function () {
    $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
        'type' => 'h5p', 'title' => 'Dari luar', 'h5p_file' => fakeH5pZip(), 'publish' => true,
    ])->assertSessionHasNoErrors();
    $item = Item::query()->sole();
    $package = H5pPackage::query()->sole();
    $url = PlayerPage::url($item, $package);

    $this->actingAs($this->student)->get(route('items.show', $item))
        ->assertInertia(fn (Assert $page) => $page->where('h5p.sandboxed', true));

    $policy = (string) $this->get($url)->assertOk()->headers->get('Content-Security-Policy');
    expect($policy)->toStartWith('sandbox allow-scripts')->not->toContain('allow-same-origin');

    // Its scripts cannot be opened as a normal page of Falcon either.
    $script = str_replace('/putar', '/H5P.MultiChoice-1.0/tes.js', $url);
    expect((string) $this->get($script)->assertOk()->headers->get('Content-Security-Policy'))->toStartWith('sandbox');
    $this->actingAs($this->student)->get(route('h5p.asset', [$item, 'H5P.MultiChoice-1.0/tes.js']))->assertNotFound();
    $this->actingAs($this->student)->get(route('h5p.play', $item))->assertNotFound();

    $this->get(preg_replace('#/[0-9a-f]{64}/#', '/'.str_repeat('0', 64).'/', $url))->assertForbidden();
    $this->travel(2)->days();
    $this->get($url)->assertForbidden();
});

test('an uploaded package uses the installed libraries instead of its own scripts', function () {
    installFakeType('H5P.MultiChoice');
    $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
        'type' => 'h5p', 'title' => 'Dikenal', 'h5p_file' => fakeH5pZip(), 'publish' => true,
    ])->assertSessionHasNoErrors();
    $package = H5pPackage::query()->sole();

    expect(PlayerPage::usesSharedLibraries($package))->toBeTrue()
        ->and(Storage::disk('local')->directories($package->storage_dir))->toBe([$package->storage_dir.'/content']);
});

test('incomplete packages are refused with the names of the missing libraries', function () {
    $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
        'type' => 'h5p', 'title' => 'Tidak lengkap', 'h5p_file' => fakeH5pZip('a.h5p', [
            'h5p.json' => (string) json_encode(['mainLibrary' => 'H5P.Blanks', 'preloadedDependencies' => [
                ['machineName' => 'H5P.Blanks', 'majorVersion' => 1, 'minorVersion' => 14],
            ]]),
            'content/content.json' => '{}',
        ]),
    ])->assertSessionHasErrors('h5p_file');

    expect(session('errors')->first('h5p_file'))->toContain('H5P.Blanks 1.14')
        ->and(Storage::disk('local')->allFiles('h5p/packages'))->toBe([]);
});

test('H5P activities count towards the storage of the teacher', function () {
    installFakeType();
    $before = StorageQuota::usedBy($this->teacher);
    $item = ($this->make)(editorResult(['question' => str_repeat('a', 2000)]));

    expect(StorageQuota::usedBy($this->teacher) - $before)->toBe((int) $item->h5pPackage?->size)
        ->and((int) $item->h5pPackage?->size)->toBeGreaterThan(2000);
});
