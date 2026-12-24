<?php

namespace App\Support;

use App\Addons\AddonManager;
use App\Addons\Attendance\AttendanceAddon;
use App\Enums\CalendarEventKind;
use App\Enums\ItemType;
use App\Enums\MemberRole;
use App\Enums\Role;
use App\Models\AttendanceSession;
use App\Models\CalendarEvent;
use App\Models\CourseSchedule;
use App\Models\GradeColumn;
use App\Models\Item;
use App\Models\Space;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Everything with a date that a user may see, gathered from the places it
 * already lives: deadlines, scheduled posts, class and school events, weekly
 * lessons, attendance meetings and exams in the gradebook.
 *
 * state is done, overdue or pending for tasks. Dates and times are those of the school's clock (config app.timezone).
 *
 * @phpstan-type CalendarEntry array{
 *     key: string, kind: string, title: string, courseId: int|null, courseName: string|null,
 *     date: string, endDate: string, time: string|null, endTime: string|null,
 *     state: string|null, note: string|null, url: string|null,
 *     event: array<string, mixed>|null
 * }
 */
final class CalendarFeed
{
    /** @var Collection<int, Space> */
    private Collection $courses;

    /** @var array<int, true> ids of the classes the user teaches */
    private array $managed = [];

    /**
     * @param  Space|null  $only  show one class; the caller has checked that the user may view it
     */
    public function __construct(private readonly User $user, ?Space $only = null)
    {
        if ($only !== null) {
            $this->courses = collect([$only]);
            $this->managed = $user->can('manage', $only) ? [$only->id => true] : [];

            return;
        }

        $this->courses = $user->courses()->orderBy('name')->get()->toBase();

        foreach ($this->courses as $course) {
            if ($user->hasRole(Role::Admin) || $course->getRelationValue('pivot')->getAttribute('role') === MemberRole::Teacher->value) {
                $this->managed[$course->id] = true;
            }
        }
    }

    /**
     * Entries from the first to the last day, sorted by day and time.
     *
     * @return list<CalendarEntry>
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $from = $from->startOfDay();
        $to = $to->endOfDay();
        $events = $this->events($from, $to);

        $entries = [
            ...$this->eventEntries($events),
            ...$this->taskEntries($from, $to),
            ...$this->scheduledEntries($from, $to),
            ...$this->lessonEntries($from, $to, $events),
            ...$this->attendanceEntries($from, $to),
            ...$this->examEntries($from, $to),
        ];

        // All-day entries (without a time) come first on their day.
        usort($entries, fn (array $a, array $b) => [$a['date'], $a['time'] ?? '', $a['title']] <=> [$b['date'], $b['time'] ?? '', $b['title']]);

        return $entries;
    }

    /**
     * The next lessons of a class, skipping holidays: handy deadlines.
     *
     * @return list<CarbonImmutable>
     */
    public static function nextLessons(User $user, Space $course, int $limit = 3): array
    {
        $from = CarbonImmutable::now();
        $to = $from->addWeeks(4);
        $feed = new self($user, $course);
        $lessons = [];

        foreach ($feed->lessonEntries($from->startOfDay(), $to, $feed->events($from->startOfDay(), $to)) as $entry) {
            $lesson = CarbonImmutable::parse($entry['date'].' '.$entry['time']);
            $lessons[$lesson->getTimestamp()] = $lesson;
        }

        sort($lessons);

        return array_slice(array_values(array_filter($lessons, fn (CarbonImmutable $lesson) => $lesson->isAfter($from))), 0, $limit);
    }

    /**
     * @return Collection<int, CalendarEvent>
     */
    public function events(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return CalendarEvent::query()
            ->where(fn ($query) => $query->whereNull('space_id')->orWhereIn('space_id', $this->courses->pluck('id')))
            ->where('starts_at', '<=', $to)
            ->where('ends_at', '>=', $from)
            ->orderBy('starts_at')
            ->get()
            ->toBase();
    }

