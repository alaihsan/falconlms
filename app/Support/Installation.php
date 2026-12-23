<?php

namespace App\Support;

use App\Enums\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Whether Falcon has been set up, and the one-time code that protects the
 * web installer. Without the code, the first stranger to open a new server
 * on the internet could claim it.
 */
class Installation
{
    private const string CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private ?bool $installed = null;

    public function isInstalled(): bool
    {
        $configured = config('falcon.installed');

        if ($configured !== null) {
            return (bool) $configured;
        }

        return $this->installed ??= $this->detect();
    }

    public function markInstalled(): void
    {
        file_put_contents($this->lockPath(), now()->toIso8601String()."\n");

        if (is_file($this->codePath())) {
            unlink($this->codePath());
        }

        $this->installed = true;
    }

    /**
     * The setup code, created on first use. Only someone with access to the
     * server (its terminal or files) can read it.
     */
    public function code(): string
    {
        if (is_file($this->codePath())) {
            return trim((string) file_get_contents($this->codePath()));
        }

        $code = implode('-', array_map(
            fn (): string => collect(range(1, 4))
                ->map(fn (): string => self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)])
                ->implode(''),
            range(1, 3),
        ));

        file_put_contents($this->codePath(), $code."\n", LOCK_EX);
        chmod($this->codePath(), 0600);

        return $code;
    }

    public function codeMatches(string $input): bool
    {
        $normalize = fn (string $code): string => Str::upper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));

        return hash_equals($normalize($this->code()), $normalize($input));
    }

    public function codePath(): string
    {
        return config('falcon.install.directory').'/install-code.txt';
    }

    public function lockPath(): string
    {
        return config('falcon.install.directory').'/installed.lock';
    }

    private function detect(): bool
    {
        if (is_file($this->lockPath())) {
            return true;
        }

        try {
            // Servers set up from the command line, before the web installer existed.
            $hasAdmin = DB::table('users')->where('role', Role::Admin->value)->exists();
        } catch (Throwable) {
            // No database or no tables yet: not installed.
            return false;
        }

        if ($hasAdmin) {
            // Outside the try: a storage folder that cannot be written to must
            // show as an error, never as "not installed yet".
            $this->markInstalled();
        }

        return $hasAdmin;
    }
}
