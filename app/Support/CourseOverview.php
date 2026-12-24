<?php

namespace App\Support;

use App\Enums\ItemType;
use App\Models\Space;
use App\Models\User;

/**
 * How a class is doing, for its teachers: progress per student and per task,
 * and which students need attention.
 *
 * @phpstan-import-type TaskRow from TaskRecap
 *
 * @phpstan-type StudentRow array{id: int, name: string, username: string, total: int, done: int, pending: int, overdue: int, late: int, average: float|null, attendanceRate: float|null, missed: int}
 */
final class CourseOverview
{
    /** From here on a student is listed as needing attention. */
    private const int LOW_AVERAGE = 60;

    private const int LOW_ATTENDANCE = 75;

    private const int MANY_OVERDUE = 2;

    public function __construct(private readonly TaskRecap $recap) {}

    /**
     * @return list<StudentRow>
     */
    public function students(Space $course): array
    {
        return $this->studentRows($course, $this->recap->forCourse($course));
    }

    /**
     * @return array{
     *     students: list<StudentRow>,
     *     attention: list<array{id: int, name: string, reasons: list<string>}>,
     *     tasks: list<array{id: int, title: string, type: string, dueAt: string|null, done: int, total: int, toGrade: int}>,
     *     totals: array{students: int, tasks: int, completion: int|null, toGrade: int, average: float|null}
     * }
     */
    public function build(Space $course): array
    {
        $entries = $this->recap->forCourse($course);
        $students = $this->studentRows($course, $entries);
        $tasks = $this->taskRows($course, $entries);
        $averages = array_filter(array_column($students, 'average'), is_numeric(...));
        $possible = array_sum(array_column($students, 'total'));

        return [
            'students' => $students,
            'attention' => $this->attention($students),
            'tasks' => $tasks,
            'totals' => [
                'students' => count($students),
                'tasks' => count($tasks),
                'completion' => $possible === 0 ? null : (int) round(array_sum(array_column($students, 'done')) / $possible * 100),
                'toGrade' => array_sum(array_column($tasks, 'toGrade')),
                'average' => $averages === [] ? null : round(array_sum($averages) / count($averages), 1),
            ],
        ];
    }

    /**
     * @param  list<array{student: User, rows: list<TaskRow>}>  $entries
     * @return list<StudentRow>
     */
    private function studentRows(Space $course, array $entries): array
    {
        $attendance = AttendanceRecap::forCourse($course, collect(array_column($entries, 'student')));

        return array_map(fn (array $entry) => [
            'id' => $entry['student']->id,
            'name' => $entry['student']->name,
            'username' => $entry['student']->username,
            ...TaskRecap::summary($entry['rows']),
            'attendanceRate' => $attendance[$entry['student']->id]['rate'] ?? null,
            'missed' => isset($attendance[$entry['student']->id]) ? $attendance[$entry['student']->id]['totalSessions'] - $attendance[$entry['student']->id]['present'] : 0,
        ], $entries);
    }

    /**
     * Listed even when the class has no students yet.
     *
     * @param  list<array{student: User, rows: list<TaskRow>}>  $entries
     * @return list<array{id: int, title: string, type: string, dueAt: string|null, done: int, total: int, toGrade: int}>
     */
    private function taskRows(Space $course, array $entries): array
    {
        $tasks = [];

        foreach (TaskRecap::tasks([$course->id]) as $index => $item) {
            $done = $toGrade = 0;

            foreach ($entries as $entry) {
                $row = $entry['rows'][$index];
                $done += $row['done'] ? 1 : 0;
                // Turned in, but not returned by the teacher yet.
                $toGrade += $item->type === ItemType::Assignment && $row['state'] === 'done' && ! $row['returned'] ? 1 : 0;
            }

            $tasks[] = [
                'id' => $item->id,
                'title' => $item->title,
                'type' => $item->type->value,
                'dueAt' => $item->due_at?->toIso8601String(),
                'done' => $done,
                'total' => count($entries),
                'toGrade' => $toGrade,
            ];
        }

        return $tasks;
    }

    /**
     * @param  list<StudentRow>  $students
     * @return list<array{id: int, name: string, reasons: list<string>}>
     */
    private function attention(array $students): array
    {
        $result = [];

        foreach ($students as $student) {
            $reasons = array_values(array_filter([
                $student['overdue'] >= self::MANY_OVERDUE
                    ? (string) __(':count tasks past the deadline', ['count' => $student['overdue']]) : null,
                $student['average'] !== null && $student['average'] < self::LOW_AVERAGE
                    ? (string) __('Average score :average%', ['average' => str_replace('.', ',', (string) $student['average'])]) : null,
                $student['attendanceRate'] !== null && $student['attendanceRate'] < self::LOW_ATTENDANCE && $student['missed'] > 1
                    ? (string) __('Attendance :rate%', ['rate' => str_replace('.', ',', (string) $student['attendanceRate'])]) : null,
            ]));

            if ($reasons !== []) {
                $result[] = ['id' => $student['id'], 'name' => $student['name'], 'reasons' => $reasons, 'rank' => [count($reasons), $student['overdue']]];
            }
        }

        usort($result, fn (array $a, array $b) => $b['rank'] <=> $a['rank']);

        return array_map(fn (array $entry) => ['id' => $entry['id'], 'name' => $entry['name'], 'reasons' => $entry['reasons']], $result);
    }
}