    /**
     * @param  Collection<int, CalendarEvent>  $events
     * @return list<CalendarEntry>
     */
    private function eventEntries(Collection $events): array
    {
        $entries = [];

        foreach ($events as $event) {
            $canEdit = $event->space_id === null ? $this->user->hasRole(Role::Admin) : isset($this->managed[$event->space_id]);
            $start = $event->starts_at;
            $end = $event->ends_at;

            $entries[] = [
                ...$this->entry('event:'.$event->id, $event->kind->value, $event->title, $event->space_id, $start->format('Y-m-d')),
                'endDate' => $end->format('Y-m-d'),
                'time' => $event->all_day ? null : $start->format('H:i'),
                'endTime' => $event->all_day ? null : $end->format('H:i'),
                'note' => implode(' · ', array_filter([$event->kind->label(), $event->space_id === null ? (string) __('Whole school') : null, $event->location])),
                'event' => [
                    'id' => $event->id,
                    'kind' => $event->kind->value,
                    'title' => $event->title,
                    'description' => $event->description,
                    'location' => $event->location,
                    'allDay' => $event->all_day,
                    'spaceId' => $event->space_id,
                    'canEdit' => $canEdit,
                ],
            ];
        }

        return $entries;
    }

    /**
     * Deadlines: with the student's own progress, or the class's for teachers.
     *
     * @return list<CalendarEntry>
     */
    private function taskEntries(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $recap = new TaskRecap;
        $entries = [];
        $attending = array_values(array_diff($this->courseIds(), array_keys($this->managed)));

        if ($attending !== []) {
            foreach ($recap->forStudent($this->user, $attending) as $row) {
                $due = $row['dueAt'] === null ? null : CarbonImmutable::parse($row['dueAt'])->setTimezone(config('app.timezone'));

                if ($due === null || ! $due->betweenIncluded($from, $to)) {
                    continue;
                }

                $entries[] = [
                    ...$this->entry('task:'.$row['id'], $row['type'], $row['title'], $row['courseId'], $due->format('Y-m-d')),
                    'time' => $due->format('H:i'),
                    'state' => $row['done'] ? 'done' : ($row['overdue'] ? 'overdue' : 'pending'),
                    'note' => $row['statusLabel'],
                    'url' => $row['url'],
                ];
            }
        }

        if ($this->managed !== []) {
            $tasks = Item::query()
                ->with('h5pPackage:id,item_id,metadata')
                ->whereIn('space_id', array_keys($this->managed))
                ->whereIn('type', [ItemType::Assignment, ItemType::H5p])
                ->whereBetween('due_at', [$from, $to])
                ->get()
                ->reject(fn (Item $item) => TaskRecap::isStudentWork($item));
            $done = $recap->doneCounts($tasks->load(['space:id,name', 'topic:id,name']));
            $students = $this->studentCounts();

            foreach ($tasks as $item) {
                if ($item->due_at === null) {
                    continue;
                }

                $total = $students[$item->space_id] ?? 0;
                $entries[] = [
                    ...$this->entry('task:'.$item->id, $item->type->value, $item->title, $item->space_id, $item->due_at->format('Y-m-d')),
                    'time' => $item->due_at->format('H:i'),
                    'state' => $total > 0 && $done[$item->id] >= $total ? 'done' : 'pending',
                    'note' => $item->isPublished()
                        ? (string) __(':done of :total students done', ['done' => $done[$item->id], 'total' => $total])
                        : ($item->isScheduled() ? (string) __('Scheduled') : (string) __('Draft')),
                    'url' => route('items.show', $item),
                ];
            }
        }

        return $entries;
    }

    /**
     * Posts that teachers scheduled for later.
     *
     * @return list<CalendarEntry>
     */
    private function scheduledEntries(CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($this->managed === []) {
            return [];
        }

        return array_values(Item::query()
            ->whereIn('space_id', array_keys($this->managed))
            ->where('published_at', '>', now())
            ->whereBetween('published_at', [$from, $to])
            ->get()
            ->map(fn (Item $item) => [
                ...$this->entry('publish:'.$item->id, 'publish', $item->title, $item->space_id, (string) $item->published_at?->format('Y-m-d')),
                'time' => $item->published_at?->format('H:i'),
                'note' => (string) __('Will be posted'),
                'url' => route('items.show', $item),
            ])->all());
    }

