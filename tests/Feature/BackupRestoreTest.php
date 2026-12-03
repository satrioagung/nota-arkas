<?php

namespace Tests\Feature;

use App\Livewire\Backup\Index as BackupIndex;
use App\Models\DocumentGeneration;
use App\Models\DocumentTemplate;
use App\Models\Institution;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Models\TransactionAttachment;
use App\Models\User;
use App\Services\BackupService;
use App\Services\InstitutionService;
use App\Services\TransactionStatusService;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class BackupRestoreTest extends TestCase
{
    private string $tempDbPath;

    private string $tempStoragePath;

    private string $originalStoragePath;

    private string $originalDbPath;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalStoragePath = $this->app->storagePath();
        $this->originalDbPath = (string) config('database.connections.sqlite.database');

        $this->tempStoragePath = sys_get_temp_dir().'/nota-arkas-storage-'.Str::uuid();
        foreach ([
            'app/private/institutions',
            'app/private/transactions',
            'app/private/templates',
            'app/private/documents',
            'app/private/backups',
            'app/private/backups-tmp',
            'app/public',
            'framework/views',
            'framework/cache',
            'framework/sessions',
            'logs',
        ] as $sub) {
            mkdir($this->tempStoragePath.DIRECTORY_SEPARATOR.$sub, 0750, true);
        }

        $this->app->useStoragePath($this->tempStoragePath);
        config([
            'filesystems.disks.local.root' => $this->tempStoragePath.'/app/private',
            'filesystems.disks.public.root' => $this->tempStoragePath.'/app/public',
            'view.compiled' => $this->tempStoragePath.'/framework/views',
        ]);
        Storage::forgetDisk('local');
        Storage::forgetDisk('public');

        $this->tempDbPath = sys_get_temp_dir().'/nota-arkas-db-'.Str::uuid().'.sqlite';
        touch($this->tempDbPath);

        config(['database.connections.sqlite.database' => $this->tempDbPath]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Artisan::call('migrate', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        config(['database.connections.sqlite.database' => $this->originalDbPath]);
        $this->app->useStoragePath($this->originalStoragePath);

        foreach ($this->tempFiles as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        if (is_file($this->tempDbPath)) {
            @unlink($this->tempDbPath);
        }
        @unlink($this->tempDbPath.'-wal');
        @unlink($this->tempDbPath.'-shm');
        $this->removeDir($this->tempStoragePath);

        parent::tearDown();
    }

    private function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir.DIRECTORY_SEPARATOR.$entry;
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    /**
     * @return array{institution: Institution, transaction: Transaction}
     */
    private function seedSampleDataWithAllAssets(): array
    {
        $institution = app(InstitutionService::class)->create([
            'name' => 'SD Negeri Backup Utama',
            'npsn' => '55667788',
            'address' => 'Jl. Merdeka Backup No. 10',
        ]);

        Storage::disk('local')->put("institutions/{$institution->id}/letterhead.png", 'kop-png-binary');
        Storage::disk('local')->put("institutions/{$institution->id}/stamp.png", 'stamp-png-binary');
        Storage::disk('local')->put("institutions/{$institution->id}/signature.png", 'signature-png-binary');

        $institution->setting()->update([
            'letterhead_path' => "institutions/{$institution->id}/letterhead.png",
            'stamp_path' => "institutions/{$institution->id}/stamp.png",
            'signature_path' => "institutions/{$institution->id}/signature.png",
        ]);

        $toko = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko Sumber Karya',
        ]);

        $tx = Transaction::query()->create([
            'institution_id' => $institution->id,
            'penyedia_id' => $toko->id,
            'academic_year' => 2026,
            'source_transaction_id' => 'NOTA-BACKUP-1',
            'transaction_date' => '2026-04-12',
            'receipt_number' => 'BPU01',
            'description' => 'Pembelian Proyektor Kelas',
            'amount' => 4500000,
            'status' => TransactionStatusService::STATUS_GENERATED,
        ]);

        Storage::disk('local')->put("transactions/{$institution->id}/{$tx->id}/foto-1.jpg", 'foto-barang-binary');
        TransactionAttachment::query()->create([
            'transaction_id' => $tx->id,
            'file_path' => "transactions/{$institution->id}/{$tx->id}/foto-1.jpg",
            'original_filename' => 'foto-1.jpg',
            'file_type' => 'image/jpeg',
            'sort_order' => 1,
        ]);

        Storage::disk('local')->put("templates/{$institution->id}/custom-bast.docx", 'docx-template-binary');
        DocumentTemplate::query()->create([
            'institution_id' => $institution->id,
            'document_type' => DocumentTemplate::TYPE_CUSTOM,
            'template_name' => 'BAST Proyektor',
            'source_format' => DocumentTemplate::FORMAT_DOCX,
            'docx_path' => "templates/{$institution->id}/custom-bast.docx",
            'layout_json' => ['html' => '<p>BAST</p>'],
            'is_default' => false,
        ]);

        Storage::disk('local')->put("documents/{$institution->id}/{$tx->id}/paket.pdf", '%PDF-1.4 sample binary');
        DocumentGeneration::query()->create([
            'transaction_id' => $tx->id,
            'document_type' => 'paket',
            'package_variant' => 'paket',
            'doc_number' => 'BPU01',
            'nota_style' => 'kop_toko',
            'file_path' => "documents/{$institution->id}/{$tx->id}/paket.pdf",
            'generated_at' => now(),
        ]);

        return ['institution' => $institution, 'transaction' => $tx];
    }

    public function test_full_backup_and_restore_cycle_with_pre_restore_safety_snapshot_and_integrity_verification(): void
    {
        $seeded = $this->seedSampleDataWithAllAssets();
        $institution = $seeded['institution'];
        $tx = $seeded['transaction'];

        $backupService = app(BackupService::class);

        // 1. Buat backup penuh ZIP
        $backup = $backupService->createBackup('backup');
        $this->assertFileExists($backup['path']);
        $this->assertSame(1, $backup['summary']['institutions']);
        $this->assertSame(1, $backup['summary']['transactions']);
        $this->assertSame(1, $backup['categories']['transaction_photos']);
        $this->assertSame(3, $backup['categories']['institution_assets']);
        $this->assertSame(1, $backup['categories']['templates']);
        $this->assertSame(1, $backup['categories']['generated_documents']);

        // 2. Validasi isi ZIP & manifest
        $inspection = $backupService->inspectBackup($backup['path']);
        $this->assertTrue($inspection['checksum_verified']);
        $this->assertSame(1, $inspection['summary']['transactions']);

        // 3. Simulasikan kondisi setelah backup: user mengubah/menghapus data & file storage
        $tx->update(['description' => 'DATA TERUBAH SEMENTARA', 'amount' => 100]);
        $extraInst = app(InstitutionService::class)->create(['name' => 'SD Sementara Baru', 'npsn' => '99887766']);
        Storage::disk('local')->delete("transactions/{$institution->id}/{$tx->id}/foto-1.jpg");
        Storage::disk('local')->delete("institutions/{$institution->id}/stamp.png");
        Storage::disk('local')->delete("documents/{$institution->id}/{$tx->id}/paket.pdf");
        Storage::disk('local')->delete("templates/{$institution->id}/custom-bast.docx");

        $this->assertSame(2, Institution::query()->count());
        $this->assertFalse(Storage::disk('local')->exists("transactions/{$institution->id}/{$tx->id}/foto-1.jpg"));

        // 4. Jalankan restore
        $restoreResult = $backupService->restoreBackup($backup['path']);

        $this->assertTrue($restoreResult['integrity_ok']);
        $this->assertFileExists($restoreResult['pre_restore_backup']['path']);
        $this->assertStringStartsWith('pre-restore-', $restoreResult['pre_restore_backup']['filename']);

        // 5. Verifikasi DB & semua file storage kembali persis seperti kondisi backup
        $this->assertSame(1, Institution::query()->count());
        $this->assertDatabaseMissing('institutions', ['id' => $extraInst->id]);
        $restoredTx = Transaction::query()->findOrFail($tx->id);
        $this->assertSame('Pembelian Proyektor Kelas', $restoredTx->description);
        $this->assertEquals(4500000.0, (float) $restoredTx->amount);

        $this->assertSame('foto-barang-binary', Storage::disk('local')->get("transactions/{$institution->id}/{$tx->id}/foto-1.jpg"));
        $this->assertSame('stamp-png-binary', Storage::disk('local')->get("institutions/{$institution->id}/stamp.png"));
        $this->assertSame('kop-png-binary', Storage::disk('local')->get("institutions/{$institution->id}/letterhead.png"));
        $this->assertSame('signature-png-binary', Storage::disk('local')->get("institutions/{$institution->id}/signature.png"));
        $this->assertSame('docx-template-binary', Storage::disk('local')->get("templates/{$institution->id}/custom-bast.docx"));
        $this->assertSame('%PDF-1.4 sample binary', Storage::disk('local')->get("documents/{$institution->id}/{$tx->id}/paket.pdf"));

        // Pre-restore backup sendiri juga masih valid dan berisi kondisi sebelum restore (2 lembaga)
        $preInspection = $backupService->inspectBackup($restoreResult['pre_restore_backup']['path']);
        $this->assertSame(2, $preInspection['summary']['institutions']);
    }

    public function test_rejects_invalid_corrupted_or_unsafe_backup_without_touching_active_data(): void
    {
        $seeded = $this->seedSampleDataWithAllAssets();
        $backupService = app(BackupService::class);
        $validBackup = $backupService->createBackup('backup');

        // Case A: File bukan ZIP
        $notZip = sys_get_temp_dir().'/invalid-'.Str::uuid().'.zip';
        $this->tempFiles[] = $notZip;
        file_put_contents($notZip, 'bukan file zip');

        try {
            $backupService->restoreBackup($notZip);
            $this->fail('Expected exception for non-zip file');
        } catch (DomainException $e) {
            $this->assertStringContainsString('ZIP', $e->getMessage());
        }

        // Case B: ZIP rusak checksum-nya
        $tamperedZip = sys_get_temp_dir().'/tampered-'.Str::uuid().'.zip';
        $this->tempFiles[] = $tamperedZip;
        copy($validBackup['path'], $tamperedZip);
        $z = new ZipArchive;
        $z->open($tamperedZip);
        $z->addFromString('database/database.sqlite', 'corrupted-sqlite-bytes');
        $z->close();

        try {
            $backupService->restoreBackup($tamperedZip);
            $this->fail('Expected checksum validation failure');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Checksum', $e->getMessage());
        }

        // Case C: ZIP dengan path traversal entry
        $traversalZip = sys_get_temp_dir().'/traversal-'.Str::uuid().'.zip';
        $this->tempFiles[] = $traversalZip;
        $zt = new ZipArchive;
        $zt->open($traversalZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zt->addFromString('../evil.txt', 'bad');
        $zt->close();

        try {
            $backupService->inspectBackup($traversalZip);
            $this->fail('Expected path traversal rejection');
        } catch (DomainException $e) {
            $this->assertStringContainsString('tidak aman', $e->getMessage());
        }

        // Pastikan data aktif tetap 100% utuh
        $this->assertDatabaseHas('transactions', [
            'id' => $seeded['transaction']->id,
            'description' => 'Pembelian Proyektor Kelas',
        ]);
    }

    public function test_livewire_backup_ui_download_preview_restore_and_security(): void
    {
        $this->seedSampleDataWithAllAssets();
        $this->actingAs(User::factory()->create());

        $component = Livewire::test(BackupIndex::class)
            ->call('createBackup')
            ->assertSee('Backup Lengkap Berhasil Dibuat');

        $filename = $component->get('lastBackupResult.filename');
        $this->assertNotEmpty($filename);

        // Endpoint download mengembalikan ZIP valid
        $response = $this->get(route('backup.download', ['filename' => $filename]));
        $response->assertOk();
        $this->assertStringContainsString('application/zip', (string) $response->headers->get('Content-Type'));

        // Upload arsip backup yang salah melalui Livewire -> ditolak tanpa merusak data
        $badUpload = UploadedFile::fake()->createWithContent('rusak.zip', 'random invalid zip bytes');
        Livewire::test(BackupIndex::class)
            ->set('backupUpload', $badUpload)
            ->assertSet('restorePreview', null)
            ->assertSee('Validasi backup gagal');

        // Preview & konfirmasi restore dari backup tersimpan melalui UI Livewire
        Livewire::test(BackupIndex::class)
            ->call('previewSavedBackup', $filename)
            ->assertSet('restorePreview.checksum_verified', true)
            ->assertSee('Pratinjau & Konfirmasi Restore')
            ->call('confirmRestore')
            ->assertSet('lastRestoreResult.integrity_ok', true)
            ->assertSee('Restore Data & File Terverifikasi Berhasil');

        // Path traversal / non-existent download filename ditolak 404
        $this->get('/backup/tidak-ada.zip/download')->assertNotFound();
    }
}
