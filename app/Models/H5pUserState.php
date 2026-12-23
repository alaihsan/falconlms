<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Saved learner progress for H5P Content Resume (Save Content State).
 *
 * @property int $id
 * @property int $item_id
 * @property int $user_id
 * @property string $sub_content_id
 * @property string $data_type
 * @property string|null $data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class H5pUserState extends Model
{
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
