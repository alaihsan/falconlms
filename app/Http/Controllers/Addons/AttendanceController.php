<?php

namespace App\Http\Controllers\Addons;

use App\Enums\MemberRole;
use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Space;
use App\Models\User;
use App\Support\CreationContext;
use App\Support\Payload;
use App\Support\SpreadsheetWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Classroom Attendance (Presensi & Absensi Kelas) add-on controller:
 * teacher roll call, 1-click mark all present, timed self check-in codes,
 * student attendance summary, and CSV/Excel recap export.
 */
class AttendanceController extends Controller
{
    public function index(Request $request, Space $course): Response
    {
        Gate::authorize('view', $course);

        /** @var User $user */
        $user = $request->user();
        $canManage = $user->can('manage', $course);

        $sessions = AttendanceSession::query()
            ->with('records')
            ->where('space_id', $course->id)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get();

        $students = $course->users()
            ->wherePivot('role', MemberRole::Student->value)
            ->orderBy('name')
            ->get(['users.id', 'users.name', 'users.username']);

        $sessionPayloads = $sessions->map(function (AttendanceSession $session) use ($canManage, $user): array {
            $counts = [
                'present' => 0,
                'sick' => 0,
                'excused' => 0,
                'absent' => 0,
            ];

            $recordsMap = [];

            foreach ($session->records as $rec) {
                if (isset($counts[$rec->status])) {
                    $counts[$rec->status]++;
                }

                $recordsMap[(string) $rec->student_id] = [
                    'status' => $rec->status,
                    'note' => $rec->note,
                    'checkedInAt' => $rec->checked_in_at?->toIso8601String(),
                ];
            }

            $myRecord = $session->records->firstWhere('student_id', $user->id);

            return [
                'id' => $session->id,
                'title' => $session->title,
                'date' => $session->date->format('Y-m-d'),
                'notes' => $session->notes,
                'codeActive' => $session->isCodeActive(),
                'code' => $canManage ? $session->code : null,
                'codeExpiresAt' => $session->code_expires_at?->toIso8601String(),
                'counts' => $counts,
                'records' => $canManage ? (object) $recordsMap : (object) [],
                'myStatus' => $myRecord?->status,
                'myNote' => $myRecord?->note,
                'myCheckedInAt' => $myRecord?->checked_in_at?->toIso8601String(),
            ];
        })->values();

        // Build per-student attendance recap matrix.
        $recap = $this->buildRecap($students, $sessions);
        $mySummary = ! $canManage
            ? collect($recap)->firstWhere('id', $user->id)
            : null;

        return Inertia::render('courses/Attendance', [
            'course' => Payload::course($course),
            'breadcrumbs' => [
                ['title' => $course->name, 'href' => route('courses.show', $course)],
                ['title' => 'Presensi', 'href' => route('courses.attendance', $course)],
            ],
            'context' => CreationContext::forCourse($course, $user, 'classwork')->toArray(),
            'canManage' => $canManage,
            'sessions' => $sessionPayloads,
            'students' => $canManage
                ? $students->map(fn (User $s) => ['id' => $s->id, 'name' => $s->name, 'username' => $s->username])->values()
                : [],
            'recap' => $canManage ? $recap : [],
            'mySummary' => $mySummary,
        ]);
    }

