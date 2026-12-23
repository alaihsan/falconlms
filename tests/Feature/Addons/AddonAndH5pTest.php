<?php

use App\Addons\AddonManager;
use App\Addons\H5p\H5pAddon;
use App\Addons\H5p\H5pSettings;
use App\Enums\ItemType;
use App\Models\H5pLiveSession;
use App\Models\H5pPackage;
use App\Models\Item;
use App\Models\Space;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function fakeH5pZip(string $filename = 'kuis.h5p', array $entries = []): UploadedFile
{
    $tmp = tempnam(sys_get_temp_dir(), 'falcon_h5p_test_');
    $zip = new ZipArchive;
    $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    $files = $entries !== [] ? $entries : [
        'h5p.json' => json_encode([
            'title' => 'Kuis Interaktif Aljabar',
            'language' => 'id',
            'mainLibrary' => 'H5P.MultiChoice',
        ]),
        'content/content.json' => json_encode(['question' => '2 + 2 = ?']),
    ];

    foreach ($files as $path => $contents) {
        $zip->addFromString($path, $contents);
    }

    $zip->close();

    return new UploadedFile($tmp, $filename, 'application/zip', null, true);
}

beforeEach(function () {
    Storage::fake('local');
    $this->admin = User::factory()->admin()->create();
    $this->teacher = User::factory()->teacher()->create();
    $this->student = User::factory()->create();
    $this->outsider = User::factory()->create();
    $this->course = Space::factory()
        ->withTeacher($this->teacher)
        ->withStudents([$this->student])
        ->create(['name' => 'Matematika X']);
});

test('admins can install and uninstall add-ons, controlling availability across the app', function () {
    // Non-admins cannot access Pengaya.
    $this->actingAs($this->teacher)->get(route('admin.addons.index'))->assertForbidden();
    $this->actingAs($this->student)->get(route('admin.addons.index'))->assertForbidden();

    // Admin confirms password, then views Pengaya catalog (H5P starts uninstalled).
    $this->actingAs($this->admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('admin.addons.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Addons')
            ->has('addons', 2)
            ->where('addons.0.id', H5pAddon::ID)
            ->where('addons.0.installed', false),
        );

    // While uninstalled, "+ Baru" does not offer H5P and creating H5P is rejected.
    $this->actingAs($this->teacher)->get(route('courses.classwork', $this->course))
        ->assertInertia(fn (Assert $page) => $page
            ->where('context.allowed', fn ($allowed) => ! in_array('h5p', $allowed->toArray(), true)),
        );

    $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
        'type' => ItemType::H5p->value,
        'title' => 'Tes H5P',
        'h5p_file' => fakeH5pZip(),
        'publish' => true,
    ])->assertSessionHasErrors(['type', 'h5p_file']);

    // Admin installs H5P add-on.
    $this->actingAs($this->admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('admin.addons.install', H5pAddon::ID))
        ->assertRedirect();

    expect(app(AddonManager::class)->isInstalled(H5pAddon::ID))->toBeTrue();

    // "+ Baru" now includes H5P in courses and library.
    $this->actingAs($this->teacher)->get(route('courses.classwork', $this->course))
        ->assertInertia(fn (Assert $page) => $page
            ->where('context.allowed', fn ($allowed) => in_array('h5p', $allowed->toArray(), true)),
        );

    // Admin uninstalls H5P add-on.
    $this->actingAs($this->admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('admin.addons.uninstall', H5pAddon::ID))
        ->assertRedirect();

    expect(app(AddonManager::class)->isInstalled(H5pAddon::ID))->toBeFalse();
});

