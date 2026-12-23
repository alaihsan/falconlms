<?php

use App\Enums\GradeCategory;
use App\Enums\SubmissionStatus;
use App\Models\GradeColumn;
use App\Models\GradeEntry;
use App\Models\Item;
use App\Models\Space;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\SubmissionReturned;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    $this->teacher = User::factory()->teacher()->create();
    $this->studentA = User::factory()->create(['name' => 'Andi Pratama', 'username' => 'andi01']);
    $this->studentB = User::factory()->create(['name' => 'Budi Santoso', 'username' => 'budi02']);
    $this->course = Space::factory()
        ->withTeacher($this->teacher)
        ->withStudents([$this->studentA, $this->studentB])
        ->create(['name' => 'Matematika X IPA 1', 'subject' => 'Matematika', 'section' => 'X IPA 1']);
});

test('graded assignments appear automatically as columns in the gradebook while ungraded items do not', function () {
    $graded = Item::factory()->assignment()->create([
        'space_id' => $this->course->id,
        'title' => 'Tugas Aljabar 1',
        'max_points' => 100,
    ]);
    Item::factory()->assignment()->create([
        'space_id' => $this->course->id,
        'title' => 'Tugas Tanpa Nilai',
        'max_points' => null,
    ]);
    Item::factory()->create([
        'space_id' => $this->course->id,
        'title' => 'Materi Pengantar',
    ]);

    $this->actingAs($this->teacher)->get(route('courses.grades', $this->course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('courses/Grades')
            ->has('columns', 1)
            ->where('columns.0.key', 'assignment:'.$graded->id)
            ->where('columns.0.title', 'Tugas Aljabar 1')
            ->where('columns.0.maxPoints', 100)
            ->has('students', 2),
        );

    // Adding a second graded assignment automatically adds a new column.
    $second = Item::factory()->assignment()->create([
        'space_id' => $this->course->id,
        'title' => 'Tugas Geometri',
        'max_points' => 50,
    ]);

    $this->actingAs($this->teacher)->get(route('courses.grades', $this->course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('columns', 2)
            ->where('columns.1.key', 'assignment:'.$second->id)
            ->where('columns.1.maxPoints', 50),
        );
});

test('teachers can create, update and delete manual grade columns', function () {
    $this->actingAs($this->teacher)->post(route('courses.grades.columns.store', $this->course), [
        'title' => 'Ulangan Harian 1',
        'category' => GradeCategory::Exam->value,
        'max_points' => 100,
        'graded_at' => '2026-10-20',
    ])->assertRedirect();

    $column = GradeColumn::query()->sole();
    expect($column->title)->toBe('Ulangan Harian 1')
        ->and($column->category)->toBe(GradeCategory::Exam)
        ->and($column->max_points)->toBe(100);

    $this->actingAs($this->teacher)->patch(route('courses.grades.columns.update', [$this->course, $column]), [
        'title' => 'PTS Ganjil',
        'category' => GradeCategory::Midterm->value,
        'max_points' => 100,
        'graded_at' => '2026-10-25',
    ])->assertRedirect();

    expect($column->refresh()->title)->toBe('PTS Ganjil')
        ->and($column->category)->toBe(GradeCategory::Midterm);

    $this->actingAs($this->teacher)->delete(route('courses.grades.columns.destroy', [$this->course, $column]))
        ->assertRedirect();

    expect(GradeColumn::query()->count())->toBe(0);
});

test('teachers can edit and clear cells for both assignments and manual columns with accurate averages', function () {
    $assignment = Item::factory()->assignment()->create([
        'space_id' => $this->course->id,
        'title' => 'Tugas 1',
        'max_points' => 50,
    ]);

    $column = (new GradeColumn([
        'title' => 'Ulangan 1',
        'category' => GradeCategory::Exam->value,
        'max_points' => 100,
    ]))->forceFill(['space_id' => $this->course->id, 'position' => 1]);
    $column->save();

    // Score exceeds max points -> validation error.
    $this->actingAs($this->teacher)->put(route('courses.grades.cell', $this->course), [
        'kind' => 'assignment',
        'column_id' => $assignment->id,
        'student_id' => $this->studentA->id,
        'score' => 51,
    ])->assertSessionHasErrors('score');

    // Valid scores: Student A gets 40/50 (80%) and 90/100 (90%) -> average 85%.
    $this->actingAs($this->teacher)->put(route('courses.grades.cell', $this->course), [
        'kind' => 'assignment',
        'column_id' => $assignment->id,
        'student_id' => $this->studentA->id,
        'score' => 40,
        'return' => false,
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->teacher)->put(route('courses.grades.cell', $this->course), [
        'kind' => 'column',
        'column_id' => $column->id,
        'student_id' => $this->studentA->id,
        'score' => 90,
        'note' => 'Sangat baik',
    ])->assertSessionHasNoErrors();

    // Student B gets 50/50 (100%) on assignment.
    $this->actingAs($this->teacher)->put(route('courses.grades.cell', $this->course), [
        'kind' => 'assignment',
        'column_id' => $assignment->id,
        'student_id' => $this->studentB->id,
        'score' => 50,
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->teacher)->get(route('courses.grades', $this->course))
        ->assertInertia(fn (Assert $page) => $page
            ->where('columns.0.average', 45)
            ->where('columns.0.unreturnedCount', 2)
            ->where('columns.1.average', 90)
            ->where('students.0.average', 85)
            ->where('students.1.average', 100)
            ->where('overallAverage', 92.5),
        );

    // Bulk return assignment grades notifies students.
    $this->actingAs($this->teacher)->post(route('courses.grades.return-all', [$this->course, $assignment]))
        ->assertRedirect();

    expect(Submission::query()->where('item_id', $assignment->id)->where('status', SubmissionStatus::Returned)->count())->toBe(2);
    Notification::assertSentTo($this->studentA, SubmissionReturned::class);
    Notification::assertSentTo($this->studentB, SubmissionReturned::class);

    // Clearing a manual column score and note deletes the GradeEntry row.
    $this->actingAs($this->teacher)->put(route('courses.grades.cell', $this->course), [
        'kind' => 'column',
        'column_id' => $column->id,
        'student_id' => $this->studentA->id,
        'score' => null,
        'note' => null,
    ])->assertSessionHasNoErrors();

    expect(GradeEntry::query()->count())->toBe(0);
});

test('students only see their own returned grades and cannot manage or export the gradebook', function () {
    $assignment = Item::factory()->assignment()->create([
        'space_id' => $this->course->id,
        'title' => 'Tugas 1',
        'max_points' => 100,
    ]);

    $column = (new GradeColumn([
        'title' => 'Ulangan 1',
        'category' => GradeCategory::Exam->value,
        'max_points' => 100,
    ]))->forceFill(['space_id' => $this->course->id, 'position' => 1]);
    $column->save();

    // Grade student A without returning the assignment yet.
    $this->actingAs($this->teacher)->put(route('courses.grades.cell', $this->course), [
        'kind' => 'assignment',
        'column_id' => $assignment->id,
        'student_id' => $this->studentA->id,
        'score' => 88,
        'return' => false,
    ]);

    $this->actingAs($this->teacher)->put(route('courses.grades.cell', $this->course), [
        'kind' => 'column',
        'column_id' => $column->id,
        'student_id' => $this->studentA->id,
        'score' => 92,
    ]);

    // Student A sees manual column score (92) but assignment score stays hidden until returned.
    $this->actingAs($this->studentA)->get(route('courses.grades', $this->course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('courses/Grades')
            ->missing('students')
            ->where('myGrades.0.score', null)
            ->where('myGrades.1.score', 92)
            ->where('myAverage', 92),
        );

    // Return assignment -> now Student A sees 88 and average 90.
    $this->actingAs($this->teacher)->post(route('courses.grades.return-all', [$this->course, $assignment]));

    $this->actingAs($this->studentA)->get(route('courses.grades', $this->course))
        ->assertInertia(fn (Assert $page) => $page
            ->where('myGrades.0.score', 88)
            ->where('myAverage', 90),
        );

    // Students cannot mutate or export.
    $this->actingAs($this->studentA)->post(route('courses.grades.columns.store', $this->course), [
        'title' => 'Hack',
        'category' => GradeCategory::Exam->value,
        'max_points' => 100,
    ])->assertForbidden();

    $this->actingAs($this->studentA)->get(route('courses.grades.export', $this->course))->assertForbidden();

    // Outsiders cannot view the gradebook at all.
    $outsider = User::factory()->create();
    $this->actingAs($outsider)->get(route('courses.grades', $this->course))->assertForbidden();
});

test('teachers can export the gradebook to CSV and Excel (.xlsx)', function () {
    $formulaStudent = User::factory()->create(['name' => '=CMD()', 'username' => 'formula01']);
    $this->course->users()->attach($formulaStudent, ['role' => 'student']);

    $assignment = Item::factory()->assignment()->create([
        'space_id' => $this->course->id,
        'title' => 'Tugas 1',
        'max_points' => 100,
    ]);

    $this->actingAs($this->teacher)->put(route('courses.grades.cell', $this->course), [
        'kind' => 'assignment',
        'column_id' => $assignment->id,
        'student_id' => $this->studentA->id,
        'score' => 85,
        'return' => true,
    ]);

    // CSV export
    $csvResponse = $this->actingAs($this->teacher)
        ->get(route('courses.grades.export', ['course' => $this->course, 'format' => 'csv']))
        ->assertOk();

    expect($csvResponse->headers->get('content-type'))->toContain('text/csv');
    $csv = $csvResponse->getContent();
    expect($csv)->toStartWith("\xEF\xBB\xBF")
        ->and($csv)->toContain('Tugas 1 (Max 100)')
        ->and($csv)->toContain('Andi Pratama')
        ->and($csv)->toContain('85')
        ->and($csv)->toContain("'=CMD()");

    // Excel (.xlsx) export
    $xlsxResponse = $this->actingAs($this->teacher)
        ->get(route('courses.grades.export', ['course' => $this->course, 'format' => 'xlsx']))
        ->assertOk();

    expect($xlsxResponse->headers->get('content-type'))
        ->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $tmp = tempnam(sys_get_temp_dir(), 'falcon_test_xlsx_');
    file_put_contents($tmp, $xlsxResponse->getContent());

    $zip = new ZipArchive;
    expect($zip->open($tmp))->toBeTrue();
    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    expect($zip->getFromName('xl/workbook.xml'))->toBeString()
        ->and($zip->getFromName('xl/styles.xml'))->toBeString()
        ->and($sheetXml)->toBeString()
        ->and($sheetXml)->toContain('Andi Pratama')
        ->and($sheetXml)->toContain('Tugas 1 (Max 100)')
        ->and($sheetXml)->toContain('<v>85</v>');
    $zip->close();
    @unlink($tmp);
});
