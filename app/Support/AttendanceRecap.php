<?php

namespace App\Support;

use App\Addons\AddonManager;
use App\Addons\Attendance\AttendanceAddon;
use App\Models\AttendanceSession;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Attendance totals per student, for the attendance page and the class recap.
 *
 * @phpstan-type AttendanceRow array{id: int, name: string, username: string, totalSessions: int, present: int, sick: int, excused: int, absent: int, rate: float}
 */
final class AttendanceRecap
{
    /**
     * Totals by student id, or null when attendance is not used in the class.
     *
     * @param  Collection<int, User>  $students
     * @return array<int, AttendanceRow>|null
     */
    public static function forCourse(Space $course, Collection $students): ?array
    {
        if (! app(AddonManager::class)->isInstalled(AttendanceAddon::ID)) {
            return null;
        }

        $sessions = AttendanceSession::query()->with('records')->where('space_id', $course->id)->get();

        return $sessions->isEmpty() ? null : array_column(self::build($students, $sessions), null, 'id');
    }

    /**
     * @param  Collection<int, User>  $students
     * @param  Collection<int, AttendanceSession>  $sessions
     * @return list<AttendanceRow>
     */
    public static function build(Collection $students, Collection $sessions): array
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
}