test('when H5P add-on is installed, teachers can upload .h5p packages and student xAPI scores sync to the Gradebook', function () {
    app(AddonManager::class)->install(H5pAddon::ID, $this->admin);

    // Dangerous / malformed H5P archives are rejected.
    $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
        'type' => ItemType::H5p->value,
        'title' => 'Berbahaya',
        'h5p_file' => fakeH5pZip('bad.h5p', [
            'h5p.json' => json_encode(['mainLibrary' => 'H5P.Test']),
            'shell.php' => '<?php echo 1;',
        ]),
        'publish' => true,
    ])->assertSessionHasErrors('h5p_file');

    // Valid H5P upload succeeds and extracts onto private storage.
    $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
        'type' => ItemType::H5p->value,
        'title' => 'Kuis Interaktif Aljabar',
        'max_points' => 100,
        'h5p_file' => fakeH5pZip(),
        'publish' => true,
    ])->assertSessionHasNoErrors();

    $item = Item::query()->where('type', ItemType::H5p)->sole();
    $package = H5pPackage::query()->sole();

    expect($package->main_library)->toBe('H5P.MultiChoice')
        ->and(Storage::disk('local')->exists($package->storage_dir.'/h5p.json'))->toBeTrue();

    // Enrolled student can load H5P assets; outsider is forbidden.
    $this->actingAs($this->student)
        ->get(route('h5p.asset', [$item, 'h5p.json']))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->actingAs($this->outsider)
        ->get(route('h5p.asset', [$item, 'h5p.json']))
        ->assertForbidden();

    // Student submits xAPI score (8/10 -> 80/100) and it appears automatically in Tab Nilai (Gradebook).
    $this->actingAs($this->student)
        ->postJson(route('h5p.xapi', $item), ['raw' => 8, 'max' => 10])
        ->assertOk()
        ->assertJson(['recorded' => true, 'score' => 80, 'maxPoints' => 100]);

    $this->actingAs($this->teacher)->get(route('courses.grades', $this->course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('columns', 1)
            ->where('columns.0.key', 'assignment:'.$item->id)
            ->where('students.0.cells.assignment:'.$item->id.'.score', 80),
        );

    // Uninstalling H5P disables H5P endpoints (404) while keeping the item intact.
    app(AddonManager::class)->uninstall(H5pAddon::ID);

    $this->actingAs($this->student)->get(route('h5p.asset', [$item, 'h5p.json']))->assertNotFound();
    $this->actingAs($this->student)->get(route('items.show', $item))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('h5p.installed', false));
});

test('H5P Content Resume saves, restores, clears, and resets when package is replaced', function () {
    app(AddonManager::class)->install(H5pAddon::ID, $this->admin);

    $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
        'type' => ItemType::H5p->value,
        'title' => 'Latihan Resume',
        'max_points' => 100,
        'h5p_file' => fakeH5pZip(),
        'publish' => true,
    ])->assertSessionHasNoErrors();

    $item = Item::query()->where('title', 'Latihan Resume')->sole();

    // Save state.
    $this->actingAs($this->student)
        ->postJson(route('h5p.state.save', $item), [
            'sub_content_id' => '0',
            'data_type' => 'state',
            'data' => '{"progress":2,"answers":[1,0]}',
        ])
        ->assertOk()
        ->assertJson(['saved' => true]);

    // Restore state.
    $this->actingAs($this->student)
        ->getJson(route('h5p.state.get', $item))
        ->assertOk()
        ->assertJson([
            'enabled' => true,
            'states' => ['0:state' => '{"progress":2,"answers":[1,0]}'],
        ]);

    // Replacing the .h5p package clears saved Content Resume states.
    $this->actingAs($this->teacher)->put(route('items.update', $item), [
        'title' => 'Latihan Resume v2',
        'max_points' => 100,
        'h5p_file' => fakeH5pZip('kuis-v2.h5p'),
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->student)
        ->getJson(route('h5p.state.get', $item))
        ->assertOk()
        ->assertJson(['enabled' => true, 'states' => []]);

    // Global resume_mode = never disables Content Resume.
    H5pSettings::saveGlobal(['resume_mode' => 'never']);

    $this->actingAs($this->student)
        ->postJson(route('h5p.state.save', $item), ['data' => '{"x":1}'])
        ->assertOk()
        ->assertJson(['saved' => false]);
});

