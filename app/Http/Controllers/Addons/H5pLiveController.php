<?php

namespace App\Http\Controllers\Addons;

use App\Addons\H5p\H5pSettings;
use App\Addons\H5p\ProfanityFilter;
use App\Enums\ItemType;
use App\Enums\MemberRole;
use App\Http\Controllers\Controller;
use App\Models\H5pLiveConfusion;
use App\Models\H5pLiveResponse;
use App\Models\H5pLiveSession;
use App\Models\Item;
use App\Models\Space;
use App\Models\User;
use App\Support\CreationContext;
use App\Support\Payload;
use App\Support\SpreadsheetWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Live Classroom (Multipoll: Poll, Word Cloud, Emoji Cloud & The Chase live
 * quiz with leaderboard, Confusion Indicator, Profanity Filter, and CSV export)
 * using lightweight HTTP polling suitable for offline school LANs.
 */
class H5pLiveController extends Controller
{
    /** @var list<string> */
    public const array EMOJIS = ['🚀', '🔥', '💡', '🎉', '❤️', '🤔', '😅', '👏'];

    public function index(Request $request, Space $course): Response
    {
        Gate::authorize('view', $course);

        /** @var User $user */
        $user = $request->user();
        $canManage = $user->can('manage', $course);

        $sessions = H5pLiveSession::query()
            ->with('creator:id,name')
            ->withCount('responses')
            ->where('space_id', $course->id)
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'lobby' THEN 1 ELSE 2 END")
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (H5pLiveSession $s) => [
                'id' => $s->id,
                'title' => $s->title,
                'mode' => $s->mode,
                'status' => $s->status,
                'creator' => $s->creator?->name,
                'responsesCount' => (int) $s->responses_count,
                'createdAt' => $s->created_at?->toIso8601String(),
                'url' => route('h5p.live.show', $s),
            ])
            ->values();

        // Studio Quiz items available to launch directly as "The Chase".
        $studioQuizzes = $canManage
            ? $course->items()
                ->with('h5pPackage')
                ->where('type', ItemType::H5p)
                ->orderByDesc('id')
                ->get()
                ->filter(function (Item $item): bool {
                    $meta = $item->h5pPackage?->metadata;

                    return is_array($meta) && ($meta['studio_type'] ?? null) === 'quiz';
                })
                ->map(fn (Item $item) => [
                    'id' => $item->id,
                    'title' => $item->title,
                ])
                ->values()
            : collect();

        // Student-authored H5P showcase items in this course.
        $studentWorks = $course->items()
            ->with(['creator:id,name', 'h5pPackage'])
            ->where('type', ItemType::H5p)
            ->orderByDesc('id')
            ->get()
            ->filter(function (Item $item): bool {
                $meta = $item->h5pPackage?->metadata;

                return is_array($meta) && ! empty($meta['student_authored']);
            })
            ->map(fn (Item $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'author' => $item->creator?->name,
                'library' => $item->h5pPackage?->main_library,
                'createdAt' => $item->created_at?->toIso8601String(),
                'url' => route('items.show', $item),
            ])
            ->values();

        $globalH5p = H5pSettings::global();

