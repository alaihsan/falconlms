<?php

use App\Addons\AddonManager;
use App\Addons\Kolibri\KolibriSettings;
use App\Enums\ItemType;
use App\Models\Folder;
use App\Models\Item;
use App\Models\KolibriResource;
use App\Models\Space;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
| Content from the school's Kolibri server ("+ Baru › Dari Kolibri").
*/

const KOLIBRI_SERVER = 'http://10.0.0.5:8080';

function kolibriId(string $letter): string
{
    return str_repeat($letter, 32);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function kolibriNode(string $letter, string $title, string $kind = 'video', array $overrides = []): array
{
    return [
        'id' => kolibriId($letter), 'content_id' => kolibriId('9'), 'channel_id' => kolibriId('a'), 'title' => $title,
        'description' => 'Belajar <b>cepat</b>', 'kind' => $kind, 'on_device_resources' => 2, 'duration' => 300,
        'thumbnail' => '/content/storage/b/4/'.kolibriId('b').'.png', 'license_name' => 'CC BY', 'license_owner' => 'Khan Academy',
        'lang' => ['lang_code' => 'id'], ...$overrides,
    ];
}

/**
 * A Kolibri server with an Indonesian channel (a), an English one (e) and a
 * channel in many languages (f).
 */
function fakeKolibri(): void
{
    $nodes = [
        '1' => kolibriNode('1', 'Perkalian', 'topic'),
        '2' => kolibriNode('2', 'Mengalikan dua angka'),
        '3' => kolibriNode('3', 'Latihan perkalian', 'exercise', ['duration' => null]),
        '4' => kolibriNode('4', 'Counting', 'video', ['channel_id' => kolibriId('e'), 'lang' => ['lang_code' => 'en']]),
        '5' => kolibriNode('5', 'Labirin', 'html5', ['channel_id' => kolibriId('f')]),
        '6' => kolibriNode('6', 'Maze', 'html5', ['channel_id' => kolibriId('f'), 'lang' => ['lang_code' => 'en']]),
        '7' => kolibriNode('7', 'Topik besar', 'topic', ['on_device_resources' => 500]),
    ];

    Http::preventStrayRequests();
    Http::fake([
        KOLIBRI_SERVER.'/api/public/info/' => Http::response(['application' => 'kolibri', 'kolibri_version' => '0.19.5']),
        KOLIBRI_SERVER.'/api/public/v2/channel/' => Http::response(array_map(fn (array $c) => [
            'id' => kolibriId($c[0]), 'name' => $c[1], 'description' => '', 'lang_code' => $c[2], 'lang_name' => $c[2],
            'total_resource_count' => 3, 'published_size' => 1000, 'available' => true, 'thumbnail' => $c[3],
        ], [
            ['e', 'Khan Academy (English)', 'en', 'https://jahat.test/a.png'],
            ['f', 'Blockly Games', 'en', null],
            ['a', 'Khan Academy (Bahasa Indonesia)', 'id', 'data:image/png;base64,AAAA'],
        ])),
        KOLIBRI_SERVER.'/api/public/v2/contentnode/*' => function (Request $request) use ($nodes) {
            $query = $request->data();
            $allowed = explode(',', $query['channels']);
            $found = match (true) {
                isset($query['ids']) => array_filter($nodes, fn (array $n) => in_array($n['id'], explode(',', $query['ids']), true)),
                isset($query['descendant_of']) => [$nodes['2'], $nodes['3']],
                isset($query['keywords']) => $nodes,
                default => [$nodes['1'], $nodes['5'], $nodes['6']],
            };

            return Http::response([
                'results' => array_values(array_filter($found, fn (array $n) => in_array($n['channel_id'], $allowed, true))),
                'more' => null,
            ]);
        },
        KOLIBRI_SERVER.'/content/storage/*' => Http::response('gambar', 200, ['Content-Type' => 'text/html']),
    ]);
}

/**
 * @param  list<string>|null  $channels
 */
function connectKolibri(?array $channels = null, bool $indonesianOnly = true, ?string $link = null): void
{
    app(AddonManager::class)->install('kolibri', User::factory()->admin()->create());
    KolibriSettings::save(['server' => KOLIBRI_SERVER, 'link' => $link, 'indonesian_only' => $indonesianOnly, 'channels' => $channels]);
}

beforeEach(function () {
    fakeKolibri();
    $this->teacher = User::factory()->teacher()->create();
    $this->student = User::factory()->create();
    $this->course = Space::factory()->withTeacher($this->teacher)->withStudents([$this->student])->create();
});

test('the menu entry appears once a server is connected', function () {
    $allowed = fn () => $this->actingAs($this->teacher)->get(route('courses.classwork', $this->course))->viewData('page')['props']['context']['allowed'];

    expect($allowed())->not->toContain('from_kolibri');
    $this->actingAs($this->teacher)->getJson(route('kolibri.browse'))->assertNotFound();

    connectKolibri();

    expect($allowed())->toContain('from_kolibri');
});

test('administrators connect a server and choose channels', function () {
    $admin = User::factory()->admin()->create();
    app(AddonManager::class)->install('kolibri', $admin);
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

    $save = fn (array $data) => $this->put(route('admin.addons.kolibri.update'), ['indonesian_only' => true, ...$data]);

    foreach (['ftp://10.0.0.5', 'http://a:b@10.0.0.5', 'http://10.0.0.5/?x=1', 'bukan alamat'] as $address) {
        $save(['server' => $address])->assertSessionHasErrors('server');
    }

    $save(['server' => 'http://host.docker.internal:8080'])->assertSessionHasErrors('link');
    $save(['server' => KOLIBRI_SERVER.'/', 'channels' => [kolibriId('a')]])->assertSessionHasNoErrors();
    expect(KolibriSettings::all())->toBe(['server' => KOLIBRI_SERVER, 'link' => null, 'indonesian_only' => true, 'channels' => [kolibriId('a')]]);

    $this->get(route('admin.addons.kolibri.edit'))->assertInertia(fn ($page) => $page
        ->component('admin/KolibriSettings')
        ->where('connection', ['version' => '0.19.5', 'error' => null])
        ->has('channels', 3)
        ->where('channels.0.language', 'id'));

    $this->actingAs($this->teacher)->get(route('admin.addons.kolibri.edit'))->assertForbidden();
});

test('an address without Kolibri is refused', function () {
    $admin = User::factory()->admin()->create();
    app(AddonManager::class)->install('kolibri', $admin);
    Http::fake(['http://10.0.0.6/*' => Http::response(['application' => 'lain']), 'http://10.0.0.7/*' => Http::failedConnection()]);
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

    foreach (['http://10.0.0.6', 'http://10.0.0.7'] as $server) {
        $this->put(route('admin.addons.kolibri.update'), ['server' => $server, 'indonesian_only' => true])->assertSessionHasErrors('server');
    }

    expect(KolibriSettings::all()['server'])->toBeNull();
});

test('teachers only see Indonesian channels until the administrator chooses others', function () {
    connectKolibri();

    $this->actingAs($this->teacher)->getJson(route('kolibri.browse'))->assertOk()
        ->assertJsonCount(1, 'channels')
        ->assertJsonPath('channels.0.name', 'Khan Academy (Bahasa Indonesia)');
    $this->getJson(route('kolibri.browse', ['q' => 'a']))->assertOk()->assertJsonMissing(['title' => 'Counting']);
    $this->getJson(route('kolibri.browse', ['parent' => '../info']))->assertUnprocessable();

    $this->actingAs($this->student)->getJson(route('kolibri.browse'))->assertForbidden();
});

test('a channel in many languages shows its Indonesian content', function () {
    connectKolibri([kolibriId('f')]);
    $titles = fn () => $this->actingAs($this->teacher)->getJson(route('kolibri.browse', ['parent' => kolibriId('f')]))->json('nodes.*.title');

    expect($titles())->toBe(['Labirin']);

    KolibriSettings::save([...KolibriSettings::all(), 'indonesian_only' => false]);

    expect($titles())->toBe(['Labirin', 'Maze']);
});

test('content becomes drafts in a class, and a Kolibri topic becomes a class topic', function () {
    connectKolibri(link: 'http://kolibri.sekolah.test');
    $topic = Topic::factory()->create(['space_id' => $this->course->id, 'name' => 'Bab 1']);

    $this->actingAs($this->teacher)->post(route('kolibri.store', $this->course), [
        'nodes' => [kolibriId('2'), kolibriId('1')], 'type' => 'assignment', 'topic_id' => $topic->id,
    ])->assertRedirect(route('courses.classwork', $this->course));

    $loose = Item::query()->where('topic_id', $topic->id)->sole();
    expect($loose->type)->toBe(ItemType::Assignment)
        ->and($loose->isPublished())->toBeFalse()
        ->and($loose->body)->toBe('<p>Belajar &lt;b&gt;cepat&lt;/b&gt;</p>');

    $group = Topic::query()->where('space_id', $this->course->id)->where('name', 'Perkalian')->sole();
    expect(Item::query()->where('topic_id', $group->id)->orderBy('position')->pluck('title')->all())
        ->toBe(['Mengalikan dua angka', 'Latihan perkalian']);

    // Students get the link once it is posted.
    $this->actingAs($this->student)->get(route('items.show', $loose))->assertForbidden();
    $loose->forceFill(['published_at' => now()])->save();
    $this->get(route('items.show', $loose))->assertInertia(fn ($page) => $page
        ->where('kolibri.url', 'http://kolibri.sekolah.test/id/learn/#/topics/c/'.kolibriId('2'))
        ->where('kolibri.channel', 'Khan Academy (Bahasa Indonesia)')
        ->where('kolibri.license', 'CC BY · Khan Academy'));
});

test('a topic saved to the library becomes a folder that can be copied into a class', function () {
    connectKolibri();
    $library = Space::personalLibraryFor($this->teacher);

    $this->actingAs($this->teacher)->post(route('kolibri.store', $library), ['nodes' => [kolibriId('1')], 'type' => 'material'])
        ->assertRedirect(route('library.show'));

    $folder = Folder::query()->where('space_id', $library->id)->sole();
    expect($folder->name)->toBe('Perkalian')->and($folder->id)->toBe(Item::query()->first()->folder_id);

    $this->post(route('courses.import', $this->course), ['folders' => [$folder->id]])->assertSessionHasNoErrors();

    expect(KolibriResource::query()->whereRelation('item', 'space_id', $this->course->id)->pluck('kind')->sort()->values()->all())
        ->toBe(['exercise', 'video']);
});

test('only offered content can be added, by people who manage the class', function () {
    connectKolibri();
    $add = fn (User $user, array $nodes) => $this->actingAs($user)->post(route('kolibri.store', $this->course), ['nodes' => $nodes, 'type' => 'material']);

    $add($this->student, [kolibriId('2')])->assertForbidden();
    $add(User::factory()->teacher()->create(), [kolibriId('2')])->assertForbidden();
    $add($this->teacher, [kolibriId('4')])->assertSessionHasErrors('nodes');
    $add($this->teacher, [kolibriId('7')])->assertSessionHasErrors('nodes');
    $add($this->teacher, ['1/../../info'])->assertSessionHasErrors('nodes.0');

    expect(Item::query()->count())->toBe(0);
});

test('a Kolibri server that is off gives a clear message and saves nothing', function () {
    connectKolibri();
    KolibriSettings::save([...KolibriSettings::all(), 'server' => 'http://10.0.0.7']);
    Http::fake(['http://10.0.0.7/*' => Http::failedConnection()]);

    $this->actingAs($this->teacher)->getJson(route('kolibri.browse'))->assertServiceUnavailable()->assertJsonStructure(['message']);
    $this->post(route('kolibri.store', $this->course), ['nodes' => [kolibriId('2')], 'type' => 'material'])->assertSessionHasErrors('nodes');

    expect(Item::query()->count())->toBe(0);
});

test('thumbnails are passed on as images only', function () {
    connectKolibri();

    $this->actingAs($this->student)->get(route('kolibri.image', kolibriId('b').'.png'))
        ->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get('/kolibri/gambar/'.kolibriId('b').'.html')->assertNotFound();
    $this->get('/kolibri/gambar/..%2F..%2Finfo.png')->assertNotFound();
});

test('items stay but stop linking when the add-on is removed', function () {
    connectKolibri();
    $this->actingAs($this->teacher)->post(route('kolibri.store', $this->course), ['nodes' => [kolibriId('2')], 'type' => 'material']);
    app(AddonManager::class)->uninstall('kolibri');

    $this->get(route('items.show', Item::query()->sole()))->assertOk()
        ->assertInertia(fn ($page) => $page->where('kolibri.url', null)->where('kolibri.thumbnail', null));
});
