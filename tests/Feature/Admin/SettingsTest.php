<?php

use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake();
    $this->admin = User::factory()->admin()->create();
    $this->withSession(['auth.password_confirmed_at' => time()]);
});

/**
 * @return array<string, mixed>
 */
function settingsForm(array $changes = []): array
{
    return array_merge([
        'school_name' => 'SMP Harapan',
        'primary_domain' => 'lms.harapan.sch.id',
        'custom_domains' => [],
        'force_https' => false,
    ], $changes);
}

test('only admins who confirmed their password can open the settings', function () {
    $this->actingAs(User::factory()->teacher()->create())->get(route('admin.settings.edit'))->assertForbidden();

    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => 0])
        ->get(route('admin.settings.edit'))->assertRedirect(route('password.confirm'));

    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('admin.settings.edit'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/Settings'));
});

test('an admin changes the school name and adds domains', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.settings.update'), settingsForm(['custom_domains' => ['Belajar.harapan.sch.id']]))
        ->assertSessionHasNoErrors();

    expect(Settings::get('school_name'))->toBe('SMP Harapan')
        ->and(Settings::get('primary_domain'))->toBe('lms.harapan.sch.id')
        ->and(Settings::get('custom_domains'))->toBe(['belajar.harapan.sch.id']);
});

test('an admin cannot remove the domain they are using right now', function () {
    Settings::put(['primary_domain' => 'lms.harapan.sch.id']);

    $this->actingAs($this->admin)
        ->put('http://lms.harapan.sch.id/admin/pengaturan', settingsForm(['primary_domain' => 'lain.harapan.sch.id']))
        ->assertSessionHasErrors('primary_domain');

    expect(Settings::get('primary_domain'))->toBe('lms.harapan.sch.id');
});
