<?php

namespace App\Addons\Kolibri;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Reads channels and content from a Kolibri server through its public API,
 * the only one Kolibri keeps stable between versions.
 *
 * @phpstan-type Channel array{id: string, name: string, description: string, language: string|null, languageName: string|null, resources: int, size: int, thumbnail: string|null}
 * @phpstan-type Node array{id: string, contentId: string, channelId: string, title: string, description: string, kind: string, resources: int, duration: int|null, thumbnail: string|null, license: string|null}
 * @phpstan-type Page array{nodes: list<Node>, next: string|null}
 */
final class KolibriClient
{
    /** A Kolibri id, with the "where" of routes that take one. */
    public const string ID_PATTERN = '[0-9a-f]{32}';

    public const string IMAGE_PATTERN = '[0-9a-f]{32}\.(?:png|jpg|jpeg|gif)';

    private const int CACHE_SECONDS = 300;

    private const int PAGE_SIZE = 60;

    private const int MIN_IMAGE_BYTES = 2000;

    private const int MAX_IMAGE_BYTES = 3 * 1024 * 1024;

    public function __construct(private readonly string $server) {}

    /**
     * The configured server, or an error a teacher can act on.
     */
    public static function configured(): self
    {
        return new self(KolibriSettings::all()['server'] ?? throw new KolibriUnavailable(__('The Kolibri server has not been set up yet.')));
    }

    /**
     * The version of Kolibri; fails when the address is something else.
     */
    public function version(): string
    {
        $info = $this->get('info/', [], fresh: true);

        if (($info['application'] ?? null) !== 'kolibri') {
            throw new KolibriUnavailable(__('There is a server at this address, but it is not Kolibri.'));
        }

        return self::text($info['kolibri_version'] ?? null);
    }

    /**
     * Channels with content on the server, Indonesian ones first.
     *
     * @return list<Channel>
     */
    public function channels(bool $fresh = false): array
    {
        $channels = [];

        foreach ($this->get('v2/channel/', [], $fresh) as $row) {
            if (! is_array($row) || ! self::isId($row['id'] ?? null) || ! ($row['available'] ?? true)) {
                continue;
            }

            $thumbnail = self::text($row['thumbnail'] ?? null);

            $channels[] = [
                'id' => $row['id'],
                'name' => self::text($row['name'] ?? null),
                'description' => self::text($row['description'] ?? null),
                'language' => self::text($row['lang_code'] ?? null) ?: null,
                'languageName' => self::text($row['lang_name'] ?? null) ?: null,
                'resources' => (int) ($row['total_resource_count'] ?? 0),
                'size' => (int) ($row['published_size'] ?? 0),
                'thumbnail' => preg_match('#^data:image/(png|jpe?g|gif);base64,#', $thumbnail) === 1 ? $thumbnail : null,
            ];
        }

        usort($channels, fn (array $a, array $b): int => [$a['language'] !== 'id', $a['name']] <=> [$b['language'] !== 'id', $b['name']]);

        return $channels;
    }

    /**
     * The channels teachers may use.
     *
     * @return list<Channel>
     */
    public function enabledChannels(): array
    {
        $chosen = KolibriSettings::all()['channels'];

        return array_values(array_filter(
            $this->channels(),
            fn (array $channel): bool => $chosen === null ? $channel['language'] === 'id' : in_array($channel['id'], $chosen, true),
        ));
    }

    /**
     * What is directly inside a channel or topic.
     *
     * @return Page
     */
    public function children(string $parentId, ?string $cursor = null): array
    {
        return $this->nodes(['parent' => $parentId], $cursor);
    }

    /**
     * @return Page
     */
    public function search(string $keywords, ?string $cursor = null): array
    {
        $language = KolibriSettings::all()['indonesian_only'] ? ['languages' => 'id'] : [];

        return $this->nodes(['keywords' => $keywords, 'kind' => 'content', ...$language], $cursor);
    }

    /**
     * Everything that can be opened inside a topic, in the order of the channel.
     *
     * @return list<Node>
     */
    public function resourcesIn(string $topicId, int $limit): array
    {
        $nodes = [];
        $cursor = null;

        do {
            $page = $this->nodes(['descendant_of' => $topicId, 'kind' => 'content'], $cursor);
            array_push($nodes, ...$page['nodes']);
            $cursor = $page['next'];
        } while ($cursor !== null && $page['nodes'] !== [] && count($nodes) <= $limit);

        return $nodes;
    }

    /**
     * The chosen nodes, in the given order. Unknown ones are left out.
     *
     * @param  list<string>  $ids
     * @return list<Node>
     */
    public function find(array $ids): array
    {
        $found = [];

        foreach (array_chunk($ids, self::PAGE_SIZE) as $chunk) {
            foreach ($this->nodes(['ids' => implode(',', $chunk)])['nodes'] as $node) {
                $found[$node['id']] = $node;
            }
        }

        return array_values(array_filter(array_map(fn (string $id) => $found[$id] ?? null, $ids)));
    }

