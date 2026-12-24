<?php

namespace App\Http\Controllers\Addons;

use App\Addons\H5p\Library\AssetResponse;
use App\Addons\H5p\Library\LibraryStore;
use App\Addons\H5p\Library\PackageFiles;
use App\Addons\H5p\Library\PlayerPage;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The public, open-source code of H5P itself: no session and no database, so
 * a whole class can load it at once.
 */
class H5pAssetController extends Controller
{
    public function __invoke(Request $request, string $area, string $path): BinaryFileResponse
    {
        $root = match ($area) {
            'core' => base_path('vendor/h5p/h5p-core'),
            'editor' => base_path('vendor/h5p/h5p-editor'),
            'libraries' => LibraryStore::shared()->root(),
            'bundles' => PlayerPage::bundles(),
            default => abort(404),
        };

        // The address of a bundle changes with its content, the others carry a version.
        $permanent = $area === 'bundles' || $request->query->has('ver');
        $response = AssetResponse::make($root, $path, PackageFiles::LIBRARY, $permanent
            ? 'public, max-age=31536000, immutable'
            : 'public, max-age=86400');
        // Sandboxed players have no origin and need this for fonts and data.
        $response->headers->set('Access-Control-Allow-Origin', '*');

        return $response;
    }
}
