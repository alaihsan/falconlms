<?php

namespace App\Http\Middleware;

use App\Addons\AddonManager;
use App\Models\Space;
use App\Support\CreationContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * The user is shared field by field so new columns (NIS, phone numbers,
     * guardian links) never reach the browser by accident.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // Dates are shown in the school's time zone, whatever the device clock says.
            'timezone' => config('app.timezone'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'role' => $user->role->value,
                    'role_label' => $user->role->label(),
                ] : null,
            ],
            'nav' => fn () => $user ? [
                'courses' => $user->courses()->orderBy('name')->get(['spaces.id', 'spaces.name'])
                    ->map(fn (Space $course) => ['id' => $course->id, 'name' => $course->name])
                    ->values(),
                'unreadNotifications' => $user->unreadNotifications()->count(),
            ] : null,
            'addons' => fn () => $user ? app(AddonManager::class)->installedIds() : [],
            // Pages that know a more specific place send their own `context`.
            'context' => fn () => $user ? CreationContext::forHome($user)->toArray() : null,
            'uploads' => [
                'maxBytes' => config('falcon.uploads.max_kilobytes') * 1024,
                'maxFiles' => config('falcon.uploads.max_files'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
