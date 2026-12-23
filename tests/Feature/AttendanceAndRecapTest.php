<?php

use App\Addons\AddonManager;
use App\Addons\Attendance\AttendanceAddon;
use App\Addons\H5p\H5pAddon;
use App\Enums\ItemType;
use App\Enums\SubmissionStatus;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\H5pAttempt;
use App\Models\Item;
use App\Models\Post;
use App\Models\Space;
use App\Models\Submission;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->teacher = User::factory()->teacher()->create();
    $this->studentA = User::factory()->create(['name' => 'Alya Putri']);
    $this->studentB = User::factory()->create(['name' => 'Bima Pratama']);
    $this->outsider = User::factory()->create();
    $this->course = Space::factory()
        ->withTeacher($this->teacher)
        ->withStudents([$this->studentA, $this->studentB])
        ->create(['name' => 'IPA VIII-A']);
});

test('Attendance add-on enforces installation, supports roll call, self check-in codes, recap, and CSV/XLSX export', function () {
    // While uninstalled, attendance routes return 404.
    $this->actingAs($this->teacher)->get(route('courses.attendance', $this->course))->assertNotFound();

    // Admin installs Attendance add-on.
    app(AddonManager::class)->install(AttendanceAddon::ID, $this->admin);

    // Outsider cannot view attendance.
    $this->actingAs($this->outsider)->get(route('courses.attendance', $this->course))->assertForbidden();

    // Teacher creates a meeting with self check-in enabled.
    $this->actingAs($this->teacher)->post(route('courses.attendance.store', $this->course), [
        'title' => 'Pertemuan 1 — Gerak & Gaya',
        'date' => '2026-12-23',
        'enable_self_checkin' => true,
        'duration_minutes' => 30,
    ])->assertRedirect();

    $session = AttendanceSession::query()->sole();
    expect($session->code)->not->toBeNull()
        ->and($session->isCodeActive())->toBeTrue();

    // Student enters wrong code -> validation error.
    $this->actingAs($this->studentA)->post(route('attendance.checkin', $session), [
        'code' => 'WRONG1',
    ])->assertSessionHasErrors('code');

    // Student enters valid code -> recorded as present.
    $this->actingAs($this->studentA)->post(route('attendance.checkin', $session), [
        'code' => strtolower((string) $session->code),
    ])->assertSessionHasNoErrors();

    expect(AttendanceRecord::query()->where('session_id', $session->id)->where('student_id', $this->studentA->id)->value('status'))
        ->toBe('present');

    // Teacher marks all present in 1 click, then updates studentB to sick with note.
    $this->actingAs($this->teacher)->post(route('attendance.mark-all', $session))->assertRedirect();
    expect(AttendanceRecord::query()->where('session_id', $session->id)->where('status', 'present')->count())->toBe(2);

    $this->actingAs($this->teacher)->put(route('attendance.records.update', $session), [
        'records' => [
            ['student_id' => $this->studentA->id, 'status' => 'present', 'note' => ''],
            ['student_id' => $this->studentB->id, 'status' => 'sick', 'note' => 'Surat dokter'],
        ],
    ])->assertRedirect();

    // Teacher closes self check-in code.
    $this->actingAs($this->teacher)->post(route('attendance.code', $session), ['open' => false])->assertRedirect();
    expect($session->fresh()?->isCodeActive())->toBeFalse();

    // Teacher views recap page with accurate percentages.
    $this->actingAs($this->teacher)->get(route('courses.attendance', $this->course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('courses/Attendance')
            ->has('recap', 2)
            ->where('recap.0.present', 1)
            ->where('recap.0.rate', 100)
            ->where('recap.1.sick', 1)
            ->where('recap.1.rate', 0),
        );

    // Student sees personal summary and cannot export.
    $this->actingAs($this->studentA)->get(route('courses.attendance', $this->course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('mySummary.present', 1)
            ->where('mySummary.rate', 100),
        );

    $this->actingAs($this->studentA)->get(route('courses.attendance.export', $this->course))->assertForbidden();

    // Teacher exports CSV & XLSX.
    $this->actingAs($this->teacher)
        ->get(route('courses.attendance.export', [$this->course, 'format' => 'csv']))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $this->actingAs($this->teacher)
        ->get(route('courses.attendance.export', [$this->course, 'format' => 'xlsx']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

test('Student Recap combines assignments, H5P exams, and announcements in one Done/Pending table', function () {
    app(AddonManager::class)->install(H5pAddon::ID, $this->admin);

    // 1. Overdue unfinished assignment
    $overdueTask = Item::factory()->for($this->course, 'space')->create([
        'type' => ItemType::Assignment,
        'title' => 'Tugas Terlambat',
        'due_at' => now()->subDay(),
        'published_at' => now()->subDays(3),
        'max_points' => 100,
        'created_by' => $this->teacher->id,
    ]);

    // 2. Completed & graded assignment
    $doneTask = Item::factory()->for($this->course, 'space')->create([
        'type' => ItemType::Assignment,
        'title' => 'Tugas Selesai',
        'due_at' => now()->addDays(2),
        'published_at' => now()->subDay(),
        'max_points' => 100,
        'created_by' => $this->teacher->id,
    ]);

    $sub = new Submission;
    $sub->forceFill([
        'item_id' => $doneTask->id,
        'student_id' => $this->studentA->id,
        'status' => SubmissionStatus::Returned,
        'score' => 92,
        'turned_in_at' => now()->subHours(2),
        'returned_at' => now()->subHour(),
    ])->save();

    // 3. H5P Exam (done via attempt)
    $h5pExam = Item::factory()->for($this->course, 'space')->create([
        'type' => ItemType::H5p,
        'title' => 'Ulangan H5P Bab 1',
        'published_at' => now()->subHours(5),
        'max_points' => 100,
        'created_by' => $this->teacher->id,
    ]);

    $attempt = new H5pAttempt;
    $attempt->forceFill([
        'item_id' => $h5pExam->id,
        'student_id' => $this->studentA->id,
        'attempt_number' => 1,
        'raw_score' => 8,
        'max_score' => 10,
        'scaled_score' => 80,
        'completed_at' => now()->subMinutes(30),
    ])->save();

    // 4. Draft assignment (must NOT appear for student)
    Item::factory()->for($this->course, 'space')->create([
        'type' => ItemType::Assignment,
        'title' => 'Draf Rahasia',
        'published_at' => null,
        'created_by' => $this->teacher->id,
    ]);

    // 5. Class announcement (unread initially)
    $post = new Post;
    $post->forceFill([
        'space_id' => $this->course->id,
        'author_id' => $this->teacher->id,
        'body' => '<p>Besok membawa alat praktikum ke laboratorium IPA.</p>',
    ])->save();

    // Verify initial recap state: 4 total, 2 done (doneTask + h5pExam), 2 pending (overdueTask + post), 1 overdue.
    $this->actingAs($this->studentA)->get(route('student.recap'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('StudentRecap')
            ->where('summary.total', 4)
            ->where('summary.done', 2)
            ->where('summary.pending', 2)
            ->where('summary.overdue', 1)
            ->where('rows.0.key', 'item:'.$overdueTask->id)
            ->where('rows.0.overdue', true),
        );

    // Student marks announcement as read -> done becomes 3, pending becomes 1.
    $this->actingAs($this->studentA)->post(route('student.recap.post-read', $post))->assertRedirect();

    $this->actingAs($this->studentA)->get(route('student.recap'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.done', 3)
            ->where('summary.pending', 1),
        );

    // Outsider cannot toggle read on another course's announcement.
    $this->actingAs($this->outsider)->post(route('student.recap.post-read', $post))->assertForbidden();
});
