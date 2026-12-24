<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One weekly lesson of a class, e.g. every Monday 07:30–09:00.
 *
 * @property int $id
 * @property int $space_id
 * @property int $weekday
 * @property string $starts_at
 * @property string $ends_at
 * @property string|null $room
 */
#[Fillable(['weekday', 'starts_at', 'ends_at', 'room'])]
class CourseSchedule extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    /**
     * @return BelongsTo<Space, $this>
     */
    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }
}
