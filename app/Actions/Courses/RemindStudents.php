<?php

namespace App\Actions\Courses;

use App\Models\Item;
use App\Notifications\TaskReminder;
use App\Support\TaskRecap;
use Illuminate\Support\Facades\Notification;

class RemindStudents
{
    public function __construct(private TaskRecap $recap) {}

    /**
     * Notify the students who have not done the task; returns how many.
     */
    public function handle(Item $item): int
    {
        $students = $this->recap->studentsWithout($item);

        Notification::send($students, new TaskReminder($item));

        return $students->count();
    }
}
