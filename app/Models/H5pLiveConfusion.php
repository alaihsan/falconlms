<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class H5pLiveConfusion extends Model
{
    public const null UPDATED_AT = null;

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
