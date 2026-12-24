<?php

namespace App\Http\Controllers\Calendar;

use App\Enums\CalendarEventKind;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\CalendarEvent;
use App\Models\Space;
use App\Models\User;
use App\Notifications\CalendarEventPosted;
use App\Support\TaskRecap;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class CalendarEventController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $course = $this->place($request, $user);

        $event = new CalendarEvent($this->validated($request));
        $event->forceFill(['space_id' => $course?->id, 'created_by' => $user->id])->save();

        // School events are on everyone's calendar; only classes get a message.
        if ($course !== null) {
            Notification::send(TaskRecap::students($course), new CalendarEventPosted($event));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Event added to the calendar.')]);

        return back();
    }

    public function update(Request $request, CalendarEvent $event): RedirectResponse
    {
        Gate::authorize('update', $event);

        $event->update($this->validated($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return back();
    }

    public function destroy(CalendarEvent $event): RedirectResponse
    {
        Gate::authorize('delete', $event);

        $event->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Deleted.')]);

        return back();
    }

    /**
     * The class the event is for, or null for the whole school (admins only).
     */
    private function place(Request $request, User $user): ?Space
    {
        $id = $request->validate(['space_id' => ['nullable', 'integer']])['space_id'] ?? null;

        if ($id === null) {
            if (! $user->hasRole(Role::Admin)) {
                abort_unless($user->hasRole(Role::Teacher), 403);

                throw ValidationException::withMessages(['space_id' => __('Choose a class.')]);
            }

            return null;
        }

        $course = Space::query()->courses()->findOrFail((int) $id);
        Gate::authorize('manage', $course);

        return $course;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'kind' => ['required', Rule::enum(CalendarEventKind::class)],
            'description' => ['nullable', 'string', 'max:2000'],
            'location' => ['nullable', 'string', 'max:100'],
            'all_day' => ['required', 'boolean'],
            'date' => ['required', 'date_format:Y-m-d', 'after:1999-12-31', 'before:2100-01-01'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date', 'before:2100-01-01'],
            'time' => [Rule::requiredIf(! $request->boolean('all_day')), 'nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
        ]);

        $allDay = $request->boolean('all_day');
        $endDate = $data['end_date'] ?? $data['date'];

        if ($allDay) {
            $start = CarbonImmutable::parse($data['date'])->startOfDay();
            $end = CarbonImmutable::parse($endDate)->setTime(23, 59);
        } else {
            $start = CarbonImmutable::parse($data['date'].' '.$data['time']);
            $end = CarbonImmutable::parse($endDate.' '.($data['end_time'] ?? $data['time']));
        }

        if ($end->isBefore($start)) {
            throw ValidationException::withMessages(['end_time' => __('The event must end after it starts.')]);
        }

        // Keeps a mistyped year from filling the calendar.
        if ($start->diffInDays($end) > 366) {
            throw ValidationException::withMessages(['end_date' => __('An event can last at most one year.')]);
        }

        return [
            'title' => trim($data['title']),
            'kind' => $data['kind'],
            'description' => $data['description'] ?? null,
            'location' => $data['location'] ?? null,
            'all_day' => $allDay,
            'starts_at' => $start,
            'ends_at' => $end,
        ];
    }
}
