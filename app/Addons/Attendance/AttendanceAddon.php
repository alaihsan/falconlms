<?php

namespace App\Addons\Attendance;

use App\Addons\Addon;

/**
 * Classroom Attendance add-on (Presensi & Absensi Kelas): per-meeting roll
 * call, 1-click mark all present, timed self check-in codes, student history,
 * and CSV/Excel recap export — 100% offline.
 */
final class AttendanceAddon implements Addon
{
    public const string ID = 'attendance';

    public function id(): string
    {
        return self::ID;
    }

    public function name(): string
    {
        return 'Presensi & Absensi Kelas';
    }

    public function description(): string
    {
        return 'Catat kehadiran siswa per pertemuan (Hadir, Sakit, Izin, Alpa), buka kode presensi mandiri berbatas waktu di kelas, dan ekspor rekap kehadiran ke CSV/Excel.';
    }

    public function version(): string
    {
        return '1.0.0';
    }

    public function category(): string
    {
        return 'Administrasi Kelas';
    }

    public function author(): string
    {
        return 'Falcon LMS';
    }

    /**
     * @return list<string>
     */
    public function features(): array
    {
        return [
            'Tab Presensi khusus di setiap kelas untuk guru dan siswa',
            'Tombol 1-klik "Tandai Semua Hadir" serta status Hadir, Sakit, Izin, Alpa + catatan',
            'Kode Presensi Mandiri berbatas waktu agar siswa bisa absen sendiri di kelas',
            'Rekap persentase kehadiran per siswa dan ekspor CSV / Excel (.xlsx)',
        ];
    }

    public function onInstall(): void {}

    public function onUninstall(): void {}
}
