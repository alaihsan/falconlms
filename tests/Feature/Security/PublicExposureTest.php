<?php

use App\Actions\Users\IssueTemporaryPassword;
use App\Models\Item;
use App\Models\Space;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
 * What must hold once Falcon is reachable from the internet. Each test came
 * from a finding in docs/SECURITY-AUDIT.md.
 */

function logInThroughTheForm(User $user): void
{
    test()->post(route('login.store'), ['username' => $user->username, 'password' => 'password'])
        ->assertSessionHasNoErrors();
}

test('a password reset by the admin ends the sessions that are already open', function () {
    $user = User::factory()->create();
    logInThroughTheForm($user);
    $this->get(route('home'))->assertOk();

    app(IssueTemporaryPassword::class)->handle($user->fresh());
    $this->app['auth']->forgetGuards();

    $this->get(route('home'))->assertRedirect(route('login'));
});

test('changing your own password keeps you signed in', function () {
    $user = User::factory()->create();
    logInThroughTheForm($user);
    $this->get(route('home'))->assertOk();

    $this->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'sandi-baru-123',
        'password_confirmation' => 'sandi-baru-123',
    ])->assertSessionHasNoErrors();
    $this->app['auth']->forgetGuards();

    $this->get(route('home'))->assertOk();
});

test('one address cannot try password after password on many accounts', function () {
    config(['falcon.login.failures_per_minute_per_address' => 10]);
    $statuses = [];

    for ($i = 0; $i < 15; $i++) {
        $statuses[] = $this->post(route('login.store'), ['username' => "siswa{$i}", 'password' => 'bandung123'])->status();
    }

    expect($statuses)->toContain(429);
});

test('successful logins from one address, like a whole school behind one router, are not limited', function () {
    config(['falcon.login.failures_per_minute_per_address' => 5]);

    foreach (User::factory()->count(12)->create() as $user) {
        $this->post(route('login.store'), ['username' => $user->username, 'password' => 'password'])
            ->assertRedirect(route('home'));
        $this->post(route('logout'));
    }
});

test('the admin password confirmation cannot be guessed without limit', function () {
    $admin = User::factory()->admin()->create();

    $statuses = [];

    for ($i = 0; $i < 10; $i++) {
        $statuses[] = $this->actingAs($admin)->post(route('password.confirm.store'), ['password' => "salah{$i}"])->status();
    }

    expect($statuses)->toContain(429);
});

test('a student cannot fill the disk by attaching files over and over', function () {
    Storage::fake('local');
    Notification::fake();
    config(['falcon.uploads.quota_megabytes.student' => 1]);

    $student = User::factory()->create();
    $course = Space::factory()->withTeacher(User::factory()->teacher()->create())->withStudents([$student])->create();
    $assignment = Item::factory()->assignment()->create(['space_id' => $course->id]);

    $upload = fn () => $this->actingAs($student)->post(route('submissions.files.store', $assignment), [
        'files' => [UploadedFile::fake()->create('jawaban.pdf', 600, 'application/pdf')],
    ]);

    $upload()->assertSessionHasNoErrors();
    $upload()->assertSessionHasErrors('files');
});

test('demo accounts with known passwords cannot be seeded on a production server', function () {
    $this->app['env'] = 'production';

    expect(fn () => app(DatabaseSeeder::class)->setContainer($this->app)->run())
        ->toThrow(RuntimeException::class);

    expect(User::query()->count())->toBe(0);
});
