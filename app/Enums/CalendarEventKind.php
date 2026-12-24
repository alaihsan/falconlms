<?php

namespace App\Enums;

enum CalendarEventKind: string
{
    case Activity = 'activity';
    case Exam = 'exam';
    case Meeting = 'meeting';
    /** No lessons on these days. */
    case Holiday = 'holiday';

    public function label(): string
    {
        return match ($this) {
            self::Activity => __('Activity'),
            self::Exam => __('Exam'),
            self::Meeting => __('Meeting'),
            self::Holiday => __('Holiday'),
        };
    }
}
