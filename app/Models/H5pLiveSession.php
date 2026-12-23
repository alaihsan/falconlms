<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<string, mixed>|null $config
 */
class H5pLiveSession extends Model
{
    public const array MODES = ['poll', 'word_cloud', 'emoji', 'chase'];

    public const array STATUSES = ['lobby', 'active', 'ended'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'current_step' => 'integer',
            'config' => 'array',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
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
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<H5pLiveResponse, $this>
     */
    public function responses(): HasMany
    {
        return $this->hasMany(H5pLiveResponse::class, 'session_id');
    }

    /**
     * @return HasMany<H5pLiveConfusion, $this>
     */
    public function confusions(): HasMany
    {
        return $this->hasMany(H5pLiveConfusion::class, 'session_id');
    }
}
