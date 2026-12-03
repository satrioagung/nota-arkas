<?php

namespace Tests\Feature;

use App\Livewire\Arkas\ImportIndex;
use App\Livewire\Transactions\Show as TransactionShow;
use App\Models\ImportBatch;
use App\Models\Institution;
use App\Models\Transaction;
use App\Services\Arkas\ArkasSyncService;
use App\Services\InstitutionContext;
use App\Services\InstitutionService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PDO;
use Tests\TestCase;

class ArkasSyncTest extends TestCase
{
    use RefreshDatabase;

    private string $realArkasPath;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->realArkasPath = base_path('sd-arkas.db');
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        parent::tearDown();
    }

    private function createSyntheticDb(array $transactions): string
    {
        $path = sys_get_temp_dir().'/arkas-sync-'.Str::uuid().'.sqlite';
        $this->tempFiles[] = $path;

        $pdo = new PDO('sqlite:'.$path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $pdo->exec("
            CREATE TABLE mst_sekolah (
                sekolah_id TEXT PRIMARY KEY,
                nama TEXT,
                npsn TEXT,
                alamat TEXT,
                telepon TEXT,
                bentuk_pendidikan_id INTEGER,
                kepsek TEXT,
                nip_kepsek TEXT,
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
            CREATE TABLE ref_bku (
                id_ref_bku INTEGER PRIMARY KEY,
                kode_bku TEXT,
                bku TEXT
            );
            CREATE TABLE ref_sumber_dana (
                id_ref_sumber_dana INTEGER PRIMARY KEY,
                kode TEXT,
                nama_sumber_dana TEXT
            );
            CREATE TABLE ref_rekening (
                kode_rekening TEXT,
                rekening TEXT,
                tahun INTEGER
            );
            CREATE TABLE anggaran (
                id_anggaran TEXT PRIMARY KEY,
                id_ref_sumber_dana INTEGER,
                sekolah_id TEXT,
                tahun_anggaran INTEGER,
                soft_delete INTEGER DEFAULT 0
            );
            CREATE TABLE rapbs (
                id_rapbs TEXT PRIMARY KEY,
                sekolah_id TEXT,
                id_anggaran TEXT,
                id_ref_kode TEXT,
                id_barang TEXT,
                kode_rekening TEXT,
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
            CREATE TABLE kas_umum_nota (
                id_kas_nota TEXT PRIMARY KEY,
                no_bukti TEXT,
                tanggal_nota TEXT,
                no_nota TEXT,
                nama_toko TEXT,
                alamat_toko TEXT,
                no_telp TEXT,
                is_badan_usaha INTEGER,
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
                volume NUMERIC,
                is_ppn INTEGER DEFAULT 0,
                is_pph_21 INTEGER DEFAULT 0,
                is_pph_22 INTEGER DEFAULT 0,
                is_pph_23 INTEGER DEFAULT 0,
                is_pph_4 INTEGER DEFAULT 0,
                is_sspd INTEGER DEFAULT 0,
                status_bku TEXT,
                soft_delete INTEGER DEFAULT 0
            );

            INSERT INTO mst_sekolah VALUES ('SEK-1', 'SD HARAPAN BANGSA', '10801122', 'Jl. Pendidikan No. 1', '0812000111', 5, 'Budi Santoso', '19710101', 0);
            INSERT INTO sekolah_penjab VALUES ('PJ-1', 'SEK-1', 2026, 'Budi Santoso', '19710101', 'Rina Hartati', '19850505', 0);
            INSERT INTO ref_bku VALUES (4, 'BPU', 'Kas Keluar');
            INSERT INTO ref_sumber_dana VALUES (1, '4.3.1.01.', 'BOS Reguler');
            INSERT INTO ref_rekening VALUES ('5.1.02.01.01.0024', 'Belanja Alat Tulis Kantor', 2026);
            INSERT INTO anggaran VALUES ('ANG-1', 1, 'SEK-1', 2026, 0);
        ");

        $stmtRapbs = $pdo->prepare('INSERT INTO rapbs VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)');
        $stmtRp = $pdo->prepare('INSERT INTO rapbs_periode VALUES (?, ?, 1, ?, ?, ?, ?, 0)');
        $stmtNota = $pdo->prepare('INSERT INTO kas_umum_nota (id_kas_nota, no_bukti, tanggal_nota, no_nota, nama_toko, alamat_toko, no_telp, is_badan_usaha, npwp, total, soft_delete) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?, 0)');
        $stmtKas = $pdo->prepare('INSERT INTO kas_umum (id_kas_umum, id_kas_nota, id_rapbs_periode, kode_rekening, id_ref_bku, id_anggaran, tanggal_transaksi, no_bukti, uraian, saldo, volume, soft_delete) VALUES (?, ?, ?, ?, 4, ?, ?, ?, ?, ?, ?, 0)');

        foreach ($transactions as $idx => $tx) {
            $n = $idx + 1;
            $rapbsId = "RAP-{$n}";
            $rpId = "RP-{$n}";
            $notaId = $tx['nota_id'];
            $kasId = $tx['kas_id'];
            $qty = $tx['volume'] ?? 1;
            $amount = $tx['amount'];
            $unitPrice = $qty > 0 ? ($amount / $qty) : $amount;

            $stmtRapbs->execute([$rapbsId, 'SEK-1', 'ANG-1', 'KODE-1', "BRG-{$n}", '5.1.02.01.01.0024', $tx['description'], 'Unit', $unitPrice, $amount]);
            $stmtRp->execute([$rpId, $rapbsId, $qty, 'Unit', $unitPrice, $amount]);

            if ($notaId !== null) {
                $stmtNota->execute([
                    $notaId,
                    $tx['no_bukti'],
                    $tx['date'],
                    $tx['no_nota'] ?? $tx['no_bukti'],
                    $tx['store_name'] ?? 'Toko Jaya',
                    $tx['store_address'] ?? 'Jl. Pasar Baru',
                    $tx['store_phone'] ?? '08123456',
                    $tx['store_npwp'] ?? '01.234.567.8-999.000',
                    $amount,
                ]);
            }

            $stmtKas->execute([
                $kasId,
                $notaId,
                $rpId,
                '5.1.02.01.01.0024',
                'ANG-1',
                $tx['date'],
                $tx['no_bukti'],
                $tx['description'],
                $amount,
                $qty,
            ]);
        }

        return $path;
    }

    private function createTestInstitution(): Institution
    {
        return app(InstitutionService::class)->create([
            'name' => 'SD HARAPAN BANGSA',
            'npsn' => '10801122',
            'address' => 'Jl. Pendidikan No. 1',
        ]);
    }

    public function test_scenario_1_and_2_first_import_and_identical_database_sync(): void
    {
        if (! file_exists($this->realArkasPath)) {
            $this->markTestSkipped('sd-arkas.db not found');
        }

        $syncService = app(ArkasSyncService::class);
        $institution = app(InstitutionService::class)->create([
            'name' => 'SD BINTANG SEMBILAN',
            'npsn' => '69985441',
        ]);

        $originalHash = hash_file('sha256', $this->realArkasPath);

        // Scenario 1: First import
        $preview1 = $syncService->compare($this->realArkasPath, $institution, 2026);
        $this->assertFalse($preview1['has_existing_data']);
        $this->assertSame(32, $preview1['counts']['new']);
        $this->assertSame(0, $preview1['counts']['updated']);
        $this->assertSame(0, $preview1['counts']['conflict']);
        $this->assertSame(0, $preview1['counts']['missing']);
        $this->assertEquals(0.0, $preview1['before_total_amount']);
        $this->assertGreaterThan(0, $preview1['after_total_amount']);

        $batch1 = $syncService->synchronize($this->realArkasPath, 'sd-arkas.db', $institution, 2026);
        $this->assertSame(32, $batch1->imported_records);
        $this->assertSame(0, $batch1->updated_records);
        $this->assertSame(0, $batch1->conflict_records);
        $this->assertSame(0, $batch1->missing_records);
        $this->assertSame('completed', $batch1->status);
        $this->assertSame(32, Transaction::query()->where('institution_id', $institution->id)->count());

        // Scenario 2: Re-import identical database
        $preview2 = $syncService->compare($this->realArkasPath, $institution, 2026);
        $this->assertTrue($preview2['has_existing_data']);
        $this->assertSame(0, $preview2['counts']['new']);
        $this->assertSame(0, $preview2['counts']['updated']);
        $this->assertSame(32, $preview2['counts']['unchanged']);
        $this->assertSame(0, $preview2['counts']['conflict']);
        $this->assertSame(0, $preview2['counts']['missing']);
        $this->assertEquals($preview2['before_total_amount'], $preview2['after_total_amount']);

        $batch2 = $syncService->synchronize($this->realArkasPath, 'sd-arkas.db', $institution, 2026);
        $this->assertSame(0, $batch2->imported_records);
        $this->assertSame(0, $batch2->updated_records);
        $this->assertSame(0, $batch2->conflict_records);
        $this->assertSame(0, $batch2->missing_records);
        $this->assertSame(32, Transaction::query()->where('institution_id', $institution->id)->count());

        $this->assertSame($originalHash, hash_file('sha256', $this->realArkasPath));
    }

    public function test_scenario_3_sync_with_new_transactions(): void
    {
        $syncService = app(ArkasSyncService::class);
        $institution = $this->createTestInstitution();

        $dbV1 = $this->createSyntheticDb([
            ['kas_id' => 'K1', 'nota_id' => 'N1', 'no_bukti' => 'BPU01', 'date' => '2026-02-10', 'description' => 'Kertas HVS', 'amount' => 200000, 'volume' => 4, 'store_name' => 'Toko A'],
            ['kas_id' => 'K2', 'nota_id' => 'N2', 'no_bukti' => 'BPU02', 'date' => '2026-02-12', 'description' => 'Tinta Printer', 'amount' => 300000, 'volume' => 2, 'store_name' => 'Toko B'],
        ]);

        $syncService->synchronize($dbV1, 'arkas-v1.db', $institution, 2026);
        $this->assertSame(2, Transaction::query()->count());

        $dbV2 = $this->createSyntheticDb([
            ['kas_id' => 'K1', 'nota_id' => 'N1', 'no_bukti' => 'BPU01', 'date' => '2026-02-10', 'description' => 'Kertas HVS', 'amount' => 200000, 'volume' => 4, 'store_name' => 'Toko A'],
            ['kas_id' => 'K2', 'nota_id' => 'N2', 'no_bukti' => 'BPU02', 'date' => '2026-02-12', 'description' => 'Tinta Printer', 'amount' => 300000, 'volume' => 2, 'store_name' => 'Toko B'],
            ['kas_id' => 'K3', 'nota_id' => 'N3', 'no_bukti' => 'BPU03', 'date' => '2026-03-05', 'description' => 'Spidol Papan Tulis', 'amount' => 150000, 'volume' => 10, 'store_name' => 'Toko C'],
        ]);

        $preview = $syncService->compare($dbV2, $institution, 2026);
        $this->assertSame(1, $preview['counts']['new']);
        $this->assertSame(2, $preview['counts']['unchanged']);
        $this->assertEquals(500000.0, $preview['before_total_amount']);
        $this->assertEquals(650000.0, $preview['after_total_amount']);

        $batch2 = $syncService->synchronize($dbV2, 'arkas-v2.db', $institution, 2026);
        $this->assertSame(1, $batch2->imported_records);
        $this->assertSame(3, Transaction::query()->count());
        $this->assertDatabaseHas('transactions', [
            'institution_id' => $institution->id,
            'source_transaction_id' => 'N3',
            'receipt_number' => 'BPU03',
            'amount' => 150000,
        ]);
    }

    public function test_scenario_4_sync_with_changed_source_data_without_manual_edit(): void
    {
        $syncService = app(ArkasSyncService::class);
        $institution = $this->createTestInstitution();

        $dbV1 = $this->createSyntheticDb([
            ['kas_id' => 'K1', 'nota_id' => 'N1', 'no_bukti' => 'BPU01', 'date' => '2026-02-10', 'description' => 'Kertas HVS', 'amount' => 200000, 'volume' => 4, 'store_name' => 'Toko A'],
        ]);
        $syncService->synchronize($dbV1, 'arkas-v1.db', $institution, 2026);

        $dbV2 = $this->createSyntheticDb([
            ['kas_id' => 'K1', 'nota_id' => 'N1', 'no_bukti' => 'BPU01', 'date' => '2026-02-10', 'description' => 'Kertas HVS A4 80gr', 'amount' => 260000, 'volume' => 4, 'store_name' => 'Toko A Baru'],
        ]);

        $preview = $syncService->compare($dbV2, $institution, 2026);
        $this->assertSame(1, $preview['counts']['updated']);
        $this->assertSame(0, $preview['counts']['conflict']);
        $this->assertEquals(200000.0, $preview['before_total_amount']);
        $this->assertEquals(260000.0, $preview['after_total_amount']);

        $batch2 = $syncService->synchronize($dbV2, 'arkas-v2.db', $institution, 2026);
        $this->assertSame(1, $batch2->updated_records);
        $this->assertSame(0, $batch2->conflict_records);

        $tx = Transaction::query()->where('source_transaction_id', 'N1')->firstOrFail();
        $this->assertSame('Kertas HVS A4 80gr', $tx->description);
        $this->assertEquals(260000.0, (float) $tx->amount);
        $this->assertSame('synced', $tx->sync_status);
        $this->assertSame('Toko A Baru', $tx->penyedia?->nama);
    }

    public function test_scenario_5_sync_after_manual_edit_preserves_override_and_resolves_conflict(): void
    {
        $syncService = app(ArkasSyncService::class);
        $txService = app(TransactionService::class);
        $institution = $this->createTestInstitution();
        app(InstitutionContext::class)->setActive($institution);

        $dbV1 = $this->createSyntheticDb([
            ['kas_id' => 'K1', 'nota_id' => 'N1', 'no_bukti' => 'BPU01', 'date' => '2026-02-10', 'description' => 'Kertas HVS', 'amount' => 200000, 'volume' => 4, 'store_name' => 'Toko A'],
            ['kas_id' => 'K2', 'nota_id' => 'N2', 'no_bukti' => 'BPU02', 'date' => '2026-02-12', 'description' => 'Tinta Printer', 'amount' => 300000, 'volume' => 2, 'store_name' => 'Toko B'],
        ]);
        $syncService->synchronize($dbV1, 'arkas-v1.db', $institution, 2026);

        $tx1 = Transaction::query()->where('source_transaction_id', 'N1')->firstOrFail();
        $tx2 = Transaction::query()->where('source_transaction_id', 'N2')->firstOrFail();

        // User manually edits BOTH transactions
        $txService->updateBkp($tx1, [
            'receipt_number' => 'BPU01',
            'transaction_date' => '2026-02-10',
            'description' => 'Kertas HVS Manual User',
            'amount' => 215000,
        ]);
        $txService->updateBkp($tx2, [
            'receipt_number' => 'BPU02',
            'transaction_date' => '2026-02-12',
            'description' => 'Tinta Printer Manual User',
            'amount' => 325000,
        ]);

        // New ARKAS DB changes N1 and N2 at source
        $dbV2 = $this->createSyntheticDb([
            ['kas_id' => 'K1', 'nota_id' => 'N1', 'no_bukti' => 'BPU01', 'date' => '2026-02-10', 'description' => 'Kertas HVS F4 ARKAS Baru', 'amount' => 280000, 'volume' => 4, 'store_name' => 'Toko A'],
            ['kas_id' => 'K2', 'nota_id' => 'N2', 'no_bukti' => 'BPU02', 'date' => '2026-02-12', 'description' => 'Tinta Epson L3210 ARKAS Baru', 'amount' => 410000, 'volume' => 2, 'store_name' => 'Toko B'],
        ]);

        $preview = $syncService->compare($dbV2, $institution, 2026);
        $this->assertSame(2, $preview['counts']['conflict']);

        $batch2 = $syncService->synchronize($dbV2, 'arkas-v2.db', $institution, 2026);
        $this->assertSame(2, $batch2->conflict_records);

        $tx1->refresh();
        $tx2->refresh();

        // Manual overrides were NOT overwritten
        $this->assertSame('Kertas HVS Manual User', $tx1->description);
        $this->assertEquals(215000.0, (float) $tx1->amount);
        $this->assertSame('conflict', $tx1->sync_status);
        $this->assertNotEmpty($tx1->sync_conflict_data['diffs']);
        $this->assertSame('Kertas HVS F4 ARKAS Baru', $tx1->sync_conflict_data['new_header']['description']);

        // Resolution Option A via ImportIndex Livewire: Pertahankan Edit Manual on tx1
        Livewire::test(ImportIndex::class)
            ->assertSee('Resolusi Konflik Sinkronisasi')
            ->assertSee('Kertas HVS F4 ARKAS Baru')
            ->call('resolveConflictKeepManual', $tx1->id);

        $tx1->refresh();
        $this->assertSame('synced', $tx1->sync_status);
        $this->assertNull($tx1->sync_conflict_data);
        $this->assertSame('Kertas HVS Manual User', $tx1->description);

        // Next identical sync of dbV2 won't flag tx1 again as conflict!
        $previewAfterKeep = $syncService->compare($dbV2, $institution, 2026);
        $this->assertSame(1, $previewAfterKeep['counts']['unchanged']);
        $this->assertSame(1, $previewAfterKeep['counts']['conflict']); // only tx2 remains unresolved

        // Resolution Option B via Transactions\Show Livewire: Ambil Nilai Terbaru ARKAS on tx2
        Livewire::test(TransactionShow::class, ['transaction' => $tx2])
            ->assertSee('Konflik Sinkronisasi Database ARKAS')
            ->call('resolveUseArkas');

        $tx2->refresh();
        $this->assertSame('synced', $tx2->sync_status);
        $this->assertNull($tx2->sync_conflict_data);
        $this->assertNull($tx2->manual_data);
        $this->assertSame('Tinta Epson L3210 ARKAS Baru', $tx2->description);
        $this->assertEquals(410000.0, (float) $tx2->amount);
    }

    public function test_scenario_6_sync_with_missing_transactions_never_deletes_local_records(): void
    {
        $syncService = app(ArkasSyncService::class);
        $institution = $this->createTestInstitution();

        $dbV1 = $this->createSyntheticDb([
            ['kas_id' => 'K1', 'nota_id' => 'N1', 'no_bukti' => 'BPU01', 'date' => '2026-02-10', 'description' => 'Kertas HVS', 'amount' => 200000, 'volume' => 4, 'store_name' => 'Toko A'],
            ['kas_id' => 'K2', 'nota_id' => 'N2', 'no_bukti' => 'BPU02', 'date' => '2026-02-12', 'description' => 'Tinta Printer', 'amount' => 300000, 'volume' => 2, 'store_name' => 'Toko B'],
        ]);
        $syncService->synchronize($dbV1, 'arkas-v1.db', $institution, 2026);

        // N2 removed in V2
        $dbV2 = $this->createSyntheticDb([
            ['kas_id' => 'K1', 'nota_id' => 'N1', 'no_bukti' => 'BPU01', 'date' => '2026-02-10', 'description' => 'Kertas HVS', 'amount' => 200000, 'volume' => 4, 'store_name' => 'Toko A'],
        ]);

        $preview = $syncService->compare($dbV2, $institution, 2026);
        $this->assertSame(1, $preview['counts']['missing']);
        $this->assertSame(1, $preview['counts']['unchanged']);
        $this->assertEquals(500000.0, $preview['before_total_amount']);
        $this->assertEquals(500000.0, $preview['after_total_amount']);

        $batch2 = $syncService->synchronize($dbV2, 'arkas-v2.db', $institution, 2026);
        $this->assertSame(1, $batch2->missing_records);

        // Transaction N2 MUST still exist in DB and be flagged as missing_in_source
        $this->assertSame(2, Transaction::query()->where('institution_id', $institution->id)->count());
        $missingTx = Transaction::query()->where('source_transaction_id', 'N2')->firstOrFail();
        $this->assertSame('missing_in_source', $missingTx->sync_status);

        // If V3 restores N2, sync_status recovers cleanly to synced
        $syncService->synchronize($dbV1, 'arkas-v3.db', $institution, 2026);
        $missingTx->refresh();
        $this->assertSame('synced', $missingTx->sync_status);
    }

    public function test_scenario_7_rejects_wrong_database_file_during_sync(): void
    {
        $syncService = app(ArkasSyncService::class);
        $institution = $this->createTestInstitution();

        $invalidFile = sys_get_temp_dir().'/not-arkas-'.Str::uuid().'.db';
        $this->tempFiles[] = $invalidFile;
        file_put_contents($invalidFile, 'invalid random bytes content');

        $this->expectException(\Throwable::class);

        try {
            $syncService->synchronize($invalidFile, 'wrong-file.db', $institution, 2026);
        } finally {
            $this->assertSame(0, ImportBatch::query()->where('status', 'completed')->count());
            $this->assertSame(0, Transaction::query()->count());
        }
    }
}
