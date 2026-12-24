<?php

namespace App\Addons\H5p\Library;

/**
 * The official content types, described in Indonesian for teachers.
 */
final class ContentTypes
{
    /**
     * Title, description, group, whether it gives a score, and what it needs besides a browser.
     *
     * @var array<string, array{string, string, string, bool, string|null}>
     */
    private const array TYPES = [
        'H5P.QuestionSet' => ['Kuis (Kumpulan Soal)', 'Gabungkan berbagai jenis soal menjadi satu kuis bernilai.', 'soal', true, null],
        'H5P.MultiChoice' => ['Pilihan Ganda', 'Satu soal dengan satu atau banyak jawaban benar.', 'soal', true, null],
        'H5P.TrueFalse' => ['Benar/Salah', 'Pernyataan yang dijawab benar atau salah.', 'soal', true, null],
        'H5P.Blanks' => ['Isian Rumpang', 'Siswa mengetik kata yang hilang di dalam teks.', 'soal', true, null],
        'H5P.SingleChoiceSet' => ['Pilihan Ganda Cepat', 'Rangkaian soal satu jawaban dengan umpan balik langsung.', 'soal', true, null],
        'H5P.DragQuestion' => ['Seret dan Letakkan', 'Seret teks atau gambar ke tempat yang tepat pada gambar.', 'soal', true, null],
        'H5P.DragText' => ['Seret Kata', 'Seret kata ke bagian kalimat yang kosong.', 'soal', true, null],
        'H5P.MarkTheWords' => ['Tandai Kata', 'Siswa menandai kata yang sesuai di dalam teks.', 'soal', true, null],
        'H5P.Summary' => ['Pilih Ringkasan', 'Siswa memilih pernyataan yang benar hingga menjadi ringkasan.', 'soal', true, null],
        'H5P.Essay' => ['Esai', 'Jawaban panjang yang dinilai otomatis dari kata kunci.', 'soal', true, null],
        'H5P.Dictation' => ['Dikte', 'Siswa mendengarkan audio lalu menulis kalimatnya.', 'soal', true, null],
        'H5P.SortParagraphs' => ['Urutkan Paragraf', 'Siswa menyusun paragraf atau langkah ke urutan yang benar.', 'soal', true, null],
        'H5P.MultiMediaChoice' => ['Pilihan Gambar', 'Pilihan ganda dengan gambar sebagai jawabannya.', 'soal', true, null],
        'H5P.ImageHotspotQuestion' => ['Temukan Titik', 'Siswa mencari satu titik yang benar pada gambar.', 'soal', true, null],
        'H5P.ImageMultipleHotspotQuestion' => ['Temukan Banyak Titik', 'Siswa mencari beberapa titik yang benar pada gambar.', 'soal', true, null],
        'H5P.SpeakTheWords' => ['Ucapkan Kata', 'Siswa menjawab dengan suara.', 'soal', true, 'microphone'],
        'H5P.SpeakTheWordsSet' => ['Kumpulan Ucapkan Kata', 'Beberapa soal yang dijawab dengan suara.', 'soal', true, 'microphone'],
        'H5P.ArithmeticQuiz' => ['Kuis Berhitung', 'Kuis hitung cepat dengan batas waktu, soalnya dibuat otomatis.', 'permainan', true, null],
        'H5P.Crossword' => ['Teka-Teki Silang', 'Buat TTS dari daftar kata dan petunjuk.', 'permainan', true, null],
        'H5P.FindTheWords' => ['Cari Kata', 'Temukan kata tersembunyi di dalam kotak huruf.', 'permainan', true, null],
        'H5P.MemoryGame' => ['Permainan Memori', 'Cocokkan pasangan kartu bergambar.', 'permainan', true, null],
        'H5P.ImagePair' => ['Pasangkan Gambar', 'Seret gambar ke pasangannya.', 'permainan', true, null],
        'H5P.ImageSequencing' => ['Urutkan Gambar', 'Susun gambar ke urutan yang benar.', 'permainan', true, null],
        'H5P.GameMap' => ['Peta Permainan', 'Peta petualangan dengan tahap, nyawa, dan batas waktu.', 'permainan', true, null],
        'H5P.Flashcards' => ['Kartu Kilat', 'Lihat gambar atau pertanyaan lalu ketik jawabannya.', 'permainan', true, null],
        'H5P.Dialogcards' => ['Kartu Dialog', 'Kartu dua sisi untuk menghafal kosakata atau konsep.', 'permainan', false, null],
        'H5P.GuessTheAnswer' => ['Tebak Jawaban', 'Siswa menebak dari gambar, lalu membuka jawabannya.', 'permainan', false, null],
        'H5P.PersonalityQuiz' => ['Kuis Kepribadian', 'Kuis yang menampilkan tipe atau minat siswa di akhir.', 'permainan', false, null],
        'H5P.AdventCalendar' => ['Kalender Kejutan', 'Pintu bertanggal yang membuka isi berbeda setiap hari.', 'permainan', false, null],
        'H5P.ARScavenger' => ['Berburu dengan Kamera', 'Arahkan kamera ke penanda untuk memunculkan soal atau model 3D.', 'permainan', true, 'camera'],
        'H5P.InteractiveVideo' => ['Video Interaktif', 'Sisipkan soal, teks, dan tautan ke dalam video.', 'materi', true, null],
        'H5P.CoursePresentation' => ['Presentasi Interaktif', 'Slide dengan soal, video, dan gambar di dalamnya.', 'materi', true, null],
        'H5P.InteractiveBook' => ['Buku Interaktif', 'Buku berbab dengan soal, video, dan ringkasan nilai.', 'materi', true, null],
        'H5P.BranchingScenario' => ['Skenario Bercabang', 'Cerita yang jalannya ditentukan oleh pilihan siswa.', 'materi', true, null],
        'H5P.Column' => ['Halaman', 'Satu halaman berisi teks, gambar, video, dan soal.', 'materi', true, null],
        'H5P.ThreeImage' => ['Tur Virtual 360', 'Jelajahi gambar 360 derajat dengan titik informasi dan soal.', 'materi', false, null],
        'H5P.Timeline' => ['Garis Waktu', 'Susun peristiwa sejarah dalam garis waktu bergambar.', 'materi', false, null],
        'H5P.DocumentationTool' => ['Panduan Laporan', 'Bimbing siswa menulis laporan atau proyek langkah demi langkah.', 'materi', false, null],
        'H5P.Cornell' => ['Catatan Cornell', 'Siswa membaca atau menonton sambil membuat catatan terstruktur.', 'materi', false, null],
        'H5P.StructureStrip' => ['Kerangka Tulisan', 'Bimbing siswa menulis per bagian dengan petunjuk panjang teks.', 'materi', false, null],
        'H5P.Accordion' => ['Akordeon', 'Judul yang dapat dibuka dan ditutup.', 'media', false, null],
        'H5P.Agamotto' => ['Pencampur Gambar', 'Geser untuk melihat perubahan beberapa gambar.', 'media', false, null],
        'H5P.Audio' => ['Audio', 'Unggah dan putar rekaman audio.', 'media', false, null],
        'H5P.AudioRecorder' => ['Perekam Suara', 'Siswa merekam suaranya lalu mengunduh hasilnya.', 'media', false, 'microphone'],
        'H5P.Chart' => ['Grafik', 'Diagram batang atau lingkaran.', 'media', false, null],
        'H5P.Collage' => ['Kolase', 'Susun beberapa gambar menjadi satu kolase.', 'media', false, null],
        'H5P.ImageHotspots' => ['Gambar Bertitik', 'Titik pada gambar yang membuka teks, gambar, atau video.', 'media', false, null],
        'H5P.ImageJuxtaposition' => ['Bandingkan Gambar', 'Geser untuk membandingkan dua gambar.', 'media', false, null],
        'H5P.ImageSlider' => ['Penggeser Gambar', 'Galeri gambar yang dapat digeser.', 'media', false, null],
        'H5P.InfoWall' => ['Dinding Informasi', 'Kumpulan panel informasi yang dapat dicari.', 'media', false, null],
        'H5P.KewArCode' => ['Kode QR', 'Buat kode QR untuk tautan, teks, kontak, atau lokasi.', 'media', false, null],
        'H5P.Questionnaire' => ['Kuesioner', 'Kumpulkan pendapat siswa lewat pertanyaan terbuka dan pilihan.', 'media', false, null],
        'H5P.IFrameEmbed' => ['Sematkan Halaman', 'Tampilkan halaman web lain di dalam pelajaran.', 'media', false, 'internet'],
    ];

