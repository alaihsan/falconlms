<?php

use App\Addons\AddonManager;
use App\Addons\Attendance\AttendanceAddon;
use App\Enums\SubmissionStatus;
use App\Models\AttendanceSession;
use App\Models\CalendarEvent;
use App\Models\GradeColumn;
use App\Models\Item;
use App\Models\Space;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\CalendarEventPosted;
use App\Notifications\TaskReminder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // A Monday.
    $this->travelTo('2026-11-02 09:00:00');
    $this->admin = User::factory()->admin()->create();
    $this->teacher = User::factory()->teacher()->create();
    $this->student = User::factory()->create();
    $this->course = Space::factory()->withTeacher($this->teacher)->withStudents([$this->student])->create(['name' => 'IPA']);
    $this->foreign = Space::factory()->withTeacher(User::factory()->teacher()->create())->create(['name' => 'Kelas Lain']);

    $this->event = fn (array $more = []) => ['title' => 'Ulangan Bab 1', 'kind' => 'exam', 'space_id' => $this->course->id, 'all_day' => false, 'date' => '2026-11-10', 'time' => '07:30', 'end_time' => '09:00', ...$more];
    $this->entries = fn (User $user, array $query = []) => collect($this->actingAs($user)->get(route('calendar', ['bulan' => '2026-11', ...$query]))->assertOk()->viewData('page')['props']['entries']);
});

test('the calendar gathers deadlines, events, lessons, attendance and exams', function () {
    app(AddonManager::class)->install(AttendanceAddon::ID, $this->admin);
    $task = Item::factory()->assignment()->for($this->course, 'space')->create(['title' => 'Laporan', 'due_at' => '2026-11-05 23:59:00']);
    Item::factory()->assignment()->for($this->course, 'space')->draft()->create(['title' => 'Draf', 'due_at' => '2026-11-06 10:00:00']);
    Item::factory()->assignment()->for($this->foreign, 'space')->create(['title' => 'Bukan kelas saya', 'due_at' => '2026-11-06 10:00:00']);
    Item::factory()->for($this->course, 'space')->create(['title' => 'Materi nanti', 'published_at' => '2026-11-20 07:00:00']);
    $this->course->schedules()->create(['weekday' => 2, 'starts_at' => '07:30', 'ends_at' => '09:00', 'room' => 'Lab']);
    (new GradeColumn(['title' => 'PTS', 'category' => 'midterm', 'max_points' => 100, 'graded_at' => '2026-11-12']))->forceFill(['space_id' => $this->course->id])->save();
    (new AttendanceSession)->forceFill(['space_id' => $this->course->id, 'created_by' => $this->teacher->id, 'title' => 'Pertemuan 1', 'date' => '2026-11-03'])->save();
    $this->actingAs($this->teacher)->post(route('calendar.events.store'), ($this->event)())->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('calendar.events.store'), ($this->event)(['title' => 'Libur sekolah', 'kind' => 'holiday', 'space_id' => null, 'all_day' => true, 'date' => '2026-11-16', 'end_date' => '2026-11-18', 'time' => null]))->assertSessionHasNoErrors();

    $student = ($this->entries)($this->student);
    expect($student->pluck('title')->all())->toContain('Laporan', 'Ulangan Bab 1', 'Libur sekolah', 'PTS', 'Pertemuan 1')
        ->not->toContain('Draf', 'Bukan kelas saya', 'Materi nanti')
        // Tuesdays 3, 10, 24 November and 1 December (the grid shows whole weeks); not on the holiday.
        ->and($student->where('kind', 'lesson')->pluck('date')->all())->toBe(['2026-10-27', '2026-11-03', '2026-11-10', '2026-11-24', '2026-12-01'])
        ->and($student->firstWhere('title', 'Laporan'))->toMatchArray(['date' => '2026-11-05', 'time' => '23:59', 'state' => 'pending', 'note' => 'Belum diunggah'])
        ->and($student->firstWhere('title', 'Libur sekolah'))->toMatchArray(['date' => '2026-11-16', 'endDate' => '2026-11-18', 'time' => null])
        ->and($student->firstWhere('title', 'Ulangan Bab 1')['event']['canEdit'])->toBeFalse();

    (new Submission)->forceFill(['item_id' => $task->id, 'student_id' => $this->student->id, 'status' => SubmissionStatus::TurnedIn, 'turned_in_at' => now()])->save();
    expect(($this->entries)($this->student)->firstWhere('title', 'Laporan')['state'])->toBe('done');

    $teacher = ($this->entries)($this->teacher);
    expect($teacher->pluck('title')->all())->toContain('Draf', 'Materi nanti')->not->toContain('Bukan kelas saya')
        ->and($teacher->firstWhere('title', 'Laporan')['note'])->toBe('1 dari 1 siswa selesai')
        ->and($teacher->firstWhere('title', 'Ulangan Bab 1')['event']['canEdit'])->toBeTrue()
        ->and($teacher->firstWhere('title', 'Libur sekolah')['event']['canEdit'])->toBeFalse();

    // One class only, and never a class of others.
    expect(($this->entries)($this->teacher, ['kelas' => $this->course->id])->pluck('title')->all())->toContain('Laporan');
    $this->actingAs($this->student)->get(route('calendar', ['kelas' => $this->foreign->id]))->assertForbidden();
    $this->actingAs($this->admin)->get(route('calendar', ['kelas' => $this->foreign->id]))->assertOk();
});

