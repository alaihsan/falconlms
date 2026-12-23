<?php

namespace App\Http\Controllers\Install;

use App\Actions\Install\RunInstallation;
use App\Actions\Install\TestDatabase;
use App\Http\Controllers\Controller;
use App\Http\Requests\AccessRules;
use App\Support\Domains;
use App\Support\Installation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The web installer. These routes only exist until Falcon is set up (see
 * EnsureInstalled), and only work with the code shown on the server.
 */
class InstallController extends Controller
{
    private const string ACCEPTED = 'install.code_accepted';

    public function show(Request $request, Installation $installation): Response
    {
        // Make sure the code exists, so it can be read on the server.
        $installation->code();
        $accepted = $request->session()->get(self::ACCEPTED) === true;
        $managed = (bool) config('falcon.install.database_managed');

        return Inertia::render('install/Wizard', [
            'codeAccepted' => $accepted,
            'codeFile' => Str::after($installation->codePath(), base_path().'/'),
            'requirements' => $accepted ? $this->requirements() : [],
            'databaseManaged' => $managed,
            'database' => $accepted && ! $managed ? [
                'host' => (string) config('database.connections.pgsql.host'),
                'port' => (int) config('database.connections.pgsql.port'),
                'database' => (string) config('database.connections.pgsql.database'),
                'username' => (string) config('database.connections.pgsql.username'),
            ] : null,
            'currentHost' => $request->getHttpHost(),
        ]);
    }

    public function verifyCode(Request $request, Installation $installation): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:40']]);

        if (! $installation->codeMatches($data['code'])) {
            throw ValidationException::withMessages(['code' => __('That setup code is not correct.')]);
        }

        $request->session()->regenerate();
        $request->session()->put(self::ACCEPTED, true);

        return redirect('/install');
    }

    public function testDatabase(Request $request, TestDatabase $testDatabase): RedirectResponse
    {
        $this->ensureCodeAccepted($request);
        $testDatabase->handle($request->validate(TestDatabase::rules())['db']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The database connection works.')]);

        return back();
    }

    public function store(Request $request, RunInstallation $install): Response
    {
        $this->ensureCodeAccepted($request);
        $request->merge(['admin_username' => Str::lower(trim((string) $request->input('admin_username')))]);
        $managed = (bool) config('falcon.install.database_managed');

        $data = $request->validate(AccessRules::rules() + [
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_username' => ['required', 'string', 'regex:/^[a-z0-9._-]{1,50}$/'],
            // Stronger than the rule for students: this account can do everything.
            'admin_password' => ['required', 'string', 'max:200', 'confirmed', 'different:admin_username', Password::min(10)->letters()->numbers()],
        ] + ($managed ? [] : TestDatabase::rules()));

        abort_if(collect($this->requirements())->contains('ok', false), 422, __('The server does not meet the requirements.'));

        $settings = AccessRules::settings($data);

        $install->handle(
            $settings,
            ['name' => $data['admin_name'], 'username' => $data['admin_username'], 'password' => $data['admin_password']],
            $managed ? null : $data['db'],
            $request->getSchemeAndHttpHost(),
        );

        $request->session()->forget(self::ACCEPTED);
        $domains = array_values(array_filter([$settings['primary_domain'], ...$settings['custom_domains']]));

        return Inertia::render('install/Done', [
            'username' => $data['admin_username'],
            'localUrl' => Domains::isLocal($request->getHost()) ? $request->getSchemeAndHttpHost() : null,
            'domainUrls' => array_map(
                fn (string $domain): string => ($settings['force_https'] ? 'https://' : 'http://').$domain,
                $domains,
            ),
        ]);
    }

    private function ensureCodeAccepted(Request $request): void
    {
        abort_unless($request->session()->get(self::ACCEPTED) === true, 403);
    }

    /**
     * @return list<array{label: string, ok: bool}>
     */
    private function requirements(): array
    {
        $checks = [['label' => 'PHP 8.4+', 'ok' => version_compare(PHP_VERSION, '8.4.0', '>=')]];

        foreach (['ctype', 'dom', 'fileinfo', 'mbstring', 'openssl', 'pdo', 'tokenizer'] as $extension) {
            $checks[] = ['label' => "PHP {$extension}", 'ok' => extension_loaded($extension)];
        }

        $checks[] = ['label' => 'PHP pdo_pgsql (PostgreSQL)', 'ok' => extension_loaded('pdo_pgsql')];

        foreach (['storage' => storage_path(), 'bootstrap/cache' => base_path('bootstrap/cache')] as $label => $path) {
            $checks[] = ['label' => __(':path is writable', ['path' => $label]), 'ok' => is_writable($path)];
        }

        $env = app()->environmentFilePath();
        $checks[] = ['label' => __(':path is writable', ['path' => '.env']), 'ok' => is_writable(is_file($env) ? $env : dirname($env))];

        return $checks;
    }
}
