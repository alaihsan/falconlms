<?php

namespace App\Support;

use App\Enums\GradeCategory;
use App\Enums\MemberRole;
use App\Enums\SubmissionStatus;
use App\Models\GradeEntry;
use App\Models\Item;
use App\Models\Space;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Assembles the gradebook grid for a class: automatic columns from graded
 * assignments plus manual columns (ulangan, PTS, PAS, praktik), along with
 * per-student and per-column averages.
 */
class GradebookBuilder
{
    /**
     * Full class grid for teachers and administrators.
     *
     * @return array{
     *     columns: list<array<string, mixed>>,
     *     students: list<array<string, mixed>>,
     *     overallAverage: float|null,
     * }
     */
    public function forTeacher(Space $course): array
    {
        $students = $course->users()
            ->wherePivot('role', MemberRole::Student->value)
            ->orderBy('name')
            ->get(['users.id', 'users.name', 'users.username']);

        $assignments = $course->items()
            ->gradable()
            ->with('topic')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $manualColumns = $course->gradeColumns()->get();

        $submissions = $assignments->isEmpty()
            ? collect()
            : Submission::query()
                ->whereIn('item_id', $assignments->pluck('id'))
                ->get()
                ->groupBy('item_id');

        $entries = $manualColumns->isEmpty()
            ? collect()
            : GradeEntry::query()
                ->whereIn('grade_column_id', $manualColumns->pluck('id'))
                ->get()
                ->groupBy('grade_column_id');

        $columns = [];
        $columnMeta = [];

        foreach ($assignments as $item) {
            /** @var Collection<int, Submission> $itemSubmissions */
            $itemSubmissions = ($submissions->get($item->id) ?? collect())->keyBy('student_id');
            $scores = [];
            $unreturnedCount = 0;

            foreach ($students as $student) {
                $submission = $itemSubmissions->get($student->id);

                if ($submission && $submission->score !== null) {
                    $scores[] = (float) $submission->score;

                    if ($submission->status !== SubmissionStatus::Returned) {
                        $unreturnedCount++;
                    }
                }
            }

            $key = 'assignment:'.$item->id;
            $maxPoints = $item->max_points ?? 100;
            $average = $scores !== [] ? round(array_sum($scores) / count($scores), 1) : null;

            $columns[] = [
                'key' => $key,
                'kind' => 'assignment',
                'id' => $item->id,
                'title' => $item->title,
                'category' => GradeCategory::Assignment->value,
                'categoryLabel' => GradeCategory::Assignment->label(),
                'maxPoints' => $maxPoints,
                'date' => $item->due_at?->toIso8601String(),
                'isPublished' => $item->isPublished(),
                'topic' => $item->topic?->name,
                'unreturnedCount' => $unreturnedCount,
                'average' => $average,
            ];

            $columnMeta[$key] = ['kind' => 'assignment', 'item' => $item, 'maxPoints' => $maxPoints, 'submissions' => $itemSubmissions];
        }

        foreach ($manualColumns as $column) {
            /** @var Collection<int, GradeEntry> $colEntries */
            $colEntries = ($entries->get($column->id) ?? collect())->keyBy('student_id');
            $scores = [];

            foreach ($students as $student) {
                $entry = $colEntries->get($student->id);

                if ($entry && $entry->score !== null) {
                    $scores[] = (float) $entry->score;
                }
            }

            $key = 'column:'.$column->id;
            $average = $scores !== [] ? round(array_sum($scores) / count($scores), 1) : null;

            $columns[] = [
                'key' => $key,
                'kind' => 'column',
                'id' => $column->id,
                'title' => $column->title,
                'category' => $column->category->value,
                'categoryLabel' => $column->category->label(),
                'maxPoints' => $column->max_points,
                'date' => $column->graded_at?->format('Y-m-d'),
                'isPublished' => true,
                'topic' => null,
                'unreturnedCount' => 0,
                'average' => $average,
            ];

            $columnMeta[$key] = ['kind' => 'column', 'column' => $column, 'maxPoints' => $column->max_points, 'entries' => $colEntries];
        }

        $studentRows = [];
        $studentAverages = [];

        foreach ($students as $student) {
            $cells = [];
            $percentages = [];

            foreach ($columnMeta as $key => $meta) {
                if ($meta['kind'] === 'assignment') {
                    /** @var Item $item */
                    $item = $meta['item'];
                    /** @var Submission|null $submission */
                    $submission = $meta['submissions']->get($student->id);
                    $score = $submission?->score !== null ? (float) $submission->score : null;

                    $cells[$key] = [
                        'score' => $score,
                        'status' => $submission?->status->value ?? 'assigned',
                        'isLate' => $submission?->isLate($item) ?? false,
                        'note' => $submission?->feedback,
                        'returned' => $submission?->status === SubmissionStatus::Returned,
                    ];

                    if ($score !== null && $meta['maxPoints'] > 0) {
                        $percentages[] = ($score / $meta['maxPoints']) * 100;
                    }
                } else {
                    /** @var GradeEntry|null $entry */
                    $entry = $meta['entries']->get($student->id);
                    $score = $entry?->score !== null ? (float) $entry->score : null;

                    $cells[$key] = [
                        'score' => $score,
                        'status' => null,
                        'isLate' => false,
                        'note' => $entry?->note,
                        'returned' => true,
                    ];

                    if ($score !== null && $meta['maxPoints'] > 0) {
                        $percentages[] = ($score / $meta['maxPoints']) * 100;
                    }
                }
            }

            $avg = $percentages !== [] ? round(array_sum($percentages) / count($percentages), 1) : null;

            if ($avg !== null) {
                $studentAverages[] = $avg;
            }

            $studentRows[] = [
                'id' => $student->id,
                'name' => $student->name,
                'username' => $student->username,
                'cells' => $cells,
                'average' => $avg,
                'gradedCount' => count($percentages),
            ];
        }

        $overallAverage = $studentAverages !== []
            ? round(array_sum($studentAverages) / count($studentAverages), 1)
            : null;

        return [
            'columns' => $columns,
            'students' => $studentRows,
            'overallAverage' => $overallAverage,
        ];
    }

