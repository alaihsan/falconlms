<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccessRules;
use App\Rules\DomainName;
use App\Support\Domains;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * School name and addresses. Behind the admin middleware group with password
 * confirmation (see routes/web.php).
 */
class SettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('admin/Settings', [
            'breadcrumbs' => [['title' => __('Settings'), 'href' => route('admin.settings.edit')]],
            'settings' => [
                'schoolName' => (string) config('app.name'),
                'primaryDomain' => Domains::primary() ?? '',
                'customDomains' => Domains::custom(),
                'forceHttps' => Domains::forcesHttps(),
            ],
            'current' => [
                'host' => $request->getHttpHost(),
                'isLocal' => Domains::isLocal($request->getHost()),
                'isSecure' => $request->isSecure(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $settings = AccessRules::settings($request->validate(AccessRules::rules()));
        $domains = array_values(array_filter([$settings['primary_domain'], ...$settings['custom_domains']]));
        $host = strtolower($request->getHost());

        // Do not let the administrator remove the very address they are using.
        if ($domains !== [] && ! Domains::isLocal($host) && ! in_array($host, $domains, true)) {
            throw ValidationException::withMessages([
                'primary_domain' => __('You are using :host right now. Keep it in the list, or change the settings from a local address.', ['host' => $host]),
            ]);
        }

        Settings::put($settings);
        // Long running queue workers read the settings when they start.
        Artisan::call('queue:restart');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return back();
    }

    /**
     * Where a domain points, so the administrator can compare it with the
     * server's public IP address.
     */
    public function check(Request $request): JsonResponse
    {
        $data = $request->validate(['domain' => ['required', 'string', 'max:300', new DomainName]]);
        $domain = (string) Domains::normalize($data['domain']);

        return response()->json(['domain' => $domain, 'addresses' => gethostbynamel($domain) ?: []]);
    }
}
