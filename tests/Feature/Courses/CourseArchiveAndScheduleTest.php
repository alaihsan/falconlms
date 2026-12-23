<?php

use App\Enums\ItemType;
use App\Models\Item;
use App\Models\Space;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('teachers can archive and restore a class, and students cannot join or archive it', function () {
    $teacher = User::factory()->teacher()->create();
    $student = User::factory()->create();
    $newcomer = User::factory()->create();
    $course = Space::factory()->withTeacher($teacher)->withStudents([$student])->create(['name' => 'Fisika XI']);

    // Students cannot archive.
    $this->actingAs($student)->post(route('courses.archive', $course))->assertForbidden();

    // Teacher archives the class.
    $this->actingAs($teacher)->post(route('courses.archive', $course))->assertRedirect(route('home'));
    expect($course->refresh()->isArchived())->toBeTrue();

    // Home separates active and archived classes.
    $this->actingAs($teacher)->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('courses', 0)
            ->has('archivedCourses', 1)
            ->where('archivedCourses.0.id', $course->id)
            ->where('archivedCourses.0.isArchived', true),
        );

    // Newcomers cannot join an archived class with its join code.
    $this->actingAs($newcomer)->post(route('courses.join'), ['code' => $course->join_code])
        ->assertSessionHasErrors('code');

    // Teacher restores the class.
    $this->actingAs($teacher)->post(route('courses.restore', $course))->assertRedirect();
    expect($course->refresh()->isArchived())->toBeFalse();

    $this->actingAs($teacher)->get(route('home'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('courses', 1)
            ->has('archivedCourses', 0),
        );
});

test('teachers can schedule classwork for future publishing and it stays hidden from students until then', function () {
    $teacher = User::factory()->teacher()->create();
    $student = User::factory()->create();
    $course = Space::factory()->withTeacher($teacher)->withStudents([$student])->create();

    $future = now()->addDays(2)->startOfMinute();

    // Past schedule is rejected.
    $this->actingAs($teacher)->post(route('items.store', $course), [
        'type' => ItemType::Material->value,
        'title' => 'Materi Masa Lalu',
        'scheduled_at' => now()->subHour()->format('Y-m-d\TH:i'),
        'publish' => false,
    ])->assertSessionHasErrors('scheduled_at');

    // Future schedule succeeds.
    $this->actingAs($teacher)->post(route('items.store', $course), [
        'type' => ItemType::Material->value,
        'title' => 'Materi Terjadwal',
        'scheduled_at' => $future->format('Y-m-d\TH:i'),
        'publish' => false,
    ])->assertSessionHasNoErrors();

    $item = Item::query()->sole();
    expect($item->isScheduled())->toBeTrue()
        ->and($item->isPublished())->toBeFalse();

    // Hidden from student before scheduled time.
    $this->actingAs($student)->get(route('items.show', $item))->assertForbidden();
    $this->actingAs($student)->get(route('courses.classwork', $course))
        ->assertInertia(fn (Assert $page) => $page->has('items', 0));

    // Visible to teacher as scheduled.
    $this->actingAs($teacher)->get(route('courses.classwork', $course))
        ->assertInertia(fn (Assert $page) => $page
            ->has('items', 1)
            ->where('items.0.isScheduled', true)
            ->where('items.0.isPublished', false),
        );

    // Once scheduled time passes, student can view it automatically.
    $this->travelTo($future->addMinute());

    expect($item->refresh()->isPublished())->toBeTrue()
        ->and($item->isScheduled())->toBeFalse();
    $this->actingAs($student)->get(route('items.show', $item))->assertOk();
});
