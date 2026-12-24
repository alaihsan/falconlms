<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Turns a Blade view into a PDF on the server, without internet access.
 *
 * Views must escape everything ({{ }}). As a second line of defence the
 * renderer may not load remote files, run PHP or JavaScript, or read files
 * outside its own font folder.
 */
final class Pdf
{
    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     */
    public static function download(string $view, array $data, string $name, bool $landscape = false): Response
    {
        $cache = storage_path('framework/cache/pdf');
        File::ensureDirectoryExists($cache);

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot($cache);
        $options->setFontDir($cache);
        $options->setFontCache($cache);
        $options->setTempDir($cache);
        $options->setDefaultFont('DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->setPaper('A4', $landscape ? 'landscape' : 'portrait');
        $pdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $pdf->render();

        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 30, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7, [0.4, 0.4, 0.4]);

        $filename = (Str::slug($name) ?: 'rekap').'-'.now()->format('Y-m-d').'.pdf';

        return response((string) $pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
