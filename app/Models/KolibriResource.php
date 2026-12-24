<?php

namespace App\Models;

use App\Addons\Kolibri\KolibriSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A video, exercise, book or game on the Kolibri server that an item opens.
 *
 * @property int $id
 * @property int $item_id
 * @property string $node_id
 * @property string|null $content_id
 * @property string $channel_id
 * @property string $channel_name
 * @property string $kind
 * @property int|null $duration
 * @property string|null $thumbnail
 * @property string|null $license
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class KolibriResource extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['duration' => 'integer'];
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return array{kind: string, channel: string, duration: int|null, license: string|null, thumbnail: string|null, url: string|null}
     */
    public function toPayload(): array
    {
        $url = KolibriSettings::resourceUrl($this->node_id);

        return [
            'kind' => $this->kind,
            'channel' => $this->channel_name,
            'duration' => $this->duration,
            'license' => $this->license,
            'thumbnail' => $this->thumbnail !== null && $url !== null ? route('kolibri.image', $this->thumbnail) : null,
            // Null while the add-on is not installed or has no server.
            'url' => $url,
        ];
    }
}
