<?php

namespace App\Models;

use App\Enums\ItemType;
use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Content in a space: a material, assignment, file or link.
 *
 * Where an item lives (space, folder, topic), its type and who made it are
 * not fillable; set them with forceFill().
 *
 * @property int $id
 * @property int $space_id
 * @property int|null $folder_id
 * @property int|null $topic_id
 * @property ItemType $type
 * @property string $title
 * @property string|null $body Sanitized HTML (see App\Support\RichText)
 * @property string|null $url
 * @property Carbon|null $due_at
 * @property int|null $max_points
 * @property int $position
 * @property int|null $source_item_id
 * @property int|null $created_by
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['title', 'body', 'url', 'due_at', 'max_points'])]
class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ItemType::class,
            'due_at' => 'datetime',
            'max_points' => 'integer',
            'published_at' => 'datetime',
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
     * @return BelongsTo<Folder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    /**
     * @return BelongsTo<Topic, $this>
     */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderBy('id');
    }

    /**
     * @return HasMany<Submission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    /**
     * @return HasOne<H5pPackage, $this>
     */
    public function h5pPackage(): HasOne
    {
        return $this->hasOne(H5pPackage::class);
    }

    /**
     * @return HasOne<KolibriResource, $this>
     */
    public function kolibriResource(): HasOne
    {
        return $this->hasOne(KolibriResource::class);
    }

    /**
     * @return HasMany<H5pAttempt, $this>
     */
    public function h5pAttempts(): HasMany
    {
        return $this->hasMany(H5pAttempt::class);
    }

    /**
     * @return MorphMany<Comment, $this>
     */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable')->orderBy('created_at')->orderBy('id');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /**
     * Assignments and H5P items with a maximum point value automatically appear in the gradebook.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function gradable(Builder $query): void
    {
        $query->whereIn('type', [ItemType::Assignment, ItemType::H5p])
            ->whereNotNull('max_points')
            ->where('max_points', '>', 0);
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && $this->published_at->lte(now());
    }

    public function isScheduled(): bool
    {
        return $this->published_at !== null && $this->published_at->gt(now());
    }

    public function isAssignment(): bool
    {
        return $this->type === ItemType::Assignment;
    }

    public function isH5p(): bool
    {
        return $this->type === ItemType::H5p;
    }
}
