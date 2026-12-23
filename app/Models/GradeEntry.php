<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A student's score for a manual gradebook column.
 *
 * Columns are changed through gradebook actions (forceFill), never mass assigned.
 *
 * @property int $id
 * @property int $grade_column_id
 * @property int $student_id
 * @property string|null $score
 * @property string|null $note
 * @property int|null $graded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GradeEntry extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'score' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<GradeColumn, $this>
     */
    public function column(): BelongsTo
    {
        return $this->belongsTo(GradeColumn::class, 'grade_column_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function grader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }
}
