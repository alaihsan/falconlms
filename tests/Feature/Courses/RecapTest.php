<?php

use App\Addons\AddonManager;
use App\Addons\Attendance\AttendanceAddon;
use App\Enums\SubmissionStatus;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\GradeColumn;
use App\Models\GradeEntry;
use App\Models\H5pAttempt;
use App\Models\Item;
use App\Models\Space;
use App\Models\Submission;
use App\Models\Topic;
use App\Models\User;
use App\Support\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    $this->teacher = User::factory()->teacher()->create(['name' => 'Guru IPA']);
    $this->student = User::factory()->create(['name' => 'Alya Putri', 'username' => '1001']);
    $this->other = User::factory()->create(['name' => 'Bima Pratama', 'username' => '1002']);
    $this->course = Space::factory()->withTeacher($this->teacher)->withStudents([$this->student, $this->other])->create(['name' => 'IPA VIII-A']);

    $this->submit = function (Item $item, User $student, array $values): Submission {
        $submission = new Submission;
        $submission->forceFill(['item_id' => $item->id, 'student_id' => $student->id, 'status' => SubmissionStatus::TurnedIn, ...$values])->save();

        return $submission;
    };
});

test('a student sees every task of the class with its due date, status and score', function () {
    $topic = Topic::factory()->create(['space_id' => $this->course->id, 'name' => 'Bab 1']);
    $make = fn (string $title, int $days, array $more = []) => Item::factory()->assignment()->inTopic($topic)->create(['title' => $title, 'due_at' => now()->addDays($days), ...$more]);

    $missing = $make('Lewat', -3);
    $late = $make('Telat', -2);
    $graded = $make('Dinilai', 1);
    $draft = $make('Lupa serahkan', 2);
    $todo = $make('Belum', 3);
    $make('Rahasia', 4, ['published_at' => null]);
    $quiz = Item::factory()->for($this->course, 'space')->create(['type' => 'h5p', 'title' => 'Kuis', 'max_points' => 50, 'due_at' => null]);

    Uploads::attach(($this->submit)($late, $this->student, ['turned_in_at' => now()->subDay()]), UploadedFile::fake()->create('laporan.pdf', 10, 'application/pdf'), $this->student);
    ($this->submit)($graded, $this->student, ['status' => SubmissionStatus::Returned, 'turned_in_at' => now(), 'score' => 80, 'feedback' => 'Bagus']);
    Uploads::attach(($this->submit)($draft, $this->student, ['status' => SubmissionStatus::Draft]), UploadedFile::fake()->create('draf.pdf', 10, 'application/pdf'), $this->student);
    // A score the teacher has not returned yet, and someone else's work.
    Submission::query()->where('item_id', $late->id)->update(['score' => 55]);
    ($this->submit)($todo, $this->other, ['turned_in_at' => now()]);

    foreach ([30, 45] as $number => $score) {
        (new H5pAttempt)->forceFill(['item_id' => $quiz->id, 'student_id' => $this->student->id, 'attempt_number' => $number + 1, 'raw_score' => 1, 'max_score' => 1, 'scaled_score' => $score, 'completed_at' => now()])->save();
    }

    $this->actingAs($this->student)->get(route('courses.recap', $this->course))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('courses/Recap')
            ->where('student.id', $this->student->id)
            ->where('students', null)
            ->has('rows', 6)
            ->where('rows.0.title', 'Lewat')->where('rows.0.statusLabel', 'Belum diunggah')->where('rows.0.timing', 'Lewat tenggat')->where('rows.0.topic', 'Bab 1')->where('rows.0.overdue', true)
            ->where('rows.1.statusLabel', 'Sudah diunggah')->where('rows.1.timing', 'Terlambat')->where('rows.1.files', 1)->where('rows.1.score', null)
            ->where('rows.2.statusLabel', 'Sudah dikumpulkan')->where('rows.2.timing', 'Tepat waktu')->where('rows.2.score', 80)->where('rows.2.feedback', 'Bagus')
            ->where('rows.3.statusLabel', 'Belum dikumpulkan')->where('rows.3.done', false)
            ->where('rows.4.statusLabel', 'Belum diunggah')->where('rows.4.overdue', false)
            ->where('rows.5.statusLabel', 'Sudah dikerjakan')->where('rows.5.attempts', 2)->where('rows.5.score', 45)->where('rows.5.maxPoints', 50)
            ->where('summary', ['total' => 6, 'done' => 3, 'pending' => 3, 'overdue' => 1, 'late' => 1, 'average' => 85])
        );
});

