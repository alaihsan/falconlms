<?php

namespace App\Http\Controllers\Addons;

use App\Addons\H5p\H5pSettings;
use App\Enums\ItemType;
use App\Enums\MemberRole;
use App\Http\Controllers\Controller;
use App\Models\H5pAttempt;
use App\Models\Item;
use App\Support\CreationContext;
use App\Support\SpreadsheetWriter;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Drill-Down Reports for an H5P activity: per-student summary (first, last,
 * best score), per-attempt timeline, per-question answers, and CSV/Excel export.
 */
class H5pReportController extends Controller
{
    public function index(Request $request, Item $item): Response
    {
        Gate::authorize('update', $item);
        abort_unless($item->type === ItemType::H5p && $item->space->isCourse(), 404);

        $course = $item->space;
        $report = $this->buildReport($item);

        return Inertia::render('items/H5pReport', [
            'breadcrumbs' => [
                ['title' => $course->name, 'href' => route('courses.show', $course)],
                ['title' => $item->title, 'href' => route('items.show', $item)],
                ['title' => 'Laporan H5P', 'href' => route('h5p.reports.index', $item)],
            ],
            'context' => CreationContext::forItem($item, $request->user())->toArray(),
            'item' => [
                'id' => $item->id,
                'title' => $item->title,
                'maxPoints' => $item->max_points,
                'mainLibrary' => $item->h5pPackage?->main_library,
                'scoringMode' => H5pSettings::effective($item->h5pPackage)['scoring_mode'],
            ],
            'summary' => $report['summary'],
            'students' => $report['students'],
        ]);
    }

    public function export(Request $request, Item $item): HttpResponse
    {
        Gate::authorize('update', $item);
        abort_unless($item->type === ItemType::H5p && $item->space->isCourse(), 404);

        $data = $request->validate([
            'format' => ['nullable', Rule::in(['csv', 'xlsx'])],
        ]);

        $format = $data['format'] ?? 'xlsx';
        $report = $this->buildReport($item);
        $max = $item->max_points ?? 100;

        $headers = [
            'No',
            'Nama Siswa',
            'Username / NIS',
            'Jumlah Percobaan',
            "Percobaan Pertama (/{$max})",
            "Percobaan Terakhir (/{$max})",
            "Skor Terbaik (/{$max})",
            'Rata-rata Durasi (detik)',
        ];

        $rows = [];

        foreach ($report['students'] as $i => $student) {
            $rows[] = [
                $i + 1,
                $student['name'],
                $student['username'],
                $student['attemptCount'],
                $student['firstScore'],
                $student['lastScore'],
                $student['bestScore'],
                $student['avgDuration'],
            ];
        }

        $slug = Str::slug($item->title) ?: 'laporan-h5p';
        $date = now()->format('Y-m-d');

        if ($format === 'csv') {
            $csv = SpreadsheetWriter::toCsv($headers, $rows);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="laporan-h5p-'.$slug.'-'.$date.'.csv"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $meta = [
            ['Laporan Drill-Down H5P: '.$item->title],
            ['Kelas: '.$item->space->name, 'Diekspor: '.now()->format('d/m/Y H:i')],
        ];

        $xlsx = SpreadsheetWriter::toXlsx('Laporan H5P', $meta, $headers, $rows);

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="laporan-h5p-'.$slug.'-'.$date.'.xlsx"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{
     *     summary: array{
     *         totalStudents: int,
     *         participated: int,
     *         totalAttempts: int,
     *         averageBest: float|null,
     *         highestScore: float|null,
     *     },
     *     students: list<array<string, mixed>>,
     * }
     */
    private function buildReport(Item $item): array
    {
        $students = $item->space->users()
            ->wherePivot('role', MemberRole::Student->value)
            ->orderBy('name')
            ->get(['users.id', 'users.name', 'users.username']);

        $attemptsByStudent = H5pAttempt::query()
            ->with('answers')
            ->where('item_id', $item->id)
            ->orderBy('attempt_number')
            ->orderBy('id')
            ->get()
            ->groupBy('student_id');

        $rows = [];
        $bestScores = [];
        $totalAttempts = 0;

        foreach ($students as $student) {
            /** @var Collection<int, H5pAttempt> $list */
            $list = $attemptsByStudent->get($student->id) ?? collect();
            $totalAttempts += $list->count();

            $first = $list->first();
            $last = $list->last();
            $best = $list->isNotEmpty() ? round((float) $list->max('scaled_score'), 2) : null;

            if ($best !== null) {
                $bestScores[] = $best;
            }

            $durations = $list->pluck('duration_seconds')->filter(fn ($d) => $d !== null)->values();
            $avgDuration = $durations->isNotEmpty() ? (int) round((float) $durations->avg()) : null;

            $rows[] = [
                'id' => $student->id,
                'name' => $student->name,
                'username' => $student->username,
                'attemptCount' => $list->count(),
                'firstScore' => $first !== null ? (float) $first->scaled_score : null,
                'lastScore' => $last !== null ? (float) $last->scaled_score : null,
                'bestScore' => $best,
                'avgDuration' => $avgDuration,
                'attempts' => $list->map(fn (H5pAttempt $attempt) => [
                    'id' => $attempt->id,
                    'number' => $attempt->attempt_number,
                    'rawScore' => (float) $attempt->raw_score,
                    'maxScore' => (float) $attempt->max_score,
                    'scaledScore' => (float) $attempt->scaled_score,
                    'durationSeconds' => $attempt->duration_seconds,
                    'completedAt' => $attempt->completed_at?->toIso8601String() ?? $attempt->created_at?->toIso8601String(),
                    'answers' => $attempt->answers->map(fn ($ans) => [
                        'id' => $ans->id,
                        'question' => $ans->question,
                        'response' => $ans->response,
                        'correctPattern' => $ans->correct_pattern,
                        'rawScore' => $ans->raw_score !== null ? (float) $ans->raw_score : null,
                        'maxScore' => $ans->max_score !== null ? (float) $ans->max_score : null,
                        'isCorrect' => $ans->is_correct,
                    ])->values(),
                ])->values(),
            ];
        }

        return [
            'summary' => [
                'totalStudents' => $students->count(),
                'participated' => count($bestScores),
                'totalAttempts' => $totalAttempts,
                'averageBest' => $bestScores !== [] ? round(array_sum($bestScores) / count($bestScores), 1) : null,
                'highestScore' => $bestScores !== [] ? max($bestScores) : null,
            ],
            'students' => $rows,
        ];
    }
}