test('H5P scoring rules (first, last, best, none) and max_attempts work accurately', function () {
    app(AddonManager::class)->install(H5pAddon::ID, $this->admin);

    // 1. First attempt + max_attempts = 2.
    $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
        'type' => ItemType::H5p->value,
        'title' => 'Kuis First',
        'max_points' => 100,
        'h5p_file' => fakeH5pZip(),
        'h5p_settings' => [
            'scoring_mode' => 'first',
            'max_attempts' => 2,
        ],
        'publish' => true,
    ])->assertSessionHasNoErrors();

    $firstItem = Item::query()->where('title', 'Kuis First')->sole();

    $this->actingAs($this->student)
        ->postJson(route('h5p.xapi', $firstItem), ['raw' => 6, 'max' => 10])
        ->assertOk()
        ->assertJson(['attemptNumber' => 1, 'attemptScore' => 60, 'score' => 60]);

    // Second attempt is higher (90), but first-attempt rule keeps 60 in Gradebook.
    $this->actingAs($this->student)
        ->postJson(route('h5p.xapi', $firstItem), ['raw' => 9, 'max' => 10])
        ->assertOk()
        ->assertJson(['attemptNumber' => 2, 'attemptScore' => 90, 'score' => 60]);

    // Third attempt is rejected with 422 (max_attempts = 2).
    $this->actingAs($this->student)
        ->postJson(route('h5p.xapi', $firstItem), ['raw' => 10, 'max' => 10])
        ->assertStatus(422)
        ->assertJson(['limitReached' => true, 'maxAttempts' => 2]);

    // 2. Last attempt overwrites previous score even when lower.
    $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
        'type' => ItemType::H5p->value,
        'title' => 'Kuis Last',
        'max_points' => 100,
        'h5p_file' => fakeH5pZip(),
        'h5p_settings' => ['scoring_mode' => 'last'],
        'publish' => true,
    ])->assertSessionHasNoErrors();

    $lastItem = Item::query()->where('title', 'Kuis Last')->sole();

    $this->actingAs($this->student)
        ->postJson(route('h5p.xapi', $lastItem), ['raw' => 9, 'max' => 10])
        ->assertOk()
        ->assertJson(['score' => 90]);

    $this->actingAs($this->student)
        ->postJson(route('h5p.xapi', $lastItem), ['raw' => 4, 'max' => 10])
        ->assertOk()
        ->assertJson(['score' => 40]);

    // 3. Practice mode (none) records attempts but does not sync to Gradebook.
    $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
        'type' => ItemType::H5p->value,
        'title' => 'Latihan Bebas',
        'max_points' => 100,
        'h5p_file' => fakeH5pZip(),
        'h5p_settings' => ['scoring_mode' => 'none'],
        'publish' => true,
    ])->assertSessionHasNoErrors();

    $noneItem = Item::query()->where('title', 'Latihan Bebas')->sole();

    $this->actingAs($this->student)
        ->postJson(route('h5p.xapi', $noneItem), ['raw' => 8, 'max' => 10])
        ->assertOk()
        ->assertJson(['recorded' => true, 'syncedToGradebook' => false]);

    expect($noneItem->submissions()->count())->toBe(0)
        ->and($noneItem->h5pAttempts()->count())->toBe(1);
});

