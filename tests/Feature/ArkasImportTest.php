<?php

namespace Tests\Feature;

use App\Livewire\Arkas\ImportIndex;
use App\Models\ImportBatch;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use App\Services\Arkas\ArkasDatabaseDecryptor;
use App\Services\Arkas\ArkasDatabaseValidator;
use App\Services\Arkas\ArkasImportService;
use App\Services\Arkas\ArkasSourceReader;
use App\Services\InstitutionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Livewire;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ArkasImportTest extends TestCase
{
    use RefreshDatabase;

    private string $realArkasPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->realArkasPath = base_path('sd-arkas.db');
        $this->actingAs(User::factory()->create());
    }

    public function test_reads_real_arkas_school_identity_and_fiscal_years_without_modifying_source(): void
    {
        $this->assertFileExists($this->realArkasPath);
        $hashBefore = hash_file('sha256', $this->realArkasPath);

        $reader = app(ArkasSourceReader::class);
        $metadata = $reader->inspectMetadata($this->realArkasPath);

        $this->assertSame('SD BINTANG SEMBILAN', $metadata['school']['nama']);
        $this->assertSame('69985441', $metadata['school']['npsn']);
        $this->assertNotEmpty($metadata['school']['kepsek']);
        $this->assertNotEmpty($metadata['school']['bendahara']);
        $this->assertSame(2026, $metadata['recommended_year']);

        $yearsMap = collect($metadata['years'])->keyBy('tahun_anggaran');
        $this->assertSame(92, $yearsMap[2026]['tx_count']);
        $this->assertSame(113, $yearsMap[2025]['tx_count']);
        $this->assertSame(139, $yearsMap[2024]['tx_count']);
        $this->assertSame(141, $yearsMap[2023]['tx_count']);
        $this->assertSame(193, $yearsMap[2022]['tx_count']);

        $this->assertSame($hashBefore, hash_file('sha256', $this->realArkasPath));
    }

    public function test_maps_real_arkas_transactions_and_notes_without_row_duplication(): void
    {
        $reader = app(ArkasSourceReader::class);

        // Tahun 2026: 92 baris belanja (BPU) dikelompokkan menjadi 32 header per no_bukti/nota, Rp 28.200.000
        $preview2026 = $reader->buildPreview($this->realArkasPath, 2026);
        $this->assertSame(32, $preview2026['total_transactions']);
        $this->assertSame(92, $preview2026['total_items']);
        $this->assertSame(32, $preview2026['with_nota_count']);
        $this->assertSame(0, $preview2026['without_nota_count']);
        $this->assertEquals(28200000.0, $preview2026['total_amount']);
        $this->assertSame(0, $preview2026['unmapped_count']);

        // Tahun 2024: cek apakah NTPN dari kas_umum_nota_pajak ikut terbaca pada snapshot
        $mapped2024 = $reader->readMappedTransactions($this->realArkasPath, 2024);
        $this->assertCount(139, $mapped2024['mappable']);

        $hasNtpn = collect($mapped2024['mappable'])->contains(
            fn (array $row) => ! empty($row['source_snapshot']['pajak']['ntpn'])
        );
        $this->assertTrue($hasNtpn);
    }

    public function test_imports_real_arkas_database_and_handles_reimport_without_overwriting_manual_edits(): void
    {
        $institutionService = app(InstitutionService::class);
        $importService = app(ArkasImportService::class);

        $institution = $institutionService->create([
            'name' => 'SD BINTANG SEMBILAN',
            'npsn' => '69985441',
        ]);

        $batch1 = $importService->import($this->realArkasPath, 'sd-arkas.db', $institution, 2026);

        $this->assertSame('completed', $batch1->status);
        $this->assertSame(32, $batch1->total_records);
        $this->assertSame(32, $batch1->imported_records);
        $this->assertSame(0, $batch1->skipped_records);
        $this->assertSame(32, Transaction::query()->forInstitution($institution)->count());
        $this->assertSame(92, TransactionItem::query()->whereHas('transaction', fn ($q) => $q->forInstitution($institution))->count());
        $this->assertEquals(28200000.0, (float) Transaction::query()->forInstitution($institution)->sum('amount'));

        // Cek BPU02 memiliki 8 item terkelompok dalam 1 header transaksi
        $bpu02 = Transaction::query()
            ->forInstitution($institution)
            ->where('receipt_number', 'BPU02')
            ->with(['items', 'penyedia'])
            ->firstOrFail();
        $this->assertSame(2026, $bpu02->academic_year);
        $this->assertSame('BPU02', $bpu02->no_nota);
        $this->assertCount(8, $bpu02->items);
        $this->assertEquals(1141200.0, (float) $bpu02->amount);
        $this->assertStringContainsString('+ 7 item lainnya', $bpu02->description);
        $this->assertNotEmpty($bpu02->source_transaction_id);
        $this->assertNotEmpty($bpu02->source_note_id);
        $this->assertIsArray($bpu02->source_snapshot);
        $this->assertSame('ARKAS', $bpu02->source_snapshot['source_system']);
        $this->assertNotNull($bpu02->penyedia);

        // Edit manual pada salah satu transaksi
        $bpu02->update([
            'description' => 'Uraian Sudah Diedit Manual',
            'manual_data' => ['catatan_manual' => 'Jangan ditimpa saat sinkronisasi'],
        ]);

        // Preview sebelum re-import mendeteksi seluruh 32 header sebagai duplikat
        $reader = app(ArkasSourceReader::class);
        $reimportPreview = $reader->buildPreview($this->realArkasPath, 2026, $institution->id);
        $this->assertSame(32, $reimportPreview['duplicate_count']);
        $this->assertSame(0, $reimportPreview['new_count']);

        // Import ulang tahun 2026: semua dilewati dan edit manual tetap terjaga
        $batch2 = $importService->import($this->realArkasPath, 'sd-arkas.db', $institution, 2026);
        $this->assertSame(0, $batch2->imported_records);
        $this->assertSame(32, $batch2->skipped_records);
        $this->assertSame(32, Transaction::query()->forInstitution($institution)->count());

        $bpu02->refresh();
        $this->assertSame('Uraian Sudah Diedit Manual', $bpu02->description);
        $this->assertSame('Jangan ditimpa saat sinkronisasi', $bpu02->manual_data['catatan_manual']);
        $this->assertSame(2, ImportBatch::query()->where('institution_id', $institution->id)->count());
    }

    public function test_transactions_without_nota_are_preserved_and_not_dropped(): void
    {
        $tempDb = sys_get_temp_dir().'/arkas-no-nota-'.Str::uuid().'.sqlite';
        copy($this->realArkasPath, $tempDb);

        try {
            // Tambah 1 transaksi pengeluaran BPU tanpa nota (id_kas_nota = NULL) pada salinan temp saja
            $pdo = new PDO('sqlite:'.$tempDb);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $idAnggaran2026 = $pdo->query('SELECT id_anggaran FROM anggaran WHERE tahun_anggaran = 2026 AND soft_delete = 0 LIMIT 1')->fetchColumn();

            $stmt = $pdo->prepare(
                "INSERT INTO kas_umum (id_kas_umum, id_kas_nota, id_rapbs_periode, kode_rekening, id_ref_bku, id_anggaran, tanggal_transaksi, no_bukti, uraian, saldo, volume, is_ppn, is_pph_21, is_pph_22, is_pph_23, is_pph_4, is_sspd, soft_delete, create_date, last_update)
                 VALUES (?, NULL, NULL, '5.1.02.02.01.0003', 4, ?, '2026-10-15', 'BPU99', 'Honor Narasumber Tanpa Nota', 450000, 1, 0, 0, 0, 0, 0, 0, 0, '2026-10-15 10:00:00', '2026-10-15 10:00:00')"
            );
            $stmt->execute(['TX-NO-NOTA-001', $idAnggaran2026]);
            unset($pdo);

            $reader = app(ArkasSourceReader::class);
            $preview = $reader->buildPreview($tempDb, 2026);
            $this->assertSame(33, $preview['total_transactions']);
            $this->assertSame(93, $preview['total_items']);
            $this->assertSame(32, $preview['with_nota_count']);
            $this->assertSame(1, $preview['without_nota_count']);

            $institution = app(InstitutionService::class)->create(['name' => 'SD Uji Tanpa Nota']);
            $batch = app(ArkasImportService::class)->import($tempDb, 'temp-arkas.sqlite', $institution, 2026);

            $this->assertSame(33, $batch->imported_records);
            $noNotaTx = Transaction::query()
                ->forInstitution($institution)
                ->whereHas('items', fn ($q) => $q->where('source_item_id', 'TX-NO-NOTA-001'))
                ->firstOrFail();

            $this->assertSame('BPU:2026:BPU99', $noNotaTx->source_transaction_id);
            $this->assertNull($noNotaTx->source_note_id);
            $this->assertSame('no_nota', $noNotaTx->status);
            $this->assertEquals(450000.0, (float) $noNotaTx->amount);
        } finally {
            @unlink($tempDb);
        }
    }

    public function test_rejects_invalid_or_non_arkas_database_files(): void
    {
        $validator = app(ArkasDatabaseValidator::class);

        // 1. File teks dengan ekstensi .db (signature SQLite invalid)
        $fakeDb = sys_get_temp_dir().'/invalid-'.Str::uuid().'.db';
        file_put_contents($fakeDb, 'bukan sqlite');

        try {
            $this->expectException(InvalidArgumentException::class);
            $validator->validateFile($fakeDb, 'invalid.db');
        } finally {
            @unlink($fakeDb);
        }
    }

    public function test_rejects_valid_sqlite_missing_arkas_tables(): void
    {
        $validator = app(ArkasDatabaseValidator::class);
        $nonArkasSqlite = sys_get_temp_dir().'/non-arkas-'.Str::uuid().'.sqlite';
        $pdo = new PDO('sqlite:'.$nonArkasSqlite);
        $pdo->exec('CREATE TABLE dummy (id INTEGER PRIMARY KEY, name TEXT)');
        unset($pdo);

        try {
            $this->expectException(InvalidArgumentException::class);
            $validator->validateFile($nonArkasSqlite, 'dummy.sqlite');
        } finally {
            @unlink($nonArkasSqlite);
        }
    }

    public function test_chunked_upload_and_livewire_import_workflow_with_cleanup(): void
    {
        $uploadId = Str::uuid()->toString();

        // Uji penolakan ekstensi tidak valid pada endpoint upload
        $badFile = UploadedFile::fake()->create('script.php', 10, 'text/plain');
        $this->postJson(route('arkas.upload-chunk'), [
            'upload_id' => $uploadId,
            'chunk_index' => 0,
            'total_chunks' => 1,
            'original_name' => 'script.php',
            'chunk' => $badFile,
        ])->assertStatus(422);

        // Uji penolakan file non-SQLite pada endpoint upload
        $fakeTxtDb = UploadedFile::fake()->createWithContent('fake.db', 'not a sqlite file');
        $this->postJson(route('arkas.upload-chunk'), [
            'upload_id' => $uploadId,
            'chunk_index' => 0,
            'total_chunks' => 1,
            'original_name' => 'fake.db',
            'chunk' => $fakeTxtDb,
        ])->assertStatus(422);

        // Stream sd-arkas.db dalam potongan 1.5MB agar hemat memori
        $chunkSize = 1_500_000;
        $fileSize = filesize($this->realArkasPath);
        $this->assertGreaterThan(0, $fileSize);
        $totalChunks = (int) ceil($fileSize / $chunkSize);
        $handle = fopen($this->realArkasPath, 'rb');
        $this->assertNotFalse($handle);

        $token = null;

        try {
            for ($idx = 0; $idx < $totalChunks; $idx++) {
                $partData = fread($handle, $chunkSize);
                $tmpChunk = sys_get_temp_dir().'/chunk-'.Str::uuid().'.part';
                file_put_contents($tmpChunk, $partData);
                $uploadedPart = new UploadedFile($tmpChunk, 'sd-arkas.db.part', 'application/octet-stream', null, true);

                $res = $this->postJson(route('arkas.upload-chunk'), [
                    'upload_id' => $uploadId,
                    'chunk_index' => $idx,
                    'total_chunks' => $totalChunks,
                    'original_name' => 'sd-arkas.db',
                    'chunk' => $uploadedPart,
                ]);

                @unlink($tmpChunk);
                $res->assertOk();

                if ($idx === $totalChunks - 1) {
                    $token = $res->json('token');
                }
            }
        } finally {
            fclose($handle);
        }

        $this->assertNotNull($token);
        $importService = app(ArkasImportService::class);
        $stagedFile = $importService->tempDirectory().DIRECTORY_SEPARATOR.$token.'.sqlite';
        $this->assertFileExists($stagedFile);

        // Jalankan alur Livewire: prepareStagedUpload -> preview -> confirmImport -> temp file dibersihkan
        Livewire::test(ImportIndex::class)
            ->call('prepareStagedUpload', $token, 'sd-arkas.db')
            ->assertSet('preview.school.nama', 'SD BINTANG SEMBILAN')
            ->assertSet('preview.school.npsn', '69985441')
            ->assertSet('preview.total_transactions', 32)
            ->assertSet('preview.total_items', 92)
            ->call('confirmImport')
            ->assertSet('lastImportSummary.imported_records', 32)
            ->assertSet('preview', null);

        $this->assertFileDoesNotExist($stagedFile);
        $this->assertDatabaseHas('institutions', ['npsn' => '69985441', 'name' => 'SD BINTANG SEMBILAN']);
        $this->assertSame(32, Transaction::query()->count());
        $this->assertSame(92, TransactionItem::query()->count());
    }

    public function test_conditionally_decrypts_sqlcipher_legacy4_arkas_database_and_skips_plain_sqlite(): void
    {
        $decryptor = app(ArkasDatabaseDecryptor::class);
        $reader = app(ArkasSourceReader::class);
        $importService = app(ArkasImportService::class);

        // 1. Plain SQLite (sd-arkas.db) langsung dibaca tanpa dekripsi
        $this->assertTrue($decryptor->isPlainSqlite($this->realArkasPath));
        $plainPreview = $reader->buildPreview($this->realArkasPath, 2026);
        $this->assertFalse($plainPreview['was_decrypted']);

        // 2. Buat SQLite ARKAS mini lalu enkripsi dengan SQLCipher legacy=4 (kunci resmi ARKAS)
        $miniPlain = sys_get_temp_dir().'/mini-plain-'.Str::uuid().'.sqlite';
        $encryptedDb = sys_get_temp_dir().'/mini-sqlcipher-'.Str::uuid().'.db';

        $this->createMinimalArkasSqlite($miniPlain);
        $this->encryptWithSqlCipher($miniPlain, $encryptedDb, 'K3md1kbudRIS3n4yan');
        @unlink($miniPlain);

        try {
            $this->assertFalse($decryptor->isPlainSqlite($encryptedDb));

            $encryptedHashBefore = hash_file('sha256', $encryptedDb);

            // Reader otomatis mendeteksi perlu dekripsi, membaca data, tanpa mengubah file sumber
            $encryptedPreview = $reader->buildPreview($encryptedDb, 2026);
            $this->assertTrue($encryptedPreview['was_decrypted']);
            $this->assertSame('SD NEGERI ENKRIPSI', $encryptedPreview['school']['nama']);
            $this->assertSame('10809988', $encryptedPreview['school']['npsn']);
            $this->assertSame(1, $encryptedPreview['total_transactions']);
            $this->assertEquals(350000.0, $encryptedPreview['total_amount']);
            $this->assertSame($encryptedHashBefore, hash_file('sha256', $encryptedDb));

            // Upload melalui endpoint chunked upload: status ready & decrypted = true
            $uploadId = Str::uuid()->toString();
            $uploadedPart = new UploadedFile($encryptedDb, 'arkas-encrypted.db.part', 'application/octet-stream', null, true);

            $uploadRes = $this->postJson(route('arkas.upload-chunk'), [
                'upload_id' => $uploadId,
                'chunk_index' => 0,
                'total_chunks' => 1,
                'original_name' => 'arkas-encrypted.db',
                'chunk' => $uploadedPart,
            ]);

            $uploadRes->assertOk()
                ->assertJson([
                    'status' => 'ready',
                    'decrypted' => true,
                    'original_name' => 'arkas-encrypted.db',
                ]);

            $token = $uploadRes->json('token');

            Livewire::test(ImportIndex::class)
                ->call('prepareStagedUpload', $token, 'arkas-encrypted.db', true)
                ->assertSet('wasDecrypted', true)
                ->assertSet('preview.school.nama', 'SD NEGERI ENKRIPSI')
                ->call('confirmImport')
                ->assertSet('lastImportSummary.imported_records', 1);

            $this->assertDatabaseHas('institutions', ['npsn' => '10809988', 'name' => 'SD NEGERI ENKRIPSI']);
            $this->assertDatabaseHas('transactions', [
                'source_transaction_id' => 'NOTA-1',
                'receipt_number' => 'BPU01',
                'description' => 'Pembelian Kertas HVS',
            ]);
            $this->assertDatabaseHas('transaction_items', [
                'source_item_id' => 'CIPHER-TX-1',
                'item_name' => 'Pembelian Kertas HVS',
            ]);
            $this->assertFileDoesNotExist($importService->tempDirectory().DIRECTORY_SEPARATOR.$token.'.sqlite');
        } finally {
            @unlink($encryptedDb);
        }
    }

    public function test_rejects_sqlcipher_database_with_wrong_key(): void
    {
        $miniPlain = sys_get_temp_dir().'/mini-plain-wrong-'.Str::uuid().'.sqlite';
        $wrongEncryptedDb = sys_get_temp_dir().'/mini-wrong-key-'.Str::uuid().'.db';

        $this->createMinimalArkasSqlite($miniPlain);
        $this->encryptWithSqlCipher($miniPlain, $wrongEncryptedDb, 'KunciSalah123');
        @unlink($miniPlain);

        try {
            $this->expectException(InvalidArgumentException::class);
            app(ArkasDatabaseValidator::class)->validateFile($wrongEncryptedDb, 'wrong.db');
        } finally {
            @unlink($wrongEncryptedDb);
        }
    }

    private function createMinimalArkasSqlite(string $path): void
    {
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
                id_penjab TEXT,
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

            INSERT INTO mst_sekolah VALUES ('SEK-1', 'SD NEGERI ENKRIPSI', '10809988', 'Jl. Merdeka', '0812345678', 5, 'Drs. Ahmad', '19700101', 0);
            INSERT INTO sekolah_penjab VALUES ('PJ-1', 'SEK-1', 2026, 'Drs. Ahmad', '19700101', 'Siti Aminah', '19800202', 0);
            INSERT INTO ref_bku VALUES (4, 'BPU', 'Kas Keluar');
            INSERT INTO ref_sumber_dana VALUES (1, '4.3.1.01.', 'BOS Reguler');
            INSERT INTO ref_rekening VALUES ('5.1.02.01.01.0024', 'Belanja Alat Tulis Kantor', 2026);
            INSERT INTO anggaran VALUES ('ANG-1', 1, 'SEK-1', 2026, 0);
            INSERT INTO rapbs VALUES ('RAP-1', 'SEK-1', 'ANG-1', 'KODE-1', 'BRG-1', '5.1.02.01.01.0024', 'Kertas HVS', 'Rim', 50000, 350000, 0);
            INSERT INTO rapbs_periode VALUES ('RP-1', 'RAP-1', 1, 7, 'Rim', 50000, 350000, 0);
            INSERT INTO kas_umum_nota (id_kas_nota, no_bukti, tanggal_nota, no_nota, nama_toko, alamat_toko, total, soft_delete)
                VALUES ('NOTA-1', 'BPU01', '2026-03-10', 'N-01', 'Toko ATK Jaya', 'Pasar Sentral', 350000, 0);
            INSERT INTO kas_umum (id_kas_umum, id_kas_nota, id_rapbs_periode, kode_rekening, id_ref_bku, id_anggaran, tanggal_transaksi, no_bukti, uraian, saldo, volume, soft_delete)
                VALUES ('CIPHER-TX-1', 'NOTA-1', 'RP-1', '5.1.02.01.01.0024', 4, 'ANG-1', '2026-03-10', 'BPU01', 'Pembelian Kertas HVS', 350000, 7, 0);
        ");
    }

    private function encryptWithSqlCipher(string $plainPath, string $encryptedPath, string $key): void
    {
        $binary = app(ArkasDatabaseDecryptor::class)->resolveSqlCipherBinary();
        $escapedKey = str_replace("'", "''", $key);
        $escapedEncrypted = str_replace("'", "''", $encryptedPath);

        $sql = implode("\n", [
            "ATTACH DATABASE '{$escapedEncrypted}' AS encrypted KEY '{$escapedKey}';",
            'PRAGMA encrypted.cipher_compatibility = 4;',
            "SELECT sqlcipher_export('encrypted');",
            'DETACH DATABASE encrypted;',
        ])."\n";

        $process = new Process([$binary, $plainPath]);
        $process->setInput($sql);
        $process->mustRun();
    }
}
