# Product Requirements Document (PRD)
## BKP & Nota Manager (ARKAS & Non-ARKAS)

**Versi Dokumen:** 2.0  
**Tanggal Pembaruan:** 8 Desember 2026  
**Nama Aplikasi:** `BKP & Nota Manager` (`config('app.name')`)  
**Bahasa & Zona Waktu:** Bahasa Indonesia (`id`), `Asia/Jakarta` (WIB)  
**Target Operasional:** 100% Lokal (Offline-First pada SQLite & Local Private Storage)

---

## 1. Latar Belakang & Tujuan Produk

Aplikasi ini dirancang sebagai sistem manajemen administrasi keuangan, pertanggungjawaban belanja, dan penerbitan dokumen resmi secara lokal untuk:
1. **Satuan Pendidikan Pengguna ARKAS:** Membaca file database lokal ARKAS (`arkas.db` / `.sqlite`, baik plaintext maupun terenkripsi SQLCipher) secara *read-only*, mengekstrak transaksi per nomor bukti, menjaga integritas edit manual saat sinkronisasi ulang, serta menghasilkan 6 laporan Buku Kas resmi identik dengan cetakan ARKAS dengan dukungan TTD dan Stempel digital.
2. **Lembaga Non-ARKAS & Dana Non-BOS:** Mendukung entitas selain sekolah (mis. Panitia Pembangunan / Revitalisasi DAK, Yayasan, Lembaga Masyarakat) melalui registrasi tanpa `arkas.db`, input transaksi manual, unduh & impor template Excel (`.xlsx`), pelabelan jabatan pimpinan & sumber dana yang dinamis, serta pengelolaan Buku Kas secara penuh.
3. **Transparansi Publik Terkendali:** Menyediakan portal web publik (`/{nama-sekolah}`) tanpa login yang **nonaktif secara default** dan dapat diaktifkan/dimatikan kapan saja oleh operator melalui menu **Lembaga**.

---

## 2. Arsitektur Teknis & Ketentuan Non-Fungsional

### 2.1 Stack Teknologi
- **Backend:** PHP `^8.2`, Laravel Framework `^12.0`, SQLite (`database/database.sqlite`).
- **Frontend:** Livewire `^3.5`, Tailwind CSS, Alpine.js, Vite `^7.3.8`, ApexCharts, Lucide Icons.
- **Document & Media Engine:**
  - `mpdf/mpdf ^8.3`: Rendering PDF (A4, F4/Folio `215×330 mm`, Letter; orientasi Portrait & Landscape campuran; watermark *Draft* & footer nomor halaman).
  - `phpoffice/phpword ^1.4`: Ekspor starter `.docx`, pembacaan variabel `${...}`, dan konversi/pengisian template Word kustom.
  - `intervention/image ^4.4` (GD driver): Normalisasi & transparansi aset PNG/JPG/WEBP untuk KOP, Logo, TTD, Stempel, dan kompresi foto dokumentasi.
  - `ext-zip` (`ZipArchive`) + `SimpleXMLElement`: Pembaca & pembuat arsip paket ZIP, backup aplikasi, serta parser/generator `.xlsx` OOXML murni tanpa ketergantungan jaringan eksternal.
- **Kualitas Kode & Pengujian:** Laravel Pint (`./vendor/bin/pint --test`) dan PHPUnit (`php artisan test`).

### 2.2 Aturan Keamanan, Privasi, & Isolasi Data
1. **Strict Per-Institution Lock:** Akun yang terikat pada `users.institution_id` (`InstitutionContext::restrictedInstitutionId()`) hanya boleh melihat, mengubah, mengunduh, atau mengekspor data milik lembaganya sendiri; percobaan akses lintas lembaga diblokir (`403` / `404`).
2. **Private Storage Access:** Seluruh file sensitif (aset TTD/stempel, foto dokumentasi, PDF hasil generate, arsip backup, file `.docx`) disimpan pada disk `local` (`storage/app/private`) dan dilayani lewat controller terotorisasi dengan validasi path-traversal (`str_contains($path, '..')`).
3. **Read-Only Source Import:** File sumber `arkas.db` tidak pernah dimodifikasi; dekripsi SQLCipher dilakukan di file sementara dalam `storage/app/private/arkas-tmp` lalu dibersihkan otomatis.
4. **Public Portal Safety Guard:** Endpoint portal publik `/{slug}/...` memverifikasi 3 lapis: `is_public_enabled === true`, kecocokan `public_slug`, dan `transaction->institution_id === $institution->id`, tanpa pernah menyentuh sesi `active_institution_id`. Dokumen transaksi yang belum pernah digenerate mengembalikan **404**.

