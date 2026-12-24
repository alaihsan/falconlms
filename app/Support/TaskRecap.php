<?php

namespace App\Support;

use App\Enums\ItemType;
use App\Enums\MemberRole;
use App\Enums\SubmissionStatus;
use App\Models\H5pAttempt;
use App\Models\Item;
use App\Models\Space;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Who has done which task. The recap tables, the calendar, the to-do list
 * and the reminders all ask this class, so they never disagree.
 *
 * A task is a published assignment or H5P activity of a class. An assignment
 * is done when it was turned in; H5P is done after one completed attempt.
 *
 * @phpstan-type TaskRow array{
 *     id: int, type: string, typeLabel: string, title: string, topic: string|null,
 *     courseId: int, courseName: string, publishedAt: string|null, dueAt: string|null,
 *     state: 'graded'|'done'|'draft'|'todo', done: bool, late: bool, overdue: bool, returned: bool,
 *     statusLabel: string, timing: string|null, doneAt: string|null, files: int, attempts: int,
 *     score: float|null, maxPoints: int|null, feedback: string|null, url: string
 * }
 */
final class TaskRecap
{
    /**
     * Published tasks of the given classes, the nearest deadline first and
     * tasks without a deadline last.
     *
     * @param  array<int, int>  $courseIds
     * @return Collection<int, Item>
     */
    public static function tasks(array $courseIds): Collection
    {
        return Item::query()
            ->with(['space:id,name', 'topic:id,name', 'h5pPackage:id,item_id,metadata'])
            ->whereIn('space_id', $courseIds)
            ->whereIn('type', [ItemType::Assignment, ItemType::H5p])
            ->published()
            ->orderByRaw('due_at is null, due_at')
            ->orderBy('published_at')
            ->orderBy('id')
            ->get()
            ->reject(fn (Item $item) => self::isStudentWork($item))
            ->values();
    }

    /**
     * H5P that students made themselves is shown to the class, not assigned.
     */
    public static function isStudentWork(Item $item): bool
    {
        return $item->isH5p() && ! empty($item->h5pPackage?->metadata['student_authored']);
    }

    /**
     * One student's tasks in the given classes.
     *
     * @param  array<int, int>  $courseIds
     * @return list<TaskRow>
     */
    public function forStudent(User $student, array $courseIds): array
    {
        $tasks = self::tasks($courseIds);
        $work = $this->work($tasks, $student->id);

        $rows = [];

        foreach ($tasks as $item) {
            $rows[] = $this->row($item, $work[$item->id][$student->id] ?? null);
        }

        return $rows;
    }

    /**
     * Every student of a class with their tasks.
     *
     * @return list<array{student: User, rows: list<TaskRow>}>
     */
    public function forCourse(Space $course): array
    {
        $tasks = self::tasks([$course->id]);
        $work = $this->work($tasks);
        $result = [];

        foreach (self::students($course) as $student) {
            $rows = [];

            foreach ($tasks as $item) {
                $rows[] = $this->row($item, $work[$item->id][$student->id] ?? null);
            }

            $result[] = ['student' => $student, 'rows' => $rows];
        }

        return $result;
    }

    /**
     * Students of the class who have not done the task yet.
     *
     * @return Collection<int, User>
     */
    public function studentsWithout(Item $item): Collection
    {
        $work = $this->work(new Collection([$item]))[$item->id] ?? [];

        return self::students($item->space)
            ->reject(fn (User $student) => $this->row($item, $work[$student->id] ?? null)['done'])
            ->values();
    }

    /**
     * How many students of each class did each task, by task id.
     *
     * @param  Collection<int, Item>  $tasks
     * @return array<int, int>
     */
    public function doneCounts(Collection $tasks): array
    {
        $students = DB::table('space_members')
            ->whereIn('space_id', $tasks->pluck('space_id')->unique())
            ->where('role', MemberRole::Student->value)
            ->get(['space_id', 'user_id'])
            ->groupBy('space_id');
        $work = $this->work($tasks);
        $counts = [];

        foreach ($tasks as $item) {
            $counts[$item->id] = 0;

            foreach ($students->get($item->space_id) ?? [] as $member) {
                $done = $this->row($item, $work[$item->id][(int) $member->user_id] ?? null)['done'];
                $counts[$item->id] += $done ? 1 : 0;
            }
        }

        return $counts;
    }

    /**
     * @return Collection<int, User>
     */
    public static function students(Space $course): Collection
    {
        return $course->users()
            ->wherePivot('role', MemberRole::Student->value)
            ->orderBy('name')
            ->get(['users.id', 'users.name', 'users.username']);
    }

    /**
     * @param  list<TaskRow>  $rows
     * @return array{total: int, done: int, pending: int, overdue: int, late: int, average: float|null}
     */
    public static function summary(array $rows): array
    {
        $count = fn (string $flag): int => count(array_filter($rows, fn (array $row) => $row[$flag] === true));
        $percentages = [];

        foreach ($rows as $row) {
            if ($row['score'] !== null && $row['maxPoints'] !== null && $row['maxPoints'] > 0) {
                $percentages[] = $row['score'] / $row['maxPoints'] * 100;
            }
        }

        return [
            'total' => count($rows),
            'done' => $count('done'),
            'pending' => count($rows) - $count('done'),
            'overdue' => $count('overdue'),
            'late' => $count('late'),
            'average' => $percentages === [] ? null : round(array_sum($percentages) / count($percentages), 1),
        ];
    }

