<?php

namespace App\Models;

use App\Enums\GradeCategory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A manual column in a class's gradebook (e.g. ulangan harian, PTS, PAS, praktik).
 *
 * space_id and created_by are not fillable; set them with forceFill().
 *
 * @property int $id
 * @property int $space_id
 * @property string $title
 * @property GradeCategory $category
 * @property int $max_points
 * @property Carbon|null $graded_at
 * @property int $position
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['title', 'category', 'max_points', 'graded_at', 'position'])]
class GradeColumn extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => GradeCategory::class,
            'max_points' => 'integer',
            'graded_at' => 'date',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Space, $this>
     */
    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<GradeEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(GradeEntry::class);
    }
}
