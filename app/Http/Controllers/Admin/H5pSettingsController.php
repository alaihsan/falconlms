<?php

namespace App\Http\Controllers\Admin;

use App\Addons\H5p\H5pSettings;
use App\Addons\H5p\Library\ContentTypes;
use App\Addons\H5p\Library\LibraryInstaller;
use App\Addons\H5p\Library\LibraryStore;
use App\Http\Controllers\Controller;
use App\Jobs\InstallH5pLibraries;
use App\Models\H5pAttempt;
use App\Models\H5pPackage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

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
                'library' => ContentTypes::title((string) $row->main_library),
                'count' => (int) $row->getAttribute('total'),
            ])
            ->values();

        return Inertia::render('admin/H5pSettings', [
            'breadcrumbs' => [
                ['title' => __('Add-ons'), 'href' => route('admin.addons.index')],
                ['title' => 'Pengaturan H5P', 'href' => route('admin.addons.h5p.edit')],
            ],
            'settings' => H5pSettings::global(),
            'libraries' => [
                'types' => array_map(fn (array $type): array => [
                    'name' => $type['name'],
                    'title' => $type['title'],
                    'version' => $type['library'] === null ? null : Str::afterLast($type['library'], ' '),
                ], ContentTypes::catalog(LibraryStore::shared())),
                'progress' => InstallH5pLibraries::progress(),
            ],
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

    /**
     * Download all official content types that are missing or outdated.
     */
    public function installLibraries(): RedirectResponse
    {
        Gate::authorize('viewAny', User::class);

        if (! InstallH5pLibraries::progress()['running']) {
            InstallH5pLibraries::start();
        }

        return back();
    }

    /**
     * For servers without internet: take the libraries out of an .h5p file.
     */
    public function uploadLibraries(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', User::class);

        $request->validate([
            'packages' => ['required', 'array', 'max:20'],
            'packages.*' => ['file', 'extensions:h5p,zip', 'max:'.config('falcon.uploads.max_kilobytes')],
        ]);
        $installer = new LibraryInstaller(LibraryStore::shared());
        $count = 0;

        /** @var list<UploadedFile> $packages */
        $packages = $request->file('packages');

        foreach ($packages as $package) {
            try {
                $count += $installer->install((string) $package->getRealPath());
            } catch (RuntimeException $exception) {
                throw ValidationException::withMessages(['packages' => $package->getClientOriginalName().': '.$exception->getMessage()]);
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $count > 0
            ? __(':count H5P libraries installed.', ['count' => $count])
            : __('All libraries in this file were already installed.')]);

        return back();
    }
}
