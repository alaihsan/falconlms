<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Per-question answer recorded during an H5P attempt for Drill-Down Reports.
 *
 * @property int $id
 * @property int $h5p_attempt_id
 * @property string|null $sub_content_id
 * @property string|null $question
 * @property string|null $response
 * @property string|null $correct_pattern
 * @property string|null $raw_score
 * @property string|null $max_score
 * @property bool|null $is_correct
 * @property Carbon|null $answered_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class H5pAttemptAnswer extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'raw_score' => 'decimal:2',
            'max_score' => 'decimal:2',
            'is_correct' => 'boolean',
            'answered_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<H5pAttempt, $this>
     */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(H5pAttempt::class, 'h5p_attempt_id');
    }
}
