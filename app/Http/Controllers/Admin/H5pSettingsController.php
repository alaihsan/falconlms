<?php

namespace App\Http\Controllers\Admin;

use App\Addons\H5p\H5pSettings;
use App\Http\Controllers\Controller;
use App\Models\H5pAttempt;
use App\Models\H5pPackage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Global settings and usage statistics for the H5P add-on.
 */
class H5pSettingsController extends Controller
{
    public function edit(): Response
    {
        Gate::authorize('viewAny', User::class);

        $topLibraries = H5pPackage::query()
            ->select('main_library', DB::raw('count(*) as total'))
            ->whereNotNull('main_library')
            ->groupBy('main_library')
            ->orderByDesc('total')
            ->limit(6)
            ->get()
            ->map(fn ($row) => [
                'library' => (string) $row->main_library,
                'count' => (int) $row->getAttribute('total'),
            ])
            ->values();

        return Inertia::render('admin/H5pSettings', [
            'breadcrumbs' => [
                ['title' => __('Add-ons'), 'href' => route('admin.addons.index')],
                ['title' => 'Pengaturan H5P', 'href' => route('admin.addons.h5p.edit')],
            ],
            'settings' => H5pSettings::global(),
            'stats' => [
                'packages' => H5pPackage::query()->count(),
                'attempts' => H5pAttempt::query()->count(),
                'learners' => H5pAttempt::query()->distinct('student_id')->count('student_id'),
                'topLibraries' => $topLibraries,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', User::class);

        $data = $request->validate([
            'scoring_mode' => ['required', Rule::in(H5pSettings::SCORING_MODES)],
            'resume_mode' => ['required', Rule::in(H5pSettings::RESUME_MODES)],
            'allow_download' => ['boolean'],
            'show_copyright' => ['boolean'],
            'show_attempts' => ['boolean'],
            'show_learner_report' => ['boolean'],
            'allow_student_authoring' => ['boolean'],
            'custom_css' => ['nullable', 'string', 'max:20000'],
        ]);

        H5pSettings::saveGlobal($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return back();
    }
}
