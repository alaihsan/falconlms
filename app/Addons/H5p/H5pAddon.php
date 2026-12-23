<?php

namespace App\Addons\H5p;

use App\Addons\Addon;

/**
 * Optional H5P interactive content add-on: offline .h5p package upload,
 * browser playback via h5p-standalone, and automatic xAPI grade capture.
 */
class H5pAddon implements Addon
{
    public const string ID = 'h5p';

    public function id(): string
    {
        return self::ID;
    }

    public function name(): string
    {
        return 'Konten Interaktif H5P';
    }

    public function description(): string
    {
        return 'Unggah dan putar paket konten interaktif H5P (.h5p) buatan Lumi Desktop atau H5P secara offline di server sekolah, lengkap dengan pencatatan skor xAPI otomatis ke Buku Nilai.';
    }

    public function version(): string
    {
        return '1.0.0';
    }

    public function category(): string
    {
        return 'Konten Interaktif';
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
            'Unggah paket .h5p di Pustaka Saya maupun langsung di Kelas lewat tombol + Baru',
            'Pemutar H5P offline di browser (dibundel lokal tanpa CDN/internet)',
            'Skor xAPI otomatis tersimpan ke Tab Nilai (Gradebook) untuk H5P berpoin',
            'Validasi keamanan arsip ZIP (anti zip-slip, batas ukuran, dan isolasi akses)',
        ];
    }

    public function onInstall(): void
    {
        // Schema is already migrated; enabling the add-on activates routes and UI.
    }

    public function onUninstall(): void
    {
        // Keep existing H5P packages intact so reinstalling restores them safely.
    }
}
