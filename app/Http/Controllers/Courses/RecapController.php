<?php

namespace App\Http\Controllers\Courses;

use App\Http\Controllers\Controller;
use App\Models\Space;
use App\Models\User;
use App\Support\AttendanceRecap;
use App\Support\CourseOverview;
use App\Support\CreationContext;
use App\Support\GradebookBuilder;
use App\Support\Pdf;
use App\Support\TaskRecap;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Recap tab. Students see a table of their own tasks; teachers see all
 * students and can open the table of each one. Both can be saved as a PDF.
 *
 * @phpstan-import-type TaskRow from TaskRecap
 */
class RecapController extends Controller
{
    private const array FILTERS = ['all', 'pending', 'overdue', 'done'];

    public function index(Request $request, Space $course, TaskRecap $recap, CourseOverview $overview): Response
    {
        Gate::authorize('view', $course);

        /** @var User $user */
        $user = $request->user();
        $canManage = $user->can('manage', $course);
        $student = $this->student($request, $course, $user, $canManage);

        $props = [
            'course' => CourseController::coursePayload($course, $canManage),
            'context' => CreationContext::forCourse($course, $user, 'grades')->toArray(),
            'breadcrumbs' => [
                ['title' => $course->name, 'href' => route('courses.show', $course)],
                ['title' => __('Recap'), 'href' => route('courses.recap', $course)],
            ],
            'student' => null,
            'students' => null,
        ];

        if ($student === null) {
            $students = $overview->students($course);

            return Inertia::render('courses/Recap', [
                ...$props,
                'students' => $students,
                'hasAttendance' => array_filter(array_column($students, 'attendanceRate'), is_numeric(...)) !== [],
            ]);
        }

        $rows = $recap->forStudent($student, [$course->id]);

        return Inertia::render('courses/Recap', [
            ...$props,
            'student' => ['id' => $student->id, 'name' => $student->name, 'username' => $student->username],
            'rows' => $rows,
            'summary' => TaskRecap::summary($rows),
            'grades' => $this->grades($course, $student),
            'attendance' => AttendanceRecap::forCourse($course, collect([$student]))[$student->id] ?? null,
        ]);
    }

    /**
     * One student (?siswa=), every student on a page of their own (?semua=1),
     * or the class list.
     */
    public function pdf(Request $request, Space $course, TaskRecap $recap, CourseOverview $overview): HttpResponse
    {
        Gate::authorize('view', $course);

        $data = $request->validate([
            'status' => ['nullable', Rule::in(self::FILTERS)],
            'semua' => ['nullable', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $canManage = $user->can('manage', $course);
        $student = $this->student($request, $course, $user, $canManage);
        $filter = $data['status'] ?? 'all';
        $teachers = $course->users()->wherePivot('role', 'teacher')->orderBy('name')->pluck('name')->implode(', ');

        if ($student === null && ! $request->boolean('semua')) {
            $students = $overview->students($course);

            return Pdf::download('pdf.course-recap', [
                'courseName' => $this->courseTitle($course),
                'teachers' => $teachers,
                'students' => $students,
                'taskCount' => $students[0]['total'] ?? 0,
                'hasAttendance' => array_filter(array_column($students, 'attendanceRate'), is_numeric(...)) !== [],
            ], 'rekap-tugas-'.$course->name);
        }

        $all = $student !== null
            ? [['student' => $student, 'rows' => $recap->forStudent($student, [$course->id])]]
            : $recap->forCourse($course);
        $attendance = AttendanceRecap::forCourse($course, collect(array_column($all, 'student')));

        return Pdf::download('pdf.student-recap', [
            'courseName' => $this->courseTitle($course),
            'teachers' => $teachers,
            'filterLabel' => self::filterLabel($filter),
            'showCourse' => false,
            'pages' => array_map(fn (array $entry) => [
                'student' => $entry['student'],
                'summary' => TaskRecap::summary($entry['rows']),
                'rows' => self::filter($entry['rows'], $filter),
                'grades' => $this->grades($course, $entry['student']),
                'attendance' => $attendance[$entry['student']->id] ?? null,
            ], $all),
        ], 'rekap-tugas-'.$course->name.($student !== null ? '-'.$student->name : '-semua-siswa'));
    }

    /**
     * @param  list<TaskRow>  $rows
     * @return list<TaskRow>
     */
    public static function filter(array $rows, string $filter): array
    {
        return array_values(array_filter($rows, fn (array $row) => match ($filter) {
            'done' => $row['done'],
            'pending' => ! $row['done'],
            'overdue' => $row['overdue'],
            default => true,
        }));
    }

    public static function filterLabel(string $filter): string
    {
        return match ($filter) {
            'done' => 'Hanya yang sudah dikerjakan',
            'pending' => 'Hanya yang belum dikerjakan',
            'overdue' => 'Hanya yang lewat tenggat',
            default => 'Semua tugas',
        };
    }

    /**
     * Whose recap is asked for: students only ever get their own.
     */
    private function student(Request $request, Space $course, User $user, bool $canManage): ?User
    {
        $id = $request->integer('siswa') ?: null;

        if (! $canManage) {
            abort_if($id !== null && $id !== $user->id, 403);

            return $user;
        }

        return $id === null ? null : TaskRecap::students($course)->firstWhere('id', $id) ?? abort(404);
    }

    private function courseTitle(Space $course): string
    {
        return implode(' · ', array_filter([$course->name, $course->section, $course->subject]));
    }

    /**
     * Scores that are not tasks in Falcon: exams, mid-term and practice.
     *
     * @return list<array<string, mixed>>
     */
    private function grades(Space $course, User $student): array
    {
        return (new GradebookBuilder)->manualGrades($course, $student);
    }
}