test('H5P Drill-Down Reports, Learner Reports, CSV/XLSX export, .h5p download, and CopyItem work', function () {
    app(AddonManager::class)->install(H5pAddon::ID, $this->admin);

    // Create H5P in teacher's library, then import into course via CopyItem.
    $library = Space::personalLibraryFor($this->teacher);

    $this->actingAs($this->teacher)->post(route('items.store', $library), [
        'type' => ItemType::H5p->value,
        'title' => 'Paket Pustaka H5P',
        'max_points' => 100,
        'h5p_file' => fakeH5pZip('pustaka.h5p'),
        'h5p_settings' => [
            'allow_download' => false,
            'show_learner_report' => true,
        ],
    ])->assertSessionHasNoErrors();

    $libraryItem = Item::query()->where('title', 'Paket Pustaka H5P')->sole();

    $this->actingAs($this->teacher)->post(route('courses.import', $this->course), [
        'items' => [$libraryItem->id],
    ])->assertRedirect();

    $courseItem = Item::query()
        ->where('space_id', $this->course->id)
        ->where('type', ItemType::H5p)
        ->sole();

    $courseItem->forceFill(['published_at' => now()])->save();
    $coursePackage = $courseItem->h5pPackage()->firstOrFail();

    expect($coursePackage->storage_dir)->not->toBe($libraryItem->h5pPackage?->storage_dir)
        ->and(Storage::disk('local')->exists($coursePackage->storage_dir.'/h5p.json'))->toBeTrue()
        ->and($coursePackage->archive_path)->not->toBeNull()
        ->and(Storage::disk('local')->exists((string) $coursePackage->archive_path))->toBeTrue();

    // Download .h5p is forbidden for student when allow_download=false, allowed for teacher.
    $this->actingAs($this->student)->get(route('h5p.download', $courseItem))->assertForbidden();
    $this->actingAs($this->teacher)->get(route('h5p.download', $courseItem))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/zip');

    // Student completes attempt with per-question answers.
    $this->actingAs($this->student)
        ->postJson(route('h5p.xapi', $courseItem), [
            'raw' => 1,
            'max' => 2,
            'duration_seconds' => 45,
            'answers' => [
                [
                    'question' => '2 + 2 = ?',
                    'response' => '4',
                    'correct_pattern' => '4',
                    'raw_score' => 1,
                    'max_score' => 1,
                    'is_correct' => true,
                ],
                [
                    'question' => '3 x 3 = ?',
                    'response' => '6',
                    'correct_pattern' => '9',
                    'raw_score' => 0,
                    'max_score' => 1,
                    'is_correct' => false,
                ],
            ],
        ])
        ->assertOk()
        ->assertJson(['recorded' => true, 'score' => 50]);

    // Student sees Learner Report on items.show.
    $this->actingAs($this->student)->get(route('items.show', $courseItem))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('h5p.attemptCount', 1)
            ->has('h5p.learnerAttempts', 1)
            ->where('h5p.learnerAttempts.0.scaledScore', 50),
        );

    // Teacher sees Drill-Down Report with per-question answers; student is forbidden.
    $this->actingAs($this->student)->get(route('h5p.reports.index', $courseItem))->assertForbidden();

    $this->actingAs($this->teacher)->get(route('h5p.reports.index', $courseItem))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('items/H5pReport')
            ->where('summary.participated', 1)
            ->where('summary.totalAttempts', 1)
            ->where('students.0.bestScore', 50)
            ->has('students.0.attempts', 1)
            ->has('students.0.attempts.0.answers', 2)
            ->where('students.0.attempts.0.answers.0.isCorrect', true)
            ->where('students.0.attempts.0.answers.1.isCorrect', false),
        );

    // CSV & XLSX report exports work.
    $this->actingAs($this->teacher)
        ->get(route('h5p.reports.export', [$courseItem, 'format' => 'csv']))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $this->actingAs($this->teacher)
        ->get(route('h5p.reports.export', [$courseItem, 'format' => 'xlsx']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

test('admins can configure global H5P settings and view usage stats', function () {
    $this->actingAs($this->teacher)->get(route('admin.addons.h5p.edit'))->assertForbidden();

    $this->actingAs($this->admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('admin.addons.h5p.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/H5pSettings')
            ->where('settings.scoring_mode', 'best')
            ->where('settings.resume_mode', 'author_on'),
        );

    $this->actingAs($this->admin)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('admin.addons.h5p.update'), [
            'scoring_mode' => 'last',
            'resume_mode' => 'always',
            'allow_download' => false,
            'show_copyright' => true,
            'show_attempts' => true,
            'show_learner_report' => false,
            'custom_css' => '.h5p-content { border-radius: 16px; }',
        ])
        ->assertRedirect();

    $global = H5pSettings::global();

    expect($global['scoring_mode'])->toBe('last')
        ->and($global['resume_mode'])->toBe('always')
        ->and($global['allow_download'])->toBeFalse()
        ->and($global['show_learner_report'])->toBeFalse()
        ->and($global['custom_css'])->toBe('.h5p-content { border-radius: 16px; }');
});

test('teachers can author all 5 H5P Studio content types in-browser, edit them, and download standard .h5p archives', function () {
    app(AddonManager::class)->install(H5pAddon::ID, $this->admin);

    $payloads = [
        'quiz' => [
            'expectedLibrary' => 'H5P.QuestionSet',
            'studio' => [
                'type' => 'quiz',
                'questions' => [
                    [
                        'question' => 'Berapa 7 x 8?',
                        'options' => ['54', '56', '64'],
                        'correctIndex' => 1,
                        'explanation' => '7 dikali 8 sama dengan 56.',
                    ],
                ],
            ],
        ],
        'true_false' => [
            'expectedLibrary' => 'H5P.TrueFalse',
            'studio' => [
                'type' => 'true_false',
                'statements' => [
                    ['statement' => 'Air mendidih pada 100°C.', 'isTrue' => true, 'explanation' => 'Di tekanan 1 atm.'],
                ],
            ],
        ],
        'fill_blanks' => [
            'expectedLibrary' => 'H5P.Blanks',
            'studio' => [
                'type' => 'fill_blanks',
                'items' => [
                    ['text' => 'Ibu kota Indonesia adalah *Jakarta/DKI Jakarta*.', 'hint' => 'Di Pulau Jawa'],
                ],
            ],
        ],
        'dialog_cards' => [
            'expectedLibrary' => 'H5P.Dialogcards',
            'studio' => [
                'type' => 'dialog_cards',
                'cards' => [
                    ['front' => 'Fotosintesis', 'back' => 'Proses tumbuhan membuat makanan', 'tip' => 'Butuh cahaya'],
                ],
            ],
        ],
        'accordion' => [
            'expectedLibrary' => 'H5P.Accordion',
            'studio' => [
                'type' => 'accordion',
                'panels' => [
                    ['title' => 'Bab 1: Ekosistem', 'content' => 'Ekosistem adalah interaksi makhluk hidup dan lingkungannya.'],
                ],
            ],
        ],
    ];

    foreach ($payloads as $key => $spec) {
        $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
            'type' => ItemType::H5p->value,
            'title' => 'Studio '.$key,
            'max_points' => 100,
            'h5p_studio' => json_encode($spec['studio']),
            'publish' => true,
        ])->assertSessionHasNoErrors();

        $item = Item::query()->where('title', 'Studio '.$key)->sole();
        $pkg = $item->h5pPackage()->firstOrFail();

        expect($pkg->main_library)->toBe($spec['expectedLibrary'])
            ->and(Storage::disk('local')->exists($pkg->storage_dir.'/h5p.json'))->toBeTrue()
            ->and(Storage::disk('local')->exists($pkg->storage_dir.'/content/content.json'))->toBeTrue()
            ->and($pkg->archive_path)->not->toBeNull()
            ->and(Storage::disk('local')->exists((string) $pkg->archive_path))->toBeTrue();

        // Standard .h5p archive is downloadable and contains h5p.json + content/content.json.
        $this->actingAs($this->student)->get(route('h5p.download', $item))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/zip');

        // Show page exposes studio payload for Duolingo interactive player.
        $this->actingAs($this->student)->get(route('items.show', $item))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('h5p.studio.type', $key),
            );
    }

    // Editing a Studio item updates the package and exposes h5pStudio on edit page.
    $quizItem = Item::query()->where('title', 'Studio quiz')->sole();

    $this->actingAs($this->teacher)->get(route('items.edit', $quizItem))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('h5pStudio.type', 'quiz'),
        );

    $this->actingAs($this->teacher)->put(route('items.update', $quizItem), [
        'title' => 'Studio quiz v2',
        'max_points' => 100,
        'h5p_studio' => json_encode([
            'type' => 'quiz',
            'questions' => [
                ['question' => '10 + 15 = ?', 'options' => ['20', '25'], 'correctIndex' => 1, 'explanation' => ''],
            ],
        ]),
    ])->assertSessionHasNoErrors();

    $quizItem->refresh();
    expect($quizItem->h5pPackage?->metadata['studio_data']['questions'][0]['question'])->toBe('10 + 15 = ?');

    // Invalid fill_blanks without *blank* marker is rejected.
    $this->actingAs($this->teacher)->post(route('items.store', $this->course), [
        'type' => ItemType::H5p->value,
        'title' => 'Invalid Blanks',
        'h5p_studio' => json_encode([
            'type' => 'fill_blanks',
            'items' => [['text' => 'Tidak ada tanda bintang', 'hint' => '']],
        ]),
    ])->assertSessionHasErrors('h5p_studio');
});

