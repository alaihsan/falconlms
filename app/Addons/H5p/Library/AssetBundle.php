<?php

namespace App\Addons\H5p\Library;

use Illuminate\Support\Facades\File;

/**
 * Joins the scripts and styles of a page into one file each. A content type
 * can have a hundred of them, and a whole school may open it at once.
 */
final class AssetBundle
{
    /**
     * @param  list<array{file: string, base: string}>  $files  "base" is the address of the file's directory, relative to the bundle
     * @param  'js'|'css'  $type
     * @return string the name of the bundle in $directory
     */
    public static function make(string $directory, array $files, string $type): string
    {
        $key = '';

        foreach ($files as ['file' => $file, 'base' => $base]) {
            $key .= $base.'|'.basename($file).'|'.@filemtime($file).'|'.@filesize($file)."\n";
        }

        $name = hash('sha256', $key).'.'.$type;
        $target = $directory.'/'.$name;

        if (is_file($target)) {
            return $name;
        }

        // A first ";" keeps one file's "use strict" from applying to all others.
        $content = $type === 'js' ? ';' : '';

        foreach ($files as ['file' => $file, 'base' => $base]) {
            $source = is_file($file) ? (string) file_get_contents($file) : '';
            $source = (string) preg_replace('/^\xEF\xBB\xBF/', '', $source);
            $content .= $type === 'js' ? $source."\n;\n" : self::rebase($source, $base)."\n";
        }

        File::makeDirectory($directory, 0755, true, true);
        $temporary = $directory.'/'.uniqid('.bundle-', true);
        File::put($temporary, $content);
        File::move($temporary, $target);

        return $name;
    }

    private static function rebase(string $css, string $base): string
    {
        $css = (string) preg_replace('/@charset\s+[^;]+;/i', '', $css);

        return (string) preg_replace_callback(
            '/url\(\s*([\'"]?)(?![a-z][a-z0-9+.\-]*:|\/|#)([^\'")]+)\1\s*\)/i',
            fn (array $match): string => 'url("'.$base.'/'.trim($match[2]).'")',
            $css,
        );
    }
}
