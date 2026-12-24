<?php

namespace App\Http\Controllers\Content;

use App\Actions\Content\SaveItem;
use App\Addons\AddonManager;
use App\Addons\H5p\H5pAddon;
use App\Addons\H5p\H5pSettings;
use App\Addons\H5p\Library\ContentTypes;
use App\Addons\H5p\Library\LibraryStore;
use App\Addons\H5p\Library\PackageExporter;
use App\Addons\H5p\Library\PlayerPage;
use App\Enums\ItemType;
use App\Enums\SubmissionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Content\SaveItemRequest;
use App\Models\Folder;
use App\Models\H5pAttempt;
use App\Models\Item;
use App\Models\Space;
use App\Models\Submission;
use App\Models\Topic;
use App\Models\User;
use App\Support\CreationContext;
use App\Support\Payload;
use App\Support\StorageQuota;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ItemController extends Controller
{
    /**
     * The full-page editor for a new material, assignment, H5P package or link.
     */
    public function create(Request $request, Space $space): Response
    {
        Gate::authorize('manage', $space);

        $allowedTypes = $space->isCourse()
            ? [ItemType::Material, ItemType::Assignment]
            : [ItemType::Material, ItemType::Assignment, ItemType::Link];

        if (app(AddonManager::class)->isInstalled(H5pAddon::ID)) {
            $allowedTypes[] = ItemType::H5p;
        }

        $data = $request->validate([
            'type' => ['required', Rule::enum(ItemType::class)->only($allowedTypes)],
            'folder' => $space->isCourse() ? ['prohibited'] : ['nullable', 'integer', Rule::exists('folders', 'id')->where('space_id', $space->id)->whereNull('deleted_at')],
            'topic' => $space->isCourse() ? ['nullable', 'integer', Rule::exists('topics', 'id')->where('space_id', $space->id)] : ['prohibited'],
        ]);

        $folder = isset($data['folder']) ? Folder::query()->findOrFail((int) $data['folder']) : null;
        $topic = isset($data['topic']) ? Topic::query()->findOrFail((int) $data['topic']) : null;

        return Inertia::render('items/Edit', [
            'mode' => 'create',
            'type' => $data['type'],
            'space' => $this->spacePayload($space),
            'folder' => $folder ? Payload::folder($folder) : null,
            'topic' => $topic ? ['id' => $topic->id, 'name' => $topic->name] : null,
            'folderId' => $folder?->id,
            'topicId' => $topic?->id,
            'topics' => $this->topics($space),
            'item' => null,
            'h5pDefaults' => $data['type'] === ItemType::H5p->value ? H5pSettings::effective(null) : null,
            'h5pTypes' => $data['type'] === ItemType::H5p->value ? ContentTypes::catalog(LibraryStore::shared()) : [],
            'context' => CreationContext::forPlace($space, $request->user(), $folder, $topic)->toArray(),
            'cancelUrl' => $space->isCourse()
                ? route('courses.classwork', $space)
                : route('library.show', $data['folder'] ?? null),
        ]);
    }

    public function store(SaveItemRequest $request, Space $space, SaveItem $saveItem): RedirectResponse
    {
        Gate::authorize('manage', $space);

        $data = $request->validated();
        $uploads = array_values(array_filter([
            ...($data['files'] ?? []),
            $data['h5p_file'] ?? null,
        ]));
        StorageQuota::ensureRoomFor($request->user(), $uploads);
        $folder = isset($data['folder_id']) ? Folder::query()->findOrFail((int) $data['folder_id']) : null;
        $topic = isset($data['topic_id']) ? Topic::query()->findOrFail((int) $data['topic_id']) : null;
        $item = $saveItem->create($space, $request->user(), ItemType::from($data['type']), $data, $folder, $topic);
        $place = Payload::place($space, $folder, $topic);

        $message = match (true) {
            $item->isPublished() || $space->isLibrary() => __('Saved to :place.', ['place' => $place]),
            $item->isScheduled() => __('Scheduled in :place.', ['place' => $place]),
            default => __('Saved as a draft in :place.', ['place' => $place]),
        };

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        return $this->redirectToContainer($item);
    }

    public function show(Request $request, Item $item): Response
    {
        Gate::authorize('view', $item);

        /** @var User $user */
        $user = $request->user();
        $space = $item->space;
        $item->load(['attachments', 'creator', 'topic', 'comments.author', 'h5pPackage', 'kolibriResource']);
        $canManage = $user->can('update', $item);
        $canSubmit = $user->can('submit', $item);

        $props = [
            'item' => Payload::item($item) + [
                'body' => $item->body,
                'maxPoints' => $item->max_points,
                'creator' => $item->creator?->name,
                'topic' => $item->topic?->name,
                'attachments' => $item->attachments->map->toPayload()->values(),
            ],
            'kolibri' => $item->kolibriResource?->toPayload(),
            'space' => $this->spacePayload($space),
            'breadcrumbs' => $this->breadcrumbs($item),
            'can' => ['update' => $canManage, 'submit' => $canSubmit],
            'context' => CreationContext::forItem($item, $user)->toArray(),
            'comments' => $space->isCourse()
                ? $item->comments->map(fn ($comment) => $comment->toPayload($user, $canManage))->values()
                : [],
        ];

        if ($item->isH5p()) {
            $installed = app(AddonManager::class)->isInstalled(H5pAddon::ID);
            $package = $item->h5pPackage;
            $effective = H5pSettings::effective($package);
            $studentScore = null;
            $learnerAttempts = [];
            $attemptCount = 0;

            if ($space->isCourse() && ! $canManage) {
                $existing = Submission::query()
                    ->where('item_id', $item->id)
                    ->where('student_id', $user->id)
                    ->first();
                $studentScore = $existing?->score !== null ? (float) $existing->score : null;

                $attempts = H5pAttempt::query()
                    ->where('item_id', $item->id)
                    ->where('student_id', $user->id)
                    ->orderByDesc('attempt_number')
                    ->get();

                $attemptCount = $attempts->count();

                if ($effective['show_learner_report']) {
                    $learnerAttempts = $attempts->map(fn (H5pAttempt $attempt) => [
                        'id' => $attempt->id,
                        'number' => $attempt->attempt_number,
                        'rawScore' => (float) $attempt->raw_score,
                        'maxScore' => (float) $attempt->max_score,
                        'scaledScore' => (float) $attempt->scaled_score,
                        'durationSeconds' => $attempt->duration_seconds,
                        'completedAt' => $attempt->completed_at?->toIso8601String() ?? $attempt->created_at?->toIso8601String(),
                    ])->values()->all();
                }
            }

            $meta = is_array($package?->metadata) ? $package->metadata : [];
            $isStudio = ! empty($meta['studio']) && isset($meta['studio_type'], $meta['studio_data']) && is_string($meta['studio_type']) && is_array($meta['studio_data']);
            $studentAuthored = ! empty($meta['student_authored']);

            $props['h5p'] = [
                'installed' => $installed,
                'hasPackage' => $package !== null,
                'mainLibrary' => $package?->main_library === null ? null : ContentTypes::title($package->main_library),
                'originalName' => $package?->original_name,
                'playUrl' => $installed && $package !== null && ! $isStudio ? PlayerPage::url($item, $package) : null,
                'sandboxed' => $package !== null && ! PlayerPage::usesSharedLibraries($package),
                'xapiUrl' => $installed && $space->isCourse() && ! $canManage && ! $studentAuthored ? route('h5p.xapi', $item) : null,
                'stateUrl' => $installed && $effective['resume_enabled'] ? route('h5p.state.get', $item) : null,
                'downloadUrl' => $installed && $package !== null && ($effective['allow_download'] || $canManage)
                    && (new PackageExporter(LibraryStore::shared()))->canExport($package)
                    ? route('h5p.download', $item)
                    : null,
                'reportUrl' => $installed && $canManage && $space->isCourse() && ! $studentAuthored
                    ? route('h5p.reports.index', $item)
                    : null,
                'score' => $studentScore,
                'attemptCount' => $attemptCount,
                'learnerAttempts' => $learnerAttempts,
                'settings' => $effective,
                'studentAuthored' => $studentAuthored,
                'copyright' => [
                    'license' => isset($meta['license']) && is_string($meta['license']) ? $meta['license'] : null,
                    'authors' => isset($meta['authors']) && is_array($meta['authors']) ? $meta['authors'] : [],
                ],
                'studio' => $isStudio
                    ? [
                        'type' => $meta['studio_type'],
                        'data' => $meta['studio_data'],
                    ]
                    : null,
            ];
        }

        if ($canSubmit) {
            $submission = Submission::query()
                ->with(['attachments', 'comments.author'])
                ->where('item_id', $item->id)
                ->where('student_id', $user->id)
                ->first();

            $props['submission'] = $submission ? $this->studentSubmission($submission, $item) : null;
            $props['privateComments'] = $submission
                ? $submission->comments->map(fn ($comment) => $comment->toPayload($user, false))->values()
                : [];
        }

        if ($canManage && $item->isAssignment() && $space->isCourse()) {
            $props['submissionStats'] = [
                'students' => $space->members()->where('role', 'student')->count(),
                'turnedIn' => $item->submissions()->whereIn('status', [SubmissionStatus::TurnedIn, SubmissionStatus::Returned])->count(),
            ];
        }

        return Inertia::render('items/Show', $props);
    }

    public function edit(Request $request, Item $item): Response
    {
        Gate::authorize('update', $item);

        $space = $item->space;
        $item->load(['attachments', 'h5pPackage']);
        $meta = is_array($item->h5pPackage?->metadata) ? $item->h5pPackage->metadata : [];
        $h5pStudio = ! empty($meta['studio']) && isset($meta['studio_type'], $meta['studio_data']) && is_string($meta['studio_type']) && is_array($meta['studio_data'])
            ? ['type' => $meta['studio_type'], 'data' => $meta['studio_data']]
            : null;

        return Inertia::render('items/Edit', [
            'mode' => 'edit',
            'type' => $item->type->value,
            'space' => $this->spacePayload($space),
            'folderId' => $item->folder_id,
            'topicId' => $item->topic_id,
            'topics' => $this->topics($space),
            'h5pDefaults' => $item->isH5p() ? H5pSettings::effective($item->h5pPackage) : null,
            'h5pStudio' => $h5pStudio,
            'h5pTypes' => $item->isH5p() ? ContentTypes::catalog(LibraryStore::shared()) : [],
            'h5pEditable' => $item->h5pPackage !== null && PlayerPage::usesSharedLibraries($item->h5pPackage),
            'item' => [
                'id' => $item->id,
                'title' => $item->title,
                'body' => $item->body,
                'url' => $item->url,
                'dueAt' => $item->due_at?->format('Y-m-d\TH:i'),
                'scheduledAt' => $item->isScheduled() ? $item->published_at?->format('Y-m-d\TH:i') : null,
                'maxPoints' => $item->max_points,
                'isPublished' => $item->isPublished(),
                'isScheduled' => $item->isScheduled(),
                'attachments' => $item->attachments->map->toPayload()->values(),
                'h5pName' => $item->h5pPackage?->original_name,
                'h5pLibrary' => $item->h5pPackage?->main_library === null ? null : ContentTypes::title($item->h5pPackage->main_library),
            ],
            'cancelUrl' => route('items.show', $item),
            'context' => CreationContext::forItem($item, $request->user())->toArray(),
        ]);
    }

    public function update(SaveItemRequest $request, Item $item, SaveItem $saveItem): RedirectResponse
    {
        Gate::authorize('update', $item);

        $data = $request->validated();
        $uploads = array_values(array_filter([
            ...($data['files'] ?? []),
            $data['h5p_file'] ?? null,
        ]));
        StorageQuota::ensureRoomFor($request->user(), $uploads);
        $topic = isset($data['topic_id']) ? Topic::query()->findOrFail((int) $data['topic_id']) : null;
        $saveItem->update($item, $request->user(), $data, $topic);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return redirect()->route('items.show', $item);
    }

    public function publish(Item $item, SaveItem $saveItem): RedirectResponse
    {
        Gate::authorize('update', $item);

        $saveItem->publish($item);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Posted.')]);

        return back();
    }

    public function destroy(Item $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $item->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Deleted.')]);

        return $this->redirectToContainer($item);
    }

    private function redirectToContainer(Item $item): RedirectResponse
    {
        return $item->space->isCourse()
            ? redirect()->route('courses.classwork', $item->space_id)
            : redirect()->route('library.show', $item->folder_id);
    }

    /**
     * @return array{id: int, kind: string, name: string}
     */
    private function spacePayload(Space $space): array
    {
        return ['id' => $space->id, 'kind' => $space->kind->value, 'name' => $space->displayName()];
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function topics(Space $space): array
    {
        return $space->isCourse()
            ? $space->topics()->get(['id', 'name'])->map(fn (Topic $topic) => ['id' => $topic->id, 'name' => $topic->name])->values()->all()
            : [];
    }

    /**
     * @return list<array{title: string, href: string}>
     */
    private function breadcrumbs(Item $item): array
    {
        $space = $item->space;

        if ($space->isCourse()) {
            return [
                ['title' => $space->name, 'href' => route('courses.show', $space)],
                ['title' => __('Classwork'), 'href' => route('courses.classwork', $space)],
                ['title' => $item->title, 'href' => route('items.show', $item)],
            ];
        }

        $crumbs = [['title' => $space->displayName(), 'href' => route('library.show')]];

        if ($folder = $item->folder) {
            foreach ([...$folder->ancestors(), $folder] as $crumb) {
                $crumbs[] = ['title' => $crumb->name, 'href' => route('library.show', $crumb)];
            }
        }

        $crumbs[] = ['title' => $item->title, 'href' => route('items.show', $item)];

        return $crumbs;
    }

    /**
     * What a student sees of their own work. The score and feedback stay
     * hidden until the teacher returns it.
     *
     * @return array<string, mixed>
     */
    private function studentSubmission(Submission $submission, Item $item): array
    {
        $returned = $submission->status === SubmissionStatus::Returned;

        return [
            'status' => $submission->status->value,
            'body' => $submission->body,
            'turnedInAt' => $submission->turned_in_at?->toIso8601String(),
            'isLate' => $submission->isLate($item),
            'score' => $returned && $submission->score !== null ? (float) $submission->score : null,
            'feedback' => $returned ? $submission->feedback : null,
            'attachments' => $submission->attachments->map->toPayload()->values(),
        ];
    }
}
