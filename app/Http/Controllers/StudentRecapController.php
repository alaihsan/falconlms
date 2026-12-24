<?php

namespace App\Http\Controllers;

use App\Enums\ItemType;
use App\Enums\MemberRole;
use App\Http\Controllers\Courses\RecapController;
use App\Models\Post;
use App\Models\Space;
use App\Models\User;
use App\Support\Pdf;
use App\Support\TaskRecap;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Unified Student Recap table ("Rekap Tugas, Ulangan & Pengumuman"):
 * shows all assignments, H5P quizzes/exams, and class announcements in one
 * searchable/filterable table clearly separated by Done vs Pending/Overdue.
 */
class StudentRecapController extends Controller
{
    public function index(Request $request, TaskRecap $recap): Response
    {
        /** @var User $user */
        $user = $request->user();

        $courses = $user->courses()
            ->wherePivot('role', MemberRole::Student->value)
            ->orderBy('name')
            ->get(['spaces.id', 'spaces.name']);

        $courseIds = $courses->pluck('id')->all();

        // Class announcements (Posts) across all enrolled courses.
        $posts = Post::query()
            ->with(['space:id,name', 'author:id,name'])
            ->whereIn('space_id', $courseIds)
            ->orderByDesc('created_at')
            ->limit(150)
            ->get();

        $readPostIds = DB::table('post_reads')
            ->where('user_id', $user->id)
            ->whereIn('post_id', $posts->pluck('id')->all())
            ->pluck('post_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $readSet = array_flip($readPostIds);

        $rows = [];

        foreach ($recap->forStudent($user, $courseIds) as $task) {
            $isH5p = $task['type'] === ItemType::H5p->value;

            $rows[] = [
                'key' => 'item:'.$task['id'],
                'id' => $task['id'],
                'kind' => $isH5p ? 'exam' : 'assignment',
                'kindLabel' => $isH5p ? 'Ulangan / H5P' : 'Tugas',
                'title' => $task['title'],
                'courseId' => $task['courseId'],
                'courseName' => $task['courseName'],
                'dateAt' => $task['dueAt'] ?? $task['publishedAt'],
                'isDueDate' => $task['dueAt'] !== null,
                'done' => $task['done'],
                'overdue' => $task['overdue'],
                'statusLabel' => $task['overdue'] || $task['late'] ? $task['statusLabel'].' · '.$task['timing'] : $task['statusLabel'],
                'score' => $task['score'],
                'maxPoints' => $task['maxPoints'],
                'url' => $task['url'],
            ];
        }

        foreach ($posts as $post) {
            $isRead = isset($readSet[$post->id]);
            $plain = trim(preg_replace('/\s+/', ' ', strip_tags($post->body)) ?? '');
            $headline = Str::limit($plain !== '' ? $plain : 'Pengumuman kelas', 90);

            $rows[] = [
                'key' => 'post:'.$post->id,
                'id' => $post->id,
                'kind' => 'announcement',
                'kindLabel' => 'Pengumuman',
                'title' => $headline,
                'courseId' => $post->space_id,
                'courseName' => $post->space->name,
                'dateAt' => $post->created_at?->toIso8601String(),
                'isDueDate' => false,
                'done' => $isRead,
                'overdue' => false,
                'statusLabel' => $isRead ? 'Sudah Dibaca' : 'Belum Dibaca',
                'score' => null,
                'maxPoints' => null,
                'url' => route('courses.show', $post->space_id),
            ];
        }

        // Sort: overdue first, then pending, then done; newest/soonest within each bucket.
        usort($rows, static function (array $a, array $b): int {
            $rankA = $a['overdue'] ? 0 : ($a['done'] ? 2 : 1);
            $rankB = $b['overdue'] ? 0 : ($b['done'] ? 2 : 1);

            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }

            return strcmp((string) ($b['dateAt'] ?? ''), (string) ($a['dateAt'] ?? ''));
        });

        $total = count($rows);
        $doneCount = count(array_filter($rows, static fn (array $r): bool => $r['done']));
        $overdueCount = count(array_filter($rows, static fn (array $r): bool => $r['overdue']));
        $pendingCount = $total - $doneCount;

        return Inertia::render('StudentRecap', [
            'breadcrumbs' => [['title' => 'Rekap Aktivitas', 'href' => route('student.recap')]],
            'summary' => [
                'total' => $total,
                'done' => $doneCount,
                'pending' => $pendingCount,
                'overdue' => $overdueCount,
            ],
            'courses' => $courses->map(fn (Space $c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'rows' => $rows,
        ]);
    }

    /**
     * The student's tasks of every class as a PDF.
     */
    public function pdf(Request $request, TaskRecap $recap): HttpResponse
    {
        $filter = $request->validate(['status' => ['nullable', Rule::in(['all', 'pending', 'overdue', 'done'])]])['status'] ?? 'all';

        /** @var User $user */
        $user = $request->user();
        $courses = $user->courses()->wherePivot('role', MemberRole::Student->value)->orderBy('name')->get(['spaces.id', 'spaces.name']);
        abort_if($courses->isEmpty(), 404);
        $rows = $recap->forStudent($user, $courses->pluck('id')->all());

        return Pdf::download('pdf.student-recap', [
            'courseName' => __('All classes'),
            'teachers' => '–',
            'filterLabel' => RecapController::filterLabel($filter),
            'showCourse' => true,
            'pages' => [[
                'student' => $user,
                'summary' => TaskRecap::summary($rows),
                'rows' => RecapController::filter($rows, $filter),
                'grades' => [],
                'attendance' => null,
            ]],
        ], 'rekap-tugas-'.$user->name);
    }

    /**
     * Toggle read status for a class announcement from the Student Recap table.
     */
    public function togglePostRead(Request $request, Post $post): RedirectResponse
    {
        Gate::authorize('view', $post->space);

        /** @var User $user */
        $user = $request->user();

        $existing = DB::table('post_reads')
            ->where('post_id', $post->id)
            ->where('user_id', $user->id)
            ->exists();

        if ($existing) {
            DB::table('post_reads')
                ->where('post_id', $post->id)
                ->where('user_id', $user->id)
                ->delete();
        } else {
            DB::table('post_reads')->insert([
                'post_id' => $post->id,
                'user_id' => $user->id,
                'read_at' => now(),
            ]);
        }

        return back();
    }
}