    /**
     * Personal grade summary for a single student.
     * Assignment scores stay hidden until the teacher returns them.
     *
     * @return array{
     *     items: list<array<string, mixed>>,
     *     average: float|null,
     * }
     */
    public function forStudent(Space $course, User $student): array
    {
        $assignments = $course->items()
            ->gradable()
            ->published()
            ->with('topic')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $submissions = $assignments->isEmpty()
            ? collect()
            : Submission::query()
                ->where('student_id', $student->id)
                ->whereIn('item_id', $assignments->pluck('id'))
                ->get()
                ->keyBy('item_id');

        $rows = [];
        $percentages = [];

        foreach ($assignments as $item) {
            /** @var Submission|null $submission */
            $submission = $submissions->get($item->id);
            $returned = $submission?->status === SubmissionStatus::Returned;
            $score = $returned && $submission->score !== null ? (float) $submission->score : null;
            $maxPoints = $item->max_points ?? 100;

            if ($score !== null && $maxPoints > 0) {
                $percentages[] = ($score / $maxPoints) * 100;
            }

            $rows[] = [
                'key' => 'assignment:'.$item->id,
                'kind' => 'assignment',
                'id' => $item->id,
                'title' => $item->title,
                'categoryLabel' => GradeCategory::Assignment->label(),
                'maxPoints' => $maxPoints,
                'date' => $item->due_at?->toIso8601String(),
                'status' => $submission?->status->value ?? 'assigned',
                'score' => $score,
                'note' => $returned ? $submission->feedback : null,
            ];
        }

        foreach ($this->manualGrades($course, $student) as $row) {
            if ($row['score'] !== null && $row['maxPoints'] > 0) {
                $percentages[] = ($row['score'] / $row['maxPoints']) * 100;
            }

            $rows[] = $row;
        }

        return [
            'items' => $rows,
            'average' => $percentages !== [] ? round(array_sum($percentages) / count($percentages), 1) : null,
        ];
    }

    /**
     * One student's scores in the manual columns (ulangan, PTS, PAS, praktik).
     *
     * @return list<array{key: string, kind: 'column', id: int, title: string, categoryLabel: string, maxPoints: int, date: string|null, status: null, score: float|null, note: string|null}>
     */
    public function manualGrades(Space $course, User $student): array
    {
        $columns = $course->gradeColumns()->get();
        $entries = GradeEntry::query()
            ->where('student_id', $student->id)
            ->whereIn('grade_column_id', $columns->pluck('id'))
            ->get()
            ->keyBy('grade_column_id');
        $rows = [];

        foreach ($columns as $column) {
            $entry = $entries->get($column->id);

            $rows[] = [
                'key' => 'column:'.$column->id,
                'kind' => 'column',
                'id' => $column->id,
                'title' => $column->title,
                'categoryLabel' => $column->category->label(),
                'maxPoints' => $column->max_points,
                'date' => $column->graded_at?->format('Y-m-d'),
                'status' => null,
                'score' => $entry?->score !== null ? (float) $entry->score : null,
                'note' => $entry?->note,
            ];
        }

        return $rows;
    }
}
