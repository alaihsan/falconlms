# Pasang Falcon LMS di PC (installer)

Sekali jalankan, lalu selesaikan di browser seperti memasang WordPress. Alamat
jaringan lokal selalu aktif. Domain utama dan domain kustom bisa ditambahkan
bersamaan, saat pemasangan atau kapan saja lewat menu **Pengaturan**.

## Yang dibutuhkan

- Windows 10/11, macOS, atau Linux
- [Docker Desktop](https://www.docker.com/products/docker-desktop/) (Windows, Mac)
  atau Docker Engine dengan plugin Compose (Linux)
- RAM minimal 4 GB (8 GB disarankan) dan ruang disk kosong minimal 20 GB
- Internet hanya saat memasang dan memperbarui

## 1. Jalankan installer

Unduh folder Falcon (tombol **Code > Download ZIP** di GitHub, lalu ekstrak;
atau `git clone`). Buka Docker Desktop dan tunggu sampai siap, lalu:

| Sistem     | Caranya                                      |
| ---------- | -------------------------------------------- |
| Windows    | Klik dua kali `install.bat`                  |
| Mac, Linux | Buka Terminal di folder itu: `sh install.sh` |

Kalau Windows menampilkan "Windows protected your PC", pilih **More info > Run
anyway**.

Pertama kali bisa 5-15 menit. Di akhir muncul alamat pemasangan dan **kode
pemasangan**, contoh:

```
Buka:            http://localhost/install
Kode pemasangan: 7SJA-BS7E-Y8ZE
```

## 2. Selesaikan di browser

1. Masukkan kode pemasangan (supaya orang lain di jaringan tidak bisa mendahului).
2. Pemeriksaan server.
3. Nama sekolah dan akun admin (password minimal 10 karakter, ada huruf dan angka).
4. Alamat akses: lokal saja, atau lokal **dan** domain.
5. Pasang. Setelah selesai, halaman pemasangan terkunci.

Kode hilang? Jalankan installer lagi, atau:

```sh
docker compose --env-file docker.env exec web php artisan falcon:prepare
```

## 3. Dibuka dari komputer dan HP lain di sekolah

Alamatnya `http://ALAMAT-IP-PC`, misalnya `http://192.168.1.10`.

- Beri PC ini **IP tetap** (DHCP reservation di router).
- Di Windows, izinkan Docker di Windows Defender Firewall untuk jaringan _Private_.
- Matikan mode tidur (sleep) pada PC.
- Di Docker Desktop, aktifkan **Start Docker Desktop when you sign in**. Falcon
  ikut menyala sendiri. Setelah listrik padam, seseorang harus login ke Windows
  atau Mac dulu (atau aktifkan login otomatis).

Alamat lokal memakai HTTP, jadi password lewat di Wi-Fi tanpa enkripsi. Pakai
Wi-Fi yang berpassword dan pisahkan Wi-Fi tamu. Kalau sudah ada domain, guru dan
admin sebaiknya masuk lewat domain (HTTPS).

## 4. Domain utama dan domain kustom

Daftarkan setiap domain di **Pengaturan** (atau di wizard). Domain yang tidak
terdaftar ditolak (halaman 421). Tombol **Periksa domain** menunjukkan apakah DNS
sudah terisi. Pilih salah satu cara mengarahkannya ke PC ini.

### Cara A: Cloudflare Tunnel (tanpa IP publik)

Cocok untuk internet sekolah pada umumnya, dan router tidak perlu dibuka.

1. Domain harus memakai DNS Cloudflare.
2. Di dashboard Cloudflare Zero Trust, buat **Tunnel** (tipe _Cloudflared_) dan
   salin tokennya.
3. Di tunnel itu tambahkan **Public Hostname** untuk tiap domain: Service
   `HTTP`, URL `web:8080`.
4. Isi `CLOUDFLARE_TUNNEL_TOKEN=` di file `docker.env`, lalu jalankan installer
   lagi.

Paket gratis Cloudflare membatasi 100 MB per kiriman, jadi file yang mendekati
100 MB bisa ditolak kalau diunggah lewat domain. Lewat alamat lokal tidak.

### Cara B: IP publik

1. Buat DNS **A record** domain ke IP publik sekolah.
2. Di router, teruskan (port forward) port **80** dan **443** ke PC ini.
3. Buka `https://domain-anda`. Sertifikat Let's Encrypt dibuat otomatis pada
   kunjungan pertama (butuh beberapa detik).

Di Windows dan Mac, Docker Desktop sering melihat semua pengunjung sebagai satu
alamat. Batas salah password jadi dipakai bersama, sehingga orang luar yang
menebak-nebak bisa membuat **semua orang** tidak bisa login sampai satu jam.
Untuk akses dari internet di Docker Desktop, pakai cara A. Cara B lebih cocok di
server Linux.

## 5. Permainan dan soal interaktif (H5P)

1. Masuk sebagai admin, buka **Pengaya**, lalu pasang **Konten Interaktif H5P**.
2. Falcon langsung mengunduh 53 jenis resmi dari H5P Hub (sekitar 50 MB setelah
   dipasang). Kemajuannya terlihat di **Pengaya › H5P**.
3. Guru membuatnya lewat **+ Baru › H5P**.

Setelah terpasang, internet tidak dibutuhkan lagi, kecuali untuk isi yang memang
dari luar seperti video YouTube.

- **Server tanpa internet**: di komputer lain, unduh contoh paket `.h5p` dari
  h5p.org (tombol _Reuse_), lalu unggah di **Pengaya › H5P › Unggah pustaka**.
- **Mikrofon dan kamera** (Ucapkan Kata, Perekam Suara, Berburu dengan Kamera)
  hanya diizinkan browser lewat HTTPS, jadi buka Falcon lewat domainnya. Ucapkan
  Kata juga membutuhkan Chrome atau Edge dan internet di perangkat siswa.
- **Nilai H5P dihitung di browser siswa**, dan jawabannya ikut terkirim ke sana.
  Itu cara kerja H5P di semua LMS. Pakai untuk latihan dan kuis harian, bukan
  untuk ujian penting.
- Paket `.h5p` dari luar yang membawa program sendiri dijalankan terpisah dari
  akun pengguna.

## 6. Konten Kolibri (video, latihan, dan buku berbahasa Indonesia)

[Kolibri](https://learningequality.org/kolibri/) adalah platform belajar gratis yang berjalan di jaringan sekolah.
Falcon membaca isinya, lalu siswa membuka kontennya di server Kolibri.

1. Pasang Kolibri di komputer yang selalu menyala. Lebih baik bukan di server Falcon kalau RAM-nya hanya 8 GB.
   Saat pengaturan awal, izinkan pengguna **menjelajah tanpa akun**, supaya siswa tidak perlu login dua kali.
2. Tetapkan port untuk permainan dan buku, karena bawaannya berubah setiap Kolibri dinyalakan. Di `options.ini`
   (folder `.kolibri`), bagian `[Deployment]`, isi `ZIP_CONTENT_PORT = 8081`. Buka port 8080 dan 8081 di firewall.
3. Di Kolibri, impor channel. Internet hanya dibutuhkan di langkah ini:

    | Channel                          | Isi                                                  | Ukuran |
    | -------------------------------- | ---------------------------------------------------- | ------ |
    | Khan Academy (Bahasa Indonesia)  | Matematika TK sampai kelas 6: 707 video, 720 latihan | 1,1 GB |
    | All Children Reading (Indonesia) | 215 buku cerita anak                                 | 224 MB |
    | Blockly Games                    | 8 permainan logika (topik "Bahasa Indonesia")        | 6 MB   |

4. Di Falcon, masuk sebagai admin: **Pengaya**, pasang **Kolibri**, tekan **Pengaturan**, lalu isi alamatnya,
   misalnya `http://192.168.1.10:8080`. Kalau Kolibri ada di komputer yang sama dengan Falcon, isi
   `http://host.docker.internal:8080`, dan alamat IP komputer itu di **Alamat untuk siswa**.
5. Guru memakainya lewat **+ Baru › Dari Kolibri**.

Batasannya:

- Nilai latihan di Kolibri tidak masuk ke Falcon. Kalau dijadikan tugas, siswa menyerahkannya di Falcon dan guru
  memberi nilai sendiri.
- Kolibri hanya terbuka di jaringan sekolah. Siswa yang membuka Falcon dari rumah tidak bisa membuka kontennya.
- Kalau alamat server Kolibri berubah, cukup ganti di pengaturan. Konten yang sudah dipakai tetap tersambung.

## 7. Cadangan dan pemulihan

Setiap pukul 02.00 database dan file disalin ke folder `backups` (database
disimpan 14 hari). PC harus menyala pada jam itu.

**Folder `backups` ada di disk yang sama.** Salin secara rutin ke disk luar atau
penyimpanan lain yang terenkripsi, bersama file `docker.env`. Isinya data siswa.

Cadangkan sekarang juga:

```sh
docker compose --env-file docker.env exec backup sh /falcon/backup.sh now
```

### Memulihkan

Berlaku juga untuk pindah komputer: salin folder Falcon beserta `backups`,
jalankan installer di komputer baru (wizard tidak perlu diisi), lalu jalankan
perintah berikut. **Database saat ini akan diganti**, jadi ganti nama file
`.dump` dengan cadangan yang benar.

```sh
docker compose --env-file docker.env stop web queue
docker compose --env-file docker.env exec backup psql -d falcon -c "drop schema public cascade; create schema public;"
docker compose --env-file docker.env exec backup pg_restore --no-owner --single-transaction -d falcon /backups/database/falcon-TANGGAL-JAM.dump
docker compose --env-file docker.env run --rm --no-deps -u root -v ./backups/files:/restore:ro web sh -c 'cp -a /restore/. storage/app/private/ && chown -R www-data:www-data storage/app/private'
docker compose --env-file docker.env up -d
```

## 8. Memperbarui

1. Cadangkan (perintah di atas).
2. Ganti file di folder Falcon dengan versi baru (`git pull`, atau ekstrak ZIP
   baru). Kalau memakai folder baru, **salin `docker.env` dari folder lama**.
3. Ambil pembaruan keamanan untuk PHP, web server, database, dan Redis:

    ```sh
    docker compose --env-file docker.env pull --ignore-buildable
    docker compose --env-file docker.env build --pull
    ```

4. Jalankan installer lagi. Data tetap ada.

## Perintah yang sering dipakai

Jalankan di folder Falcon. Di Windows gunakan PowerShell, bukan Command Prompt
(termasuk untuk perintah pemulihan di atas).

| Keperluan                 | Perintah                                                                                |
| ------------------------- | --------------------------------------------------------------------------------------- |
| Lihat status              | `docker compose --env-file docker.env ps`                                               |
| Lihat catatan error       | `docker compose --env-file docker.env logs web`                                         |
| Matikan                   | `docker compose --env-file docker.env stop`                                             |
| Nyalakan lagi             | `docker compose --env-file docker.env up -d`                                            |
| Admin lupa password       | `docker compose --env-file docker.env exec web php artisan falcon:reset-password admin` |
| Copot, **data tetap ada** | `docker compose --env-file docker.env down`                                             |
| Copot dan **HAPUS SEMUA** | `docker compose --env-file docker.env down -v`                                          |

## Masalah umum

- **"Terlalu banyak percobaan" saat login**: tunggu, atau hapus semua hitungan
  batas dengan `docker compose --env-file docker.env exec web php artisan cache:clear`.

- **Port 80 atau 443 sudah dipakai** (di Windows sering IIS): ubah
  `FALCON_HTTP_PORT` / `FALCON_HTTPS_PORT` di `docker.env`, lalu jalankan
  installer lagi. Alamat lokal menjadi `http://localhost:8080` (sesuai angkanya).
  Untuk cara B, router tetap menerima 80 dan 443 lalu meneruskannya ke port baru.
- **Halaman 421**: domain belum didaftarkan. Buka `http://localhost` di PC itu
  (selalu bisa), lalu tambahkan di Pengaturan.
- **Sertifikat tidak jadi**: DNS belum mengarah ke sekolah, port 80/443 belum
  diteruskan, atau penyedia internet memakai CGNAT (pakai cara A).
- **Komputer lain tidak bisa membuka**: periksa firewall dan pastikan satu
  jaringan.

## Kapasitas

Di mesin uji Linux 4 core, 450 siswa yang login pada detik yang sama semuanya
berhasil, dan yang terakhir selesai setelah sekitar 40 detik. Ini **bukan** uji di
PC sekolah. Lakukan uji coba dengan beberapa kelas sebelum PTS/PAS, dan beri
Docker Desktop cukup CPU serta RAM (**Settings > Resources**).

Untuk server Mac mini 8 GB, pemasangan langsung di macOS
([INSTALL-MACOS.md](INSTALL-MACOS.md)) lebih hemat memori daripada Docker.
