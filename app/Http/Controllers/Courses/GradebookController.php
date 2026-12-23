<?php

namespace App\Http\Controllers\Courses;

use App\Actions\Submissions\SubmissionWorkflow;
use App\Enums\GradeCategory;
use App\Enums\MemberRole;
use App\Enums\SubmissionStatus;
use App\Http\Controllers\Controller;
use App\Models\GradeColumn;
use App\Models\GradeEntry;
use App\Models\Item;
use App\Models\Space;
use App\Models\Submission;
use App\Models\User;
use App\Support\CreationContext;
use App\Support\GradebookBuilder;
use App\Support\SpreadsheetWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Grades tab (Nilai): spreadsheet-like CRUD gradebook for teachers,
 * personal grade summary for students, and CSV/Excel export.
 */
class GradebookController extends Controller
{
    public function index(Request $request, Space $course, GradebookBuilder $builder): Response
    {
        Gate::authorize('view', $course);

        /** @var User $user */
        $user = $request->user();
        $canManage = $user->can('manage', $course);

        $props = [
            'course' => CourseController::coursePayload($course, $canManage),
            'context' => CreationContext::forCourse($course, $user, 'grades')->toArray(),
            'breadcrumbs' => [
                ['title' => $course->name, 'href' => route('courses.show', $course)],
                ['title' => __('Grades'), 'href' => route('courses.grades', $course)],
            ],
            'categories' => collect(GradeCategory::cases())
                ->map(fn (GradeCategory $category) => ['value' => $category->value, 'label' => $category->label()])
                ->values(),
        ];

        if ($canManage) {
            $grid = $builder->forTeacher($course);
            $props['columns'] = $grid['columns'];
            $props['students'] = $grid['students'];
            $props['overallAverage'] = $grid['overallAverage'];
        } else {
            $summary = $builder->forStudent($course, $user);
            $props['myGrades'] = $summary['items'];
            $props['myAverage'] = $summary['average'];
        }

        return Inertia::render('courses/Grades', $props);
    }

