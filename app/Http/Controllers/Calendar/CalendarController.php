<?php

namespace App\Http\Controllers\Calendar;

use App\Enums\CalendarEventKind;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Space;
use App\Models\User;
use App\Support\CalendarFeed;
use App\Support\CreationContext;
use App\Support\TaskRecap;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    /**
     * One month, in whole weeks from Monday to Sunday.
     */
    public function index(Request $request): Response
    {
        $data = $request->validate([
            'bulan' => ['nullable', 'date_format:Y-m', 'after:1999-12', 'before:2100-01'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'after:1999-12-31', 'before:2100-01-01'],
            'kelas' => ['nullable', 'integer'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $course = isset($data['kelas']) ? Space::query()->courses()->findOrFail((int) $data['kelas']) : null;

        if ($course !== null) {
            Gate::authorize('view', $course);
        }

        $today = CarbonImmutable::today();
        $day = isset($data['tanggal']) ? CarbonImmutable::parse($data['tanggal']) : null;
        $month = isset($data['bulan'])
            ? CarbonImmutable::parse($data['bulan'].'-01')
            : ($day ?? $today)->startOfMonth();
        $from = $month->startOfWeek(CarbonImmutable::MONDAY);
        $to = $month->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY);

        return Inertia::render('Calendar', [
            'breadcrumbs' => [['title' => __('Calendar'), 'href' => route('calendar')]],
            'context' => ($course ? CreationContext::forCourse($course, $user, 'calendar') : CreationContext::forHome($user))->toArray(),
            'month' => $month->format('Y-m'),
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'today' => $today->format('Y-m-d'),
            'selected' => $day?->format('Y-m-d'),
            'courseId' => $course?->id,
            'entries' => (new CalendarFeed($user, $course))->between($from, $to),
        ]);
    }

    /**
     * What else students have on a day, while a teacher picks a deadline.
     */
    public function load(Request $request, Space $course): JsonResponse
    {
        Gate::authorize('manage', $course);

        $data = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
            'kecuali' => ['nullable', 'integer'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $result = [
            'nextLessons' => array_map(fn (CarbonImmutable $lesson) => $lesson->format('Y-m-d\TH:i'), CalendarFeed::nextLessons($user, $course)),
            'day' => null,
        ];

        if (isset($data['tanggal'])) {
            $day = CarbonImmutable::parse($data['tanggal']);
            $events = (new CalendarFeed($user, $course))->events($day, $day->endOfDay());

            // Classes that share students with this one. Only numbers leave
            // the server: a teacher may not see what other classes do.
            $students = TaskRecap::students($course)->pluck('id');
            $related = Space::query()->courses()
                ->whereNull('archived_at')
                ->whereKeyNot($course->id)
                ->whereHas('members', fn ($query) => $query->where('role', 'student')->whereIn('user_id', $students))
                ->pluck('id');
            $due = Item::query()
                ->whereIn('type', ['assignment', 'h5p'])
                ->whereBetween('due_at', [$day->startOfDay(), $day->endOfDay()])
                ->when(isset($data['kecuali']), fn ($query) => $query->whereKeyNot((int) $data['kecuali']));

            $result['day'] = [
                'here' => (clone $due)->where('space_id', $course->id)->count(),
                'elsewhere' => (clone $due)->whereIn('space_id', $related)->published()->count(),
                'holiday' => $events->firstWhere('kind', CalendarEventKind::Holiday)?->title,
                'exam' => $events->firstWhere('kind', CalendarEventKind::Exam)?->title,
            ];
        }

        return response()->json($result);
    }
}