    /**
     * Weekly lessons, except on holidays of the school or the class.
     *
     * @param  Collection<int, CalendarEvent>  $events
     * @return list<CalendarEntry>
     */
    private function lessonEntries(CarbonImmutable $from, CarbonImmutable $to, Collection $events): array
    {
        $schedules = CourseSchedule::query()->whereIn('space_id', $this->courseIds())->get()->groupBy('weekday');

        if ($schedules->isEmpty()) {
            return [];
        }

        $holidays = [];

        foreach ($events->where('kind', CalendarEventKind::Holiday) as $event) {
            for ($day = $event->starts_at->toImmutable()->startOfDay(); $day->lte($event->ends_at); $day = $day->addDay()) {
                $holidays[$day->format('Y-m-d')][$event->space_id ?? 0] = true;
            }
        }

        $attendance = app(AddonManager::class)->isInstalled(AttendanceAddon::ID);
        $entries = [];

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $date = $day->format('Y-m-d');

            foreach ($schedules->get($day->dayOfWeekIso) ?? [] as $schedule) {
                if (isset($holidays[$date][0]) || isset($holidays[$date][$schedule->space_id])) {
                    continue;
                }

                $entries[] = [
                    ...$this->entry('lesson:'.$schedule->id.':'.$date, 'lesson', (string) $this->courseName($schedule->space_id), $schedule->space_id, $date),
                    'time' => $schedule->starts_at,
                    'endTime' => $schedule->ends_at,
                    'note' => implode(' · ', array_filter([__('Lesson'), $schedule->room])),
                    'url' => $attendance && isset($this->managed[$schedule->space_id])
                        ? route('courses.attendance', $schedule->space_id)
                        : route('courses.show', $schedule->space_id),
                ];
            }
        }

        return $entries;
    }

    /**
     * @return list<CalendarEntry>
     */
    private function attendanceEntries(CarbonImmutable $from, CarbonImmutable $to): array
    {
        if (! app(AddonManager::class)->isInstalled(AttendanceAddon::ID)) {
            return [];
        }

        $labels = ['present' => (string) __('Present'), 'sick' => (string) __('Sick'), 'excused' => (string) __('Excused'), 'absent' => (string) __('Absent')];

        return array_values(AttendanceSession::query()
            ->with(['records' => fn ($query) => $query->where('student_id', $this->user->id)])
            ->withCount(['records as present_count' => fn ($query) => $query->where('status', 'present')])
            ->whereIn('space_id', $this->courseIds())
            ->whereDate('date', '>=', $from->format('Y-m-d'))
            ->whereDate('date', '<=', $to->format('Y-m-d'))
            ->get()
            ->map(function (AttendanceSession $session) use ($labels): array {
                $status = $session->records->first()?->status;

                return [
                    ...$this->entry('attendance:'.$session->id, 'attendance', $session->title, $session->space_id, $session->date->format('Y-m-d')),
                    'note' => isset($this->managed[$session->space_id])
                        ? (string) __(':count present', ['count' => (int) $session->getAttribute('present_count')])
                        : (string) __('Attendance').': '.($labels[$status] ?? (string) __('not recorded yet')),
                    'url' => route('courses.attendance', $session->space_id),
                ];
            })->all());
    }

    /**
     * Exams entered as a dated column in the gradebook.
     *
     * @return list<CalendarEntry>
     */
    private function examEntries(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(GradeColumn::query()
            ->whereIn('space_id', $this->courseIds())
            ->whereDate('graded_at', '>=', $from->format('Y-m-d'))
            ->whereDate('graded_at', '<=', $to->format('Y-m-d'))
            ->get()
            ->map(fn (GradeColumn $column) => [
                ...$this->entry('grade:'.$column->id, 'exam', $column->title, $column->space_id, (string) $column->graded_at?->format('Y-m-d')),
                'note' => $column->category->label(),
                'url' => route('courses.grades', $column->space_id),
            ])->all());
    }

    /**
     * @return CalendarEntry
     */
    private function entry(string $key, string $kind, string $title, ?int $courseId, string $date): array
    {
        return [
            'key' => $key,
            'kind' => $kind,
            'title' => $title,
            'courseId' => $courseId,
            'courseName' => $this->courseName($courseId),
            'date' => $date,
            'endDate' => $date,
            'time' => null,
            'endTime' => null,
            'state' => null,
            'note' => null,
            'url' => null,
            'event' => null,
        ];
    }

    /**
     * @return array<int, int>
     */
    private function courseIds(): array
    {
        return $this->courses->pluck('id')->all();
    }

    private function courseName(?int $courseId): ?string
    {
        return $courseId === null ? null : $this->courses->firstWhere('id', $courseId)?->name;
    }

    /**
     * @return array<int, int>
     */
    private function studentCounts(): array
    {
        return Space::query()
            ->whereIn('id', array_keys($this->managed))
            ->withCount(['members as students_count' => fn ($query) => $query->where('role', MemberRole::Student)])
            ->get()
            ->mapWithKeys(fn (Space $space) => [$space->id => (int) $space->getAttribute('students_count')])
            ->all();
    }
}
