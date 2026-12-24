<?php

namespace App\Addons\H5p;

use App\Addons\H5p\Library\IndonesianTexts;
use App\Addons\H5p\Library\LibraryStore;
use App\Models\H5pPackage;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * The quick activities of Falcon H5P Studio (Quiz, True/False, Fill in the
 * Blanks, Dialog Cards, Accordion): short forms, played by Falcon itself, that
 * can be downloaded as standard H5P content.
 */
final class H5pStudioBuilder
{
    public const array TYPES = [
        'quiz',
        'true_false',
        'fill_blanks',
        'dialog_cards',
        'accordion',
    ];

    /** @var array<string, string> */
    private const array LIBRARIES = [
        'quiz' => 'H5P.QuestionSet',
        'true_false' => 'H5P.QuestionSet',
        'fill_blanks' => 'H5P.Blanks',
        'dialog_cards' => 'H5P.Dialogcards',
        'accordion' => 'H5P.Accordion',
    ];

    /**
     * Validate, normalize, and package a Studio H5P activity.
     *
     * @param  array<string, mixed>  $raw
     * @return array{
     *     main_library: string,
     *     title: string|null,
     *     storage_dir: string,
     *     archive_path: null,
     *     original_name: string,
     *     size: int,
     *     metadata: array<string, mixed>,
     * }
     */
    public static function build(string $title, array $raw, User $author): array
    {
        $type = isset($raw['type']) && is_string($raw['type']) ? $raw['type'] : '';

        if (! in_array($type, self::TYPES, true)) {
            throw ValidationException::withMessages([
                'h5p_studio' => 'Tipe konten Studio H5P tidak dikenali.',
            ]);
        }

        $normalized = match ($type) {
            'quiz' => self::normalizeQuiz($raw),
            'true_false' => self::normalizeTrueFalse($raw),
            'fill_blanks' => self::normalizeFillBlanks($raw),
            'dialog_cards' => self::normalizeDialogCards($raw),
            'accordion' => self::normalizeAccordion($raw),
        };

        // Played by Falcon itself; the standard .h5p file is made on download.
        $json = json_encode(['type' => $type, 'data' => $normalized], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $storageDir = 'h5p/packages/'.Str::uuid();
        Storage::disk('local')->put($storageDir.'/content/falcon.json', $json);

        return [
            'main_library' => self::LIBRARIES[$type],
            'title' => $title,
            'storage_dir' => $storageDir,
            'archive_path' => null,
            'original_name' => (Str::slug($title) ?: 'aktivitas-h5p').'.h5p',
            'size' => strlen($json),
            'metadata' => [
                'language' => 'id',
                'license' => 'U',
                'authors' => [['name' => $author->name, 'role' => 'Author']],
                'studio' => true,
                'studio_type' => $type,
                'studio_data' => $normalized,
            ],
        ];
    }

    public static function isStudio(H5pPackage $package): bool
    {
        $meta = $package->metadata ?? [];

        return ! empty($meta['studio']) && in_array($meta['studio_type'] ?? null, self::TYPES, true) && is_array($meta['studio_data'] ?? null);
    }

    /**
     * The same activity as standard H5P content, or null when its libraries
     * are not installed.
     *
     * @return array{array{machineName: string, majorVersion: int, minorVersion: int}, stdClass}|null
     */
    public static function standard(H5pPackage $package, LibraryStore $store): ?array
    {
        $type = $package->metadata['studio_type'];
        $names = [self::LIBRARIES[$type], ...match ($type) {
            'quiz' => ['H5P.MultiChoice'],
            'true_false' => ['H5P.TrueFalse'],
            'accordion' => ['H5P.AdvancedText'],
            default => [],
        }];
        $libraries = [];

        foreach ($names as $name) {
            // The version a content type itself asks for, which can be older than the newest.
            $library = $libraries === []
                ? $store->latest($name)
                : self::allowedVersion($store, $libraries[0], $name);

            if ($library === null) {
                return null;
            }

            $libraries[] = $library;
        }

        $main = $libraries[0];
        $child = isset($libraries[1])
            ? fn (array $params, string $title): array => [
                'library' => LibraryStore::name($libraries[1]['machineName'], $libraries[1]['majorVersion'], $libraries[1]['minorVersion']),
                'params' => [...IndonesianTexts::defaults($store->root().'/'.$libraries[1]['folder']), ...$params],
                'subContentId' => (string) Str::uuid(),
                'metadata' => ['title' => $title, 'license' => 'U', 'contentType' => $libraries[1]['title']],
            ]
            : fn (array $params, string $title): array => $params;
        $params = [
            ...IndonesianTexts::defaults($store->root().'/'.$main['folder']),
            ...self::standardParams($type, (string) $package->title, $package->metadata['studio_data'], $child),
        ];
        /** @var stdClass $object */
        $object = json_decode(json_encode($params, JSON_THROW_ON_ERROR));

        return [
            ['machineName' => $main['machineName'], 'majorVersion' => $main['majorVersion'], 'minorVersion' => $main['minorVersion']],
            $object,
        ];
    }

    /**
     * @param  array{folder: string}  $main
     * @return array{machineName: string, title: string, majorVersion: int, minorVersion: int, folder: string}|null
     */
    private static function allowedVersion(LibraryStore $store, array $main, string $name): ?array
    {
        $semantics = (string) @file_get_contents($store->root()."/{$main['folder']}/semantics.json");

        if (preg_match_all('/"('.preg_quote($name, '/').' \d+\.\d+)"/', $semantics, $matches) === 0) {
            return null;
        }

        foreach (array_unique($matches[1]) as $candidate) {
            $library = LibraryStore::parse($candidate);
            $library = $library === null ? null : $store->find($library['machineName'], $library['majorVersion'], $library['minorVersion']);

            if ($library !== null) {
                return $library;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{questions: list<array{question: string, options: list<string>, correctIndex: int, explanation: string}>}
     */
    private static function normalizeQuiz(array $raw): array
    {
        $items = isset($raw['questions']) && is_array($raw['questions']) ? $raw['questions'] : [];
        $questions = [];

        foreach ($items as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $q = trim(self::str($entry['question'] ?? ''));

            if ($q === '') {
                continue;
            }

            $rawOptions = isset($entry['options']) && is_array($entry['options']) ? $entry['options'] : [];
            $options = [];

            foreach ($rawOptions as $opt) {
                $text = trim(self::str($opt));

                if ($text !== '') {
                    $options[] = Str::limit($text, 300, '');
                }
            }

            if (count($options) < 2) {
                throw ValidationException::withMessages([
                    'h5p_studio' => 'Setiap soal pilihan ganda harus memiliki minimal 2 pilihan jawaban.',
                ]);
            }

            $correctIndex = isset($entry['correctIndex']) && is_numeric($entry['correctIndex'])
                ? (int) $entry['correctIndex']
                : 0;

            if ($correctIndex < 0 || $correctIndex >= count($options)) {
                $correctIndex = 0;
            }

            $questions[] = [
                'question' => Str::limit($q, 600, ''),
                'options' => array_slice($options, 0, 6),
                'correctIndex' => $correctIndex,
                'explanation' => Str::limit(trim(self::str($entry['explanation'] ?? '')), 500, ''),
            ];
        }

        if ($questions === []) {
            throw ValidationException::withMessages([
                'h5p_studio' => 'Tambahkan minimal 1 soal pilihan ganda.',
            ]);
        }

        return ['questions' => array_slice($questions, 0, 50)];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{statements: list<array{statement: string, isTrue: bool, explanation: string}>}
     */
    private static function normalizeTrueFalse(array $raw): array
    {
        $items = isset($raw['statements']) && is_array($raw['statements']) ? $raw['statements'] : [];
        $statements = [];

        foreach ($items as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $text = trim(self::str($entry['statement'] ?? ''));

            if ($text === '') {
                continue;
            }

            $statements[] = [
                'statement' => Str::limit($text, 600, ''),
                'isTrue' => filter_var($entry['isTrue'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'explanation' => Str::limit(trim(self::str($entry['explanation'] ?? '')), 500, ''),
            ];
        }

        if ($statements === []) {
            throw ValidationException::withMessages([
                'h5p_studio' => 'Tambahkan minimal 1 pernyataan Benar/Salah.',
            ]);
        }

        return ['statements' => array_slice($statements, 0, 50)];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{items: list<array{text: string, hint: string}>}
     */
    private static function normalizeFillBlanks(array $raw): array
    {
        $entries = isset($raw['items']) && is_array($raw['items']) ? $raw['items'] : [];
        $items = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $text = trim(self::str($entry['text'] ?? ''));

            if ($text === '') {
                continue;
            }

            if (preg_match('/\*[^*]+\*/', $text) !== 1) {
                throw ValidationException::withMessages([
                    'h5p_studio' => 'Setiap kalimat isian rumpang harus memiliki minimal satu kata jawaban di dalam tanda bintang, contoh: *Jakarta*.',
                ]);
            }

            $items[] = [
                'text' => Str::limit($text, 1000, ''),
                'hint' => Str::limit(trim(self::str($entry['hint'] ?? '')), 300, ''),
            ];
        }

        if ($items === []) {
            throw ValidationException::withMessages([
                'h5p_studio' => 'Tambahkan minimal 1 kalimat isian rumpang.',
            ]);
        }

        return ['items' => array_slice($items, 0, 40)];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{cards: list<array{front: string, back: string, tip: string}>}
     */
    private static function normalizeDialogCards(array $raw): array
    {
        $entries = isset($raw['cards']) && is_array($raw['cards']) ? $raw['cards'] : [];
        $cards = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $front = trim(self::str($entry['front'] ?? ''));
            $back = trim(self::str($entry['back'] ?? ''));

            if ($front === '' || $back === '') {
                continue;
            }

            $cards[] = [
                'front' => Str::limit($front, 500, ''),
                'back' => Str::limit($back, 800, ''),
                'tip' => Str::limit(trim(self::str($entry['tip'] ?? '')), 300, ''),
            ];
        }

        if ($cards === []) {
            throw ValidationException::withMessages([
                'h5p_studio' => 'Tambahkan minimal 1 kartu dialog dengan sisi depan dan belakang terisi.',
            ]);
        }

        return ['cards' => array_slice($cards, 0, 60)];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{panels: list<array{title: string, content: string}>}
     */
    private static function normalizeAccordion(array $raw): array
    {
        $entries = isset($raw['panels']) && is_array($raw['panels']) ? $raw['panels'] : [];
        $panels = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $heading = trim(self::str($entry['title'] ?? ''));
            $content = trim(self::str($entry['content'] ?? ''));

            if ($heading === '' || $content === '') {
                continue;
            }

            $panels[] = [
                'title' => Str::limit($heading, 200, ''),
                'content' => Str::limit($content, 3000, ''),
            ];
        }

        if ($panels === []) {
            throw ValidationException::withMessages([
                'h5p_studio' => 'Tambahkan minimal 1 bagian accordion dengan judul dan isi terisi.',
            ]);
        }

        return ['panels' => array_slice($panels, 0, 40)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  callable(array<string, mixed>, string): array<string, mixed>  $child
     * @return array<string, mixed>
     */
    private static function standardParams(string $type, string $title, array $data, callable $child): array
    {
        $html = fn (string $text): string => '<p>'.nl2br(e($text), false).'</p>';

        return match ($type) {
            'quiz' => [
                'questions' => array_map(fn (array $q): array => $child([
                    'question' => $html($q['question']),
                    'answers' => array_map(fn (mixed $option, int|string $index): array => [
                        'text' => '<div>'.e((string) $option).'</div>',
                        'correct' => $index === $q['correctIndex'],
                        'tipsAndFeedback' => [
                            'tip' => '',
                            'chosenFeedback' => $q['explanation'] === '' ? '' : '<div>'.e($q['explanation']).'</div>',
                            'notChosenFeedback' => '',
                        ],
                    ], array_values($q['options']), array_keys(array_values($q['options']))),
                ], Str::limit($q['question'], 60)), $data['questions']),
            ],
            'true_false' => [
                'questions' => array_map(fn (array $s): array => $child([
                    'question' => $html($s['statement']),
                    'correct' => $s['isTrue'] ? 'true' : 'false',
                    'behaviour' => [
                        'enableRetry' => true,
                        'enableSolutionsButton' => true,
                        'enableCheckButton' => true,
                        'confirmCheckDialog' => false,
                        'confirmRetryDialog' => false,
                        'autoCheck' => false,
                        'feedbackOnCorrect' => $s['explanation'],
                        'feedbackOnWrong' => $s['explanation'],
                    ],
                ], Str::limit($s['statement'], 60)), $data['statements']),
            ],
            'fill_blanks' => [
                'text' => $html($title),
                'questions' => array_map(fn (array $item): string => $html(
                    // H5P writes the hint inside the answer: *answer:hint*
                    $item['hint'] === ''
                        ? $item['text']
                        : (string) preg_replace('/\*([^*:]+)\*/', '*$1:'.str_replace(['*', ':', '$', '\\'], '', $item['hint']).'*', $item['text'], 1),
                ), $data['items']),
            ],
            'dialog_cards' => [
                'title' => $html($title),
                'dialogs' => array_map(fn (array $card): array => [
                    'text' => $html($card['front']),
                    'answer' => $html($card['back']),
                    'tips' => array_filter(['front' => $card['tip']]),
                ], $data['cards']),
            ],
            'accordion' => [
                'panels' => array_map(fn (array $panel): array => [
                    'title' => $panel['title'],
                    'content' => $child(['text' => $html($panel['content'])], $panel['title']),
                ], $data['panels']),
            ],
            default => [],
        };
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