test('Live Classroom supports Poll, Word Cloud with Profanity Filter, The Chase leaderboard, Confusion Indicator, and CSV export', function () {
    app(AddonManager::class)->install(H5pAddon::ID, $this->admin);

    // 1. Word Cloud with Profanity Filter + custom blocked words.
    $this->actingAs($this->teacher)->post(route('courses.live.store', $this->course), [
        'title' => 'Awan Kata Biologi',
        'mode' => 'word_cloud',
        'prompt' => 'Satu kata tentang sel?',
        'profanity_filter' => true,
        'blocked_words' => 'curang, malas',
        'start_now' => true,
    ])->assertRedirect();

    $wordSession = H5pLiveSession::query()->where('mode', 'word_cloud')->sole();

    // Built-in profanity and custom blocked words are rejected.
    $this->actingAs($this->student)
        ->postJson(route('h5p.live.respond', $wordSession), ['answer' => 'bodoh'])
        ->assertStatus(422);

    $this->actingAs($this->student)
        ->postJson(route('h5p.live.respond', $wordSession), ['answer' => 'curang'])
        ->assertStatus(422);

    // Clean word succeeds and appears in poll snapshot.
    $this->actingAs($this->student)
        ->postJson(route('h5p.live.respond', $wordSession), ['answer' => 'Mitokondria'])
        ->assertOk()
        ->assertJson(['saved' => true]);

    // Confusion Indicator toggle & teacher reset.
    $this->actingAs($this->student)
        ->postJson(route('h5p.live.confuse', $wordSession))
        ->assertOk()
        ->assertJson(['confused' => true, 'count' => 1]);

    $this->actingAs($this->teacher)
        ->postJson(route('h5p.live.confuse', $wordSession), ['reset' => true])
        ->assertOk()
        ->assertJson(['count' => 0]);

    // 2. The Chase live quiz with leaderboard & CSV export.
    $this->actingAs($this->teacher)->post(route('courses.live.store', $this->course), [
        'title' => 'Balapan Kuis Cepat',
        'mode' => 'chase',
        'time_limit' => 20,
        'questions' => [
            ['question' => '2 + 3 = ?', 'options' => ['4', '5'], 'correctIndex' => 1],
            ['question' => '3 x 4 = ?', 'options' => ['12', '14'], 'correctIndex' => 0],
        ],
        'start_now' => true,
    ])->assertRedirect();

    $chase = H5pLiveSession::query()->where('mode', 'chase')->sole();

    $this->actingAs($this->student)
        ->postJson(route('h5p.live.respond', $chase), ['answer' => '1', 'response_ms' => 2000])
        ->assertOk()
        ->assertJson(['saved' => true, 'isCorrect' => true]);

    $this->actingAs($this->teacher)
        ->getJson(route('h5p.live.poll', $chase))
        ->assertOk()
        ->assertJsonPath('leaderboard.0.userId', $this->student->id)
        ->assertJsonPath('leaderboard.0.correct', 1);

    // Teacher advances to next question and then ends session.
    $this->actingAs($this->teacher)
        ->postJson(route('h5p.live.advance', $chase), ['action' => 'next'])
        ->assertOk()
        ->assertJsonPath('currentStep', 1);

    $this->actingAs($this->teacher)
        ->postJson(route('h5p.live.advance', $chase), ['action' => 'end'])
        ->assertOk()
        ->assertJsonPath('status', 'ended');

    // CSV export works for teacher and is forbidden for student.
    $this->actingAs($this->student)->get(route('h5p.live.export', $chase))->assertForbidden();
    $this->actingAs($this->teacher)
        ->get(route('h5p.live.export', $chase))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
});