---

## 3. Struktur Basis Data & Model Data

Total **26 migrasi** (`0001_01_01_000000` s.d. `2026_12_08_000023`) mengelola **14 model Eloquent** (didukung trait `BelongsToInstitution`):

| Model / Tabel | Fungsi & Kolom Kunci |
|---|---|
| `Institution` (`institutions`) | Identitas lembaga (`name`, `npsn` nullable/unique, `address`, `phone`, `email`, `education_level`), mode kerja (`management_mode`: `arkas` \| `manual`), `institution_category`, `leader_title` (default `Kepala Sekolah`), penanggung jawab (`principal_name`, `principal_nip`, `treasurer_name`, `treasurer_nip`), dan pengaturan portal publik (`is_public_enabled` default `false`, `public_slug` unique). |
| `User` (`users`) | Akun login terikat `institution_id`, mendukung verifikasi dual-password melalui `User::verifyPassword()`: hash MD5 tabel `pengguna` ARKAS (`arkas_password_md5`, `arkas_pengguna_id`) maupun `bcrypt` standar (`password`) untuk pengguna Non-ARKAS. |
| `InstitutionSetting` (`institution_settings`) | Path aset (`logo_path`, `letterhead_path`, `stamp_path`, `signature_path`, `treasurer_signature_path`), ukuran/orientasi kertas default, serta JSON `document_settings` (margin, font, ukuran font, gaya KOP/stempel/TTD/nota, opsi tampil NIP/stempel/TTD/stempel toko). |
| `ImportBatch` (`import_batches`) | Catatan riwayat unggahan `arkas.db` maupun `.xlsx` (`original_filename`, `source_hash`, `academic_year`, ringkasan jumlah baru/diperbarui/dilewati/konflik/hilang, `sync_summary`, `status`). |
| `Penyedia` (`penyedia`) | Master mitra/penerima terisolasi per lembaga: `tipe` (`toko` \| `perorangan`), `nama`, `deskripsi`, `owner`, `hp`, `address`, `npwp`, `rekening_bank`, `stempel`, dan relasi opsional `nota_template_id`. |
| `Transaction` (`transactions`) | Header transaksi per Nomor Bukti (`academic_year`, `source_transaction_id` nullable, `source_note_id`, `source_snapshot`, `transaction_date`, `receipt_number`, `receipt_prefix`, `receipt_num` untuk *natural sort*, `no_nota`, `description`, `amount`, `penyedia_id`, `butuh_review_penyedia`, `manual_data`, `status`, `sync_status`, `sync_conflict_data`). |
| `TransactionItem` (`transaction_items`) | Rincian item barang/jasa per transaksi (`source_item_id`, `item_name`, `quantity`, `unit`, `unit_price`, `subtotal`, `sort_order`). |
| `TransactionAttachment` (`transaction_attachments`) | Galeri foto dokumentasi per transaksi (`file_path`, `file_type`, `original_filename`, `description`, `sort_order`). |
| `DocumentTemplate` (`document_templates`) | Template per lembaga: built-in & kustom (`bkp`, `bkp_honor`, `nota`, `honor`, `bast`, `surat_pesanan`, `surat_penawaran`, `paket`, `custom`), `source_format` (`html` \| `docx`), `field_schema`, `docx_path`, `scanned_variables`, `configuration`, `is_built_in`, `is_default`. |
| `DocumentGeneration` (`document_generations`) | Riwayat PDF yang telah digenerate (`document_type`, `package_variant`, `doc_number`, `nota_style`, `file_path`, `metadata` termasuk `included_sections` & `included_complementary`, `generated_at`). |
| `TransactionDocumentAttachment` (`transaction_document_attachments`) | Dokumen lampiran kustom yang dibuat khusus pada transaksi tertentu (`template_id`, `title`, `field_values`, `file_path`). |
| `TransactionAudit` (`transaction_audits`) | Jejak audit perubahan transaksi (`user_id`, `action`, `old_values`, `new_values`). |
| `ArkasBudget` (`arkas_budgets`) | Data sumber dana & pagu per tahun (`source_anggaran_id`, `tahun_anggaran`, `id_ref_sumber_dana`, `sumber_dana_kode`, `sumber_dana_name`, `pagu_jumlah`, `is_approve`, `is_aktif`, `is_revisi`, `principal_*`, `treasurer_*`, `wilayah_*`, `aktivasi_periods` JSON status buka/tutup per bulan). |
| `ArkasLedgerEntry` (`arkas_ledger_entries`) | Entri buku kas terperinci (`tahun_anggaran`, `bulan` 1–12, `id_ref_bku`, `kode_bku`, `tanggal_transaksi`, `kode_kegiatan`, `nama_kegiatan`, `snp_kode`, `snp_nama`, `sub_program_kode`, `sub_program_nama`, `kode_rekening`, `nama_rekening`, `no_bukti`, `uraian`, `saldo`, flag pajak `is_ppn`/`is_pph_21`/`is_pph_22`/`is_pph_23`/`is_pph_4`/`is_sspd`, `source_kas_umum_id`, `source_create_date`). |

