# BKP & Nota Manager

Aplikasi manajemen Bukti Kas Pengeluaran (BKP), Nota Pembelian, Tanda Terima Honor, dan arsip lampiran transaksi berbasis data ARKAS yang berjalan 100% secara lokal tanpa ketergantungan layanan cloud eksternal.

---

## Deskripsi Aplikasi

**BKP & Nota Manager** membantu bendahara dan operator sekolah mengelola dokumen SPJ dari database lokal ARKAS (`sd-arkas.db` / `.sqlite`):

- **Multi-Lembaga Terisolasi**: Kelola beberapa lembaga sekaligus dengan isolasi penuh untuk data transaksi, penyedia, pengaturan kop/stempel/tanda tangan, template, dan file dokumen.
- **Impor Aman & Read-Only Database ARKAS**: Mendukung file SQLite biasa maupun database terenkripsi **SQLCipher (`legacy=4`)** tanpa pernah memodifikasi file sumber ARKAS.
- **Sinkronisasi Non-Destruktif & Resolusi Konflik**: Mendeteksi transaksi baru, tetap, berubah, berpotensi konflik (jika diedit manual di aplikasi dan berubah di ARKAS), serta transaksi hilang tanpa menghapus otomatis maupun menimpa edit manual secara diam-diam.
- **Manajemen Transaksi Lengkap**: Edit informasi BKP, rincian barang, pilih/kelola Master Penyedia (`Toko` & `Perorangan`), unggah & kompresi foto dokumentasi, serta tambah lampiran dokumen kustom.
- **Generator PDF & Template DOCX**: Menghasilkan dokumen **BKP Belanja**, **BKP Honor**, **Nota Pembelian** (termasuk varian kustom per penyedia), **Tanda Terima Honor**, **Paket PDF Gabungan + Foto**, **Unduh Masal ZIP**, serta ekspor/impor template `.docx` berbasis Word.
- **Dashboard Analitik Interaktif**: Statistik transaksi aktual dari database dan 4 grafik interaktif **ApexCharts** dengan filter Lembaga, Tahun Anggaran, dan Bulan.
- **Backup & Restore Konsisten**: Arsip penuh berformat `.zip` dilengkapi snapshot konsisten `VACUUM INTO`, verifikasi checksum SHA-256, `PRAGMA integrity_check`, dan backup pengaman otomatis `pre-restore` sebelum pemulihan.

---

## Tech Stack

- **Backend**: PHP `^8.2`, Laravel Framework `^12.0`, Livewire `^3.5`
- **Database**: SQLite (lokal, `database/database.sqlite`, foreign keys aktif)
- **PDF & Dokumen**: `mpdf/mpdf ^8.3`, `phpoffice/phpword ^1.4`
- **Pemrosesan Gambar**: `intervention/image ^4.4` (GD driver)
- **Frontend**: Tailwind CSS `^4.0`, Vite `^7.0.7`, Alpine.js (via Livewire), `apexcharts ^8.10.0`, `lucide ^1.86.0`
- **Pengujian & Code Style**: PHPUnit `^11.5`, Laravel Pint `^1.24`

---

## Persyaratan Sistem

1. **PHP >= 8.2** dengan ekstensi:
   - `pdo_sqlite`, `sqlite3`
   - `gd` (untuk pemrosesan gambar, transparansi stempel/tanda tangan PNG, dan kompresi foto)
   - `zip` (`ZipArchive` untuk Backup/Restore, paket ZIP, dan template DOCX)
   - `mbstring`, `xml`, `fileinfo`, `openssl`, `ctype`, `json`
2. **Composer** & **Node.js (v18+ / NPM)** untuk dependensi PHP dan build asset Vite.
3. **SQLCipher CLI (`sqlcipher`)** *(opsional, hanya jika membuka database ARKAS terenkripsi SQLCipher)*: terpasang di sistem atau diarahkan melalui variabel lingkungan `ARKAS_SQLCIPHER_BIN`.

---

## Instalasi

