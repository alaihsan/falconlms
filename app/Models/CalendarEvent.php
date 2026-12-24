<?php

namespace App\Models;

use App\Enums\CalendarEventKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An event of a class, or of the whole school when it has no class.
 *
 * space_id and created_by are not fillable; set them with forceFill().
 *
 * @property int $id
 * @property int|null $space_id
 * @property int|null $created_by
 * @property CalendarEventKind $kind
 * @property string $title
 * @property string|null $description
 * @property string|null $location
 * @property bool $all_day
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['kind', 'title', 'description', 'location', 'all_day', 'starts_at', 'ends_at'])]
class CalendarEvent extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => CalendarEventKind::class,
            'all_day' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Space, $this>
     */
    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function isForSchool(): bool
    {
        return $this->space_id === null;
    }
}