---

## 4. Navigasi, Tata Letak, & Hak Akses

### 4.1 Tata Letak Utama (`resources/views/components/layouts/app.blade.php`)
- **Sidebar Dapat Ditutup & Dibuka Kembali:** Mendukung toggle drawer pada layar mobile (`sidebarOpen`) serta collapse lebar penuh pada desktop (`sidebarCollapsed` tersimpan pada `localStorage`) melalui tombol di header sidebar maupun topbar.
- **Pengalih Lembaga (`InstitutionSwitcher`):** Menampilkan lembaga aktif pada header/sidebar; terkunci otomatis ke 1 lembaga apabila user memiliki `users.institution_id` (`isInstitutionLocked = true`), dan hanya dapat berpindah lembaga apabila akun tidak terikat 1 lembaga.
- **Urutan Menu Sidebar (Wajib Sesuai Urutan):**
  1. `Dashboard` (`dashboard`)
  2. `Lembaga` (`lembaga.index`, sekaligus mencakup tab Data ARKAS / Impor Excel; route `arkas.index` diarahkan ke `/lembaga?tab=arkas`)
  3. `Penyedia` (`master-data.index`)
  4. `Transaksi` (`transaksi.index`)
  5. `Buku Kas` (`buku-kas.index`)
  6. `Dokumen` (`dokumen.index`)
  7. `Pengaturan` (`pengaturan.index`)
  8. `Backup & Restore` (`backup.index`)

---

## 5. Spesifikasi Fungsional Rinci (FR)

### FR-1: Autentikasi & Registrasi Dual-Mode (`/login`, `/register`)
1. **Registrasi Mode ARKAS (`registrationMode = 'arkas'`):**
   - Unggah chunked file `arkas.db` / `.sqlite` hingga 150 MB (dekripsi otomatis jika terenkripsi SQLCipher).
   - Validasi tabel wajib ARKAS (`mst_sekolah`, `anggaran`, `kas_umum`, `pengguna`, dst.).
   - Mendeteksi apabila lembaga (`NPSN` / nama) atau akun sudah terdaftar, termasuk mekanisme aktivasi akun apabila lembaga sudah ada sebelumnya tanpa akun user.
   - Dalam 1 transaksi database otomatis membuat: Lembaga (`management_mode = 'arkas'`), Akun User (dari tabel `pengguna`), Transaksi Belanja (`transactions` & `transaction_items`), Penyedia Toko otomatis, 8 Template Dokumen Bawaan (7 satuan + 1 `paket`), dan seluruh data **Buku Kas** (`arkas_budgets` & `arkas_ledger_entries` seluruh tahun anggaran).