    /** Comes along with other types, but its service no longer exists. */
    private const array HIDDEN = ['H5P.TwitterUserFeed'];

    public static function title(string $machineName): string
    {
        return self::TYPES[$machineName][0] ?? str_replace('H5P.', '', $machineName);
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::TYPES);
    }

    /**
     * What teachers can choose from. Other runnable libraries that an
     * administrator installed are listed as well.
     *
     * @return list<array{name: string, library: string|null, title: string, description: string, group: string, scored: bool, needs: string|null, icon: string|null}>
     */
    public static function catalog(LibraryStore $store): array
    {
        $types = [];

        foreach (self::TYPES as $name => [$title, $description, $group, $scored, $needs]) {
            $library = $store->latest($name);
            $types[$name] = [
                'name' => $name,
                'library' => $library === null ? null : LibraryStore::name($name, $library['majorVersion'], $library['minorVersion']),
                'title' => $title,
                'description' => $description,
                'group' => $group,
                'scored' => $scored,
                'needs' => $needs,
                'icon' => $library !== null && $library['icon'] ? "/h5p-aset/libraries/{$library['folder']}/icon.svg" : null,
            ];
        }

        foreach ($store->all() as $library) {
            $name = $library['machineName'];

            if ($library['runnable'] && ! isset($types[$name]) && ! in_array($name, self::HIDDEN, true) && is_file($store->root()."/{$library['folder']}/semantics.json")) {
                $types[$name] = [
                    'name' => $name,
                    'library' => LibraryStore::name($name, $library['majorVersion'], $library['minorVersion']),
                    'title' => $library['title'],
                    'description' => '',
                    'group' => 'media',
                    'scored' => false,
                    'needs' => null,
                    'icon' => $library['icon'] ? "/h5p-aset/libraries/{$library['folder']}/icon.svg" : null,
                ];
            }
        }

        return array_values($types);
    }
}
