<?php

namespace App\Http\Controllers\Addons;

use App\Actions\Submissions\SubmissionWorkflow;
use App\Enums\ItemType;
use App\Enums\MemberRole;
use App\Enums\SubmissionStatus;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves extracted H5P package assets securely and records xAPI scores
 * into the student's submission so they appear automatically in the Gradebook.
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
     * Record an xAPI score sent by the H5P player for a student in a class.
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
        ]);

        $maxPoints = $item->max_points ?? 0;

        if ($maxPoints <= 0) {
            return response()->json(['recorded' => false]);
        }

        $ratio = min(1.0, max(0.0, (float) $data['raw'] / (float) $data['max']));
        $score = round($ratio * $maxPoints, 2);

        $submission = $workflow->forStudent($item, $user);

        // Keep the student's best score if they retry the H5P activity.
        if ($submission->score === null || $score >= (float) $submission->score) {
            $submission->forceFill([
                'status' => SubmissionStatus::Returned,
                'score' => $score,
                'turned_in_at' => $submission->turned_in_at ?? now(),
                'returned_at' => now(),
            ])->save();
        }

        return response()->json([
            'recorded' => true,
            'score' => (float) $submission->score,
            'maxPoints' => $maxPoints,
        ]);
    }
}
