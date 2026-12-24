<?php

namespace App\Http\Controllers;

use App\Enums\MemberRole;
use App\Enums\SubmissionStatus;
use App\Models\Item;
use App\Models\User;
use App\Support\TaskRecap;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TodoController extends Controller
{
    /**
     * Students see their assignments and H5P activities by state; teachers see work waiting to be graded.
     */
    public function __invoke(Request $request, TaskRecap $recap): Response
    {
        /** @var User $user */
        $user = $request->user();

        $studentCourses = $user->courses()->wherePivot('role', MemberRole::Student->value)->pluck('spaces.id');
        $teacherCourses = $user->courses()->wherePivot('role', MemberRole::Teacher->value)->pluck('spaces.id');

        $groups = ['assigned' => [], 'missing' => [], 'done' => []];

        foreach ($recap->forStudent($user, $studentCourses->all()) as $task) {
            $group = $task['done'] ? 'done' : ($task['overdue'] ? 'missing' : 'assigned');

            $groups[$group][] = [
                'id' => $task['id'],
                'title' => $task['title'],
                'course' => $task['courseName'],
                'dueAt' => $task['dueAt'],
                'status' => $task['statusLabel'],
                'score' => $task['score'],
            ];
        }

        $toGrade = Item::query()
            ->with('space')
            ->whereIn('space_id', $teacherCourses)
            ->where('type', 'assignment')
            ->withCount(['submissions as waiting_count' => fn ($query) => $query->where('status', SubmissionStatus::TurnedIn)])
            ->get()
            ->filter(fn (Item $item) => $item->getAttribute('waiting_count') > 0)
            ->map(fn (Item $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'course' => $item->space->name,
                'waiting' => (int) $item->getAttribute('waiting_count'),
            ])
            ->values();

        return Inertia::render('Todo', [
            'breadcrumbs' => [['title' => __('To-do'), 'href' => route('todo')]],
            'groups' => $groups,
            'toGrade' => $toGrade,
        ]);
    }
}
