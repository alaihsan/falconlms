<?php

use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

// Nightly backup of the database and uploaded files (see docs/INSTALL-MACOS.md).
Schedule::command('falcon:backup')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->when(fn () => filled(config('falcon.backup.path')));

// Files uploaded in the H5P editor for an activity that was never saved.
Schedule::call(function (): void {
    $disk = Storage::disk('local');

    foreach ([...$disk->allFiles('h5p/drafts'), ...$disk->allFiles('h5p/tmp')] as $file) {
        if ($disk->lastModified($file) < now()->subDays(2)->getTimestamp()) {
            $disk->delete($file);
        }
    }
})->name('falcon:h5p-drafts')->dailyAt('03:10');

// Remind students of unfinished tasks that are due within a day.
Schedule::command('falcon:remind-due')->hourly()->withoutOverlapping();
