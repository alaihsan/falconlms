<?php

use App\Addons\AddonManager;
use App\Addons\H5p\H5pAddon;
use App\Enums\ItemType;
use App\Models\H5pPackage;
use App\Models\Item;
use App\Models\Space;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function fakeH5pZip(string $filename = 'kuis.h5p', array $entries = []): UploadedFile
{
    $tmp = tempnam(sys_get_temp_dir(), 'falcon_h5p_test_');
    $zip = new ZipArchive;
    $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    $files = $entries !== [] ? $entries : [
        'h5p.json' => json_encode([
            'title' => 'Kuis Interaktif Aljabar',
            'language' => 'id',
            'mainLibrary' => 'H5P.MultiChoice',
        ]),
        'content/content.json' => json_encode(['question' => '2 + 2 = ?']),
    ];

    foreach ($files as $path => $contents) {
        $zip->addFromString($path, $contents);
    }

    $zip->close();

    return new UploadedFile($tmp, $filename, 'application/zip', null, true);
}

beforeEach(function () {
    Storage::fake('local');
    $this->admin = User::factory()->admin()->create();
    $this->teacher = User::factory()->teacher()->create();
    $this->student = User::factory()->create();
    $this->outsider = User::factory()->create();
    $this->course = Space::factory()
        ->withTeacher($this->teacher)
        ->withStudents([$this->student])
        ->create(['name' => 'Matematika X']);
});

test('admins can install and uninstall add-ons, controlling availability across the app', function () {
    // Non-admins cannot access Pengaya.
    $this->actingAs($this->teacher)->get(route('admin.addons.index'))->assertForbidden();
    $this->actingAs($this->student)->get(route('admin.addons.index'))->assertForbidden();

    // Admin confirms password, then views Pengaya catalog (H5P starts uninstalled).
    $this->actingAs($this->admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('admin.addons.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Addons')
            ->has('addons', 1)
            ->where('addons.0.id', H5pAddon::ID)
            ->where('addons.0.installed', false),
        );

    // While uninstalled, "+ Baru" does not offer H5P and creating H5P is rejected.
    $this->actingAs($this->teacher)->get(route('courses.classwork', $this->course))
        ->assertInertia(fn (Assert $page) => $page
            ->where('context.allowed', fn ($allowed) => ! in_array('h5p', $allowed->toArray(), true)),
        );

    $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
        'type' => ItemType::H5p->value,
        'title' => 'Tes H5P',
        'h5p_file' => fakeH5pZip(),
        'publish' => true,
    ])->assertSessionHasErrors(['type', 'h5p_file']);

    // Admin installs H5P add-on.
    $this->actingAs($this->admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('admin.addons.install', H5pAddon::ID))
        ->assertRedirect();

    expect(app(AddonManager::class)->isInstalled(H5pAddon::ID))->toBeTrue();

    // "+ Baru" now includes H5P in courses and library.
    $this->actingAs($this->teacher)->get(route('courses.classwork', $this->course))
        ->assertInertia(fn (Assert $page) => $page
            ->where('context.allowed', fn ($allowed) => in_array('h5p', $allowed->toArray(), true)),
        );

    // Admin uninstalls H5P add-on.
    $this->actingAs($this->admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('admin.addons.uninstall', H5pAddon::ID))
        ->assertRedirect();

    expect(app(AddonManager::class)->isInstalled(H5pAddon::ID))->toBeFalse();
});

test('when H5P add-on is installed, teachers can upload .h5p packages and student xAPI scores sync to the Gradebook', function () {
    app(AddonManager::class)->install(H5pAddon::ID, $this->admin);

    // Dangerous / malformed H5P archives are rejected.
    $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
        'type' => ItemType::H5p->value,
        'title' => 'Berbahaya',
        'h5p_file' => fakeH5pZip('bad.h5p', [
            'h5p.json' => json_encode(['mainLibrary' => 'H5P.Test']),
            'shell.php' => '<?php echo 1;',
        ]),
        'publish' => true,
    ])->assertSessionHasErrors('h5p_file');

    // Valid H5P upload succeeds and extracts onto private storage.
    $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
        'type' => ItemType::H5p->value,
        'title' => 'Kuis Interaktif Aljabar',
        'max_points' => 100,
        'h5p_file' => fakeH5pZip(),
        'publish' => true,
    ])->assertSessionHasNoErrors();

    $item = Item::query()->where('type', ItemType::H5p)->sole();
    $package = H5pPackage::query()->sole();

    expect($package->main_library)->toBe('H5P.MultiChoice')
        ->and(Storage::disk('local')->exists($package->storage_dir.'/h5p.json'))->toBeTrue();

    // Enrolled student can load H5P assets; outsider is forbidden.
    $this->actingAs($this->student)
        ->get(route('h5p.asset', [$item, 'h5p.json']))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->actingAs($this->outsider)
        ->get(route('h5p.asset', [$item, 'h5p.json']))
        ->assertForbidden();

    // Student submits xAPI score (8/10 -> 80/100) and it appears automatically in Tab Nilai (Gradebook).
    $this->actingAs($this->student)
        ->postJson(route('h5p.xapi', $item), ['raw' => 8, 'max' => 10])
        ->assertOk()
        ->assertJson(['recorded' => true, 'score' => 80, 'maxPoints' => 100]);

    $this->actingAs($this->teacher)->get(route('courses.grades', $this->course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('columns', 1)
            ->where('columns.0.key', 'assignment:'.$item->id)
            ->where('students.0.cells.assignment:'.$item->id.'.score', 80),
        );

    // Uninstalling H5P disables H5P endpoints (404) while keeping the item intact.
    app(AddonManager::class)->uninstall(H5pAddon::ID);

    $this->actingAs($this->student)->get(route('h5p.asset', [$item, 'h5p.json']))->assertNotFound();
    $this->actingAs($this->student)->get(route('items.show', $item))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('h5p.installed', false));
});
