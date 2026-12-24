<?php

namespace App\Http\Controllers\Addons;

use App\Addons\H5p\Library\AssetResponse;
use App\Addons\H5p\Library\PackageFiles;
use App\Addons\H5p\Library\PlayerPage;
use App\Http\Controllers\Controller;
use App\Models\H5pPackage;
use App\Models\Item;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The pages that play H5P content in an iframe (see PlayerPage).
 */
class H5pPlayerController extends Controller
{
    /**
     * Scripts only from Falcon itself, plus the players of YouTube and Vimeo.
     * Pictures, media and embedded pages may come from the internet, because
     * teachers can link to them.
     */
    private const string POLICY = "default-src 'self'; script-src 'self' https://www.youtube.com https://player.vimeo.com; "
        ."style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: http: https:; media-src 'self' data: blob: http: https:; "
        ."font-src 'self' data:; connect-src 'self' data: blob:; worker-src 'self' blob:; frame-src 'self' http: https:; "
        ."object-src 'none'; base-uri 'self'; form-action 'none'; frame-ancestors 'self'";

    /** Without "allow-same-origin" the page cannot use the session or read other pages. */
    private const string SANDBOX = 'sandbox allow-scripts allow-popups allow-modals allow-forms allow-pointer-lock; '
        ."object-src 'none'; base-uri 'none'";

    public function show(Item $item): Response
    {
        Gate::authorize('view', $item);

        $package = $item->h5pPackage;
        abort_if($package === null || ! PlayerPage::usesSharedLibraries($package), 404);

        return $this->page($package, null, self::POLICY);
    }

    /**
     * An uploaded package with its own libraries. The signed address was given
     * to somebody who may open the item.
     */
    public function sandbox(H5pPackage $package, int $expires, string $signature, string $path): Response|BinaryFileResponse
    {
        abort_unless(PlayerPage::isSigned($package, $expires, $signature), 403);

        if ($path === 'putar') {
            return $this->page($package, "/h5p-kotak/{$package->id}/{$expires}/{$signature}", self::SANDBOX."; frame-ancestors 'self'");
        }

        $response = AssetResponse::make(
            Storage::disk('local')->path($package->storage_dir),
            $path,
            PackageFiles::SANDBOX,
            'private, max-age=43200',
        );
        $response->headers->set('Access-Control-Allow-Origin', '*');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        // Pages of the package itself are shown inside the sandbox, which never counts as 'self'.
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', self::SANDBOX);
        }

        return $response;
    }

    private function page(H5pPackage $package, ?string $sandbox, string $policy): Response
    {
        return response()->view('h5p.player', PlayerPage::data($package, $sandbox))->withHeaders([
            'Content-Security-Policy' => $policy,
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => $sandbox === null ? 'strict-origin-when-cross-origin' : 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