test('only teachers of the class and admins change events', function () {
    Notification::fake();
    $store = fn (User $user, array $more = []) => $this->actingAs($user)->post(route('calendar.events.store'), ($this->event)($more));

    $store($this->student)->assertForbidden();
    $store($this->student, ['space_id' => null])->assertForbidden();
    $store($this->teacher, ['space_id' => $this->foreign->id])->assertForbidden();
    $store($this->teacher, ['space_id' => null])->assertSessionHasErrors('space_id');
    expect(CalendarEvent::query()->count())->toBe(0);

    $store($this->teacher)->assertSessionHasNoErrors();
    Notification::assertSentTo($this->student, CalendarEventPosted::class);
    $event = CalendarEvent::query()->sole();
    expect($event->starts_at->format('Y-m-d H:i'))->toBe('2026-11-10 07:30');

    $this->actingAs($this->student)->put(route('calendar.events.update', $event), ($this->event)())->assertForbidden();
    $this->actingAs($this->student)->delete(route('calendar.events.destroy', $event))->assertForbidden();
    // Changing an event never moves it to another class.
    $this->actingAs($this->teacher)->put(route('calendar.events.update', $event), ($this->event)(['title' => 'Diundur', 'space_id' => $this->foreign->id]))->assertSessionHasNoErrors();
    expect($event->fresh())->title->toBe('Diundur')->space_id->toBe($this->course->id);

    $school = new CalendarEvent(['title' => 'Upacara', 'kind' => 'activity', 'all_day' => true, 'starts_at' => now(), 'ends_at' => now()]);
    $school->save();
    $this->actingAs($this->teacher)->delete(route('calendar.events.destroy', $school))->assertForbidden();
    $this->actingAs($this->admin)->delete(route('calendar.events.destroy', $school))->assertRedirect();
    $this->actingAs($this->teacher)->delete(route('calendar.events.destroy', $event))->assertRedirect();
    expect(CalendarEvent::query()->count())->toBe(0);
});

test('event times are checked', function (array $input, string $field) {
    $this->actingAs($this->teacher)->post(route('calendar.events.store'), ($this->event)($input))->assertSessionHasErrors($field);
})->with([
    'ends before it starts' => [['end_time' => '07:00'], 'end_time'],
    'end date before start' => [['end_date' => '2026-11-09'], 'end_date'],
    'too long' => [['end_date' => '2028-11-09'], 'end_date'],
    'no time' => [['time' => null], 'time'],
    'unknown kind' => [['kind' => 'pesta'], 'kind'],
]);

