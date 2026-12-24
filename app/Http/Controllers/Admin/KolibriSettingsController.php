<?php

namespace App\Http\Controllers\Admin;

use App\Addons\Kolibri\IndonesianChannels;
use App\Addons\Kolibri\KolibriClient;
use App\Addons\Kolibri\KolibriSettings;
use App\Addons\Kolibri\KolibriUnavailable;
use App\Http\Controllers\Controller;
use App\Models\KolibriResource;
use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Connects Falcon to the school's Kolibri server.
 */
class KolibriSettingsController extends Controller
{
    public function edit(): Response
    {
        Gate::authorize('viewAny', User::class);

        $settings = KolibriSettings::all();
        $channels = [];
        $version = null;
        $error = null;

        if ($settings['server'] !== null) {
            try {
                $kolibri = new KolibriClient($settings['server']);
                $version = $kolibri->version();
                $channels = $kolibri->channels(fresh: true);
            } catch (KolibriUnavailable $e) {
                $error = $e->getMessage();
            }
        }

        return Inertia::render('admin/KolibriSettings', [
            'breadcrumbs' => [
                ['title' => __('Add-ons'), 'href' => route('admin.addons.index')],
                ['title' => 'Kolibri', 'href' => route('admin.addons.kolibri.edit')],
            ],
            'settings' => $settings,
            'connection' => ['version' => $version, 'error' => $error],
            'channels' => $channels,
            'suggested' => IndonesianChannels::all(),
            'used' => KolibriResource::query()->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', User::class);

        $data = $request->validate([
            'server' => ['required', 'string', 'max:200', $this->address(...)],
            'link' => ['nullable', 'string', 'max:200', $this->address(...)],
            'indonesian_only' => ['required', 'boolean'],
            'channels' => ['nullable', 'array', 'max:500'],
            'channels.*' => ['string', 'regex:/^'.KolibriClient::ID_PATTERN.'$/'],
        ]);

        $server = rtrim($data['server'], '/');

        if (! isset($data['link']) && in_array(parse_url($server, PHP_URL_HOST), ['localhost', '127.0.0.1', '[::1]', 'host.docker.internal'], true)) {
            throw ValidationException::withMessages(['link' => __('Students cannot open this address from their own devices. Enter the address they use, such as http://192.168.1.10:8080.')]);
        }

        try {
            (new KolibriClient($server))->version();
        } catch (KolibriUnavailable $e) {
            throw ValidationException::withMessages(['server' => $e->getMessage()]);
        }

        KolibriSettings::save([
            'server' => $server,
            'link' => isset($data['link']) ? rtrim($data['link'], '/') : null,
            'indonesian_only' => (bool) $data['indonesian_only'],
            'channels' => isset($data['channels']) ? array_values($data['channels']) : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Kolibri settings saved.')]);

        return back();
    }

    /**
     * Only a plain web address: no user name, query or fragment.
     *
     * @param  Closure(string): mixed  $fail
     */
    private function address(string $attribute, mixed $value, Closure $fail): void
    {
        $parts = is_string($value) ? parse_url($value) : false;

        if (! is_array($parts)
            || ! in_array($parts['scheme'] ?? null, ['http', 'https'], true)
            || ! isset($parts['host'])
            || array_intersect_key($parts, array_flip(['user', 'pass', 'query', 'fragment'])) !== []
            || preg_match('/\s/', (string) $value) === 1) {
            $fail(__('Enter an address such as http://192.168.1.10:8080.'));
        }
    }
}
