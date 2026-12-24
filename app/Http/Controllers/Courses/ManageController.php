<?php

namespace App\Http\Controllers\Courses;

use App\Actions\Courses\DuplicateCourse;
use App\Actions\Courses\RemindStudents;
use App\Http\Controllers\Controller;
use App\Models\CourseSchedule;
use App\Models\Item;
use App\Models\Space;
use App\Models\User;
use App\Support\CourseOverview;
use App\Support\CreationContext;
use App\Support\TaskRecap;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Manage tab (Kelola), for teachers: how the class is doing, reminders,
 * lesson times, class details and copying the class.
 */
class ManageController extends Controller
{
    public function show(Request $request, Space $course, CourseOverview $overview): Response
    {
        Gate::authorize('manage', $course);

        /** @var User $user */
        $user = $request->user();
        $data = $overview->build($course);

        return Inertia::render('courses/Manage', [
            'course' => CourseController::coursePayload($course, true),
            'context' => CreationContext::forCourse($course, $user, 'stream')->toArray(),
            'breadcrumbs' => [
                ['title' => $course->name, 'href' => route('courses.show', $course)],
                ['title' => __('Manage'), 'href' => route('courses.manage', $course)],
            ],
            'totals' => $data['totals'],
            'attention' => $data['attention'],
            'tasks' => $data['tasks'],
            'schedules' => $course->schedules()->get()->map(fn (CourseSchedule $schedule) => [
                'id' => $schedule->id,
                'weekday' => $schedule->weekday,
                'startsAt' => $schedule->starts_at,
                'endsAt' => $schedule->ends_at,
                'room' => $schedule->room,
            ])->values(),
        ]);
    }

    /**
     * Remind the students who have not done a task yet, at most once an hour.
     */
    public function remind(Space $course, Item $item, RemindStudents $remind): RedirectResponse
    {
        Gate::authorize('manage', $course);
        abort_unless($item->space_id === $course->id && $item->isPublished() && ($item->isAssignment() || $item->isH5p()) && ! TaskRecap::isStudentWork($item), 404);

        if (! Cache::add('task-reminder:'.$item->id, true, now()->addHour())) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('Students were reminded of this task less than an hour ago.')]);

            return back();
        }

        $count = $remind->handle($item);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $count === 0
                ? __('All students have done this task.')
                : __('Reminder sent to :count students.', ['count' => $count]),
        ]);

        return back();
    }

    public function duplicate(Request $request, Space $course, DuplicateCourse $duplicate): RedirectResponse
    {
        Gate::authorize('manage', $course);
        Gate::authorize('create', Space::class);

        /** @var array{name: string, section?: string|null, subject?: string|null} $data */
        $data = $request->validate(CourseController::RULES);

        /** @var User $user */
        $user = $request->user();
        $copy = $duplicate->handle($course, $user, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Class copied. The classwork is saved as drafts.')]);

        return redirect()->route('courses.classwork', $copy);
    }
}