2. **Registrasi Mode Non-ARKAS (`registrationMode = 'manual'`):**
   - Diperuntukkan bagi lembaga non-sekolah atau pengelola dana non-BOS (mis. DAK Fisik, Bantuan Revitalisasi, Yayasan, Komite).
   - Mengisi identitas lembaga (`name`, `institution_category`, `leader_title` dinamis seperti *Ketua Panitia*, `npsn` opsional, alamat, pimpinan & bendahara), sumber dana & pagu awal (`ArkasBudget`), serta akun operator (`email` + `password` di-hash `bcrypt`).
3. **Login (`/login`):**
   - Menggunakan 1 form login untuk kedua mode (`ArkasAuthService::attemptLogin`), memvalidasi kecocokan password via MD5 ARKAS atau `Hash::check`, lalu mengikat sesi `InstitutionContext` ke lembaga milik user.

### FR-2: Dashboard (`/`)
- Menampilkan **8 kartu metrik** aktual sesuai lembaga aktif dan filter Tahun/Bulan: Total Transaksi, Total Nominal Transaksi, Total Dokumen Digenerate, Total Penyedia (Toko & Perorangan), Transaksi Siap Generate, Transaksi Belum Lengkap, Konflik Sinkronisasi, dan Hilang dari Sumber.
- **3 Grafik ApexCharts:** Grafik Transaksi Bulanan (Bar), Nilai Belanja per Bulan (Area), Distribusi Status Kelengkapan (Donut), serta Top Penyedia/Toko berdasarkan nilai belanja.
- **Tabel Transaksi Terbaru** & **Feed Aktivitas Terbaru** (`import`, `audit`, `generation`).

### FR-3: Kelola Lembaga, Sinkronisasi ARKAS / Impor Excel, & Publikasi (`/lembaga`)
Memiliki 2 tab utama pada `Institutions\Index`:
1. **Tab 1 — Profil & Konfigurasi Lembaga:**
   - **Kartu Pengaturan Publikasi Transparansi Publik:** Toggle Aktifkan / Matikan halaman publik (`is_public_enabled`, default nonaktif), input `public_slug` (`/{nama-sekolah}`) dengan validasi unik & anti-bentrok (`Institution::RESERVED_PUBLIC_SLUGS`), tombol Salin Link, dan Buka Halaman Publik.
   - **Profil & Daftar Lembaga:** Edit profil termasuk `institution_category` dan `leader_title` dinamis, pengaturan dokumen cepat (kertas, orientasi, kota, tampil NIP/stempel), serta proteksi penghapusan apabila masih memiliki transaksi atau riwayat impor.
2. **Tab 2 — Sumber Data Lembaga:**
   - **Untuk Mode ARKAS (`Arkas\ImportIndex`):** Unggah chunked `arkas.db`, perbandingan diff *dry-run* terhadap data lokal (*Baru*, *Berubah tanpa edit manual*, *Konflik karena sudah diedit manual*, *Hilang di sumber*), resolusi konflik per item (*Pertahankan Edit Manual* vs *Ambil Nilai Terbaru ARKAS*), sinkronisasi ulang tanpa menimpa pekerjaan manual, serta pembaruan otomatis data `Buku Kas`.
   - **Untuk Mode Non-ARKAS (`Manual\ExcelImport`):**
     - **Download Template Excel (`.xlsx`):** Menghasilkan workbook 2 sheet (`Transaksi` dengan 12 kolom standar + 3 contoh baris tunggal & multi-item; sheet `Panduan`). Route `manual.excel.template`.
     - **Unggah & Pratinjau `.xlsx`:** Parsing XML spreadsheet + konversi serial tanggal Excel, pengelompokan otomatis baris dengan `tanggal + no_bukti` sama menjadi 1 transaksi multi-item, deteksi duplikat (`no_bukti + tanggal + nominal`), auto-create `Penyedia` (`toko`/`perorangan`) & `ArkasBudget`, serta pencatatan langsung ke `transactions` dan `arkas_ledger_entries`.

