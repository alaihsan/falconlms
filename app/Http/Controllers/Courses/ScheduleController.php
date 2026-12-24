<?php

namespace App\Http\Controllers\Courses;

use App\Enums\MemberRole;
use App\Http\Controllers\Controller;
use App\Models\CourseSchedule;
use App\Models\Space;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * The weekly lesson times of a class.
 */
class ScheduleController extends Controller
{
    public function store(Request $request, Space $course): RedirectResponse
    {
        Gate::authorize('manage', $course);
        abort_if($course->schedules()->count() >= 30, 422);

        /** @var array{weekday: int|string, starts_at: string, ends_at: string, room?: string|null} $data */
        $data = $request->validate([
            'weekday' => ['required', 'integer', 'between:1,7'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'room' => ['nullable', 'string', 'max:50'],
        ]);

        $schedule = $course->schedules()->create($data);
        $clash = $this->clash($course, $schedule);

        // The timetable may really be like this (team teaching), so only warn.
        Inertia::flash('toast', $clash === null
            ? ['type' => 'success', 'message' => __('Lesson time saved.')]
            : ['type' => 'warning', 'message' => __('Saved, but this overlaps with :course (:time).', [
                'course' => $clash->space->name,
                'time' => $clash->starts_at.'–'.$clash->ends_at,
            ])]);

        return back();
    }

    public function destroy(CourseSchedule $schedule): RedirectResponse
    {
        Gate::authorize('manage', $schedule->space);

        $schedule->delete();

        return back();
    }

    /**
     * Another active class of the same teachers, or in the same room, at that time.
     */
    private function clash(Space $course, CourseSchedule $schedule): ?CourseSchedule
    {
        $teachers = $course->members()->where('role', MemberRole::Teacher)->pluck('user_id');

        return CourseSchedule::query()
            ->with('space')
            ->whereKeyNot($schedule->id)
            ->where('weekday', $schedule->weekday)
            ->where('starts_at', '<', $schedule->ends_at)
            ->where('ends_at', '>', $schedule->starts_at)
            ->whereHas('space', fn ($query) => $query->whereNull('archived_at'))
            ->where(fn ($query) => $query
                ->whereHas('space.members', fn ($members) => $members->where('role', MemberRole::Teacher)->whereIn('user_id', $teachers))
                ->when($schedule->room, fn ($inner) => $inner->orWhere('room', $schedule->room)))
            ->first();
    }
}
