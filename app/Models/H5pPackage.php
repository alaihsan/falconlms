<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Extracted H5P interactive content package linked to an Item.
 *
 * @property int $id
 * @property int $item_id
 * @property string|null $main_library
 * @property string|null $title
 * @property string $storage_dir
 * @property string $original_name
 * @property int $size
 * @property array<string, mixed>|null $metadata
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class H5pPackage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $package): void {
            if ($package->storage_dir !== '') {
                Storage::disk('local')->deleteDirectory($package->storage_dir);
            }
        });
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