test('while choosing a deadline teachers see the workload and the next lessons', function () {
    $second = Space::factory()->withStudents([$this->student])->create();
    Item::factory()->assignment()->for($this->course, 'space')->create(['due_at' => '2026-11-10 10:00:00']);
    $editing = Item::factory()->assignment()->for($this->course, 'space')->create(['due_at' => '2026-11-10 11:00:00']);
    Item::factory()->assignment()->for($second, 'space')->create(['title' => 'Rahasia kelas lain', 'due_at' => '2026-11-10 12:00:00']);
    Item::factory()->assignment()->for($this->foreign, 'space')->create(['due_at' => '2026-11-10 12:00:00']);
    $this->course->schedules()->create(['weekday' => 1, 'starts_at' => '07:30', 'ends_at' => '09:00']);
    $this->actingAs($this->teacher)->post(route('calendar.events.store'), ($this->event)());

    $this->actingAs($this->teacher)->getJson(route('calendar.load', [$this->course, 'tanggal' => '2026-11-10', 'kecuali' => $editing->id]))
        ->assertOk()
        // Today's lesson has already started.
        ->assertExactJson([
            'nextLessons' => ['2026-11-09T07:30', '2026-11-16T07:30', '2026-11-23T07:30'],
            'day' => ['here' => 1, 'elsewhere' => 1, 'holiday' => null, 'exam' => 'Ulangan Bab 1'],
        ]);

    $this->actingAs($this->student)->getJson(route('calendar.load', $this->course))->assertForbidden();
});

test('students are reminded once of unfinished tasks that are due within a day', function () {
    Notification::fake();
    $finished = User::factory()->create();
    $this->course->users()->attach($finished, ['role' => 'student']);
    $item = Item::factory()->assignment()->for($this->course, 'space')->create(['due_at' => now()->addHours(20), 'published_at' => now()->subDays(2)]);
    (new Submission)->forceFill(['item_id' => $item->id, 'student_id' => $finished->id, 'status' => SubmissionStatus::TurnedIn, 'turned_in_at' => now()])->save();
    // Far away, not posted, and in an archived class.
    Item::factory()->assignment()->for($this->course, 'space')->create(['due_at' => now()->addDays(3), 'published_at' => now()->subDays(2)]);
    Item::factory()->assignment()->for($this->course, 'space')->draft()->create(['due_at' => now()->addHours(5)]);
    $archived = Space::factory()->withStudents([$this->student])->create(['archived_at' => now()]);
    Item::factory()->assignment()->for($archived, 'space')->create(['due_at' => now()->addHours(5), 'published_at' => now()->subDays(2)]);

    $this->artisan('falcon:remind-due')->assertSuccessful();
    $this->artisan('falcon:remind-due')->assertSuccessful();
    Notification::assertSentToTimes($this->student, TaskReminder::class, 1);
    Notification::assertNotSentTo($finished, TaskReminder::class);

    // A new deadline is a new reminder.
    $item->update(['due_at' => now()->addHours(22)]);
    $this->artisan('falcon:remind-due');
    Notification::assertSentToTimes($this->student, TaskReminder::class, 2);
});

test('home and the class forum show what is coming up', function () {
    Item::factory()->assignment()->for($this->course, 'space')->create(['title' => 'Laporan', 'due_at' => '2026-11-05 10:00:00']);
    $this->course->schedules()->create(['weekday' => 1, 'starts_at' => '10:00', 'ends_at' => '11:00']);
    $this->course->schedules()->create(['weekday' => 3, 'starts_at' => '10:00', 'ends_at' => '11:00']);

    $this->actingAs($this->student)->get(route('home'))->assertInertia(fn (Assert $page) => $page
        ->has('agenda', 2)->where('agenda.0.kind', 'lesson')->where('agenda.0.date', '2026-11-02')->where('agenda.1.title', 'Laporan'));
    $this->actingAs($this->student)->get(route('courses.show', $this->course))->assertInertia(fn (Assert $page) => $page
        ->has('agenda', 1)->where('agenda.0.title', 'Laporan'));
});
