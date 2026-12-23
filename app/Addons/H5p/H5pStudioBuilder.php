<?php

namespace App\Addons\H5p;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Builds standard .h5p packages directly from the browser-based Falcon H5P
 * Studio (Quiz, True/False, Fill in the Blanks, Dialog Cards, Accordion),
 * writing both the extracted directory and a downloadable .h5p ZIP archive
 * onto private local storage without any external network calls.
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

    /** @var array<string, array{library: string, major: int, minor: int}> */
    private const array LIBRARY_MAP = [
        'quiz' => ['library' => 'H5P.QuestionSet', 'major' => 1, 'minor' => 20],
        'true_false' => ['library' => 'H5P.TrueFalse', 'major' => 1, 'minor' => 8],
        'fill_blanks' => ['library' => 'H5P.Blanks', 'major' => 1, 'minor' => 14],
        'dialog_cards' => ['library' => 'H5P.Dialogcards', 'major' => 1, 'minor' => 9],
        'accordion' => ['library' => 'H5P.Accordion', 'major' => 1, 'minor' => 0],
    ];

    /**
     * Validate, normalize, and package a Studio H5P activity.
     *
     * @param  array<string, mixed>  $raw
     * @return array{
     *     main_library: string,
     *     title: string|null,
     *     storage_dir: string,
     *     archive_path: string,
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

        $lib = self::LIBRARY_MAP[$type];
        $authors = [['name' => $author->name, 'role' => 'Author']];

        $h5pJson = [
            'title' => $title,
            'language' => 'id',
            'mainLibrary' => $lib['library'],
            'embedTypes' => ['div'],
            'license' => 'U',
            'authors' => $authors,
            'preloadedDependencies' => [
                [
                    'machineName' => $lib['library'],
                    'majorVersion' => $lib['major'],
                    'minorVersion' => $lib['minor'],
                ],
            ],
        ];

        $contentJson = [
            ...self::toStandardContentJson($type, $title, $normalized),
            'falconStudio' => [
                'version' => 1,
                'type' => $type,
                'data' => $normalized,
            ],
        ];

        $h5pJsonStr = json_encode($h5pJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $contentJsonStr = json_encode($contentJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $disk = Storage::disk('local');
        $uuid = (string) Str::uuid();
        $storageDir = 'h5p/'.$uuid;
        $archivePath = 'h5p/archives/'.$uuid.'.h5p';

        $disk->makeDirectory($storageDir.'/content');
        $disk->makeDirectory('h5p/archives');
        $disk->put($storageDir.'/h5p.json', $h5pJsonStr);
        $disk->put($storageDir.'/content/content.json', $contentJsonStr);

        $zipPath = $disk->path($archivePath);
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $disk->deleteDirectory($storageDir);

            throw ValidationException::withMessages([
                'h5p_studio' => 'Gagal mengemas arsip .h5p di server.',
            ]);
        }

        $zip->addFromString('h5p.json', $h5pJsonStr);
        $zip->addFromString('content/content.json', $contentJsonStr);
        $zip->close();

        $slug = Str::slug($title) ?: 'aktivitas-h5p';
        $size = is_file($zipPath) ? (int) filesize($zipPath) : strlen($h5pJsonStr) + strlen($contentJsonStr);

        return [
            'main_library' => $lib['library'],
            'title' => $title,
            'storage_dir' => $storageDir,
            'archive_path' => $archivePath,
            'original_name' => $slug.'.h5p',
            'size' => $size,
            'metadata' => [
                'language' => 'id',
                'license' => 'U',
                'authors' => $authors,
                'studio' => true,
                'studio_type' => $type,
                'studio_data' => $normalized,
            ],
        ];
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
     * Produce standard H5P content.json keys alongside the Falcon Studio payload
     * so exported .h5p archives follow H5P conventions.
     *
     * @param  array<string, mixed>  $normalized
     * @return array<string, mixed>
     */
    private static function toStandardContentJson(string $type, string $title, array $normalized): array
    {
        return match ($type) {
            'quiz' => [
                'introPage' => ['showIntroPage' => false, 'title' => $title],
                'questions' => array_map(function (array $q): array {
                    $answers = [];

                    foreach (array_values($q['options']) as $idx => $opt) {
                        $answers[] = [
                            'text' => '<p>'.e((string) $opt).'</p>',
                            'correct' => $idx === $q['correctIndex'],
                        ];
                    }

                    return [
                        'library' => 'H5P.MultiChoice 1.16',
                        'params' => [
                            'question' => '<p>'.e((string) $q['question']).'</p>',
                            'answers' => $answers,
                        ],
                    ];
                }, $normalized['questions']),
            ],
            'true_false' => [
                'question' => '<p>'.e($normalized['statements'][0]['statement']).'</p>',
                'correct' => $normalized['statements'][0]['isTrue'] ? 'true' : 'false',
            ],
            'fill_blanks' => [
                'text' => '<p>'.e($title).'</p>',
                'questions' => array_map(fn (array $it) => '<p>'.e($it['text']).'</p>', $normalized['items']),
            ],
            'dialog_cards' => [
                'title' => $title,
                'dialogs' => array_map(fn (array $c) => [
                    'text' => '<p>'.e($c['front']).'</p>',
                    'answer' => '<p>'.e($c['back']).'</p>',
                    'tips' => ['front' => $c['tip']],
                ], $normalized['cards']),
            ],
            'accordion' => [
                'panels' => array_map(fn (array $p) => [
                    'title' => $p['title'],
                    'content' => ['params' => ['text' => '<p>'.nl2br(e($p['content'])).'</p>']],
                ], $normalized['panels']),
            ],
            default => [],
        };
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
