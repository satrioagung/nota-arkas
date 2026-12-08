<?php

namespace Tests\Feature;

use App\Livewire\BukuKas\Index as BukuKasIndex;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\User;
use App\Services\Arkas\ArkasLedgerSyncService;
use App\Services\Arkas\ArkasReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PDO;
use Tests\TestCase;
use ZipArchive;

class BukuKasTest extends TestCase
{
    use RefreshDatabase;

    private function createDummyPng(string $relativePath): void
    {
        $img = imagecreatetruecolor(80, 40);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        $bg = imagecolorallocatealpha($img, 0, 0, 0, 127);
        imagefilledrectangle($img, 0, 0, 79, 39, $bg);
        $ink = imagecolorallocate($img, 30, 64, 175);
        imageline($img, 5, 20, 75, 20, $ink);
        ob_start();
        imagepng($img);
        $png = ob_get_clean();
        imagedestroy($img);

        Storage::disk('local')->put($relativePath, (string) $png);
    }

    /**
     * Buat database SQLite ARKAS sintetis lengkap untuk menguji 6 jenis laporan Buku Kas.
     */
    private function createSyntheticLedgerDb(): string
    {
        $path = storage_path('app/private/arkas-tmp/test-buku-kas-'.uniqid().'.sqlite');
        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        $pdo = new PDO('sqlite:'.$path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $pdo->exec(<<<'SQL'
            CREATE TABLE mst_wilayah (
                kode_wilayah TEXT PRIMARY KEY,
                mst_kode_wilayah TEXT,
                negara_id TEXT,
                id_level_wilayah INTEGER,
                nama TEXT
            );
            CREATE TABLE mst_sekolah (
                sekolah_id TEXT PRIMARY KEY,
                nama TEXT,
                npsn TEXT,
                alamat TEXT,
                telepon TEXT,
                bentuk_pendidikan_id INTEGER,
                kepsek TEXT,
                nip_kepsek TEXT,
                kode_wilayah TEXT,
                soft_delete INTEGER DEFAULT 0
            );
            CREATE TABLE sekolah_penjab (
                id_penjab TEXT PRIMARY KEY,
                sekolah_id TEXT,
                tahun INTEGER,
                ks TEXT,
                nip_ks TEXT,
                bendahara TEXT,
                nip_bendahara TEXT,
                soft_delete INTEGER DEFAULT 0
            );
            CREATE TABLE ref_sumber_dana (
                id_ref_sumber_dana INTEGER PRIMARY KEY,
                kode TEXT,
                nama_sumber_dana TEXT
            );
            CREATE TABLE ref_bku (
                id_ref_bku INTEGER PRIMARY KEY,
                kode_bku TEXT,
                bku TEXT
            );
            CREATE TABLE ref_kode (
                id_ref_kode TEXT PRIMARY KEY,
                id_kode TEXT,
                uraian_kode TEXT,
                id_level_kode INTEGER,
                bentuk_pendidikan_id INTEGER,
                tahun INTEGER,
                sumber_dana_id INTEGER
            );
            CREATE TABLE ref_rekening (
                kode_rekening TEXT,
                rekening TEXT,
                tahun INTEGER
            );
            CREATE TABLE anggaran (
                id_anggaran TEXT PRIMARY KEY,
                sekolah_id TEXT,
                tahun_anggaran INTEGER,
                id_ref_sumber_dana INTEGER,
                jumlah NUMERIC,
                is_approve INTEGER DEFAULT 1,
                is_aktif INTEGER DEFAULT 1,
                is_revisi INTEGER DEFAULT 0,
                soft_delete INTEGER DEFAULT 0
            );
            CREATE TABLE aktivasi_bku (
                id_anggaran TEXT,
                id_periode INTEGER,
                tanggal_aktivasi TEXT,
                tanggal_finish TEXT,
                saldo_awal_bank NUMERIC DEFAULT 0,
                saldo_awal_tunai NUMERIC DEFAULT 0,
                saldo_akhir_bank NUMERIC DEFAULT 0,
                saldo_akhir_tunai NUMERIC DEFAULT 0,
                status_pengiriman INTEGER DEFAULT 0,
                soft_delete INTEGER DEFAULT 0
            );
            CREATE TABLE rapbs (
                id_rapbs TEXT PRIMARY KEY,
                id_anggaran TEXT,
                id_ref_kode TEXT,
                uraian TEXT,
                satuan TEXT,
                harga_satuan NUMERIC,
                jumlah NUMERIC,
                soft_delete INTEGER DEFAULT 0
            );
            CREATE TABLE rapbs_periode (
                id_rapbs_periode TEXT PRIMARY KEY,
                id_rapbs TEXT,
                id_periode INTEGER,
                volume NUMERIC,
                satuan TEXT,
                harga_satuan NUMERIC,
                jumlah NUMERIC,
                soft_delete INTEGER DEFAULT 0
            );
            CREATE TABLE kas_umum (
                id_kas_umum TEXT PRIMARY KEY,
                id_kas_nota TEXT,
                id_rapbs_periode TEXT,
                kode_rekening TEXT,
                id_ref_bku INTEGER,
                id_anggaran TEXT,
                parent_id_kas_umum TEXT,
                tanggal_transaksi TEXT,
                no_bukti TEXT,
                uraian TEXT,
                uraian_pajak TEXT,
                saldo NUMERIC,
                volume NUMERIC DEFAULT 1,
                is_ppn NUMERIC DEFAULT 0,
                is_pph_21 NUMERIC DEFAULT 0,
                is_pph_22 NUMERIC DEFAULT 0,
                is_pph_23 NUMERIC DEFAULT 0,
                is_pph_4 NUMERIC DEFAULT 0,
                is_sspd NUMERIC DEFAULT 0,
                status_bku INTEGER DEFAULT 1,
                create_date TEXT,
                soft_delete INTEGER DEFAULT 0
            );
            CREATE TABLE kas_umum_nota (
                id_kas_nota TEXT PRIMARY KEY,
                no_bukti TEXT,
                tanggal_nota TEXT,
                no_nota TEXT,
                nama_toko TEXT,
                alamat_toko TEXT,
                no_telp TEXT,
                is_badan_usaha INTEGER DEFAULT 0,
                npwp TEXT,
                total NUMERIC,
                kode_rekening TEXT,
                id_ref_kode TEXT,
                has_ppn INTEGER DEFAULT 0,
                has_pph_22 INTEGER DEFAULT 0,
                alasan_pecah_nota TEXT,
                is_beli_di_siplah INTEGER DEFAULT 0,
                details TEXT,
                soft_delete INTEGER DEFAULT 0
            );
        SQL);

        $pdo->exec(<<<'SQL'
            INSERT INTO mst_wilayah VALUES ('120000', '000000', 'ID', 1, 'Prov. Lampung');
            INSERT INTO mst_wilayah VALUES ('120200', '120000', 'ID', 2, 'Kab. Lampung Tengah');
            INSERT INTO mst_wilayah VALUES ('120217', '120200', 'ID', 3, 'Kec. Bandar Mataram');

            INSERT INTO mst_sekolah VALUES ('SEK-1', 'TK BINTANG SEMBILAN', '69985036', 'Jl. Pendidikan No. 1', '08123', 1, 'Siti Aminah, S.Pd', '197501012005012001', '120217', 0);
            INSERT INTO sekolah_penjab VALUES ('PJ-1', 'SEK-1', 2026, 'Siti Aminah, S.Pd', '197501012005012001', 'Dewi Lestari', '198002022010012002', 0);

            INSERT INTO ref_sumber_dana VALUES (1, '3.01', 'BOS Reguler');
            INSERT INTO ref_bku VALUES
                (2, 'BBU', 'Terima Dana BOS'),
                (3, 'BBU', 'Tarik Tunai'),
                (4, 'BPU', 'Kas Keluar'),
                (8, 'SAB', 'Saldo Awal Bank'),
                (9, 'SAT', 'Saldo Awal Tunai'),
                (10, 'PBT', 'Pajak Belanja Terima'),
                (11, 'PBS', 'Pajak Belanja Setor'),
                (12, 'PBS', 'Pergeseran Uang di Bank');

            INSERT INTO ref_kode VALUES
                ('K-L1-03', '03.', 'Standar Proses', 1, 1, 2026, 1),
                ('K-L1-05', '05.', 'Standar Sarana dan Prasarana', 1, 1, 2026, 1),
                ('K-L2-0303', '03.03.', 'Kegiatan Pembelajaran & Ekstrakurikuler', 2, 1, 2026, 1),
                ('K-L2-0502', '05.02.', 'Pengembangan Perpustakaan', 2, 1, 2026, 1),
                ('K-L3-1', '03.03.22.', 'Penyelenggaraan Pembelajaran', 3, 1, 2026, 1),
                ('K-L3-2', '05.02.03.', 'Pengadaan Buku', 3, 1, 2026, 1);

            INSERT INTO anggaran VALUES ('ANG-2026', 'SEK-1', 2026, 1, 22800000, 1, 1, 100, 0);

            -- Bulan 1-8 selesai (non-Draft), Bulan 9 masih aktif/terbuka (Draft)
            INSERT INTO aktivasi_bku VALUES
                ('ANG-2026', 81, '2026-01-01', '2026-01-31', 0, 0, 11400000, 0, 2, 0),
                ('ANG-2026', 86, '2026-06-01', '2026-06-30', 0, 0, 0, 0, 2, 0),
                ('ANG-2026', 88, '2026-08-01', '2026-08-31', 0, 0, 0, 4292000, 2, 0),
                ('ANG-2026', 89, '2026-09-01', NULL, 0, 4292000, 0, 4292000, 0, 0);

            INSERT INTO rapbs VALUES
                ('RAP-1', 'ANG-2026', 'K-L3-1', 'ATK Pembelajaran', 'Paket', 9000000, 9000000, 0),
                ('RAP-2', 'ANG-2026', 'K-L3-2', 'Buku Pelajaran', 'Paket', 2400000, 2400000, 0);
            INSERT INTO rapbs_periode VALUES
                ('RP-1', 'RAP-1', 83, 1, 'Paket', 9000000, 9000000, 0),
                ('RP-2', 'RAP-2', 88, 1, 'Paket', 2400000, 2400000, 0);

            -- Semester I (Januari - Juni): Terima Tahap 1 11.400.000, Tarik 11.400.000, Belanja Operasi 9.000.000 + Belanja Modal 2.400.000 -> Sisa 0
            INSERT INTO kas_umum (id_kas_umum, id_rapbs_periode, kode_rekening, id_ref_bku, id_anggaran, tanggal_transaksi, no_bukti, uraian, saldo, create_date) VALUES
                ('KU-1', NULL, NULL, 8, 'ANG-2026', '2026-01-01', NULL, 'Saldo Bank Bulan Desember 2025', 0, '2026-01-01 08:00:00'),
                ('KU-2', NULL, NULL, 9, 'ANG-2026', '2026-01-01', NULL, 'Saldo Tunai Bulan Desember 2025', 0, '2026-01-01 08:00:01'),
                ('KU-3', NULL, NULL, 2, 'ANG-2026', '2026-01-20', 'BBU01', 'Terima Dana BOSP Tahap 1 2026', 11400000, '2026-01-20 09:00:00'),
                ('KU-4', NULL, NULL, 8, 'ANG-2026', '2026-02-01', NULL, 'Saldo Bank Bulan Januari 2026', 11400000, '2026-02-01 08:00:00'),
                ('KU-5', NULL, NULL, 9, 'ANG-2026', '2026-02-01', NULL, 'Saldo Tunai Bulan Januari 2026', 0, '2026-02-01 08:00:01'),
                ('KU-6', NULL, NULL, 12, 'ANG-2026', '2026-02-10', NULL, 'Pergeseran Uang di Bank', 11400000, '2026-02-10 09:00:00'),
                ('KU-7', NULL, NULL, 3, 'ANG-2026', '2026-02-10', NULL, 'Tarik Tunai', 11400000, '2026-02-10 09:00:01'),
                ('KU-8', 'RP-1', '5.1.02.01.01.0024', 4, 'ANG-2026', '2026-03-15', 'BPU01', 'Belanja Kertas & Spidol', 9000000, '2026-03-15 10:00:00'),
                ('KU-9', 'RP-2', '5.2.05.01.01.0001', 4, 'ANG-2026', '2026-03-20', 'BPU02', 'Belanja Buku Perpustakaan', 2400000, '2026-03-20 10:00:00');

            -- Pajak April 2026 (Terima PPh 23 61.600 & Setor PPh 23 61.600)
            INSERT INTO kas_umum (id_kas_umum, id_rapbs_periode, kode_rekening, id_ref_bku, id_anggaran, parent_id_kas_umum, tanggal_transaksi, no_bukti, uraian, saldo, is_pph_23, create_date) VALUES
                ('KU-P1', 'RP-1', '5.1.02.01.01.0024', 10, 'ANG-2026', 'KU-8', '2026-04-29', NULL, 'Terima PPh 23 4%', 61600, 1, '2026-04-29 10:00:00'),
                ('KU-P2', 'RP-1', '5.1.02.01.01.0024', 11, 'ANG-2026', 'KU-8', '2026-04-29', NULL, 'Setor PPh 23 4%', 61600, 1, '2026-04-29 10:00:00');

            -- Agustus 2026 (closed -> NON-Draft): Terima Tahap 2 11.400.000, Tarik Tunai 11.400.000, Belanja 7.108.000 -> Sisa Tunai 4.292.000
            INSERT INTO kas_umum (id_kas_umum, id_rapbs_periode, kode_rekening, id_ref_bku, id_anggaran, tanggal_transaksi, no_bukti, uraian, saldo, create_date) VALUES
                ('KU-10', NULL, NULL, 8, 'ANG-2026', '2026-08-01', NULL, 'Saldo Bank Bulan Juli 2026', 0, '2026-08-01 08:00:00'),
                ('KU-11', NULL, NULL, 9, 'ANG-2026', '2026-08-01', NULL, 'Saldo Tunai Bulan Juli 2026', 0, '2026-08-01 08:00:01'),
                ('KU-12', NULL, NULL, 2, 'ANG-2026', '2026-08-06', 'BBU02', 'Terima Dana BOSP Tahap 2 2026', 11400000, '2026-08-06 09:00:00'),
                ('KU-13', NULL, NULL, 12, 'ANG-2026', '2026-08-11', NULL, 'Pergeseran Uang di Bank', 11400000, '2026-08-11 09:00:00'),
                ('KU-14', NULL, NULL, 3, 'ANG-2026', '2026-08-11', NULL, 'Tarik Tunai', 11400000, '2026-08-11 09:00:01'),
                ('KU-15', 'RP-1', '5.1.02.01.01.0024', 4, 'ANG-2026', '2026-08-31', 'BPU41', 'Belanja Operasional Agustus', 4708000, '2026-08-31 10:00:00'),
                ('KU-16', 'RP-2', '5.2.05.01.01.0001', 4, 'ANG-2026', '2026-08-31', 'BPU43', 'Belanja Buku Agustus', 2400000, '2026-08-31 10:00:05');

            -- September 2026 (open -> Draft): carry over Tunai 4.292.000
            INSERT INTO kas_umum (id_kas_umum, id_rapbs_periode, kode_rekening, id_ref_bku, id_anggaran, tanggal_transaksi, no_bukti, uraian, saldo, create_date) VALUES
                ('KU-17', NULL, NULL, 8, 'ANG-2026', '2026-09-01', NULL, 'Saldo Bank Bulan Agustus 2026', 0, '2026-09-01 08:00:00'),
                ('KU-18', NULL, NULL, 9, 'ANG-2026', '2026-09-01', NULL, 'Saldo Tunai Bulan Agustus 2026', 4292000, '2026-09-01 08:00:01');
        SQL);

        return $path;
    }

    public function test_arkas_ledger_sync_and_six_reports_calculations(): void
    {
        $arkasPath = $this->createSyntheticLedgerDb();

        try {
            $institution = Institution::query()->create([
                'name' => 'TK BINTANG SEMBILAN',
                'npsn' => '69985036',
                'address' => 'Bandar Mataram',
            ]);

            /** @var ArkasLedgerSyncService $sync */
            $sync = app(ArkasLedgerSyncService::class);
            $syncResult = $sync->syncFromFile($arkasPath, $institution);

            $this->assertSame(1, $syncResult['budgets_count']);
            $this->assertSame(20, $syncResult['entries_count']);

            /** @var ArkasReportService $reports */
            $reports = app(ArkasReportService::class);
            $filters = $reports->getFilterOptions($institution);

            $this->assertTrue($filters['has_data']);
            $this->assertContains(2026, $filters['years']);

            // 1. BKU Agustus 2026 (closed month in aktivasi_bku -> NON-Draft)
            $bkuAug = $reports->buildReport($institution, 'bku', [
                'tahun_anggaran' => 2026,
                'period_type' => 'bulanan',
                'period_value' => 8,
                'draft_mode' => 'auto',
            ]);
            $this->assertFalse($bkuAug['meta']['show_watermark']);
            $this->assertEquals(22800000.0, $bkuAug['totals']['penerimaan']);
            $this->assertEquals(18508000.0, $bkuAug['totals']['pengeluaran']);
            $this->assertEquals(4292000.0, $bkuAug['closing']['total']);
            $this->assertEquals(0.0, $bkuAug['closing']['bank']);
            $this->assertEquals(4292000.0, $bkuAug['closing']['tunai']);

            // 2. BKU September 2026 (open month -> Draft watermark)
            $bkuSep = $reports->buildReport($institution, 'bku', [
                'tahun_anggaran' => 2026,
                'period_type' => 'bulanan',
                'period_value' => 9,
                'draft_mode' => 'auto',
            ]);
            $this->assertTrue($bkuSep['meta']['show_watermark']);
            $this->assertEquals(4292000.0, $bkuSep['closing']['total']);

            // 3. BKU Bank Agustus 2026
            $bankAug = $reports->buildReport($institution, 'bku-bank', [
                'tahun_anggaran' => 2026,
                'period_type' => 'bulanan',
                'period_value' => 8,
            ]);
            $this->assertEquals(11400000.0, $bankAug['totals']['penerimaan']);
            $this->assertEquals(11400000.0, $bankAug['totals']['pengeluaran']);
            $this->assertEquals(0.0, $bankAug['closing']['total']);

            // 4. BKU Tunai Agustus 2026
            $tunaiAug = $reports->buildReport($institution, 'bku-tunai', [
                'tahun_anggaran' => 2026,
                'period_type' => 'bulanan',
                'period_value' => 8,
            ]);
            $this->assertEquals(11400000.0, $tunaiAug['totals']['penerimaan']);
            $this->assertEquals(7108000.0, $tunaiAug['totals']['pengeluaran']);
            $this->assertEquals(4292000.0, $tunaiAug['closing']['total']);

            // 5. BKU Pajak April 2026 (PPh 23 Terima 61.600 & Setor 61.600)
            $pajakApr = $reports->buildReport($institution, 'bku-pajak', [
                'tahun_anggaran' => 2026,
                'period_type' => 'bulanan',
                'period_value' => 4,
            ]);
            $this->assertCount(2, $pajakApr['rows']);
            $this->assertEquals(61600.0, $pajakApr['totals']['pph_23']);
            $this->assertEquals(61600.0, $pajakApr['totals']['pengeluaran']);
            $this->assertEquals(0.0, $pajakApr['totals']['saldo']);

            // 6. SPTJM Semester I 2026 (Jan - Jun)
            $sptjmSem1 = $reports->buildReport($institution, 'sptjm', [
                'tahun_anggaran' => 2026,
                'period_type' => 'semester',
                'period_value' => 1,
            ]);
            $this->assertEquals(11400000.0, $sptjmSem1['summary']['total_penerimaan']);
            $this->assertEquals(11400000.0, $sptjmSem1['summary']['total_pengeluaran']);
            $this->assertEquals(9000000.0, $sptjmSem1['summary']['belanja_operasi']);
            $this->assertEquals(2400000.0, $sptjmSem1['summary']['belanja_modal']);
            $this->assertEquals(0.0, $sptjmSem1['summary']['total_sisa']);

            // 7. RPD K7 Semester I 2026
            $k7Sem1 = $reports->buildReport($institution, 'rpd-k7', [
                'tahun_anggaran' => 2026,
                'period_type' => 'semester',
                'period_value' => 1,
            ]);
            $this->assertEquals(11400000.0, $k7Sem1['grand_total']);
            $this->assertEquals(9000000.0, $k7Sem1['matrix']['03']['03']);
            $this->assertEquals(2400000.0, $k7Sem1['matrix']['05']['02']);
            $this->assertEquals(0.0, $k7Sem1['balance_summary']['saldo_akhir']);
        } finally {
            @unlink($arkasPath);
        }
    }

    public function test_stamp_is_only_rendered_on_kepala_sekolah_and_pdfs_render_cleanly(): void
    {
        $arkasPath = $this->createSyntheticLedgerDb();

        try {
            Storage::fake('local');

            $institution = Institution::query()->create([
                'name' => 'TK BINTANG SEMBILAN',
                'npsn' => '69985036',
                'principal_name' => 'Kepala Test',
                'treasurer_name' => 'Bendahara Test',
            ]);

            $this->createDummyPng('institutions/1/assets/sig-kepsek.png');
            $this->createDummyPng('institutions/1/assets/sig-bendahara.png');
            $this->createDummyPng('institutions/1/assets/stamp-sekolah.png');

            InstitutionSetting::query()->create([
                'institution_id' => $institution->id,
                'signature_path' => 'institutions/1/assets/sig-kepsek.png',
                'treasurer_signature_path' => 'institutions/1/assets/sig-bendahara.png',
                'stamp_path' => 'institutions/1/assets/stamp-sekolah.png',
            ]);

            app(ArkasLedgerSyncService::class)->syncFromFile($arkasPath, $institution);

            /** @var ArkasReportService $reports */
            $reports = app(ArkasReportService::class);
            $options = [
                'tahun_anggaran' => 2026,
                'period_type' => 'bulanan',
                'period_value' => 8,
                'show_ttd_kepsek' => true,
                'show_ttd_bendahara' => true,
                'show_cap_kepsek' => true,
            ];

            foreach (['bku', 'bku-bank', 'bku-tunai', 'bku-pajak', 'sptjm', 'rpd-k7'] as $docType) {
                $html = $reports->renderHtml($institution, [$docType], $options, false);
                $this->assertSame(1, substr_count($html, 'alt="Cap Sekolah"'), "Gagal jumlah Cap pada {$docType}");
                $this->assertStringContainsString('alt="TTD Kepala Sekolah"', $html);
            }

            $noCapHtml = $reports->renderHtml($institution, ['bku'], array_merge($options, ['show_cap_kepsek' => false]), false);
            $this->assertSame(0, substr_count($noCapHtml, 'alt="Cap Sekolah"'));

            $mergedPdf = $reports->renderPdfBinary($institution, array_keys(ArkasReportService::DOCUMENT_TYPES), $options);
            $this->assertStringStartsWith('%PDF-', $mergedPdf);
            $this->assertGreaterThan(5000, strlen($mergedPdf));
        } finally {
            @unlink($arkasPath);
        }
    }

    public function test_buku_kas_livewire_and_download_routes_enforce_institution_isolation(): void
    {
        $arkasPath = $this->createSyntheticLedgerDb();

        try {
            $instA = Institution::query()->create(['name' => 'Sekolah A', 'npsn' => '11111111']);
            $instB = Institution::query()->create(['name' => 'Sekolah B', 'npsn' => '22222222']);

            $userA = User::factory()->create(['institution_id' => $instA->id]);
            $userB = User::factory()->create(['institution_id' => $instB->id]);

            app(ArkasLedgerSyncService::class)->syncFromFile($arkasPath, $instA);

            $this->actingAs($userA);

            Livewire::test(BukuKasIndex::class)
                ->assertOk()
                ->assertSee('Buku Kas ARKAS')
                ->assertSee('Buku Kas Umum (BKU)')
                ->assertSee('11111111')
                ->assertSee('Sekolah A')
                ->call('selectDocument', 'sptjm')
                ->assertSee('SURAT PERNYATAAN TANGGUNG JAWAB MUTLAK');

            $pdfResp = $this->get(route('buku-kas.download', [
                'docs' => 'bku',
                'tahun_anggaran' => 2026,
                'period_type' => 'bulanan',
                'period_value' => 8,
            ]));
            $pdfResp->assertOk();
            $pdfResp->assertHeader('content-type', 'application/pdf');

            $zipResp = $this->get(route('buku-kas.download', [
                'docs' => 'all',
                'format' => 'zip',
                'tahun_anggaran' => 2026,
                'period_type' => 'bulanan',
                'period_value' => 8,
            ]));
            $zipResp->assertOk();

            $zipFile = $zipResp->getFile();
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($zipFile->getPathname()) === true);
            $this->assertSame(6, $zip->numFiles);
            $zip->close();

            // User B tidak boleh melihat data kas milik Lembaga A
            $this->actingAs($userB);
            Livewire::test(BukuKasIndex::class)
                ->assertOk()
                ->assertSee('Data Buku Kas ARKAS Belum Tersedia')
                ->assertDontSee('18.508.000');
        } finally {
            @unlink($arkasPath);
        }
    }
}
