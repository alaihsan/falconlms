<?php

namespace App\Console\Commands;

use App\Support\Installation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class PrepareCommand extends Command
{
    protected $signature = 'falcon:prepare {--url=http://localhost : Address to print for the installer}';

    protected $description = 'Create .env and the application key if needed, and show the setup code of a new server';

    public function handle(Installation $installation): int
    {
        $env = app()->environmentFilePath();

        if (! File::exists($env)) {
            File::copy(base_path('.env.example'), $env);
            $this->components->info('.env created from .env.example');
        }

        if (blank(config('app.key'))) {
            $this->call('key:generate', ['--force' => true]);
        }

        if ($installation->isInstalled()) {
            $this->components->info('Falcon is already installed.');

            return self::SUCCESS;
        }

        $url = rtrim((string) $this->option('url'), '/');
        $this->newLine();
        $this->line("  Buka:            <options=bold>{$url}/install</>");
        $this->line("  Kode pemasangan: <options=bold>{$installation->code()}</>");
        $this->newLine();

        return self::SUCCESS;
    }
}
