<?php

namespace App\Enums;

enum GradeCategory: string
{
    case Assignment = 'assignment';
    case Exam = 'exam';
    case Midterm = 'midterm';
    case FinalExam = 'final_exam';
    case Practice = 'practice';
    case Other = 'other';

    /**
     * Human-readable label shown in the gradebook.
     */
    public function label(): string
    {
        return match ($this) {
            self::Assignment => __('Assignment'),
            self::Exam => __('Exam'),
            self::Midterm => __('Midterm'),
            self::FinalExam => __('Final exam'),
            self::Practice => __('Practice'),
            self::Other => __('Other'),
        };
    }
}
