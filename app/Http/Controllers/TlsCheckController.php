<?php

namespace App\Http\Controllers;

use App\Support\Domains;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Asked by the web server (Caddy) before it requests a certificate, so only
 * the school's configured domains ever get one.
 */
class TlsCheckController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless(in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true), 404);
        abort_unless(Domains::isPublic((string) $request->query('domain')), 404);

        return response('ok');
    }
}