    public function store(Request $request, Space $course): RedirectResponse
    {
        Gate::authorize('manage', $course);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'enable_self_checkin' => ['boolean'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:240'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $enableCode = (bool) ($data['enable_self_checkin'] ?? false);
        $duration = (int) ($data['duration_minutes'] ?? 15);

        $session = new AttendanceSession;
        $session->forceFill([
            'space_id' => $course->id,
            'created_by' => $user->id,
            'title' => trim((string) $data['title']),
            'date' => $data['date'],
            'notes' => isset($data['notes']) && is_string($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
            'code' => $enableCode ? $this->generateCode() : null,
            'code_expires_at' => $enableCode ? now()->addMinutes($duration) : null,
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sesi presensi berhasil dibuat.']);

        return back();
    }

    public function markAllPresent(Request $request, AttendanceSession $session): RedirectResponse
    {
        $course = $session->space;
        Gate::authorize('manage', $course);

        /** @var User $user */
        $user = $request->user();

        $studentIds = $course->users()
            ->wherePivot('role', MemberRole::Student->value)
            ->pluck('users.id');

        DB::transaction(function () use ($session, $studentIds, $user): void {
            foreach ($studentIds as $studentId) {
                $record = AttendanceRecord::query()
                    ->where('session_id', $session->id)
                    ->where('student_id', (int) $studentId)
                    ->first() ?? new AttendanceRecord;

                $record->forceFill([
                    'session_id' => $session->id,
                    'student_id' => (int) $studentId,
                    'status' => 'present',
                    'recorded_by' => $user->id,
                    'checked_in_at' => $record->checked_in_at ?? now(),
                ])->save();
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Semua siswa ditandai Hadir.']);

        return back();
    }

    public function updateRecords(Request $request, AttendanceSession $session): RedirectResponse
    {
        $course = $session->space;
        Gate::authorize('manage', $course);

        $data = $request->validate([
            'records' => ['required', 'array', 'max:500'],
            'records.*.student_id' => ['required', 'integer'],
            'records.*.status' => ['required', Rule::in(AttendanceRecord::STATUSES)],
            'records.*.note' => ['nullable', 'string', 'max:255'],
        ]);

        $enrolledIds = $course->users()
            ->wherePivot('role', MemberRole::Student->value)
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        /** @var User $user */
        $user = $request->user();

        DB::transaction(function () use ($session, $data, $enrolledIds, $user): void {
            foreach ($data['records'] as $entry) {
                $studentId = (int) $entry['student_id'];

                if (! in_array($studentId, $enrolledIds, true)) {
                    continue;
                }

                $record = AttendanceRecord::query()
                    ->where('session_id', $session->id)
                    ->where('student_id', $studentId)
                    ->first() ?? new AttendanceRecord;

                $record->forceFill([
                    'session_id' => $session->id,
                    'student_id' => $studentId,
                    'status' => (string) $entry['status'],
                    'note' => isset($entry['note']) && is_string($entry['note']) && trim($entry['note']) !== '' ? trim($entry['note']) : null,
                    'recorded_by' => $user->id,
                    'checked_in_at' => $entry['status'] === 'present' ? ($record->checked_in_at ?? now()) : null,
                ])->save();
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Daftar kehadiran berhasil disimpan.']);

        return back();
    }

    public function toggleCode(Request $request, AttendanceSession $session): RedirectResponse
    {
        Gate::authorize('manage', $session->space);

        $data = $request->validate([
            'open' => ['required', 'boolean'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:240'],
        ]);

        if ($data['open']) {
            $session->forceFill([
                'code' => $this->generateCode(),
                'code_expires_at' => now()->addMinutes((int) ($data['duration_minutes'] ?? 15)),
            ])->save();
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Kode presensi mandiri dibuka!']);
        } else {
            $session->forceFill([
                'code' => null,
                'code_expires_at' => null,
            ])->save();
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Presensi mandiri ditutup.']);
        }

        return back();
    }

    public function checkIn(Request $request, AttendanceSession $session): RedirectResponse
    {
        $course = $session->space;
        Gate::authorize('view', $course);

        /** @var User $user */
        $user = $request->user();
        abort_unless($course->roleOf($user) === MemberRole::Student, 403);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ]);

        if (! $session->isCodeActive()) {
            return back()->withErrors(['code' => 'Kode presensi sudah ditutup atau kedaluwarsa.']);
        }

        if (strtoupper(trim((string) $data['code'])) !== strtoupper((string) $session->code)) {
            return back()->withErrors(['code' => 'Kode presensi tidak cocok. Periksa kembali kode dari guru.']);
        }

        $record = AttendanceRecord::query()
            ->where('session_id', $session->id)
            ->where('student_id', $user->id)
            ->first() ?? new AttendanceRecord;

        $record->forceFill([
            'session_id' => $session->id,
            'student_id' => $user->id,
            'status' => 'present',
            'checked_in_at' => now(),
            'recorded_by' => $user->id,
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Presensi berhasil dicatat! Kamu tercatat Hadir.']);

        return back();
    }

    public function destroy(AttendanceSession $session): RedirectResponse
    {
        Gate::authorize('manage', $session->space);

        $session->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sesi presensi dihapus.']);

        return back();
    }

    public function export(Request $request, Space $course): HttpResponse
    {
        Gate::authorize('manage', $course);

        $data = $request->validate([
            'format' => ['nullable', Rule::in(['csv', 'xlsx'])],
        ]);

        $format = $data['format'] ?? 'xlsx';

        $sessions = AttendanceSession::query()
            ->with('records')
            ->where('space_id', $course->id)
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        $students = $course->users()
            ->wherePivot('role', MemberRole::Student->value)
            ->orderBy('name')
            ->get(['users.id', 'users.name', 'users.username']);

        $recap = $this->buildRecap($students, $sessions);

        $headers = [
            'No',
            'Nama Siswa',
            'Username / NIS',
            'Total Pertemuan',
            'Hadir (H)',
            'Sakit (S)',
            'Izin (I)',
            'Alpa (A)',
            'Persentase Hadir (%)',
        ];

        $rows = [];

        foreach ($recap as $i => $row) {
            $rows[] = [
                $i + 1,
                $row['name'],
                $row['username'],
                $row['totalSessions'],
                $row['present'],
                $row['sick'],
                $row['excused'],
                $row['absent'],
                $row['rate'],
            ];
        }

        $slug = Str::slug($course->name) ?: 'presensi';
        $date = now()->format('Y-m-d');

        if ($format === 'csv') {
            $csv = SpreadsheetWriter::toCsv($headers, $rows);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="presensi-'.$slug.'-'.$date.'.csv"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $meta = [
            ['Rekap Presensi Kelas: '.$course->name],
            ['Total Pertemuan: '.$sessions->count(), 'Diekspor: '.now()->format('d/m/Y H:i')],
        ];

        $xlsx = SpreadsheetWriter::toXlsx('Rekap Presensi', $meta, $headers, $rows);

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="presensi-'.$slug.'-'.$date.'.xlsx"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @param  Collection<int, User>  $students
     * @param  Collection<int, AttendanceSession>  $sessions
     * @return list<array{
     *     id: int,
     *     name: string,
     *     username: string,
     *     totalSessions: int,
     *     present: int,
     *     sick: int,
     *     excused: int,
     *     absent: int,
     *     rate: float,
     * }>
     */
    private function buildRecap($students, $sessions): array
    {
        $totalSessions = $sessions->count();
        $byStudent = [];

        foreach ($students as $student) {
            $byStudent[$student->id] = [
                'id' => $student->id,
                'name' => $student->name,
                'username' => $student->username,
                'totalSessions' => $totalSessions,
                'present' => 0,
                'sick' => 0,
                'excused' => 0,
                'absent' => 0,
                'rate' => 0.0,
            ];
        }

        foreach ($sessions as $session) {
            foreach ($session->records as $rec) {
                if (! isset($byStudent[$rec->student_id])) {
                    continue;
                }

                if ($rec->status === 'present') {
                    $byStudent[$rec->student_id]['present']++;
                } elseif ($rec->status === 'sick') {
                    $byStudent[$rec->student_id]['sick']++;
                } elseif ($rec->status === 'excused') {
                    $byStudent[$rec->student_id]['excused']++;
                } elseif ($rec->status === 'absent') {
                    $byStudent[$rec->student_id]['absent']++;
                }
            }
        }

        foreach ($byStudent as &$row) {
            $row['rate'] = $totalSessions > 0
                ? round(($row['present'] / $totalSessions) * 100, 1)
                : 0.0;
        }
        unset($row);

        return array_values($byStudent);
    }

    private function generateCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';

        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }
}