### FR-4: Penyedia (`/master-data`, label menu `Penyedia`)
- Pengelolaan terpadu penyedia bertipe **Toko** maupun **Perorangan** (penerima honor/tukang/narasumber).
- Penyedia Toko mendukung upload **Stempel Toko** PNG transparan dan penugasan **Template Nota Khusus** per toko (`nota_template_id`).
- Pencarian, filter tipe, proteksi penghapusan jika penyedia terhubung ke transaksi, dan ringkasan riwayat transaksi terkait.

### FR-5: Transaksi & Pengelolaan Dokumen Transaksi (`/transaksi`, `/transaksi/{transaction}`)
1. **Daftar Transaksi (`Transactions\Index`):**
   - Header per No. Bukti dengan *natural sort* (`BPU1`, `BPU2`, ..., `BPU10`), filter Tahun, Rentang Tanggal, Penyedia, Tipe (`Toko`/`Perorangan`), *Perlu Review Penyedia*, ukuran halaman (10/25/50/Semua).
   - **Quick-Assign Penyedia (`x-ui.penyedia-picker`):** Secara default menampilkan **Toko**, dengan toggle untuk menampilkan **Perorangan**.
   - **Khusus Mode Non-ARKAS (`management_mode === 'manual'`):** Tersedia tombol **Tambah Transaksi Manual** (tanggal, no. bukti otomatis/manual, sumber dana, metode bayar Tunai `BPU` / Non-Tunai `BNU`, klasifikasi Belanja Operasi / Modal, penyedia opsional, dan rincian item dinamis) serta **Impor Excel**. Fitur input manual ini disembunyikan dan diblokir (`403`) pada lembaga mode ARKAS.
2. **Detail & Editor Transaksi (`Transactions\Show`):**
   - Evaluasi kelengkapan real-time (`TransactionStatusService`: `imported`, `no_nota`, `ready`, `generated`, dst.).
   - Edit aman BKP, Nota, dan Rincian Barang tanpa merusak `source_snapshot` ARKAS; tersedia tombol **Reset ke Data Asli ARKAS** (satuan atau massal) dan jejak audit lengkap. Pada transaksi manual Non-ARKAS tersedia **Hapus Transaksi** yang ikut membersihkan baris ledger terkait.
   - **Galeri Foto Dokumentasi (`TransactionAttachmentService`):** Multi-upload JPG/PNG/WEBP, resize otomatis, urutan (`sort_order`), keterangan foto, pratinjau, dan hapus.
   - **Lampiran Dokumen Kustom (`TransactionDocumentAttachment`):** Mengisi form dinamis dari template kustom di menu Dokumen dan menempelkannya ke transaksi (ikut tergabung dalam Paket PDF).
3. **Generate Dokumen, Checklist Pelengkap, & Batch Generate:**
   - Pemisahan cabang otomatis: Penyedia **Toko** memakai `BKP Belanja + Nota`; Penyedia **Perorangan** memakai `BKP Honor + Tanda Terima Honor`.
   - **Checklist Dokumen Pelengkap (Opsional pada transaksi Toko):** Operator dapat menceklis **BAST (Serah Terima)**, **Surat Pesanan**, dan/atau **Surat Penawaran**. Hanya dokumen yang diceklis saat generate yang masuk ke `document_generations.metadata['included_complementary']` dan ikut terrender ke PDF paket.
   - **Unduh Satuan & Massal (`Generate Semua`):** Mendukung pratinjau HTML langsung, unduhan PDF varian (`bkp`, `nota`, `bast`, `surat_pesanan`, `surat_penawaran`, `paket`), ekspor `.docx` jika tersedia template Word, `ZIP (PDF + Foto)`, serta **Batch Generate** (`TransactionBatchDocumentService`) ke PDF gabungan atau arsip ZIP (*per transaksi* / *per jenis dokumen*).

