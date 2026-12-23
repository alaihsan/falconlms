<?php

namespace App\Http\Controllers\Content;

use App\Enums\MemberRole;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Folder;
use App\Models\Item;
use App\Models\Space;
use App\Models\User;
use App\Support\Payload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trash (Sampah): view, restore and permanently delete soft-deleted folders and items.
 */
class TrashController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $spaceIds = $this->managedSpaceIds($user);

        abort_if($spaceIds === [], 403);

        $trashedFolders = Folder::onlyTrashed()
            ->with('space')
            ->whereIn('space_id', $spaceIds)
            ->latest('deleted_at')
            ->get();

        $trashedFolderIds = $trashedFolders->pluck('id')->all();

        // Only show top-level trashed folders (children restore with their parent folder).
        $topFolders = $trashedFolders
            ->filter(fn (Folder $folder) => $folder->parent_id === null || ! in_array($folder->parent_id, $trashedFolderIds, true))
            ->map(fn (Folder $folder) => [
                'id' => $folder->id,
                'name' => $folder->name,
                'place' => $folder->space->displayName(),
                'deletedAt' => $folder->deleted_at?->toIso8601String(),
            ])
            ->values();

        // Only show trashed items that are not sitting inside a trashed folder.
        $items = Item::onlyTrashed()
            ->with(['space', 'topic', 'folder', 'attachments'])
            ->whereIn('space_id', $spaceIds)
            ->when($trashedFolderIds !== [], fn ($q) => $q->where(fn ($w) => $w
                ->whereNull('folder_id')
                ->orWhereNotIn('folder_id', $trashedFolderIds)))
            ->latest('deleted_at')
            ->get()
            ->map(fn (Item $item) => Payload::item($item) + [
                'place' => Payload::place($item->space, $item->folder, $item->topic),
                'deletedAt' => $item->deleted_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('Trash', [
            'breadcrumbs' => [['title' => __('Trash'), 'href' => route('trash.index')]],
            'folders' => $topFolders,
            'items' => $items,
        ]);
    }

    public function restoreItem(int $item): RedirectResponse
    {
        $model = Item::onlyTrashed()->with('space')->findOrFail($item);
        Gate::authorize('manage', $model->space);

        // If its original folder is still trashed or gone, restore it to library root.
        if ($model->folder_id !== null && ! Folder::query()->whereKey($model->folder_id)->exists()) {
            $model->forceFill(['folder_id' => null]);
        }

        $model->restore();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Restored.')]);

        return back();
    }

    public function destroyItem(int $item): RedirectResponse
    {
        $model = Item::onlyTrashed()->with(['space', 'attachments'])->findOrFail($item);
        Gate::authorize('manage', $model->space);

        $this->permanentlyDeleteItem($model);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permanently deleted.')]);

        return back();
    }

    public function restoreFolder(int $folder): RedirectResponse
    {
        $model = Folder::onlyTrashed()->with('space')->findOrFail($folder);
        Gate::authorize('manage', $model->space);

        DB::transaction(function () use ($model) {
            $oldDescendantPrefix = $model->descendantPath();

            $descendants = Folder::onlyTrashed()
                ->where('space_id', $model->space_id)
                ->where('path', 'like', $oldDescendantPrefix.'%')
                ->get();

            $parentMissing = $model->parent_id !== null && ! Folder::query()->whereKey($model->parent_id)->exists();

            if ($parentMissing) {
                $model->forceFill(['parent_id' => null, 'path' => '/']);
            }

            $model->restore();
            $newDescendantPrefix = $model->descendantPath();

            $restoredFolderIds = [$model->id];

            foreach ($descendants as $child) {
                if ($parentMissing) {
                    $child->forceFill([
                        'path' => $newDescendantPrefix.substr($child->path, strlen($oldDescendantPrefix)),
                    ]);
                }

                $child->restore();
                $restoredFolderIds[] = $child->id;
            }

            Item::onlyTrashed()->whereIn('folder_id', $restoredFolderIds)->restore();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Restored.')]);

        return back();
    }

    public function destroyFolder(int $folder): RedirectResponse
    {
        $model = Folder::onlyTrashed()->with('space')->findOrFail($folder);
        Gate::authorize('manage', $model->space);

        $this->permanentlyDeleteFolder($model);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permanently deleted.')]);

        return back();
    }

    public function empty(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $spaceIds = $this->managedSpaceIds($user);

        abort_if($spaceIds === [], 403);

        DB::transaction(function () use ($spaceIds) {
            $items = Item::onlyTrashed()->with('attachments')->whereIn('space_id', $spaceIds)->get();

            foreach ($items as $item) {
                $this->permanentlyDeleteItem($item);
            }

            Folder::onlyTrashed()->whereIn('space_id', $spaceIds)->forceDelete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Trash emptied.')]);

        return back();
    }

    private function permanentlyDeleteItem(Item $item): void
    {
        DB::transaction(function () use ($item) {
            $item->attachments->each->delete();
            $item->forceDelete();
        });
    }

    private function permanentlyDeleteFolder(Folder $folder): void
    {
        DB::transaction(function () use ($folder) {
            $folderIds = Folder::withTrashed()
                ->where('space_id', $folder->space_id)
                ->where('path', 'like', $folder->descendantPath().'%')
                ->pluck('id')
                ->push($folder->id);

            $items = Item::withTrashed()->with('attachments')->whereIn('folder_id', $folderIds)->get();

            foreach ($items as $item) {
                $item->attachments->each->delete();
                $item->forceDelete();
            }

            Folder::withTrashed()->whereIn('id', $folderIds)->forceDelete();
        });
    }

    /**
     * @return list<int>
     */
    private function managedSpaceIds(User $user): array
    {
        $ids = [];

        if ($user->hasRole(Role::Teacher)) {
            $ids[] = Space::personalLibraryFor($user)->id;
        }

        if ($user->hasRole(Role::Admin)) {
            $courseIds = Space::query()->courses()->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

            return array_values([...$ids, ...$courseIds]);
        }

        $courseIds = $user->spaces()
            ->where('kind', 'course')
            ->wherePivot('role', MemberRole::Teacher->value)
            ->pluck('spaces.id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return array_values([...$ids, ...$courseIds]);
    }
}
