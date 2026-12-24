<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * The files of a small H5P library.
 *
 * @param  list<array<string, mixed>>  $semantics
 * @return array<string, string>
 */
function h5pLibraryFiles(string $name, array $semantics, int $patch = 0): array
{
    $folder = $name.'-1.0';

    return [
        $folder.'/library.json' => (string) json_encode([
            'title' => $name, 'machineName' => $name, 'majorVersion' => 1, 'minorVersion' => 0, 'patchVersion' => $patch,
            'runnable' => 1, 'preloadedJs' => [['path' => 'tes.js']], 'preloadedCss' => [['path' => 'tes.css']],
        ]),
        $folder.'/semantics.json' => (string) json_encode($semantics),
        $folder.'/tes.js' => 'H5P.Tes = 1;',
        $folder.'/tes.css' => '.tes { color: red }',
    ];
}

/**
 * An .h5p file. Without entries it is a complete package with its own library.
 *
 * @param  array<string, string>  $entries
 */
function fakeH5pZip(string $filename = 'kuis.h5p', array $entries = []): UploadedFile
{
    $tmp = (string) tempnam(sys_get_temp_dir(), 'falcon_h5p_test_');
    $zip = new ZipArchive;
    $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    $files = $entries !== [] ? $entries : [
        'h5p.json' => (string) json_encode([
            'title' => 'Kuis Interaktif Aljabar',
            'language' => 'id',
            'mainLibrary' => 'H5P.MultiChoice',
            'preloadedDependencies' => [['machineName' => 'H5P.MultiChoice', 'majorVersion' => 1, 'minorVersion' => 0]],
        ]),
        'content/content.json' => (string) json_encode(['question' => '2 + 2 = ?']),
        ...h5pLibraryFiles('H5P.MultiChoice', [['name' => 'question', 'type' => 'text', 'label' => 'Soal']]),
    ];

    foreach ($files as $path => $contents) {
        $zip->addFromString($path, $contents);
    }

    $zip->close();

    return new UploadedFile($tmp, $filename, 'application/zip', null, true);
}
