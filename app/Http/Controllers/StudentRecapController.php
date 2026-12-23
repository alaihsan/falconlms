<?php

namespace App\Http\Controllers;

use App\Enums\ItemType;
use App\Enums\MemberRole;
use App\Enums\SubmissionStatus;
use App\Models\H5pAttempt;
use App\Models\Item;
use App\Models\Post;
use App\Models\Space;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Unified Student Recap table ("Rekap Tugas, Ulangan & Pengumuman"):
 * shows all assignments, H5P quizzes/exams, and class announcements in one
 * searchable/filterable table clearly separated by Done vs Pending/Overdue.
 */
class StudentRecapController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $courses = $user->courses()
            ->wherePivot('role', MemberRole::Student->value)
            ->orderBy('name')
            ->get(['spaces.id', 'spaces.name']);

        $courseIds = $courses->pluck('id')->all();

        // 1. Assignments & H5P items across all enrolled courses.
        $items = Item::query()
            ->with(['space:id,name', 'h5pPackage'])
            ->whereIn('space_id', $courseIds)
            ->whereIn('type', [ItemType::Assignment, ItemType::H5p])
            ->published()
            ->orderByDesc('published_at')
            ->get()
            ->filter(function (Item $item): bool {
                // Exclude student-authored showcase H5P items from required tasks.
                $meta = $item->h5pPackage?->metadata;

                return ! (is_array($meta) && ! empty($meta['student_authored']));
            })
            ->values();

        $itemIds = $items->pluck('id')->all();

        $submissions = Submission::query()
            ->where('student_id', $user->id)
            ->whereIn('item_id', $itemIds)
            ->get()
            ->keyBy('item_id');

        $h5pAttemptCounts = H5pAttempt::query()
            ->select('item_id', DB::raw('count(*) as total'), DB::raw('max(scaled_score) as best_score'))
            ->where('student_id', $user->id)
            ->whereIn('item_id', $itemIds)
            ->groupBy('item_id')
            ->get()
            ->keyBy('item_id');

        // 2. Class announcements (Posts) across all enrolled courses.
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

        foreach ($items as $item) {
            $submission = $submissions->get($item->id);
            $attemptRow = $h5pAttemptCounts->get($item->id);
            $isH5p = $item->type === ItemType::H5p;

            if ($isH5p) {
                $attemptCount = $attemptRow !== null ? (int) $attemptRow->getAttribute('total') : 0;
                $bestScore = $attemptRow !== null && $attemptRow->getAttribute('best_score') !== null
                    ? round((float) $attemptRow->getAttribute('best_score'), 1)
                    : null;
                $officialScore = $submission?->score !== null ? (float) $submission->score : $bestScore;
                $done = $attemptCount > 0 || $officialScore !== null;
            } else {
                $done = $submission?->isTurnedIn() ?? false;
                $officialScore = $submission?->status === SubmissionStatus::Returned && $submission->score !== null
                    ? (float) $submission->score
                    : null;
            }

            $overdue = ! $done && $item->due_at !== null && $item->due_at->isPast();

            $rows[] = [
                'key' => 'item:'.$item->id,
                'id' => $item->id,
                'kind' => $isH5p ? 'exam' : 'assignment',
                'kindLabel' => $isH5p ? 'Ulangan / H5P' : 'Tugas',
                'title' => $item->title,
                'courseId' => $item->space_id,
                'courseName' => $item->space->name,
                'dateAt' => ($item->due_at ?? $item->published_at ?? $item->created_at)?->toIso8601String(),
                'isDueDate' => $item->due_at !== null,
                'done' => $done,
                'overdue' => $overdue,
                'statusLabel' => $done
                    ? ($officialScore !== null ? 'Dinilai' : 'Sudah Dikerjakan')
                    : ($overdue ? 'Terlambat' : 'Belum Dikerjakan'),
                'score' => $officialScore,
                'maxPoints' => $item->max_points,
                'url' => route('items.show', $item),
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
