<?php

namespace App\Addons\Kolibri;

use App\Addons\Addon;

/**
 * Lets teachers use the content of the school's Kolibri server in Falcon.
 */
class KolibriAddon implements Addon
{
    public const string ID = 'kolibri';

    public function id(): string
    {
        return self::ID;
    }

    public function name(): string
    {
        return 'Kolibri';
    }

    public function description(): string
    {
        return 'Ambil video, latihan soal, buku, dan permainan dari server Kolibri di jaringan sekolah, termasuk channel berbahasa Indonesia seperti Khan Academy.';
    }

    public function version(): string
    {
        return '1.0.0';
    }

    public function category(): string
    {
        return 'Sumber Belajar';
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
            'Menu "+ Baru › Dari Kolibri" untuk mencari dan memilih konten per channel dan topik',
            'Satu topik Kolibri menjadi satu topik kelas atau folder pustaka',
            'Bisa dijadikan materi atau tugas bertenggat',
            'Berjalan di jaringan sekolah tanpa internet setelah channel terpasang',
        ];
    }

    public function onInstall(): void {}

    public function onUninstall(): void {}
}