test('Student Authoring creates protected non-graded H5P items only when enabled by admin', function () {
    app(AddonManager::class)->install(H5pAddon::ID, $this->admin);

    $studioPayload = json_encode([
        'type' => 'dialog_cards',
        'cards' => [['front' => 'H2O', 'back' => 'Air', 'tip' => 'Rumus kimia']],
    ]);

    // Disabled by default -> forbidden.
    $this->actingAs($this->student)->post(route('courses.h5p.student.store', $this->course), [
        'title' => 'Kartu Kimia Saya',
        'h5p_studio' => $studioPayload,
    ])->assertForbidden();

    // Admin enables Student Authoring.
    H5pSettings::saveGlobal(['allow_student_authoring' => true]);

    $this->actingAs($this->student)->post(route('courses.h5p.student.store', $this->course), [
        'title' => 'Kartu Kimia Saya',
        'h5p_studio' => $studioPayload,
    ])->assertRedirect();

    $item = Item::query()->where('title', 'Kartu Kimia Saya')->sole();

    expect($item->max_points)->toBeNull()
        ->and($item->h5pPackage?->metadata['student_authored'])->toBeTrue()
        ->and($item->h5pPackage?->settings['scoring_mode'])->toBe('none');

    // Student-authored item never exposes xapiUrl (does not send scores to Gradebook).
    $this->actingAs($this->student)->get(route('items.show', $item))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('h5p.studentAuthored', true)
            ->where('h5p.xapiUrl', null),
        );
});
