<?php

namespace App\Http\Controllers\Addons;

use App\Actions\Content\NextPosition;
use App\Addons\H5p\H5pSettings;
use App\Addons\H5p\H5pStudioBuilder;
use App\Enums\ItemType;
use App\Enums\MemberRole;
use App\Http\Controllers\Controller;
use App\Models\H5pPackage;
use App\Models\Item;
use App\Models\Space;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Optional Student Authoring (controlled by admin H5P setting
 * `allow_student_authoring`): lets students create H5P Studio content in their
 * course. Following H5P.com rules, student-authored content is automatically
 * marked Protected (`student_authored: true`), cannot be shared to library,
 * and never sends scores to the Gradebook (`max_points = null`, `scoring_mode = none`).
 */
class H5pStudentAuthoringController extends Controller
{
    public function store(Request $request, Space $course): RedirectResponse
    {
        Gate::authorize('view', $course);

        abort_unless(H5pSettings::global()['allow_student_authoring'], 403);

        /** @var User $user */
        $user = $request->user();
        abort_unless($course->roleOf($user) === MemberRole::Student, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'h5p_studio' => ['required', 'string', 'max:200000'],
        ]);

        $decoded = json_decode((string) $data['h5p_studio'], true);

        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'h5p_studio' => 'Format data Studio H5P tidak valid.',
            ]);
        }

        $meta = H5pStudioBuilder::build(trim((string) $data['title']), $decoded, $user);
        $meta['metadata']['student_authored'] = true;

        $item = DB::transaction(function () use ($course, $user, $data, $meta): Item {
            $item = new Item([
                'title' => trim((string) $data['title']),
                'body' => null,
                'url' => null,
                'due_at' => null,
                'max_points' => null,
            ]);

            $item->forceFill([
                'space_id' => $course->id,
                'folder_id' => null,
                'topic_id' => null,
                'type' => ItemType::H5p,
                'position' => NextPosition::atTop($course, null),
                'created_by' => $user->id,
                'published_at' => now(),
            ])->save();

            $pkg = new H5pPackage;
            $pkg->forceFill([
                'item_id' => $item->id,
                ...$meta,
                'settings' => [
                    'scoring_mode' => 'none',
                    'max_attempts' => null,
                    'resume_enabled' => false,
                    'allow_download' => false,
                    'show_copyright' => true,
                    'show_attempts' => false,
                    'show_learner_report' => false,
                ],
            ])->save();

            return $item;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Karya H5P berhasil dibuat dan ditampilkan di kelas!']);

        return redirect()->route('items.show', $item);
    }
}