    public function storeColumn(Request $request, Space $course): RedirectResponse
    {
        Gate::authorize('manage', $course);

        $data = $this->validatedColumn($request);
        $nextPosition = ((int) $course->gradeColumns()->max('position')) + 1;

        $column = new GradeColumn($data);
        $column->forceFill([
            'space_id' => $course->id,
            'position' => $nextPosition,
            'created_by' => $request->user()->id,
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Grade column added.')]);

        return back();
    }

    public function updateColumn(Request $request, Space $course, GradeColumn $column): RedirectResponse
    {
        Gate::authorize('manage', $course);
        abort_unless($column->space_id === $course->id, 404);

        $column->update($this->validatedColumn($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return back();
    }

    public function destroyColumn(Space $course, GradeColumn $column): RedirectResponse
    {
        Gate::authorize('manage', $course);
        abort_unless($column->space_id === $course->id, 404);

        $column->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Grade column deleted.')]);

        return back();
    }

    /**
     * Save or clear a single cell in the gradebook grid.
     */
    public function updateCell(Request $request, Space $course, SubmissionWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('manage', $course);

        $data = $request->validate([
            'kind' => ['required', Rule::in(['assignment', 'column'])],
            'column_id' => ['required', 'integer'],
            'student_id' => ['required', 'integer'],
            'score' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:5000'],
            'return' => ['boolean'],
        ]);

        /** @var User|null $student */
        $student = $course->users()
            ->wherePivot('role', MemberRole::Student->value)
            ->where('users.id', (int) $data['student_id'])
            ->first();

        abort_if($student === null, 404);

        $score = isset($data['score']) && $data['score'] !== '' ? (float) $data['score'] : null;
        $hasNote = array_key_exists('note', $data);
        $note = $hasNote && is_string($data['note']) && trim($data['note']) !== '' ? trim($data['note']) : null;

        if ($data['kind'] === 'assignment') {
            $item = $course->items()->gradable()->findOrFail((int) $data['column_id']);
            $maxPoints = $item->max_points ?? 100;

            if ($score !== null && $score > $maxPoints) {
                throw ValidationException::withMessages([
                    'score' => __('Score may not exceed :max.', ['max' => $maxPoints]),
                ]);
            }

            $existing = Submission::query()
                ->where('item_id', $item->id)
                ->where('student_id', $student->id)
                ->first();

            $workflow->grade(
                $item,
                $student,
                $score,
                $hasNote ? $note : $existing?->feedback,
                (bool) ($data['return'] ?? false),
                $request->user(),
            );
        } else {
            $column = $course->gradeColumns()->findOrFail((int) $data['column_id']);

            if ($score !== null && $score > $column->max_points) {
                throw ValidationException::withMessages([
                    'score' => __('Score may not exceed :max.', ['max' => $column->max_points]),
                ]);
            }

            $entry = GradeEntry::query()
                ->where('grade_column_id', $column->id)
                ->where('student_id', $student->id)
                ->first();

            $finalNote = $hasNote ? $note : $entry?->note;

            if ($score === null && $finalNote === null) {
                $entry?->delete();
            } else {
                $entry ??= (new GradeEntry)->forceFill([
                    'grade_column_id' => $column->id,
                    'student_id' => $student->id,
                ]);

                $entry->forceFill([
                    'score' => $score,
                    'note' => $finalNote,
                    'graded_by' => $request->user()->id,
                ])->save();
            }
        }

        return back();
    }

    /**
     * Return all graded but unreturned submissions for an assignment column.
     */
    public function returnAssignment(Request $request, Space $course, Item $item, SubmissionWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('manage', $course);
        abort_unless($item->space_id === $course->id && $item->isAssignment(), 404);

        $submissions = Submission::query()
            ->with('student')
            ->where('item_id', $item->id)
            ->whereNotNull('score')
            ->where('status', '!=', SubmissionStatus::Returned->value)
            ->get();

        $count = 0;

        foreach ($submissions as $submission) {
            if ($submission->student === null || $course->roleOf($submission->student) !== MemberRole::Student) {
                continue;
            }

            $workflow->grade(
                $item,
                $submission->student,
                (float) $submission->score,
                $submission->feedback,
                true,
                $request->user(),
            );
            $count++;
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $count > 0
                ? trans_choice(':count grade returned to students.|:count grades returned to students.', $count, ['count' => $count])
                : __('All graded work has already been returned.'),
        ]);

        return back();
    }

    /**
     * Export the class gradebook as CSV or Excel (.xlsx).
     */
    public function export(Request $request, Space $course, GradebookBuilder $builder): HttpResponse
    {
        Gate::authorize('manage', $course);

        $data = $request->validate([
            'format' => ['nullable', Rule::in(['csv', 'xlsx'])],
        ]);

        $format = $data['format'] ?? 'xlsx';
        $grid = $builder->forTeacher($course);

        $headers = ['No', 'Nama Siswa', 'Username / NIS'];

        foreach ($grid['columns'] as $column) {
            $headers[] = $column['title'].' (Max '.$column['maxPoints'].')';
        }

        $headers[] = 'Rata-rata (%)';

        $rows = [];

        foreach ($grid['students'] as $index => $student) {
            $row = [$index + 1, $student['name'], $student['username']];

            foreach ($grid['columns'] as $column) {
                $row[] = $student['cells'][$column['key']]['score'] ?? null;
            }

            $row[] = $student['average'];
            $rows[] = $row;
        }

        $summaryRow = ['', 'Rata-rata Kelas', ''];

        foreach ($grid['columns'] as $column) {
            $summaryRow[] = $column['average'];
        }

        $summaryRow[] = $grid['overallAverage'];

        $slug = Str::slug($course->name) ?: 'kelas';
        $date = now()->format('Y-m-d');

        if ($format === 'csv') {
            $csv = SpreadsheetWriter::toCsv($headers, [...$rows, $summaryRow]);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="nilai-'.$slug.'-'.$date.'.csv"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $metaRows = [
            ['Buku Nilai: '.$course->name],
            array_values(array_filter([
                $course->subject ? 'Mata Pelajaran: '.$course->subject : null,
                $course->section ? 'Kelas/Bagian: '.$course->section : null,
                'Diekspor: '.now()->format('d/m/Y H:i'),
            ])),
        ];

        $xlsx = SpreadsheetWriter::toXlsx($course->name, $metaRows, $headers, $rows, $summaryRow);

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="nilai-'.$slug.'-'.$date.'.xlsx"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{title: string, category: string, max_points: int, graded_at: string|null}
     */
    private function validatedColumn(Request $request): array
    {
        /** @var array{title: string, category: string, max_points: int, graded_at?: string|null} $data */
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::enum(GradeCategory::class)],
            'max_points' => ['required', 'integer', 'min:1', 'max:1000'],
            'graded_at' => ['nullable', 'date'],
        ]);

        return [
            'title' => trim($data['title']),
            'category' => $data['category'],
            'max_points' => (int) $data['max_points'],
            'graded_at' => $data['graded_at'] ?? null,
        ];
    }
}
