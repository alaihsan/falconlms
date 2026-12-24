<?php

use App\Enums\SubmissionStatus;
use App\Models\CourseSchedule;
use App\Models\Item;
use App\Models\Space;
use App\Models\Submission;
use App\Models\Topic;
use App\Models\User;
use App\Notifications\TaskReminder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->teacher = User::factory()->teacher()->create();
    $this->done = User::factory()->create(['name' => 'Alya']);
    $this->behind = User::factory()->create(['name' => 'Bima']);
    $this->course = Space::factory()->withTeacher($this->teacher)->withStudents([$this->done, $this->behind])->create(['name' => 'IPA']);
    $this->topic = Topic::factory()->create(['space_id' => $this->course->id, 'name' => 'Bab 1', 'position' => 1]);
    [$this->first, $this->second] = [
        Item::factory()->assignment()->inTopic($this->topic)->create(['title' => 'Satu', 'due_at' => now()->subDay(), 'position' => 0]),
        Item::factory()->assignment()->inTopic($this->topic)->create(['title' => 'Dua', 'due_at' => now()->subDay(), 'position' => 1]),
    ];

    foreach ([$this->first, $this->second] as $item) {
        (new Submission)->forceFill(['item_id' => $item->id, 'student_id' => $this->done->id, 'status' => SubmissionStatus::TurnedIn, 'turned_in_at' => now()->subDays(2)])->save();
    }
});

test('the manage page shows progress and who needs attention, to teachers only', function () {
    $this->actingAs($this->done)->get(route('courses.manage', $this->course))->assertForbidden();

    $this->actingAs($this->teacher)->get(route('courses.manage', $this->course))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('courses/Manage')
        ->where('totals', ['students' => 2, 'tasks' => 2, 'completion' => 50, 'toGrade' => 2, 'average' => null])
        ->has('attention', 1)
        ->where('attention.0.name', 'Bima')
        ->where('attention.0.reasons', ['2 tugas lewat tenggat'])
        ->where('tasks.0.done', 1)
        ->where('tasks.0.toGrade', 1));
});

test('teachers remind only the students who are not done, at most once an hour', function () {
    Notification::fake();
    $remind = fn (User $user, Item $item) => $this->actingAs($user)->post(route('courses.remind', [$this->course, $item]));

    $remind($this->done, $this->first)->assertForbidden();
    $remind($this->teacher, Item::factory()->assignment()->create())->assertNotFound();
    $remind($this->teacher, $this->first)->assertRedirect();
    $remind($this->teacher, $this->first)->assertRedirect();

    Notification::assertSentToTimes($this->behind, TaskReminder::class, 1);
    Notification::assertNotSentTo($this->done, TaskReminder::class);

    $this->travel(61)->minutes();
    $remind($this->teacher, $this->first);
    Notification::assertSentToTimes($this->behind, TaskReminder::class, 2);
});

test('lesson times are kept per class and warn when they overlap', function () {
    $add = fn (User $user, Space $course, array $more = []) => $this->actingAs($user)->post(route('courses.schedules.store', $course), ['weekday' => 1, 'starts_at' => '07:30', 'ends_at' => '09:00', ...$more]);

    $add($this->done, $this->course)->assertForbidden();
    $add($this->teacher, $this->course, ['ends_at' => '07:00'])->assertSessionHasErrors('ends_at');
    $add($this->teacher, $this->course)->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');

    $second = Space::factory()->withTeacher($this->teacher)->create(['name' => 'Fisika']);
    $add($this->teacher, $second, ['starts_at' => '08:30', 'ends_at' => '10:00'])->assertInertiaFlash('toast.message', 'Disimpan, tetapi bentrok dengan IPA (07:30–09:00).');
    // Right after each other is fine.
    $add($this->teacher, $second, ['starts_at' => '10:00', 'ends_at' => '11:00'])->assertInertiaFlash('toast.type', 'success');

    $schedule = CourseSchedule::query()->firstOrFail();
    $this->actingAs($this->done)->delete(route('courses.schedules.destroy', $schedule))->assertForbidden();
    $this->actingAs($this->teacher)->delete(route('courses.schedules.destroy', $schedule))->assertRedirect();
    expect(CourseSchedule::query()->count())->toBe(2);
});

test('a class is copied without students, work or deadlines', function () {
    $this->course->schedules()->create(['weekday' => 1, 'starts_at' => '07:30', 'ends_at' => '09:00']);
    $data = ['name' => 'IPA VIII-B', 'section' => '', 'subject' => 'IPA'];

    $this->actingAs($this->done)->post(route('courses.duplicate', $this->course), $data)->assertForbidden();
    $this->actingAs($this->teacher)->post(route('courses.duplicate', $this->course), $data)->assertSessionHasNoErrors();

    $copy = Space::query()->where('name', 'IPA VIII-B')->sole();
    $items = Item::query()->where('space_id', $copy->id)->orderBy('position')->get();

    expect($copy->users()->pluck('users.id')->all())->toBe([$this->teacher->id])
        ->and($copy->join_code)->not->toBe($this->course->join_code)
        ->and($copy->topics()->pluck('name')->all())->toBe(['Bab 1'])
        ->and($copy->schedules()->count())->toBe(1)
        ->and($items->pluck('title')->all())->toBe(['Satu', 'Dua'])
        ->and($items->pluck('topic_id')->unique()->all())->toBe($copy->topics()->pluck('id')->all())
        ->and($items->every(fn (Item $item) => $item->published_at === null && $item->due_at === null))->toBeTrue()
        ->and(Submission::query()->count())->toBe(2);
});
