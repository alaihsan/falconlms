<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class H5pLiveResponse extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'step_index' => 'integer',
            'is_correct' => 'boolean',
            'points' => 'integer',
            'response_ms' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<H5pLiveSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(H5pLiveSession::class, 'session_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