test('students only get their own recap; teachers get the whole class', function () {
    Item::factory()->assignment()->for($this->course, 'space')->create();
    $outsider = User::factory()->create();

    foreach (['courses.recap', 'courses.recap.pdf'] as $route) {
        $this->actingAs($outsider)->get(route($route, $this->course))->assertForbidden();
        $this->actingAs($this->student)->get(route($route, [$this->course, 'siswa' => $this->other->id]))->assertForbidden();
        $this->actingAs($this->student)->get(route($route, [$this->course, 'siswa' => $this->student->id]))->assertOk();
        // Only students of this class can be opened.
        $this->actingAs($this->teacher)->get(route($route, [$this->course, 'siswa' => $outsider->id]))->assertNotFound();
        $this->actingAs($this->teacher)->get(route($route, [$this->course, 'siswa' => $this->other->id]))->assertOk();
    }

    $this->actingAs($this->teacher)->get(route('courses.recap', $this->course))->assertInertia(fn (Assert $page) => $page
        ->where('student', null)
        ->has('students', 2)
        ->where('students.0.name', 'Alya Putri')
        ->where('students.0.pending', 1));
});

test('the recap includes exam scores and attendance', function () {
    app(AddonManager::class)->install(AttendanceAddon::ID, User::factory()->admin()->create());

    $column = new GradeColumn(['title' => 'PTS Ganjil', 'category' => 'midterm', 'max_points' => 100, 'graded_at' => '2026-10-01']);
    $column->forceFill(['space_id' => $this->course->id])->save();
    (new GradeEntry)->forceFill(['grade_column_id' => $column->id, 'student_id' => $this->student->id, 'score' => 77.5])->save();

    $session = new AttendanceSession;
    $session->forceFill(['space_id' => $this->course->id, 'created_by' => $this->teacher->id, 'title' => 'Pertemuan 1', 'date' => '2026-12-01'])->save();
    (new AttendanceRecord)->forceFill(['session_id' => $session->id, 'student_id' => $this->student->id, 'status' => 'sick'])->save();

    $this->actingAs($this->student)->get(route('courses.recap', $this->course))->assertInertia(fn (Assert $page) => $page
        ->where('grades.0.title', 'PTS Ganjil')
        ->where('grades.0.score', 77.5)
        ->where('attendance.sick', 1)
        ->where('attendance.totalSessions', 1));
});

test('recaps are saved as PDF files', function () {
    Item::factory()->assignment()->for($this->course, 'space')->create(['title' => '<script>alert(1)</script> Laporan <img src="file:///etc/passwd">']);

    $responses = [
        $this->actingAs($this->student)->get(route('courses.recap.pdf', $this->course)),
        $this->actingAs($this->student)->get(route('courses.recap.pdf', [$this->course, 'status' => 'pending'])),
        $this->actingAs($this->student)->get(route('student.recap.pdf')),
        $this->actingAs($this->teacher)->get(route('courses.recap.pdf', $this->course)),
        $this->actingAs($this->teacher)->get(route('courses.recap.pdf', [$this->course, 'semua' => 1])),
    ];

    foreach ($responses as $response) {
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        expect($response->getContent())->toStartWith('%PDF-');
    }

    expect($responses[0]->headers->get('Content-Disposition'))->toStartWith('attachment; filename="rekap-tugas-ipa-viii-a-alya-putri-')
        // One page for each student.
        ->and(substr_count((string) $responses[4]->getContent(), '/Type /Page'.PHP_EOL))->toBe(2);

    $this->actingAs($this->student)->get(route('courses.recap.pdf', [$this->course, 'status' => 'lain']))->assertSessionHasErrors('status');
    // A student cannot use the teacher's options to get the class.
    $own = $this->actingAs($this->student)->get(route('courses.recap.pdf', [$this->course, 'semua' => 1]));
    expect(substr_count((string) $own->getContent(), '/Type /Page'.PHP_EOL))->toBe(1);
});

test('H5P made by students is not a task', function () {
    $item = Item::factory()->for($this->course, 'space')->create(['type' => 'h5p']);
    $item->h5pPackage()->make()->forceFill(['storage_dir' => 'x', 'original_name' => 'x.h5p', 'size' => 1, 'metadata' => ['student_authored' => true]])->save();

    $this->actingAs($this->student)->get(route('courses.recap', $this->course))->assertInertia(fn (Assert $page) => $page->has('rows', 0));
});
