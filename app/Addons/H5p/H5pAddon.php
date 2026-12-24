<?php

namespace App\Addons\H5p;

use App\Addons\Addon;
use App\Addons\H5p\Library\LibraryStore;
use App\Jobs\InstallH5pLibraries;

/**
 * Optional H5P interactive content add-on: offline .h5p package upload,
 * the official H5P editor and player, and automatic xAPI grade capture.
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
        return 'Buat lebih dari 50 jenis kuis, permainan, dan materi interaktif H5P langsung di Falcon, atau unggah paket .h5p. Berjalan di server sekolah, dengan skor otomatis ke Buku Nilai.';
    }

    public function version(): string
    {
        return '2.0.0';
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
            'Editor resmi H5P berbahasa Indonesia untuk semua jenis: kuis, TTS, permainan memori, video interaktif, dan lainnya',
            'Unggah paket .h5p di Pustaka Saya maupun langsung di Kelas lewat tombol + Baru',
            'Diputar dari server sendiri tanpa internet setelah pustaka terpasang',
            'Skor xAPI otomatis tersimpan ke Tab Nilai (Gradebook) untuk H5P berpoin',
            'Paket dari luar dijalankan terpisah dari akun pengguna',
        ];
    }

    public function onInstall(): void
    {
        // Schema is already migrated; enabling the add-on activates routes and UI.
        if (LibraryStore::shared()->all() === []) {
            InstallH5pLibraries::start();
        }
    }

    public function onUninstall(): void
    {
        // Keep existing H5P packages intact so reinstalling restores them safely.
    }
}
