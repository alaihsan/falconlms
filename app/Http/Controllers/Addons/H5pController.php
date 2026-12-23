<?php

namespace App\Http\Controllers\Addons;

use App\Actions\Submissions\SubmissionWorkflow;
use App\Addons\H5p\H5pSettings;
use App\Enums\ItemType;
use App\Enums\MemberRole;
use App\Enums\SubmissionStatus;
use App\Http\Controllers\Controller;
use App\Models\H5pAttempt;
use App\Models\H5pAttemptAnswer;
use App\Models\H5pUserState;
use App\Models\Item;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves extracted H5P package assets securely, handles Content Resume state,
 * allows .h5p archive download for reuse, and records xAPI attempts/answers
 * into Drill-Down Reports and the Gradebook.
 */
class H5pController extends Controller
{
    /** @var array<string, string> */
    private const array MIME_TYPES = [
        'json' => 'application/json; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'css' => 'text/css; charset=UTF-8',
        'html' => 'text/html; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'mp3' => 'audio/mpeg',
        'wav' => 'audio/wav',
        'ogg' => 'audio/ogg',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'eot' => 'application/vnd.ms-fontobject',
    ];

    /**
     * Serve one file from an extracted H5P package after checking access.
     */
    public function asset(Item $item, string $path): BinaryFileResponse
    {
        Gate::authorize('view', $item);

        $package = $item->h5pPackage;
        abort_if($item->type !== ItemType::H5p || $package === null, 404);

        $clean = ltrim($path, '/');
        abort_if(
            $clean === ''
            || str_contains($clean, '..')
            || str_contains($clean, '\\')
            || str_contains($clean, "\0"),
            404,
        );

        $disk = Storage::disk('local');
        $baseDir = realpath($disk->path($package->storage_dir));
        $target = realpath($disk->path($package->storage_dir.'/'.$clean));

        abort_if(
            $baseDir === false
            || $target === false
            || ! is_file($target)
            || ! str_starts_with($target, $baseDir.DIRECTORY_SEPARATOR),
            404,
        );

        $ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
        $mime = self::MIME_TYPES[$ext] ?? (mime_content_type($target) ?: 'application/octet-stream');

        return response()->file($target, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Download the original .h5p archive for reuse when enabled.
     */
    public function download(Request $request, Item $item): BinaryFileResponse
    {
        Gate::authorize('view', $item);

        $package = $item->h5pPackage;
        abort_if($item->type !== ItemType::H5p || $package === null || $package->archive_path === null, 404);

        /** @var User $user */
        $user = $request->user();
        $settings = H5pSettings::effective($package);

        abort_unless($settings['allow_download'] || $user->can('update', $item), 403);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($package->archive_path), 404);

        return response()->download(
            $disk->path($package->archive_path),
            $package->original_name,
            [
                'Content-Type' => 'application/zip',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    /**
     * Load saved Content Resume state for the current user.
     */
    public function getState(Request $request, Item $item): JsonResponse
    {
        Gate::authorize('view', $item);
        abort_unless($item->type === ItemType::H5p, 404);

        $settings = H5pSettings::effective($item->h5pPackage);

        if (! $settings['resume_enabled']) {
            return response()->json(['enabled' => false, 'states' => (object) []]);
        }

        /** @var User $user */
        $user = $request->user();

        $states = H5pUserState::query()
            ->where('item_id', $item->id)
            ->where('user_id', $user->id)
            ->get()
            ->mapWithKeys(fn (H5pUserState $state) => [
                $state->sub_content_id.':'.$state->data_type => $state->data,
            ]);

        return response()->json([
            'enabled' => true,
            'states' => $states->isEmpty() ? (object) [] : $states,
        ]);
    }

    /**
     * Save or clear Content Resume state for the current user.
     */
    public function saveState(Request $request, Item $item): JsonResponse
    {
        Gate::authorize('view', $item);
        abort_unless($item->type === ItemType::H5p, 404);

        $settings = H5pSettings::effective($item->h5pPackage);

        if (! $settings['resume_enabled']) {
            return response()->json(['saved' => false]);
        }

        $data = $request->validate([
            'sub_content_id' => ['nullable', 'string', 'max:64'],
            'data_type' => ['nullable', 'string', 'max:64'],
            'data' => ['nullable', 'string', 'max:200000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $subContentId = $data['sub_content_id'] ?? '0';
        $dataType = $data['data_type'] ?? 'state';

        if (! isset($data['data']) || $data['data'] === '') {
            H5pUserState::query()
                ->where('item_id', $item->id)
                ->where('user_id', $user->id)
                ->where('sub_content_id', $subContentId)
                ->where('data_type', $dataType)
                ->delete();

            return response()->json(['saved' => true, 'cleared' => true]);
        }

        $state = H5pUserState::query()
            ->where('item_id', $item->id)
            ->where('user_id', $user->id)
            ->where('sub_content_id', $subContentId)
            ->where('data_type', $dataType)
            ->first() ?? new H5pUserState;

        $state->forceFill([
            'item_id' => $item->id,
            'user_id' => $user->id,
            'sub_content_id' => $subContentId,
            'data_type' => $dataType,
            'data' => $data['data'],
        ])->save();

        return response()->json(['saved' => true]);
    }

    /**
     * Record an xAPI attempt (with optional per-question answers) and sync the
     * student's official score into the Gradebook according to scoring_mode.
     */
    public function xapi(Request $request, Item $item, SubmissionWorkflow $workflow): JsonResponse
    {
        Gate::authorize('view', $item);

        abort_unless($item->type === ItemType::H5p && $item->space->isCourse() && $item->isPublished(), 404);

        /** @var User $user */
        $user = $request->user();

        if ($item->space->roleOf($user) !== MemberRole::Student) {
            return response()->json(['recorded' => false]);
        }

        $data = $request->validate([
            'raw' => ['required', 'numeric', 'min:0'],
            'max' => ['required', 'numeric', 'gt:0'],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'answers' => ['nullable', 'array', 'max:200'],
            'answers.*.sub_content_id' => ['nullable', 'string', 'max:120'],
            'answers.*.question' => ['nullable', 'string', 'max:500'],
            'answers.*.response' => ['nullable', 'string', 'max:2000'],
            'answers.*.correct_pattern' => ['nullable', 'string', 'max:2000'],
            'answers.*.raw_score' => ['nullable', 'numeric', 'min:0'],
            'answers.*.max_score' => ['nullable', 'numeric', 'min:0'],
            'answers.*.is_correct' => ['nullable', 'boolean'],
        ]);

        $settings = H5pSettings::effective($item->h5pPackage);
        $existingCount = H5pAttempt::query()
            ->where('item_id', $item->id)
            ->where('student_id', $user->id)
            ->count();

        if ($settings['max_attempts'] !== null && $existingCount >= $settings['max_attempts']) {
            return response()->json([
                'recorded' => false,
                'limitReached' => true,
                'attemptCount' => $existingCount,
                'maxAttempts' => $settings['max_attempts'],
            ], 422);
        }

        $maxPoints = $item->max_points ?? 100;
        $ratio = min(1.0, max(0.0, (float) $data['raw'] / (float) $data['max']));
        $scaledScore = round($ratio * max(1, $maxPoints), 2);

        $attempt = DB::transaction(function () use ($item, $user, $existingCount, $data, $scaledScore): H5pAttempt {
            $attempt = new H5pAttempt;
            $attempt->forceFill([
                'item_id' => $item->id,
                'student_id' => $user->id,
                'attempt_number' => $existingCount + 1,
                'raw_score' => (float) $data['raw'],
                'max_score' => (float) $data['max'],
                'scaled_score' => $scaledScore,
                'duration_seconds' => isset($data['duration_seconds']) ? (int) $data['duration_seconds'] : null,
                'completed_at' => now(),
            ])->save();

            foreach ($data['answers'] ?? [] as $ans) {
                $record = new H5pAttemptAnswer;
                $record->forceFill([
                    'h5p_attempt_id' => $attempt->id,
                    'sub_content_id' => $ans['sub_content_id'] ?? null,
                    'question' => $ans['question'] ?? null,
                    'response' => $ans['response'] ?? null,
                    'correct_pattern' => $ans['correct_pattern'] ?? null,
                    'raw_score' => isset($ans['raw_score']) ? (float) $ans['raw_score'] : null,
                    'max_score' => isset($ans['max_score']) ? (float) $ans['max_score'] : null,
                    'is_correct' => array_key_exists('is_correct', $ans) ? $ans['is_correct'] : null,
                    'answered_at' => now(),
                ])->save();
            }

            return $attempt;
        });

        // Sync official Gradebook score according to scoring_mode.
        $gradebookScore = null;

        if ($settings['scoring_mode'] !== 'none' && ($item->max_points ?? 0) > 0) {
            $submission = $workflow->forStudent($item, $user);

            $shouldUpdate = match ($settings['scoring_mode']) {
                'first' => $submission->score === null,
                'last' => true,
                default => $submission->score === null || $scaledScore >= (float) $submission->score,
            };

            if ($shouldUpdate) {
                $submission->forceFill([
                    'status' => SubmissionStatus::Returned,
                    'score' => $scaledScore,
                    'turned_in_at' => $submission->turned_in_at ?? now(),
                    'returned_at' => now(),
                ])->save();
            }

            $gradebookScore = $submission->score !== null ? (float) $submission->score : $scaledScore;
        }

        return response()->json([
            'recorded' => true,
            'attemptNumber' => $attempt->attempt_number,
            'attemptScore' => $scaledScore,
            'score' => $gradebookScore ?? $scaledScore,
            'maxPoints' => $item->max_points,
            'scoringMode' => $settings['scoring_mode'],
            'syncedToGradebook' => $settings['scoring_mode'] !== 'none' && ($item->max_points ?? 0) > 0,
        ]);
    }
}
