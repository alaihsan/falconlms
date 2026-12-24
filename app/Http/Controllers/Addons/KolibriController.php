<?php

namespace App\Http\Controllers\Addons;

use App\Actions\Content\ImportFromKolibri;
use App\Addons\Kolibri\KolibriClient;
use App\Addons\Kolibri\KolibriUnavailable;
use App\Enums\ItemType;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Folder;
use App\Models\Space;
use App\Models\Topic;
use App\Support\Payload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Pick content from the school's Kolibri server ("+ Baru › Dari Kolibri").
 */
class KolibriController extends Controller
{
    /**
     * Channels, the content of a channel or topic, or search results.
     */
    public function browse(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole(Role::Teacher, Role::Admin), 403);

        $data = $request->validate([
            'parent' => ['nullable', 'regex:/^'.KolibriClient::ID_PATTERN.'$/'],
            'q' => ['nullable', 'string', 'max:100'],
            'cursor' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $kolibri = KolibriClient::configured();

            if (! isset($data['parent']) && ! isset($data['q'])) {
                return response()->json(['channels' => $kolibri->enabledChannels()]);
            }

            $page = isset($data['q'])
                ? $kolibri->search($data['q'], $data['cursor'] ?? null)
                : $kolibri->children((string) $data['parent'], $data['cursor'] ?? null);
            $channels = array_column($kolibri->enabledChannels(), 'name', 'id');
        } catch (KolibriUnavailable $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json([
            'nodes' => array_map(fn (array $node): array => [
                'id' => $node['id'],
                'title' => $node['title'],
                'description' => Str::limit($node['description'], 160),
                'kind' => $node['kind'],
                'resources' => $node['resources'],
                'duration' => $node['duration'],
                'channel' => $channels[$node['channelId']] ?? '',
                'thumbnail' => $node['thumbnail'] === null ? null : route('kolibri.image', $node['thumbnail']),
            ], $page['nodes']),
            'next' => $page['next'],
        ]);
    }

    public function store(Request $request, Space $space, ImportFromKolibri $import): RedirectResponse
    {
        Gate::authorize('manage', $space);

        $data = $request->validate([
            'nodes' => ['required', 'array', 'min:1', 'max:'.ImportFromKolibri::MAX_RESOURCES],
            'nodes.*' => ['required', 'string', 'distinct', 'regex:/^'.KolibriClient::ID_PATTERN.'$/'],
            'type' => ['required', Rule::in([ItemType::Material->value, ItemType::Assignment->value])],
            'folder_id' => $space->isCourse()
                ? ['prohibited']
                : ['nullable', 'integer', Rule::exists('folders', 'id')->where('space_id', $space->id)->whereNull('deleted_at')],
            'topic_id' => $space->isCourse()
                ? ['nullable', 'integer', Rule::exists('topics', 'id')->where('space_id', $space->id)]
                : ['prohibited'],
        ]);

        $folder = isset($data['folder_id']) ? Folder::query()->findOrFail((int) $data['folder_id']) : null;
        $topic = isset($data['topic_id']) ? Topic::query()->findOrFail((int) $data['topic_id']) : null;

        try {
            $count = $import->handle(KolibriClient::configured(), $space, $folder, $topic, $request->user(), array_values($data['nodes']), ItemType::from($data['type']));
        } catch (KolibriUnavailable $e) {
            throw ValidationException::withMessages(['nodes' => $e->getMessage()]);
        }

        $place = ['place' => Payload::place($space, $folder, $topic)];

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $space->isCourse()
                ? trans_choice(':count item from Kolibri saved as a draft in :place.|:count items from Kolibri saved as drafts in :place.', $count, $place)
                : trans_choice(':count item from Kolibri saved in :place.|:count items from Kolibri saved in :place.', $count, $place),
        ]);

        return $space->isCourse()
            ? redirect()->route('courses.classwork', $space)
            : redirect()->route('library.show', $folder);
    }

    /**
     * A thumbnail, passed on by Falcon because pages may only load its own images.
     */
    public function image(string $file): Response
    {
        try {
            $body = KolibriClient::configured()->image($file);
        } catch (KolibriUnavailable) {
            $body = null;
        }

        abort_if($body === null, 404);

        return response($body, 200, [
            'Content-Type' => match (pathinfo($file, PATHINFO_EXTENSION)) {
                'png' => 'image/png',
                'gif' => 'image/gif',
                default => 'image/jpeg',
            },
            // The name is the checksum of the file, so it never changes.
            'Cache-Control' => 'private, max-age=2592000, immutable',
        ]);
    }
}
