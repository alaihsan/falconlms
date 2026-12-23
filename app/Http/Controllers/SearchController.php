<?php

namespace App\Http\Controllers;

use App\Enums\MemberRole;
use App\Enums\Role;
use App\Models\Folder;
use App\Models\Item;
use App\Models\Space;
use App\Models\SpaceMember;
use App\Models\User;
use App\Support\Payload;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Global search across classes, library folders and content the user may view.
 */
class SearchController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(['all', 'course', 'folder', 'item'])],
        ]);

        /** @var User $user */
        $user = $request->user();
        $query = trim((string) ($filters['q'] ?? ''));
        $type = $filters['type'] ?? 'all';

        $courses = collect();
        $folders = collect();
        $items = collect();

        if ($query !== '') {
            $pattern = "%{$query}%";

            // Spaces the user can view, split by whether they manage them (can see drafts) or not.
            $managedSpaceIds = [];
            $studentCourseIds = [];
            $personalLibraryId = null;

            if ($user->hasRole(Role::Teacher)) {
                $personalLibraryId = Space::personalLibraryFor($user)->id;
                $managedSpaceIds[] = $personalLibraryId;
            }

            if ($user->hasRole(Role::Admin)) {
                $allCourseIds = Space::query()->courses()->pluck('id')->all();
                $managedSpaceIds = [...$managedSpaceIds, ...$allCourseIds];
                $courseQuery = Space::query()->courses();
            } else {
                $memberships = SpaceMember::query()
                    ->where('user_id', $user->id)
                    ->whereHas('space', fn ($q) => $q->where('kind', 'course'))
                    ->get(['space_id', 'role']);

                foreach ($memberships as $member) {
                    if ($member->role === MemberRole::Teacher) {
                        $managedSpaceIds[] = $member->space_id;
                    } else {
                        $studentCourseIds[] = $member->space_id;
                    }
                }

                $courseQuery = $user->spaces()->where('kind', 'course');
            }

            if ($type === 'all' || $type === 'course') {
                $courses = $courseQuery
                    ->where(fn ($q) => $q
                        ->whereLike('spaces.name', $pattern)
                        ->orWhereLike('spaces.section', $pattern)
                        ->orWhereLike('spaces.subject', $pattern))
                    ->orderByRaw('archived_at is not null')
                    ->orderBy('spaces.name')
                    ->limit(20)
                    ->get()
                    ->map(fn (Space $course) => Payload::course($course));
            }

            if (($type === 'all' || $type === 'folder') && $personalLibraryId !== null) {
                $folders = Folder::query()
                    ->where('space_id', $personalLibraryId)
                    ->whereLike('name', $pattern)
                    ->orderBy('name')
                    ->limit(20)
                    ->get()
                    ->map(fn (Folder $folder) => [
                        'id' => $folder->id,
                        'name' => $folder->name,
                        'spaceName' => __('My Library'),
                    ]);
            }

            if (($type === 'all' || $type === 'item') && ($managedSpaceIds !== [] || $studentCourseIds !== [])) {
                $items = Item::query()
                    ->with(['space', 'topic', 'folder', 'attachments'])
                    ->where(function ($scope) use ($managedSpaceIds, $studentCourseIds) {
                        if ($managedSpaceIds !== []) {
                            $scope->whereIn('space_id', $managedSpaceIds);
                        }

                        if ($studentCourseIds !== []) {
                            $method = $managedSpaceIds !== [] ? 'orWhere' : 'where';
                            $scope->{$method}(fn ($studentScope) => $studentScope
                                ->whereIn('space_id', $studentCourseIds)
                                ->published());
                        }
                    })
                    ->where(fn ($q) => $q
                        ->whereLike('title', $pattern)
                        ->orWhereLike('body', $pattern))
                    ->latest('updated_at')
                    ->limit(40)
                    ->get()
                    ->map(fn (Item $item) => Payload::item($item) + [
                        'place' => Payload::place($item->space, $item->folder, $item->topic),
                        'spaceKind' => $item->space->kind->value,
                    ]);
            }
        }

        return Inertia::render('Search', [
            'breadcrumbs' => [['title' => __('Search'), 'href' => route('search')]],
            'filters' => ['q' => $query, 'type' => $type],
            'results' => [
                'courses' => $courses->values(),
                'folders' => $folders->values(),
                'items' => $items->values(),
            ],
        ]);
    }
}
