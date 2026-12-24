<?php

namespace App\Console\Commands;

use App\Actions\Courses\RemindStudents;
use App\Enums\ItemType;
use App\Models\Item;
use App\Support\TaskRecap;
use Illuminate\Console\Command;

class RemindDueTasksCommand extends Command
{
    protected $signature = 'falcon:remind-due';

    protected $description = 'Remind students of tasks that are due within a day and that they have not done';

    /**
     * Runs every hour, so a server that was off at some moment catches up.
     * Each deadline is reminded once; a changed deadline is reminded again.
     */
    public function handle(RemindStudents $remind): int
    {
        $sent = 0;

        $items = Item::query()
            ->with(['space', 'topic', 'h5pPackage'])
            ->whereIn('type', [ItemType::Assignment, ItemType::H5p])
            ->whereBetween('due_at', [now(), now()->addDay()])
            // Students were just notified of tasks posted a moment ago.
            ->where('published_at', '<=', now()->subHours(3))
            ->where(fn ($query) => $query->whereNull('reminded_due_at')->orWhereColumn('reminded_due_at', '!=', 'due_at'))
            ->whereHas('space', fn ($query) => $query->courses()->whereNull('archived_at'))
            ->get();

        foreach ($items as $item) {
            Item::query()->whereKey($item->id)->toBase()->update(['reminded_due_at' => $item->due_at]);

            if (! TaskRecap::isStudentWork($item)) {
                $sent += $remind->handle($item);
            }
        }

        $this->info(__(':count reminders sent.', ['count' => $sent]));

        return self::SUCCESS;
    }
}
