<?php

namespace App\Actions\Content;

use App\Addons\Kolibri\KolibriClient;
use App\Enums\ItemType;
use App\Models\Folder;
use App\Models\Item;
use App\Models\KolibriResource;
use App\Models\Space;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type Node from KolibriClient
 */
class ImportFromKolibri
{
    public const int MAX_RESOURCES = 200;

    public function __construct(private CreateFolder $createFolder) {}

    /**
     * Save chosen Kolibri content as items: drafts in a class, ready to use
     * in a library.
     *
     * A Kolibri topic becomes a class topic (or a library folder) with
     * everything inside it, so a class stays one level deep. Loose resources
     * go to the given place.
     *
     * @param  list<string>  $nodeIds
     */
    public function handle(KolibriClient $kolibri, Space $space, ?Folder $folder, ?Topic $topic, User $user, array $nodeIds, ItemType $type): int
    {
        $channels = array_column($kolibri->enabledChannels(), 'name', 'id');
        $chosen = $kolibri->find($nodeIds);

        // Ask Kolibri for everything first, so nothing is saved when it stops answering.
        if (array_sum(array_column($chosen, 'resources')) > self::MAX_RESOURCES) {
            $this->tooMany();
        }

        $loose = array_values(array_filter($chosen, fn (array $node): bool => $node['kind'] !== 'topic'));
        $groups = [];

        foreach ($chosen as $node) {
            if ($node['kind'] === 'topic') {
                $groups[] = ['name' => Str::limit($node['title'], 100, ''), 'nodes' => $kolibri->resourcesIn($node['id'], self::MAX_RESOURCES)];
            }
        }

        $total = count($loose) + array_sum(array_map(fn (array $group): int => count($group['nodes']), $groups));

        if ($total > self::MAX_RESOURCES) {
            $this->tooMany();
        }

        if ($total === 0) {
            throw ValidationException::withMessages(['nodes' => __('The chosen content is not available on the Kolibri server.')]);
        }

        DB::transaction(function () use ($space, $folder, $topic, $user, $type, $channels, $loose, $groups): void {
            $this->save($loose, $channels, $space, $folder, $topic, $user, $type);

            foreach ($groups as $group) {
                if ($group['nodes'] === []) {
                    continue;
                }

                if ($space->isCourse()) {
                    $groupTopic = $space->topics()->firstOrCreate(
                        ['name' => $group['name']],
                        ['position' => (int) Topic::query()->where('space_id', $space->id)->max('position') + 1],
                    );
                    $this->save($group['nodes'], $channels, $space, null, $groupTopic, $user, $type);
                } else {
                    $this->save($group['nodes'], $channels, $space, $this->createFolder->handle($space, $folder, $group['name'], $user), null, $user, $type);
                }
            }
        });

        return $total;
    }

    /**
     * @param  list<Node>  $nodes
     * @param  array<string, string>  $channels
     */
    private function save(array $nodes, array $channels, Space $space, ?Folder $folder, ?Topic $topic, User $user, ItemType $type): void
    {
        // New items go to the top of a topic, so the last one is saved first.
        foreach ($space->isCourse() ? array_reverse($nodes) : $nodes as $node) {
            $item = new Item([
                'title' => Str::limit($node['title'], 200, ''),
                'body' => $node['description'] === '' ? null : '<p>'.e($node['description']).'</p>',
                'max_points' => $type === ItemType::Assignment ? 100 : null,
            ]);

            $item->forceFill([
                'space_id' => $space->id,
                'folder_id' => $folder?->id,
                'topic_id' => $topic?->id,
                'type' => $type,
                'position' => $space->isCourse() ? NextPosition::atTop($space, $topic?->id) : 0,
                'created_by' => $user->id,
                'published_at' => $space->isCourse() ? null : now(),
            ])->save();

            (new KolibriResource)->forceFill([
                'item_id' => $item->id,
                'node_id' => $node['id'],
                'content_id' => $node['contentId'] ?: null,
                'channel_id' => $node['channelId'],
                'channel_name' => Str::limit($channels[$node['channelId']] ?? 'Kolibri', 250, ''),
                'kind' => Str::limit($node['kind'], 30, ''),
                'duration' => $node['duration'],
                'thumbnail' => $node['thumbnail'],
                'license' => $node['license'] === null ? null : Str::limit($node['license'], 250, ''),
            ])->save();
        }
    }

    private function tooMany(): never
    {
        throw ValidationException::withMessages(['nodes' => __('At most :max items can be added at once. Choose a smaller topic.', ['max' => self::MAX_RESOURCES])]);
    }
}