        return Inertia::render('courses/H5pLive', [
            'course' => Payload::course($course),
            'breadcrumbs' => [
                ['title' => $course->name, 'href' => route('courses.show', $course)],
                ['title' => 'Live H5P', 'href' => route('courses.live', $course)],
            ],
            'context' => CreationContext::forCourse($course, $user, 'classwork')->toArray(),
            'canManage' => $canManage,
            'sessions' => $sessions,
            'studioQuizzes' => $studioQuizzes,
            'studentWorks' => $studentWorks,
            'allowStudentAuthoring' => $globalH5p['allow_student_authoring'] && ! $canManage,
            'studentAuthoringEnabled' => $globalH5p['allow_student_authoring'],
            'emojis' => self::EMOJIS,
        ]);
    }

    public function store(Request $request, Space $course): RedirectResponse
    {
        Gate::authorize('manage', $course);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'mode' => ['required', Rule::in(H5pLiveSession::MODES)],
            'prompt' => ['nullable', 'string', 'max:500'],
            'options' => ['nullable', 'array', 'min:2', 'max:8'],
            'options.*' => ['required', 'string', 'max:150'],
            'item_id' => ['nullable', 'integer', Rule::exists('items', 'id')->where('space_id', $course->id)],
            'questions' => ['nullable', 'array', 'min:1', 'max:30'],
            'questions.*.question' => ['required_with:questions', 'string', 'max:500'],
            'questions.*.options' => ['required_with:questions', 'array', 'min:2', 'max:6'],
            'questions.*.options.*' => ['required_with:questions', 'string', 'max:200'],
            'questions.*.correctIndex' => ['required_with:questions', 'integer', 'min:0', 'max:5'],
            'time_limit' => ['nullable', 'integer', 'min:5', 'max:120'],
            'profanity_filter' => ['boolean'],
            'blocked_words' => ['nullable', 'string', 'max:1000'],
            'start_now' => ['boolean'],
        ]);

        $mode = (string) $data['mode'];
        $config = [
            'prompt' => trim((string) ($data['prompt'] ?? $data['title'])),
            'profanity_filter' => (bool) ($data['profanity_filter'] ?? true),
            'blocked_words' => $this->parseBlockedWords($data['blocked_words'] ?? null),
        ];

        $itemId = null;

        if ($mode === 'poll') {
            $options = array_values(array_filter(array_map(
                static fn (mixed $v): string => is_scalar($v) ? trim((string) $v) : '',
                (array) ($data['options'] ?? []),
            )));

            if (count($options) < 2) {
                throw ValidationException::withMessages([
                    'options' => 'Polling pilihan ganda membutuhkan minimal 2 pilihan.',
                ]);
            }

            $config['options'] = $options;
        } elseif ($mode === 'emoji') {
            $config['emojis'] = self::EMOJIS;
        } elseif ($mode === 'chase') {
            $questions = [];

            if (! empty($data['item_id'])) {
                $item = Item::query()->with('h5pPackage')->findOrFail((int) $data['item_id']);
                $meta = $item->h5pPackage?->metadata;
                $studioQs = is_array($meta) && isset($meta['studio_data']['questions']) && is_array($meta['studio_data']['questions'])
                    ? $meta['studio_data']['questions']
                    : [];

                foreach ($studioQs as $q) {
                    if (is_array($q) && isset($q['question'], $q['options']) && is_array($q['options'])) {
                        $questions[] = [
                            'question' => (string) $q['question'],
                            'options' => array_values(array_map('strval', $q['options'])),
                            'correctIndex' => (int) ($q['correctIndex'] ?? 0),
                        ];
                    }
                }

                $itemId = $item->id;
            } elseif (! empty($data['questions']) && is_array($data['questions'])) {
                foreach ($data['questions'] as $q) {
                    if (! is_array($q)) {
                        continue;
                    }

                    $opts = array_values(array_filter(array_map(
                        static fn (mixed $v): string => is_scalar($v) ? trim((string) $v) : '',
                        (array) ($q['options'] ?? []),
                    )));

                    if (count($opts) < 2) {
                        continue;
                    }

                    $correctIdx = (int) ($q['correctIndex'] ?? 0);
                    $questions[] = [
                        'question' => trim((string) ($q['question'] ?? '')),
                        'options' => $opts,
                        'correctIndex' => $correctIdx >= 0 && $correctIdx < count($opts) ? $correctIdx : 0,
                    ];
                }
            }

            if ($questions === []) {
                throw ValidationException::withMessages([
                    'questions' => 'Kuis Live membutuhkan minimal 1 soal (pilih dari kuis H5P Studio atau tulis soal baru).',
                ]);
            }

            $config['questions'] = $questions;
            $config['time_limit'] = (int) ($data['time_limit'] ?? 20);
        }

        $startNow = (bool) ($data['start_now'] ?? true);

        /** @var User $user */
        $user = $request->user();

        $session = new H5pLiveSession;
        $session->forceFill([
            'space_id' => $course->id,
            'item_id' => $itemId,
            'created_by' => $user->id,
            'title' => trim((string) $data['title']),
            'mode' => $mode,
            'status' => $startNow ? 'active' : 'lobby',
            'current_step' => 0,
            'config' => $config,
            'started_at' => $startNow ? now() : null,
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sesi Live H5P berhasil dibuat!']);

        return redirect()->route('h5p.live.show', $session);
    }

    public function show(Request $request, H5pLiveSession $session): Response
    {
        $course = $session->space;
        Gate::authorize('view', $course);

        /** @var User $user */
        $user = $request->user();
        $canManage = $user->can('manage', $course);

        return Inertia::render('courses/H5pLiveSession', [
            'course' => Payload::course($course),
            'breadcrumbs' => [
                ['title' => $course->name, 'href' => route('courses.show', $course)],
                ['title' => 'Live H5P', 'href' => route('courses.live', $course)],
                ['title' => $session->title, 'href' => route('h5p.live.show', $session)],
            ],
            'context' => CreationContext::forCourse($course, $user, 'classwork')->toArray(),
            'canManage' => $canManage,
            'initial' => $this->buildSnapshot($session, $user, $canManage),
        ]);
    }

    public function poll(Request $request, H5pLiveSession $session): JsonResponse
    {
        $course = $session->space;
        Gate::authorize('view', $course);

        /** @var User $user */
        $user = $request->user();
        $canManage = $user->can('manage', $course);

        return response()->json($this->buildSnapshot($session, $user, $canManage));
    }

    public function respond(Request $request, H5pLiveSession $session): JsonResponse
    {
        $course = $session->space;
        Gate::authorize('view', $course);

        abort_unless($session->status === 'active', 422, 'Sesi Live belum dimulai atau sudah berakhir.');

        /** @var User $user */
        $user = $request->user();

        if ($course->roleOf($user) !== MemberRole::Student && ! $user->can('manage', $course)) {
            abort(403);
        }

        $data = $request->validate([
            'answer' => ['required', 'string', 'max:180'],
            'response_ms' => ['nullable', 'integer', 'min:0', 'max:300000'],
        ]);

        $answer = trim((string) $data['answer']);
        $config = is_array($session->config) ? $session->config : [];
        $stepIndex = $session->mode === 'chase' ? $session->current_step : 0;

        if ($session->mode === 'word_cloud' && ! empty($config['profanity_filter'])) {
            $blocked = is_array($config['blocked_words'] ?? null)
                ? array_values(array_map('strval', $config['blocked_words']))
                : [];

            if (ProfanityFilter::containsProfanity($answer, $blocked)) {
                return response()->json([
                    'message' => 'Kata yang kamu kirim diblokir oleh filter kesopanan kelas.',
                ], 422);
            }
        }

        $isCorrect = null;
        $points = 0;

        if ($session->mode === 'chase') {
            $questions = is_array($config['questions'] ?? null) ? $config['questions'] : [];
            $currentQ = $questions[$stepIndex] ?? null;

            if (! is_array($currentQ)) {
                return response()->json(['message' => 'Pertanyaan tidak ditemukan.'], 422);
            }

            $chosenIndex = is_numeric($answer) ? (int) $answer : -1;
            $correctIndex = (int) ($currentQ['correctIndex'] ?? 0);
            $isCorrect = $chosenIndex === $correctIndex;

            if ($isCorrect) {
                $timeLimitMs = max(5000, ((int) ($config['time_limit'] ?? 20)) * 1000);
                $elapsedMs = min($timeLimitMs, max(0, (int) ($data['response_ms'] ?? 0)));
                $speedRatio = 1.0 - ($elapsedMs / $timeLimitMs);
                // Duolingo/Kahoot-style 500 base + up to 500 speed bonus
                $points = 500 + (int) round(500 * max(0.0, $speedRatio));
            }
        }

        $response = H5pLiveResponse::query()
            ->where('session_id', $session->id)
            ->where('user_id', $user->id)
            ->where('step_index', $stepIndex)
            ->first() ?? new H5pLiveResponse;

        // In The Chase, lock the first submitted answer per question so scores stay fair.
        if ($session->mode === 'chase' && $response->exists) {
            return response()->json([
                'saved' => false,
                'alreadyAnswered' => true,
                'points' => $response->points,
                'isCorrect' => $response->is_correct,
            ]);
        }

        $response->forceFill([
            'session_id' => $session->id,
            'user_id' => $user->id,
            'step_index' => $stepIndex,
            'answer' => $answer,
            'is_correct' => $isCorrect,
            'points' => $points,
            'response_ms' => isset($data['response_ms']) ? (int) $data['response_ms'] : null,
        ])->save();

        return response()->json([
            'saved' => true,
            'isCorrect' => $isCorrect,
            'points' => $points,
        ]);
    }

    public function confuse(Request $request, H5pLiveSession $session): JsonResponse
    {
        $course = $session->space;
        Gate::authorize('view', $course);

        /** @var User $user */
        $user = $request->user();

        if ($request->boolean('reset') && $user->can('manage', $course)) {
            H5pLiveConfusion::query()->where('session_id', $session->id)->delete();

            return response()->json(['confused' => false, 'count' => 0]);
        }

        $existing = H5pLiveConfusion::query()
            ->where('session_id', $session->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing !== null) {
            $existing->delete();
            $confused = false;
        } else {
            $record = new H5pLiveConfusion;
            $record->forceFill([
                'session_id' => $session->id,
                'user_id' => $user->id,
            ])->save();
            $confused = true;
        }

        return response()->json([
            'confused' => $confused,
            'count' => H5pLiveConfusion::query()->where('session_id', $session->id)->count(),
        ]);
    }

    public function advance(Request $request, H5pLiveSession $session): JsonResponse
    {
        $course = $session->space;
        Gate::authorize('manage', $course);

        $data = $request->validate([
            'action' => ['required', Rule::in(['start', 'next', 'end'])],
        ]);

        $config = is_array($session->config) ? $session->config : [];
        $questionCount = is_array($config['questions'] ?? null) ? count($config['questions']) : 1;

        if ($data['action'] === 'start') {
            $session->forceFill([
                'status' => 'active',
                'started_at' => $session->started_at ?? now(),
            ])->save();
        } elseif ($data['action'] === 'next') {
            if ($session->current_step + 1 < $questionCount) {
                $session->forceFill(['current_step' => $session->current_step + 1])->save();
            } else {
                $session->forceFill(['status' => 'ended', 'ended_at' => now()])->save();
            }
        } else {
            $session->forceFill([
                'status' => 'ended',
                'ended_at' => now(),
            ])->save();
        }

        /** @var User $user */
        $user = $request->user();

        return response()->json($this->buildSnapshot($session->fresh() ?? $session, $user, true));
    }

    public function export(H5pLiveSession $session): HttpResponse
    {
        Gate::authorize('manage', $session->space);

        $responses = $session->responses()
            ->with('user:id,name,username')
            ->orderBy('step_index')
            ->orderBy('id')
            ->get();

        $headers = [
            'No',
            'Nama Siswa',
            'Username / NIS',
            'Soal #',
            'Jawaban',
            'Benar/Salah',
            'Poin',
            'Waktu Respons (ms)',
            'Waktu Kirim',
        ];

        $rows = [];

        foreach ($responses as $i => $resp) {
            $rows[] = [
                $i + 1,
                $resp->user->name,
                $resp->user->username,
                $resp->step_index + 1,
                $resp->answer,
                $resp->is_correct === null ? '—' : ($resp->is_correct ? 'Benar' : 'Salah'),
                $resp->points,
                $resp->response_ms ?? '',
                $resp->created_at?->format('Y-m-d H:i:s') ?? '',
            ];
        }

        $slug = Str::slug($session->title) ?: 'live-h5p';
        $csv = SpreadsheetWriter::toCsv($headers, $rows);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="live-h5p-'.$slug.'-'.now()->format('Y-m-d').'.csv"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSnapshot(H5pLiveSession $session, User $user, bool $canManage): array
    {
        $config = is_array($session->config) ? $session->config : [];
        $responses = $session->responses()->with('user:id,name,username')->get();
        $stepIndex = $session->mode === 'chase' ? $session->current_step : 0;

        $myResponse = $responses
            ->first(fn (H5pLiveResponse $r) => $r->user_id === $user->id && $r->step_index === $stepIndex);

        $confusionCount = H5pLiveConfusion::query()->where('session_id', $session->id)->count();
        $myConfused = H5pLiveConfusion::query()
            ->where('session_id', $session->id)
            ->where('user_id', $user->id)
            ->exists();

        $results = [];
        $leaderboard = [];
        $currentQuestion = null;
        $totalSteps = 1;

        if ($session->mode === 'poll') {
            $options = is_array($config['options'] ?? null) ? array_values(array_map('strval', $config['options'])) : [];
            $counts = array_fill(0, count($options), 0);

            foreach ($responses as $r) {
                $idx = is_numeric($r->answer) ? (int) $r->answer : -1;

                if (isset($counts[$idx])) {
                    $counts[$idx]++;
                }
            }

            foreach ($options as $idx => $label) {
                $results[] = [
                    'index' => $idx,
                    'label' => $label,
                    'count' => $counts[$idx],
                ];
            }
        } elseif ($session->mode === 'word_cloud') {
            $freq = [];

            foreach ($responses as $r) {
                $word = mb_strtolower(trim($r->answer));

                if ($word !== '') {
                    $freq[$word] = ($freq[$word] ?? 0) + 1;
                }
            }

            arsort($freq);

            foreach (array_slice($freq, 0, 50, true) as $word => $count) {
                $results[] = ['word' => $word, 'count' => $count];
            }
        } elseif ($session->mode === 'emoji') {
            $emojis = is_array($config['emojis'] ?? null) ? array_values(array_map('strval', $config['emojis'])) : self::EMOJIS;
            $counts = array_fill_keys($emojis, 0);

            foreach ($responses as $r) {
                if (array_key_exists($r->answer, $counts)) {
                    $counts[$r->answer]++;
                }
            }

            foreach ($counts as $emoji => $count) {
                $results[] = ['emoji' => $emoji, 'count' => $count];
            }
        } elseif ($session->mode === 'chase') {
            $questions = is_array($config['questions'] ?? null) ? $config['questions'] : [];
            $totalSteps = count($questions);
            $rawQ = $questions[$stepIndex] ?? null;

            if (is_array($rawQ)) {
                $currentQuestion = [
                    'index' => $stepIndex,
                    'question' => (string) ($rawQ['question'] ?? ''),
                    'options' => is_array($rawQ['options'] ?? null) ? array_values(array_map('strval', $rawQ['options'])) : [],
                    // Only reveal correctIndex to teachers or once the session has ended.
                    'correctIndex' => ($canManage || $session->status === 'ended') ? (int) ($rawQ['correctIndex'] ?? 0) : null,
                ];
            }

            $totals = [];

            foreach ($responses as $r) {
                $uid = $r->user_id;

                if (! isset($totals[$uid])) {
                    $totals[$uid] = [
                        'userId' => $uid,
                        'name' => $r->user->name,
                        'points' => 0,
                        'correct' => 0,
                        'answered' => 0,
                    ];
                }

                $totals[$uid]['points'] += $r->points;
                $totals[$uid]['answered']++;

                if ($r->is_correct) {
                    $totals[$uid]['correct']++;
                }
            }

            usort($totals, static fn (array $a, array $b): int => $b['points'] <=> $a['points']);
            $leaderboard = array_slice($totals, 0, 15);
        }

        $stepResponsesCount = $responses->where('step_index', $stepIndex)->count();

        return [
            'id' => $session->id,
            'title' => $session->title,
            'mode' => $session->mode,
            'status' => $session->status,
            'prompt' => (string) ($config['prompt'] ?? $session->title),
            'currentStep' => $stepIndex,
            'totalSteps' => $totalSteps,
            'timeLimit' => (int) ($config['time_limit'] ?? 20),
            'responsesCount' => $stepResponsesCount,
            'results' => $results,
            'currentQuestion' => $currentQuestion,
            'leaderboard' => $leaderboard,
            'confusionCount' => $confusionCount,
            'myConfused' => $myConfused,
            'myResponse' => $myResponse ? [
                'answer' => $myResponse->answer,
                'isCorrect' => $myResponse->is_correct,
                'points' => $myResponse->points,
            ] : null,
        ];
    }

    /**
     * @return list<string>
     */
    private function parseBlockedWords(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (string $w): string => trim($w),
            preg_split('/[,\n]+/', $raw) ?: [],
        )));
    }
}
