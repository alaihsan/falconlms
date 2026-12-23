<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\EnvFile;
use App\Support\Installation;
use App\Support\Settings;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/falcon-install-'.bin2hex(random_bytes(6));
    File::makeDirectory($this->directory);
    // Never touch the developer's own .env or storage.
    $this->app->useEnvironmentPath($this->directory);
    config([
        'falcon.installed' => null,
        'falcon.install.directory' => $this->directory,
        'falcon.install.database_managed' => true,
    ]);
});

afterEach(fn () => File::deleteDirectory($this->directory));

function setupCode(): string
{
    return app(Installation::class)->code();
}

/**
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function installForm(array $changes = []): array
{
    return array_merge([
        'school_name' => 'SMA Negeri 1 Contoh',
        'admin_name' => 'Pak Admin',
        'admin_username' => 'Admin',
        'admin_password' => 'rahasia-sekolah-2026',
        'admin_password_confirmation' => 'rahasia-sekolah-2026',
        'primary_domain' => 'https://LMS.contoh.sch.id/masuk',
        'custom_domains' => ['elearning.contoh.or.id', ''],
        'force_https' => true,
    ], $changes);
}

test('a new server sends every page to the installer', function () {
    $this->get('/')->assertRedirect('/install');
    $this->get('/login')->assertRedirect('/install');
    $this->get('/up')->assertOk();
});

test('the installer shows nothing about the server before the setup code is entered', function () {
    $this->get('/install')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('install/Wizard')
        ->where('codeAccepted', false)
        ->where('requirements', [])
        ->where('database', null));

    $this->post('/install/kode', ['code' => 'AAAA-AAAA-AAAA'])->assertSessionHasErrors('code');
    $this->post('/install', installForm())->assertForbidden();
    $this->post('/install/basis-data', [])->assertForbidden();

    expect(User::query()->count())->toBe(0);
});

test('the setup code cannot be guessed without limit', function () {
    $statuses = [];

    for ($i = 0; $i < 12; $i++) {
        $statuses[] = $this->post('/install/kode', ['code' => "salah{$i}"])->status();
    }

    expect($statuses)->toContain(429);
});

test('the installer creates the admin and settings, then closes for good', function () {
    $code = setupCode();

    // Typed without dashes and in lower case.
    $this->post('/install/kode', ['code' => strtolower(str_replace('-', '', $code))])->assertRedirect('/install');

    $this->post('/install', installForm())
        ->assertSessionHasNoErrors()
        ->assertInertia(fn (Assert $page) => $page
            ->component('install/Done')
            ->where('username', 'admin')
            ->where('domainUrls', ['https://lms.contoh.sch.id', 'https://elearning.contoh.or.id']));

    $admin = User::query()->sole();
    expect($admin->role)->toBe(Role::Admin)
        ->and($admin->must_change_password)->toBeFalse()
        ->and(Settings::get('school_name'))->toBe('SMA Negeri 1 Contoh')
        ->and(Settings::get('primary_domain'))->toBe('lms.contoh.sch.id')
        ->and(Settings::get('custom_domains'))->toBe(['elearning.contoh.or.id']);

    $env = Dotenv::parse(File::get($this->directory.'/.env'));
    expect($env['APP_ENV'])->toBe('production')
        ->and($env['APP_DEBUG'])->toBe('false')
        ->and($env['APP_URL'])->toBe('https://lms.contoh.sch.id')
        ->and(File::exists($this->directory.'/installed.lock'))->toBeTrue()
        ->and(File::exists($this->directory.'/install-code.txt'))->toBeFalse();

    $this->get('/install')->assertNotFound();
    $this->post('/install/kode', ['code' => $code])->assertNotFound();
    $this->post(route('login.store'), ['username' => 'admin', 'password' => 'rahasia-sekolah-2026'])
        ->assertRedirect(route('home'));
});

test('a weak admin password or a bad domain name is refused', function () {
    $this->post('/install/kode', ['code' => setupCode()]);

    $this->post('/install', installForm([
        'admin_password' => 'password1',
        'admin_password_confirmation' => 'password1',
        'primary_domain' => 'bukan domain',
        'custom_domains' => ['192.168.1.5'],
    ]))->assertSessionHasErrors(['admin_password', 'primary_domain', 'custom_domains.0']);

    expect(User::query()->count())->toBe(0);
});

test('a database that cannot be reached is reported and nothing is installed', function () {
    config(['falcon.install.database_managed' => false]);
    $this->post('/install/kode', ['code' => setupCode()]);
    $database = ['host' => '127.0.0.1', 'port' => 1, 'database' => 'falcon', 'username' => 'falcon', 'password' => 'x'];

    $this->post('/install/basis-data', ['db' => $database])->assertSessionHasErrors('db.host');
    $this->post('/install', installForm(['db' => $database]))->assertSessionHasErrors('db.host');

    expect(User::query()->count())->toBe(0)
        ->and(File::exists($this->directory.'/installed.lock'))->toBeFalse();
});

test('a server that already has an admin counts as installed', function () {
    User::factory()->admin()->create();

    $this->get('/install')->assertNotFound();
    $this->get('/')->assertRedirect(route('login'));
});

test('values written to .env stay exactly as typed and cannot add lines', function () {
    $values = [
        'A' => 'sederhana',
        'B' => 'pa ss"word',
        'C' => '${APP_KEY} $HOME \\ #komentar',
        'D' => "tanda ' kutip",
        'E' => '',
    ];
    File::put($this->directory.'/.env', "APP_KEY=rahasia\nB=lama\n");

    EnvFile::set($values, $this->directory.'/.env');

    $parsed = Dotenv::parse(File::get($this->directory.'/.env'));
    expect($parsed)->toMatchArray($values + ['APP_KEY' => 'rahasia'])
        ->and(fn () => EnvFile::encode("x\nAPP_DEBUG=true"))->toThrow(InvalidArgumentException::class);
});