### FR-6: Buku Kas ARKAS & Non-ARKAS (`/buku-kas`)
1. **6 Dokumen Utama Resmi:**
   - **Buku Kas Umum (`bku`):** Landscape 8 kolom (`Tanggal | Kode Kegiatan | Kode Rekening | No. Bukti | Uraian | Penerimaan | Pengeluaran | Saldo`), *Penutupan Kas* (`Saldo Bank + Saldo Kas Tunai + Saldo Pajak Belum Disetor`), footer halaman (`Halaman X dari Y`), dan watermark *Draft* otomatis mengikuti status tutup bulan.
   - **Buku Kas Pembantu Bank (`bku-bank`):** Mutasi penerimaan & pengeluaran rekening bank (`Terima Dana BOS/Bantuan`, `Tarik Tunai`, `Setor Tunai`, `Bunga Bank`, `Pajak Bunga`, `Pengembalian`, `Belanja Non-Tunai`).
   - **Buku Kas Pembantu Tunai (`bku-tunai`):** Mutasi saldo tunai, pergeseran uang dari bank, setor tunai, dan belanja tunai (`BPU`).
   - **Buku Pembantu Pajak (`bku-pajak`):** Kolom Debit (`PPN`, `PPh 21`, `PPh 22` bila ada, `PPh 23`, `PPh 4`, `SSPD`), Kredit/Setor, dan Saldo Pajak.
   - **Surat Pernyataan Tanggung Jawab Mutlak (`sptjm`):** Portrait; Saldo Awal, Penerimaan Tahap I/II/Lainnya, Pengeluaran terbagi **Belanja Operasi (`5.1.*`)** vs **Belanja Modal (`5.2.*`)**, dan Sisa Kas Tunai & Bank, dengan nama sumber dana dan jabatan pimpinan dinamis.
   - **Rekapitulasi Realisasi Penggunaan Dana (`rpd-k7`):** Landscape matriks 8 Standar Nasional Pendidikan / Kegiatan × 12 Sub-Program + ringkasan saldo awal/penerimaan/penggunaan/saldo akhir.
2. **Opsi Cetak, TTD, & Aturan Stempel:**
   - Filter **Tahun Anggaran**, **Sumber Dana**, **Periode** (*Bulanan / Tahap I–II / Semester I–II / Tahunan*), **Kertas (`A4` / `F4`)**, mode **Watermark Draft** (*Otomatis / Selalu / Tanpa Draft*), **Tanggal TTD Opsional**, pratinjau interaktif, unduh PDF satuan, Paket Gabungan PDF (campuran Landscape + Portrait SPTJM), maupun arsip ZIP berisi 6 PDF.
   - Toggle TTD Pimpinan, TTD Bendahara, dan Cap Lembaga: **Stempel/Cap hanya dibubuhkan pada area tanda tangan Pimpinan / Kepala Sekolah** dan tidak pernah pada area Bendahara.
3. **Panel Kelola Kas Manual (Khusus Mode Non-ARKAS):**
   - Input & update **Sumber Dana / Pagu**, pencatatan mutasi kas non-belanja (*Terima Dana/Termin*, *Tarik Tunai*, *Setor Tunai*, *Saldo Awal Bank/Tunai*, *Pungut/Setor Pajak PPN/PPh/SSPD*, *Bunga Bank/Pajak Bunga*), hapus mutasi kas, serta toggle **Final / Draft** per bulan.

### FR-7: Manajer Template & Riwayat Dokumen (`/dokumen`)
- **Bagian Template Dokumen Utama (8 Built-in: 7 Satuan + 1 Paket):** `BKP Belanja` (`bkp`), `BKP Honor` (`bkp_honor`), `Nota` (`nota`), `Tanda Terima Honor` (`honor`), `BAST` (`bast`), `Surat Pesanan` (`surat_pesanan`), `Surat Penawaran` (`surat_penawaran`), dan `Paket Lengkap` (`paket`), ditambah template `Kustom` (`custom`) / Word.
- **Ekspor/Impor Template Word (`.docx`):** Unduh starter `.docx`, unduh ulang `.docx`, impor hasil edit Word dengan pemindaian variabel otomatis (`DocxTemplateService`), dan kamus variabel siap pakai.
- **Manajemen Template Nota Khusus Penyedia:** Duplikasi varian nota dan penugasan ke penyedia toko spesifik.
- **Riwayat Dokumen (`DocumentGeneration`):** Tabel histori *read-only* hasil generate PDF transaksi beserta aksi unduh ulang.

