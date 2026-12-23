<?php

namespace App\Support;

use InvalidArgumentException;
use RuntimeException;

/**
 * Writes values into the .env file without letting a value add lines,
 * expand variables or break out of its quotes.
 */
final class EnvFile
{
    /**
     * @param  array<string, string>  $values
     */
    public static function set(array $values, ?string $path = null): void
    {
        $path ??= app()->environmentFilePath();
        $contents = is_file($path) ? (string) file_get_contents($path) : '';

        foreach ($values as $key => $value) {
            $line = $key.'='.self::encode($value);
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

            $contents = preg_match($pattern, $contents)
                ? (string) preg_replace_callback($pattern, fn (): string => $line, $contents)
                : rtrim($contents, "\n")."\n".$line."\n";
        }

        if (file_put_contents($path, ltrim($contents, "\n"), LOCK_EX) === false) {
            throw new RuntimeException("Cannot write {$path}.");
        }
    }

    public static function encode(string $value): string
    {
        if (preg_match('/[\r\n\0]/', $value)) {
            throw new InvalidArgumentException('A setting cannot contain line breaks.');
        }

        if (preg_match('/^[A-Za-z0-9_.:\/@+=-]*$/', $value)) {
            return $value;
        }

        return '"'.addcslashes($value, '"\\$').'"';
    }
}
