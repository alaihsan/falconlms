<?php

namespace App\Actions\Content;

use App\Addons\H5p\H5pExtractor;
use App\Addons\H5p\H5pSettings;
use App\Addons\H5p\H5pStudioBuilder;
use App\Addons\H5p\Library\ContentWriter;
use App\Addons\H5p\Library\LibraryStore;
use App\Enums\ItemType;
use App\Models\Folder;
use App\Models\H5pPackage;
use App\Models\H5pUserState;
use App\Models\Item;
use App\Models\Space;
use App\Models\Topic;
use App\Models\User;
use App\Notifications\ClassworkPosted;
use App\Support\RichText;
use App\Support\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Creates and updates materials, assignments, H5P packages and links from the editor.
 *
 * $data is the validated request (see SaveItemRequest): title, body, url,
 * due_at, max_points, publish, scheduled_at, h5p_content, h5p_file, h5p_studio,
 * files, links, remove_attachments and also_save_to_library.
 */
class SaveItem
{
    public function __construct(private CopyItem $copyItem) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Space $space, User $user, ItemType $type, array $data, ?Folder $folder, ?Topic $topic): Item
    {
        $h5pMeta = $type === ItemType::H5p
            ? $this->resolveH5pPackage($data, $user)
            : null;

        $item = DB::transaction(function () use ($space, $user, $type, $data, $folder, $topic, $h5pMeta) {
            $item = new Item($this->attributes($type, $data));
            $publishedAt = match (true) {
                ! $space->isCourse() => now(),
                ! empty($data['publish']) => now(),
                ! empty($data['scheduled_at']) && is_scalar($data['scheduled_at']) => Carbon::parse((string) $data['scheduled_at']),
                default => null,
            };

            $item->forceFill([
                'space_id' => $space->id,
                'folder_id' => $space->isCourse() ? null : $folder?->id,
                'topic_id' => $space->isCourse() ? $topic?->id : null,
                'type' => $type,
                'position' => $space->isCourse() ? NextPosition::atTop($space, $topic?->id) : 0,
                'created_by' => $user->id,
                // Library content is always "published" to its owner.
                'published_at' => $publishedAt,
            ])->save();

            if ($h5pMeta !== null) {
                $this->saveH5pPackage($item, $h5pMeta, $this->extractH5pSettings($data));
            }

            $this->attach($item, $data, $user);

            if ($space->isCourse() && ! empty($data['also_save_to_library'])) {
                $this->copyItem->handle($item->load(['attachments', 'h5pPackage', 'kolibriResource']), Space::personalLibraryFor($user), null, null, $user, true);
            }

            return $item;
        });

        if ($space->isCourse() && $item->isPublished()) {
            $this->notifyStudents($space, $item);
        }

        return $item;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Item $item, User $user, array $data, ?Topic $topic): Item
    {
        $space = $item->space;
        $wasPublished = $item->isPublished();
        $h5pMeta = $item->isH5p()
            ? $this->resolveH5pPackage($data, $user, $item)
            : null;

        DB::transaction(function () use ($item, $space, $user, $data, $topic, $h5pMeta) {
            $item->fill($this->attributes($item->type, $data));

            if ($space->isCourse()) {
                if ($item->topic_id !== $topic?->id) {
                    $item->forceFill(['topic_id' => $topic?->id, 'position' => NextPosition::atTop($space, $topic?->id)]);
                }

                if (! $item->isPublished()) {
                    if (! empty($data['publish'])) {
                        $item->forceFill(['published_at' => now()]);
                    } elseif (array_key_exists('scheduled_at', $data)) {
                        $scheduledAt = ! empty($data['scheduled_at']) && is_scalar($data['scheduled_at'])
                            ? Carbon::parse((string) $data['scheduled_at'])
                            : null;
                        $item->forceFill(['published_at' => $scheduledAt]);
                    }
                }
            }

            $item->save();

            $newSettings = $this->extractH5pSettings($data);

            if ($h5pMeta !== null) {
                $existingSettings = $item->h5pPackage?->settings;
                $item->h5pPackage?->delete();
                // Replacing a package invalidates saved Content Resume states (same as H5P.com).
                H5pUserState::query()->where('item_id', $item->id)->delete();
                $this->saveH5pPackage($item, $h5pMeta, $newSettings ?? (is_array($existingSettings) ? $existingSettings : null));
            } elseif ($item->isH5p() && $newSettings !== null && $item->h5pPackage !== null) {
                $item->h5pPackage->forceFill(['settings' => $newSettings])->save();
            }

            if (! empty($data['remove_attachments']) && is_array($data['remove_attachments'])) {
                // Only attachments of this item; each delete also removes the file from disk.
                $item->attachments()->whereIn('id', $data['remove_attachments'])->get()->each->delete();
            }

            $this->attach($item, $data, $user);
        });

        if ($space->isCourse() && ! $wasPublished && $item->isPublished()) {
            $this->notifyStudents($space, $item);
        }

        return $item;
    }

    public function publish(Item $item): void
    {
        if ($item->isPublished()) {
            return;
        }

        $item->forceFill(['published_at' => now()])->save();
        $this->notifyStudents($item->space, $item);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(ItemType $type, array $data): array
    {
        $string = fn (string $key): ?string => isset($data[$key]) && is_scalar($data[$key]) ? (string) $data[$key] : null;
        $gradable = $type === ItemType::Assignment || $type === ItemType::H5p;

        return [
            'title' => (string) $string('title'),
            'body' => RichText::sanitize($string('body')),
            'url' => $type === ItemType::Link ? $string('url') : null,
            'due_at' => $gradable && $string('due_at') ? Carbon::parse((string) $string('due_at')) : null,
            'max_points' => $gradable && $string('max_points') !== null ? (int) $string('max_points') : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private function extractH5pSettings(array $data): ?array
    {
        if (! isset($data['h5p_settings']) || ! is_array($data['h5p_settings'])) {
            return null;
        }

        $raw = $data['h5p_settings'];

        return [
            'scoring_mode' => isset($raw['scoring_mode']) && is_string($raw['scoring_mode']) && in_array($raw['scoring_mode'], H5pSettings::SCORING_MODES, true)
                ? $raw['scoring_mode']
                : H5pSettings::global()['scoring_mode'],
            'max_attempts' => isset($raw['max_attempts']) && is_numeric($raw['max_attempts']) && (int) $raw['max_attempts'] > 0
                ? (int) $raw['max_attempts']
                : null,
            'resume_enabled' => (bool) ($raw['resume_enabled'] ?? true),
            'allow_download' => (bool) ($raw['allow_download'] ?? true),
            'show_copyright' => (bool) ($raw['show_copyright'] ?? true),
            'show_attempts' => (bool) ($raw['show_attempts'] ?? true),
            'show_learner_report' => (bool) ($raw['show_learner_report'] ?? true),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{main_library: string, title: string|null, storage_dir: string, archive_path: string|null, original_name: string, size: int, metadata: array<string, mixed>}|null
     */
    private function resolveH5pPackage(array $data, User $user, ?Item $item = null): ?array
    {
        $title = isset($data['title']) && is_scalar($data['title']) ? (string) $data['title'] : 'Aktivitas H5P';

        if (isset($data['h5p_content']) && is_array($data['h5p_content'])) {
            /** @var array{library: string, params: string} $content */
            $content = $data['h5p_content'];

            return (new ContentWriter(LibraryStore::shared()))->fromEditor($title, $content, $user, $item);
        }

        if (isset($data['h5p_file']) && $data['h5p_file'] instanceof UploadedFile) {
            return H5pExtractor::extract($data['h5p_file']);
        }

        if (isset($data['h5p_studio']) && is_string($data['h5p_studio']) && trim($data['h5p_studio']) !== '') {
            $decoded = json_decode($data['h5p_studio'], true);

            if (! is_array($decoded)) {
                throw ValidationException::withMessages([
                    'h5p_studio' => 'Format data Studio H5P tidak valid.',
                ]);
            }

            return H5pStudioBuilder::build($title, $decoded, $user);
        }

        return null;
    }

    /**
     * @param  array{main_library: string, title: string|null, storage_dir: string, archive_path: string|null, original_name: string, size: int, metadata: array<string, mixed>}  $meta
     * @param  array<string, mixed>|null  $settings
     */
    private function saveH5pPackage(Item $item, array $meta, ?array $settings = null): void
    {
        $package = new H5pPackage;
        $package->forceFill([
            'item_id' => $item->id,
            ...$meta,
            'settings' => $settings,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function attach(Item $item, array $data, User $user): void
    {
        foreach ((array) ($data['files'] ?? []) as $file) {
            if ($file instanceof UploadedFile) {
                Uploads::attach($item, $file, $user);
            }
        }

        foreach ((array) ($data['links'] ?? []) as $link) {
            Uploads::attachLink($item, (string) $link, $user);
        }
    }

    private function notifyStudents(Space $space, Item $item): void
    {
        $students = $space->users()->wherePivot('role', 'student')->get();

        Notification::send($students, new ClassworkPosted($item));
    }
}
