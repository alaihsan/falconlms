<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One completed or scored attempt of an H5P activity by a student.
 *
 * @property int $id
 * @property int $item_id
 * @property int $student_id
 * @property int $attempt_number
 * @property string $raw_score
 * @property string $max_score
 * @property string $scaled_score
 * @property int|null $duration_seconds
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class H5pAttempt extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'raw_score' => 'decimal:2',
            'max_score' => 'decimal:2',
            'scaled_score' => 'decimal:2',
            'duration_seconds' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /**
     * @return HasMany<H5pAttemptAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(H5pAttemptAnswer::class)->orderBy('id');
    }
}