    /**
     * The bytes of a thumbnail, or null when there is none.
     */
    public function image(string $file): ?string
    {
        try {
            $response = $this->request()->get(sprintf('/content/storage/%s/%s/%s', $file[0], $file[1], $file));
        } catch (ConnectionException) {
            return null;
        }

        return $response->successful() && strlen($response->body()) <= self::MAX_IMAGE_BYTES ? $response->body() : null;
    }

    /**
     * One page of nodes from the channels teachers may use.
     *
     * @param  array<string, string>  $filters
     * @return Page
     */
    private function nodes(array $filters, ?string $cursor = null): array
    {
        $channels = $this->enabledChannels();

        if ($channels === []) {
            return ['nodes' => [], 'next' => null];
        }

        $query = [...$filters, 'channels' => implode(',', array_column($channels, 'id')), 'max_results' => (string) self::PAGE_SIZE];

        if ($cursor !== null) {
            $query['cursor'] = $cursor;
        }

        $data = $this->get('v2/contentnode/', $query);
        $languages = array_column($channels, 'language', 'id');
        $indonesianOnly = KolibriSettings::all()['indonesian_only'];
        $nodes = [];

        foreach (is_array($data['results'] ?? null) ? $data['results'] : [] as $row) {
            if (! is_array($row) || ! self::isId($row['id'] ?? null) || ! array_key_exists(self::text($row['channel_id'] ?? null), $languages)) {
                continue;
            }

            // Channels in many languages, such as Blockly Games, keep each in its own topic.
            $language = is_array($row['lang'] ?? null) ? ($row['lang']['lang_code'] ?? null) : null;

            if ($indonesianOnly && $languages[$row['channel_id']] !== 'id' && $language !== 'id') {
                continue;
            }

            $nodes[] = $this->node($row);
        }

        $next = is_array($data['more'] ?? null) ? ($data['more']['cursor'] ?? null) : null;

        return ['nodes' => $nodes, 'next' => is_string($next) ? $next : null];
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return Node
     */
    private function node(array $row): array
    {
        $image = basename(self::text($row['thumbnail'] ?? null));
        $isTopic = ($row['kind'] ?? null) === 'topic';

        return [
            'id' => self::text($row['id'] ?? null),
            'contentId' => self::text($row['content_id'] ?? null),
            'channelId' => self::text($row['channel_id'] ?? null),
            'title' => self::text($row['title'] ?? null),
            'description' => self::text($row['description'] ?? null),
            'kind' => self::text($row['kind'] ?? null),
            'resources' => $isTopic ? (int) ($row['on_device_resources'] ?? 0) : 1,
            'duration' => is_numeric($row['duration'] ?? null) ? (int) $row['duration'] : null,
            'thumbnail' => preg_match('/^'.self::IMAGE_PATTERN.'$/', $image) === 1 && ! $this->isBlank($row, $image) ? $image : null,
            'license' => implode(' · ', array_filter([self::text($row['license_name'] ?? null), self::text($row['license_owner'] ?? null)])) ?: null,
        ];
    }

    /**
     * Some exercises come with an empty white picture; an icon says more.
     *
     * @param  array<array-key, mixed>  $row
     */
    private function isBlank(array $row, string $image): bool
    {
        foreach (is_array($row['files'] ?? null) ? $row['files'] : [] as $file) {
            if (is_array($file) && basename(self::text($file['storage_url'] ?? null)) === $image) {
                return (int) ($file['file_size'] ?? 0) < self::MIN_IMAGE_BYTES;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $query
     * @return array<array-key, mixed>
     */
    private function get(string $path, array $query, bool $fresh = false): array
    {
        $key = 'kolibri:'.sha1($this->server.$path.json_encode($query));

        if (! $fresh && is_array($cached = Cache::get($key))) {
            return $cached;
        }

        try {
            $response = $this->request()->acceptJson()->get('/api/public/'.$path, $query);
        } catch (ConnectionException) {
            throw new KolibriUnavailable(__('The Kolibri server cannot be reached. Check that it is turned on and connected to the school network.'));
        }

        $data = $response->successful() ? $this->decode($response) : null;

        if ($data === null) {
            throw new KolibriUnavailable(__('The Kolibri server gave an unexpected answer (code :code).', ['code' => $response->status()]));
        }

        Cache::put($key, $data, self::CACHE_SECONDS);

        return $data;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function decode(Response $response): ?array
    {
        $data = json_decode($response->body(), true);

        return is_array($data) ? $data : null;
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->server)->connectTimeout(4)->timeout(20)->withoutRedirecting();
    }

    private static function isId(mixed $value): bool
    {
        return is_string($value) && preg_match('/^'.self::ID_PATTERN.'$/', $value) === 1;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
