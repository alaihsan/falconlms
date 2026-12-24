<?php

namespace App\Addons\Kolibri;

/**
 * Public channels in Kolibri Studio with content in Indonesian, checked in
 * the official catalog in December 2026. Shown to administrators as a guide
 * for what to install on the Kolibri server.
 */
final class IndonesianChannels
{
    /**
     * @return list<array{id: string, name: string, summary: string, size: string}>
     */
    public static function all(): array
    {
        return [
            [
                'id' => '59cf4846c9e058a5ba35d1824ad111b3',
                'name' => 'Khan Academy (Bahasa Indonesia)',
                'summary' => 'Matematika TK sampai kelas 6: 707 video dan 720 latihan soal.',
                'size' => '1,1 GB',
            ],
            [
                'id' => 'd52bd4095d695aa68ab6cd6b03dfd24e',
                'name' => 'All Children Reading (Indonesia)',
                'summary' => '215 buku cerita anak untuk belajar membaca, dari Yayasan Sulinama.',
                'size' => '224 MB',
            ],
            [
                'id' => 'e409b964366a59219c148f2aaa741f43',
                'name' => 'Blockly Games',
                'summary' => 'Logika pemrograman lewat permainan. Pilih topik "Bahasa Indonesia" saja (8 permainan).',
                'size' => '6 MB',
            ],
        ];
    }
}
