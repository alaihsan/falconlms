<?php

namespace App\Notifications;

use App\Models\Item;

class TaskReminder extends InAppNotification
{
    public function __construct(public Item $item) {}

    public function toArray(object $notifiable): array
    {
        $due = $this->item->due_at;

        return [
            'title' => __('Reminder: :title', ['title' => $this->item->title]),
            'body' => match (true) {
                $due === null => __('You have not done this yet.'),
                $due->isPast() => __('You have not done this yet. The deadline was :date.', ['date' => $due->translatedFormat('j M, H.i')]),
                default => __('You have not done this yet. The deadline is :date.', ['date' => $due->translatedFormat('j M, H.i')]),
            },
            'url' => route('items.show', $this->item),
        ];
    }
}