    /**
     * Submissions and H5P attempts, by item id and student id.
     *
     * @param  Collection<int, Item>  $tasks
     * @return array<int, array<int, array{submission?: Submission, attempts?: int, best?: float|null, first?: Carbon|null, last?: Carbon|null}>>
     */
    private function work(Collection $tasks, ?int $studentId = null): array
    {
        $work = [];
        $ids = $tasks->modelKeys();

        $submissions = Submission::query()
            ->withCount('attachments')
            ->whereIn('item_id', $ids)
            ->when($studentId, fn ($query) => $query->where('student_id', $studentId))
            ->get();

        foreach ($submissions as $submission) {
            $work[$submission->item_id][$submission->student_id]['submission'] = $submission;
        }

        $attempts = H5pAttempt::query()
            ->toBase()
            ->selectRaw('item_id, student_id, count(*) as total, max(scaled_score) as best, min(coalesce(completed_at, created_at)) as first_at, max(coalesce(completed_at, created_at)) as last_at')
            ->whereIn('item_id', $ids)
            ->when($studentId, fn ($query) => $query->where('student_id', $studentId))
            ->groupBy('item_id', 'student_id')
            ->get();

        foreach ($attempts as $attempt) {
            $entry = &$work[(int) $attempt->item_id][(int) $attempt->student_id];
            $entry['attempts'] = (int) $attempt->total;
            $entry['best'] = $attempt->best === null ? null : (float) $attempt->best;
            $entry['first'] = $attempt->first_at === null ? null : Carbon::parse((string) $attempt->first_at);
            $entry['last'] = $attempt->last_at === null ? null : Carbon::parse((string) $attempt->last_at);
            unset($entry);
        }

        return $work;
    }

    /**
     * @param  array{submission?: Submission, attempts?: int, best?: float|null, first?: Carbon|null, last?: Carbon|null}|null  $work
     * @return TaskRow
     */
    private function row(Item $item, ?array $work): array
    {
        $submission = $work['submission'] ?? null;
        $attempts = $work['attempts'] ?? 0;
        $files = $submission === null ? 0 : (int) $submission->getAttribute('attachments_count');
        $returned = $submission?->status === SubmissionStatus::Returned;
        // Students see a score once the teacher has returned the work.
        $score = $returned && $submission->score !== null ? (float) $submission->score : null;

        if ($item->isH5p()) {
            $score ??= $work['best'] ?? null;
            $done = $attempts > 0 || $score !== null;
            $finishedAt = $work['first'] ?? $submission?->turned_in_at;
            $doneAt = $work['last'] ?? $submission?->turned_in_at;
        } else {
            // A teacher can also return work that was handed in on paper.
            $done = $submission?->isTurnedIn() ?? false;
            $finishedAt = $doneAt = $submission?->isTurnedIn() ? $submission->turned_in_at : null;
        }

        $late = $done && $finishedAt !== null && $item->due_at !== null && $finishedAt->gt($item->due_at);
        $overdue = ! $done && $item->due_at !== null && $item->due_at->isPast();

        $state = match (true) {
            $done && $score !== null => 'graded',
            $done => 'done',
            $files > 0 || filled($submission?->body) => 'draft',
            default => 'todo',
        };

        return [
            'id' => $item->id,
            'type' => $item->type->value,
            'typeLabel' => $item->isH5p() ? (string) __('H5P activity') : (string) __('Assignment'),
            'title' => $item->title,
            'topic' => $item->topic?->name,
            'courseId' => $item->space_id,
            'courseName' => $item->space->name,
            'publishedAt' => $item->published_at?->toIso8601String(),
            'dueAt' => $item->due_at?->toIso8601String(),
            'state' => $state,
            'done' => $done,
            'late' => $late,
            'overdue' => $overdue,
            'returned' => $returned,
            'statusLabel' => match (true) {
                $item->isH5p() => $done ? (string) __('Done') : (string) __('Not done yet'),
                $done => $files > 0 ? (string) __('Uploaded') : (string) __('Turned in'),
                // Files are there, but the student forgot to press "Turn in".
                $state === 'draft' => (string) __('Not turned in yet'),
                default => (string) __('Not uploaded yet'),
            },
            'timing' => match (true) {
                $late => (string) __('Late'),
                $overdue => (string) __('Past the deadline'),
                $done && $item->due_at !== null && $finishedAt !== null => (string) __('On time'),
                default => null,
            },
            'doneAt' => $doneAt?->toIso8601String(),
            'files' => $files,
            'attempts' => $attempts,
            'score' => $score,
            'maxPoints' => $item->max_points ?? ($item->isH5p() && $score !== null ? 100 : null),
            'feedback' => $returned ? $submission->feedback : null,
            'url' => route('items.show', $item),
        ];
    }
}
