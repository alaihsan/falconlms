<?php

namespace App\Http\Controllers\Admin;

use App\Addons\AddonManager;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin catalog for installing and uninstalling Falcon LMS add-ons (Pengaya).
 */
class AddonController extends Controller
{
    public function index(AddonManager $addons): Response
    {
        Gate::authorize('viewAny', User::class);

        return Inertia::render('admin/Addons', [
            'breadcrumbs' => [['title' => __('Add-ons'), 'href' => route('admin.addons.index')]],
            'addons' => $addons->catalog(),
        ]);
    }

    public function install(Request $request, string $addon, AddonManager $addons): RedirectResponse
    {
        Gate::authorize('viewAny', User::class);

        $target = $addons->find($addon);
        abort_if($target === null, 404);

        /** @var User $user */
        $user = $request->user();
        $addons->install($addon, $user);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Add-on :name installed.', ['name' => $target->name()]),
        ]);

        return back();
    }

    public function uninstall(string $addon, AddonManager $addons): RedirectResponse
    {
        Gate::authorize('viewAny', User::class);

        $target = $addons->find($addon);
        abort_if($target === null, 404);

        $addons->uninstall($addon);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Add-on :name uninstalled.', ['name' => $target->name()]),
        ]);

        return back();
    }
}