### FR-8: Pengaturan Dokumen & Aset Lembaga (`/pengaturan`)
- Pengelolaan identitas penanggung jawab & unggah aset gambar (konversi otomatis ke PNG transparan untuk TTD & stempel): Logo Sekolah/Lembaga, KOP Surat, Stempel/Cap Lembaga, TTD Pimpinan, dan TTD Bendahara.
- Pengaturan tata letak PDF (nilai default: kertas `A4`, orientasi `portrait`, margin `15 mm` di ke-4 sisi, font `dejavusans` ukuran `10 pt`, `letterhead_mode = auto`, `kop_position = center`, `stamp_position = left`, `signature_position = split`, `nota_style = kop_toko`, `photo_orientation = portrait`, `show_nip = true`, `show_signatures = true`, `show_store_stamp = true`, `show_stamp = false`, kota, dan teks persetujuan kuitansi honor/belanja).
- Tab Pratinjau dokumen langsung.

### FR-9: Backup & Restore (`/backup`)
- Membuat snapshot arsip `.zip` penuh (berisi database SQLite, aset privat lembaga, foto transaksi, lampiran PDF, template Word, dan manifest metadata terverifikasi) dengan daftar file backup lokal & unduh/hapus aman.
- **Restore Aman dengan Pratinjau:** Memvalidasi struktur `.zip` & keutuhan tabel SQLite sebelum mengeksekusi restore, serta **otomatis membuat pre-restore safety backup** sebelum menimpa database dan file aktif (`BackupService`).

### FR-10: Portal Transparansi Publik (`/{slug}` Tanpa Login)
- **Aktivasi Terkendali:** Nonaktif secara default; baru aktif saat dinyalakan di menu **Lembaga**. Mengembalikan **404** jika nonaktif atau slug tidak ditemukan.
- **Tampilan 1 Halaman dengan 5 Tab & Filter Global (Tahun Anggaran & Bulan):**
  1. **Tab Ringkasan:** Data sekolah/lembaga (menggunakan `leader_title` dinamis), Sumber Dana & Pagu Anggaran, total transaksi & nominal belanja, serta 2 grafik ApexCharts (*Grafik Transaksi Bulanan* & *Nilai Belanja per Bulan*).
  2. **Tab BKU:** Daftar seluruh transaksi ber-pagination (15 baris/halaman) dengan pencarian **tanpa kolom Status**, dilengkapi tombol **Detail** yang membuka modal rincian item belanja serta **dokumen yang benar-benar sudah digenerate** (BKP/BKP Honor, Nota/Honor, BAST/Surat Pesanan/Surat Penawaran hanya jika diceklis & digenerate, Paket PDF, Lampiran Kustom, dan Galeri Foto — lengkap dengan TTD & Cap).
  3. **Tab Buku Bank:** Ringkasan web saldo & tabel mutasi bank.
  4. **Tab Buku Tunai:** Ringkasan web saldo & tabel mutasi kas tunai.
  5. **Tab Buku Pajak:** Ringkasan web pungutan/setoran/sisa pajak & tabel rincian jenis pajak.

---

## 6. Peta Route Utama (`routes/web.php`)