```bash
# 1. Masuk ke direktori proyek
cd "nota arkas"

# 2. Instal dependensi PHP & JavaScript
composer install
npm install

# 3. Salin file environment dan buat application key
cp .env.example .env
php artisan key:generate

# 4. Pastikan file database SQLite tersedia
touch database/database.sqlite

# 5. Jalankan migrasi database
php artisan migrate --force

# 6. Build aset frontend (CSS & JS termasuk ApexCharts & Lucide)
npm run build
```

---

## Konfigurasi

Pengaturan utama berada di file `.env` (referensi pada [`.env.example`](.env.example)):

```env
APP_NAME="BKP & Nota Manager"
APP_LOCALE=id
APP_TIMEZONE=Asia/Jakarta

DB_CONNECTION=sqlite
FILESYSTEM_DISK=local
```

Untuk database ARKAS terenkripsi, pengaturan tersedia di [`config/arkas.php`](config/arkas.php) (bisa dioverride melalui `.env`):

```env
ARKAS_DB_KEY=K3md1kbudRIS3n4yan
ARKAS_CIPHER_LEGACY=4
# ARKAS_SQLCIPHER_BIN=/usr/local/bin/sqlcipher
```

> **Catatan Penyimpanan Lokal:** Seluruh file aset lembaga, foto transaksi, template DOCX, dokumen hasil generate PDF/ZIP, serta arsip backup disimpan terisolasi di dalam `storage/app/private/`.

---

## Menjalankan Aplikasi

Untuk penggunaan lokal sehari-hari (production-ready assets hasil `npm run build`):

```bash
php artisan serve
```

Lalu buka browser ke `http://127.0.0.1:8000`.

Untuk mode pengembangan dengan hot-reload Vite + log server:

```bash
composer run dev
```

---

## Import ARKAS

1. Buka menu **Data ARKAS** (`/data-arkas`).
2. Unggah file `.db` / `.sqlite` ARKAS (mendukung chunked upload hingga 150 MB serta dekripsi otomatis SQLCipher `legacy=4`).
3. Aplikasi memeriksa integritas database secara **read-only** di direktori sementara (`storage/app/private/arkas-tmp`).
4. Pilih **Tahun Anggaran** dan **Lembaga Tujuan** (bisa mencocokkan NPSN otomatis atau membuat lembaga baru dari identitas ARKAS).
5. Tinjau **Sampel Hasil Pemetaan** dan metrik pratinjau (jumlah transaksi, dengan nota, tanpa nota, total nominal, tidak terpetakan), lalu klik **Konfirmasi & Impor Sekarang**.

---

## Sinkronisasi

Jika lembaga tujuan sudah memiliki transaksi sebelumnya dan Anda mengunggah database ARKAS yang lebih baru:

1. Di halaman **Data ARKAS** (`/data-arkas`), panel **Pratinjau Sinkronisasi Database ARKAS** otomatis membandingkan berdasarkan `institution_id + source_transaction_id`:
   - **Transaksi Baru**: otomatis ditambahkan saat konfirmasi.
   - **Diperbarui**: otomatis disinkronkan jika belum memiliki edit manual.
   - **Tidak Berubah**: dilewati dengan mempertahankan pekerjaan lokal Anda.
   - **Konflik**: muncul apabila sumber ARKAS berubah **dan** Anda sudah pernah mengedit transaksi tersebut. **Edit manual tidak ditimpa otomatis**.
   - **Hilang dari Sumber**: transaksi lokal yang tidak ada di DB baru **tetap disimpan** dan ditandai `Hilang dari Sumber`.
2. Klik **Konfirmasi & Terapkan Sinkronisasi** setelah meninjau perubahan nominal sebelum/sesudah.
3. Jika terdapat konflik, selesaikan di panel **Resolusi Konflik Sinkronisasi** atau di halaman detail transaksi (`/transaksi/{id}`):
   - **Pertahankan Edit Manual**
   - **Ambil Nilai Terbaru ARKAS**
   - **Tinjau Manual**

---

