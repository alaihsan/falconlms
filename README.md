# Falcon LMS

LMS sekolah (di jaringan lokal, bisa juga dibuka lewat domain) dengan tampilan seperti **Google Drive** dan kelas yang diatur seperti **Google Classroom**.
Pusatnya tombol besar **+ Baru** yang paham posisi halaman: dari Beranda, materi masuk ke Pustaka; dari dalam kelas,
materi masuk ke kelas itu.

- Rancangan lengkap, temuan audit, dan roadmap: [docs/AUDIT.md](docs/AUDIT.md)
- Pasang di PC Windows, Mac, atau Linux dengan installer: [docs/INSTALL-PC.md](docs/INSTALL-PC.md)
- Instalasi di server sekolah (Mac mini): [docs/INSTALL-MACOS.md](docs/INSTALL-MACOS.md)

## Status

**Fase 0 (fondasi) dan Fase 1 (MVP Pustaka + Kelas ala Classroom) selesai.** Rincian dan catatannya ada di
[docs/AUDIT.md §6](docs/AUDIT.md#6-roadmap).

- **Login** dengan username atau NIS, peran Admin, Guru, Siswa. Tidak ada registrasi mandiri dan tidak ada fitur
  lewat email, karena intranet sekolah tidak punya server email.
- **Tombol + Baru yang paham posisi halaman**, ada di semua halaman. Dari Beranda atau Pustaka Saya, materi masuk ke
  Pustaka Saya (folder yang sedang dibuka). Dari dalam kelas atau halaman sebuah materi, materi masuk ke kelas dan
  topik itu. Sebelum menyimpan, lokasinya selalu ditampilkan dan bisa diubah ke folder atau kelas lain.
- **Pustaka Saya** ala Google Drive: folder bertingkat, unggah file dan folder (juga drag & drop), materi dengan
  editor teks, tautan, dan preview gambar, video, audio, dan PDF.
- **Kelas ala Google Classroom:** kode kelas, tab Forum, Tugas Kelas dengan Topik (urutan bisa digeser), dan Anggota.
  "Dari Pustaka…" menyalin materi ke kelas; satu folder menjadi satu topik.
- **Tugas:** siswa melampirkan file dan menyerahkan, guru menilai dan mengembalikan dengan catatan. Ada halaman
  To-do dan notifikasi di aplikasi.
- **Rekap tugas per kelas:** siswa melihat tabel nama tugas, tenggat, sudah atau belum diunggah/dikerjakan, waktu kumpul,
  nilai, dan catatan guru. Guru melihat seluruh siswa. Semuanya bisa diunduh sebagai PDF.
- **Kalender:** tenggat tugas, jadwal pelajaran, acara, ulangan, libur, dan presensi dalam satu tempat. Saat memberi
  tenggat, guru melihat jam pelajaran berikutnya dan peringatan kalau harinya libur, ada ulangan, atau tugas menumpuk.
- **Kelola kelas:** kemajuan tiap tugas, siswa yang perlu perhatian, pengingat, jadwal pelajaran, dan salin kelas. Siswa
  yang belum selesai diingatkan otomatis sehari sebelum tenggat.
- **Admin:** kelola pengguna, impor CSV dengan slip password yang bisa dicetak, dan reset password.
- **Backup harian otomatis** database dan file ke disk terpisah.
- Berjalan tanpa internet: font dibundel lokal dan tidak ada aset dari CDN.

**Berikutnya, Fase 2:** kuis dengan mode ujian PTS/PAS, rubrik, tab Nilai, kalender, Pustaka Sekolah, Sampah, dan
pencarian.

## Pasang dengan installer

Butuh Docker Desktop. Klik dua kali `install.bat` (Windows) atau jalankan `sh install.sh` (Mac, Linux), lalu selesaikan
di browser. Alamat jaringan lokal selalu aktif; domain utama dan domain kustom bisa ditambahkan. Lihat
[docs/INSTALL-PC.md](docs/INSTALL-PC.md).

## Kebutuhan

- PHP 8.4 dengan ekstensi `pdo_pgsql` (dan `redis` untuk production)
- Composer 2
- Node 22 dan npm
- PostgreSQL 17

## Menjalankan di komputer developer

```bash
composer install
cp .env.example .env          # sesuaikan DB_USERNAME dan DB_PASSWORD
php artisan key:generate
php artisan migrate --seed    # membuat akun demo
npm ci
composer dev                  # server Laravel + Vite
```

`npm run build` menjalankan `php artisan wayfinder:generate`, jadi `composer install` harus dijalankan lebih dulu.

Akun demo dari seeder (password semuanya `password`):

| Username | Peran         |
| -------- | ------------- |
| `admin`  | Administrator |
| `guru`   | Guru          |
| `siswa`  | Siswa         |

## Mengelola akun

```bash
# Akun baru dengan password sementara (peran: admin, teacher, student, guardian)
php artisan falcon:create-user 0012345678 "Budi Santoso" --role=student

# Lupa password: buat password sementara baru
php artisan falcon:reset-password 0012345678
```

Biasanya akun dikelola dari halaman **Pengguna** di aplikasi. Perintah di atas untuk keadaan darurat, misalnya admin
lupa password.

## Layanan latar belakang

Notifikasi dikirim lewat antrean dan backup berjalan dari scheduler, jadi keduanya harus menyala:

```bash
php artisan queue:work          # di production: LaunchDaemon com.falconlms.queue
php artisan schedule:work       # di production: LaunchDaemon com.falconlms.scheduler
php artisan falcon:backup       # backup manual ke FALCON_BACKUP_PATH
```

`composer dev` sudah menjalankan queue worker untuk development.

## Pengecekan

Falcon **tidak memakai GitHub Actions** (supaya tidak ada biaya). Semua pengecekan dijalankan di komputer developer:

```bash
composer ci:check      # semuanya sekaligus: format, lint, tipe, Pint, PHPStan, dan Pest
npm run check          # format dan lint frontend (termasuk file Markdown)
npm run types:check    # vue-tsc
composer test          # Pint, PHPStan, dan Pest
```

Secara bawaan Pest memakai SQLite in-memory supaya cepat. Sebelum membuat rilis, jalankan juga test terhadap
PostgreSQL, sama seperti server sekolah:

```bash
DB_CONNECTION=pgsql DB_DATABASE=falcon_test php artisan test
```

`scripts/build-release.sh` otomatis menjalankan `composer ci:check`, `composer audit`, dan `npm audit` sebelum
membuat paket, dan berhenti jika ada yang gagal.

## Paket rilis offline

Server sekolah tidak terhubung ke internet. Paket rilis dibuat di komputer yang punya internet dengan
`scripts/build-release.sh`, lalu dipasang di server dengan `scripts/install-release.sh`.
Lihat [docs/INSTALL-MACOS.md](docs/INSTALL-MACOS.md).

## Pustaka H5P

Pengaya H5P memakai inti dan editor resmi H5P (`h5p/h5p-core`, `h5p/h5p-editor`) yang berlisensi **GPL-3.0**. Pustaka
jenis konten diunduh dari H5P Hub ke `storage/app/private/h5p/libraries` dan membawa lisensinya masing-masing
(umumnya MIT). Untuk server tanpa internet, pasang dari berkas:

```bash
php artisan falcon:h5p-libraries                # unduh semua jenis resmi dari H5P Hub
php artisan falcon:h5p-libraries ~/h5p/*.h5p    # ambil pustaka dari berkas .h5p
```

Terjemahan editor ada di `resources/h5p/id.json` (teks Inggris → Indonesia).
