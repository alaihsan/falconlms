<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * A comment on a Forum post, a classwork item, or a student's submission.
 *
 * commentable_* and author_id are never mass assigned; set them with forceFill().
 *
 * @property int $id
 * @property string $commentable_type
 * @property int $commentable_id
 * @property int|null $author_id
 * @property string $body
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['body'])]
class Comment extends Model
{
    /**
     * @return MorphTo<Model, $this>
     */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * Shape the comment for the browser.
     *
     * @return array{id: int, body: string, author: string|null, authorRole: string|null, date: string|null, canDelete: bool}
     */
    public function toPayload(User $viewer, bool $canManageSpace): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => $this->author?->name,
            'authorRole' => $this->author?->role->value,
            'date' => $this->created_at?->toIso8601String(),
            'canDelete' => $canManageSpace || $this->author_id === $viewer->id,
        ];
    }
}