| Kategori | Method & URI | Nama Route | Tujuan / Akses |
|---|---|---|---|
| Guest | `GET /login` | `login` | Halaman masuk (ARKAS & Non-ARKAS) |
| Guest | `GET /register` | `register` | Halaman registrasi dual-mode |
| Guest | `POST /register/upload-chunk` | `register.upload-chunk` | Upload chunked `arkas.db` saat registrasi |
| Auth | `POST /logout` | `logout` | Keluar sesi |
| Auth | `GET /` | `dashboard` | Dashboard analitik lembaga aktif |
| Auth | `GET /lembaga` | `lembaga.index` | Profil, Publikasi, & Tab Data ARKAS/Excel |
| Auth | `GET /data-arkas` | `arkas.index` | Redirect ke `/lembaga?tab=arkas` |
| Auth | `POST /data-arkas/upload-chunk` | `arkas.upload-chunk` | Upload chunked `arkas.db` sinkronisasi |
| Auth | `GET /manual/template-excel` | `manual.excel.template` | Unduh template `.xlsx` Non-ARKAS |
| Auth | `GET /transaksi` | `transaksi.index` | Daftar, tambah manual, & batch generate |
| Auth | `GET /transaksi/{transaction}` | `transaksi.show` | Detail, edit, item, foto, lampiran, generate |
| Auth | `GET /transaksi/batch/{token}/download` | `transaksi.batch.download` | Unduh hasil batch PDF/ZIP |
| Auth | `GET /transaksi/{transaction}/dokumen/{generation}/download` | `transaksi.documents.download` | Unduh PDF/ZIP transaksi |
| Auth | `GET /transaksi/{transaction}/download-docx` | `transaksi.documents.download-docx` | Unduh DOCX transaksi |
| Auth | `GET /transaksi/{transaction}/lampiran/{attachment}` | `transaksi.attachments.show` | Streaming foto dokumentasi privat |
| Auth | `GET /transaksi/{transaction}/lampiran-dokumen/{attachment}` | `transaksi.document-attachments.show` | Unduh/baca PDF lampiran kustom |
| Auth | `GET /master-data` | `master-data.index` | Menu Penyedia (Toko & Perorangan) |
| Auth | `GET /master-data/penyedia/{penyedia}/stempel` | `master-data.penyedia.stamp` | Streaming stempel toko privat |
| Auth | `GET /buku-kas` | `buku-kas.index` | Menu Buku Kas & input kas manual |
| Auth | `GET /buku-kas/download` | `buku-kas.download` | Unduh/cetak PDF & ZIP 6 laporan ARKAS |
| Auth | `GET /dokumen` | `dokumen.index` | Manajer Template & Riwayat Dokumen |
| Auth | `GET /dokumen/starter-docx/{type}` | `dokumen.starter-docx` | Unduh starter `.docx` |
| Auth | `GET /dokumen/templates/{template}/download-docx` | `dokumen.templates.download-docx` | Ekspor template `.docx` tersimpan |
| Auth | `GET /pengaturan` | `pengaturan.index` | Pengaturan aset & tata letak dokumen |
| Auth | `GET /pengaturan/assets/{institution}/{type}` | `pengaturan.assets.show` | Streaming aset gambar lembaga |
| Auth | `GET /backup` | `backup.index` | Backup & Restore ZIP lokal |
| Auth | `GET /backup/{filename}/download` | `backup.download` | Unduh file arsip backup `.zip` |
| Publik | `GET /{slug}` | `publikasi.show` | Portal Transparansi Publik 5 tab (jika aktif) |
| Publik | `GET /{slug}/logo` | `publikasi.logo` | Logo publik lembaga (jika aktif) |
| Publik | `GET /{slug}/transaksi/{transaction}/dokumen/{variant}` | `publikasi.transaction.document` | Pratinjau/unduh PDF ter-generate (jika aktif) |
| Publik | `GET /{slug}/transaksi/{transaction}/foto/{attachment}` | `publikasi.transaction.photo` | Foto transaksi publik (jika aktif) |
| Publik | `GET /{slug}/transaksi/{transaction}/lampiran/{attachment}` | `publikasi.transaction.custom-attachment` | Lampiran PDF kustom publik (jika aktif) |

---

## 7. Standar Verifikasi & Pengujian

Setiap perubahan pada aplikasi wajib lolos seluruh rangkaian pengujian otomatis berikut:
- `php artisan test` — Mencakup Unit Tests (`ExampleTest`, `FormatTest`) serta Feature Tests (`ArkasImportTest`, `ArkasSyncTest`, `AuthTest`, `BackupRestoreTest`, `BukuKasTest`, `DashboardTest`, `DocumentGeneratorTest`, `DocumentWorkflowRevisionTest`, `ExampleTest`, `FoundationTest`, `MultiInstitutionTest`, `NonArkasModeTest`, `PublicTransparencyTest`, `SecurityAndIsolationTest`, `TransactionManagementTest`) — total **70 test cases (933 assertions)** berstatus **PASS** tanpa *skipped*.
- `./vendor/bin/pint --test` — Standar formatting kode PSR-12 / Laravel Pint lolos tanpa temuan.
- `npm run build` — Kompilasi aset Tailwind CSS & Vite JS berhasil tanpa error.
- `php artisan migrate:status` — Seluruh 26 migrasi berstatus `Ran`.
