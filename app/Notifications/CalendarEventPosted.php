<?php

namespace App\Notifications;

use App\Models\CalendarEvent;

class CalendarEventPosted extends InAppNotification
{
    public function __construct(public CalendarEvent $event) {}

    public function toArray(object $notifiable): array
    {
        $start = $this->event->starts_at;

        return [
            'title' => $this->event->space->name ?? (string) config('app.name'),
            'body' => $this->event->kind->label().': '.$this->event->title.' ('.$start->translatedFormat($this->event->all_day ? 'j M' : 'j M, H.i').')',
            'url' => route('calendar', ['tanggal' => $start->format('Y-m-d')]),
        ];
    }
}