## Generate PDF & Template Dokumen

1. Buka **Pengaturan** (`/pengaturan`) untuk mengatur identitas penanggung jawab (Kepala Sekolah & Bendahara), mengunggah **Kop Sekolah**, **Stempel Transparan (PNG)**, **Tanda Tangan Kepala Sekolah & Bendahara**, serta memilih ukuran kertas (`A4` / `F4`), margin, font, posisi kop/stempel/TTD, dan gaya nota default.
2. Kelola template di menu **Dokumen** (`/dokumen`):
   - Template utama terpisah: **BKP Belanja**, **BKP Honor**, dan **Nota Pembelian Default** (beserta template kustom seperti BAST atau varian Nota per penyedia).
   - Unduh starter `.docx`, edit layout/variabel di Microsoft Word / LibreOffice (`{{no_bukti}}`, `{{uraian}}`, `{{total_rp}}`, dst.), lalu impor kembali menjadi template dokumen.
3. Buka menu **Transaksi** (`/transaksi`), lengkapi data yang belum lengkap (atau klik dropdown ganti penyedia), lalu generate dokumen per transaksi maupun **Generate Semua / Unduh Masal (ZIP)**:
   - Unduh varian **BKP**, **Nota / Tanda Terima Honor**, **Paket PDF Gabungan (+ Foto)**, atau **ZIP Lengkap**.
   - Transaksi yang sudah digenerate menampilkan tombol **Detail** berwarna hijau untuk mengunduh ulang atau generate ulang.

---

## Backup

1. Buka menu **Backup & Restore** (`/backup`).
2. Klik **Buat Backup ZIP Sekarang**.
3. Aplikasi mengunci akses penulisan sementara, mengambil snapshot konsisten SQLite melalui `VACUUM INTO`, menyertakan seluruh foto transaksi, kop/stempel/tanda tangan lembaga & penyedia, template dokumen, dokumen hasil generate PDF/ZIP, serta snapshot konfigurasi, lalu menulis checksum SHA-256 ke `manifest.json`.
4. Unduh arsip `.zip` ke media penyimpanan eksternal Anda bila diperlukan.

---

## Restore

1. Buka menu **Backup & Restore** (`/backup`).
2. Unggah file backup `.zip` (atau pilih **Restore** pada daftar arsip lokal tersimpan).
3. Aplikasi memvalidasi integritas ZIP, memeriksa kecocokan seluruh checksum SHA-256 terhadap `manifest.json`, menjalankan `PRAGMA integrity_check`, dan memastikan tabel utama tersedia sebelum menampilkan **Pratinjau & Konfirmasi Restore**.
4. Jika backup tidak valid atau rusak, proses berhenti seketika dan **data aktif tidak diubah sama sekali**.
5. Saat Anda mengklik **Konfirmasi & Pulihkan Data**, aplikasi otomatis membuat backup kondisi aktif (`pre-restore-...zip`) terlebih dahulu, memulihkan database SQLite & folder storage, lalu memverifikasi ulang `PRAGMA integrity_check`.

---

## Troubleshooting

- **Gagal membaca file `.db` terenkripsi ARKAS**: Pastikan binary `sqlcipher` terinstal di sistem (mis. `brew install sqlcipher` pada macOS) dan dapat ditemukan di `PATH`, atau isi `ARKAS_SQLCIPHER_BIN=/path/to/sqlcipher` di `.env`.
- **Grafik Dashboard atau ikon tidak tampil**: Jalankan `npm run build` agar bundel Vite terbaru (ApexCharts & Lucide) tertulis ke `public/build/`.
- **Error upload ukuran file besar saat impor ARKAS / Backup**: Halaman Data ARKAS memakai chunked upload (`1 MB` per bagian). Untuk upload Livewire standar (`.zip` backup / foto), pastikan `upload_max_filesize` dan `post_max_size` di `php.ini` memadai.
- **Menjalankan seluruh test suite**:
  ```bash
  php artisan test
  ./vendor/bin/pint --test
  ```
