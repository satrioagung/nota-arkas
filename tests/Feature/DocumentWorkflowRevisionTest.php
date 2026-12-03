<?php

namespace Tests\Feature;

use App\Livewire\Documents\Index as DocumentsIndex;
use App\Livewire\MasterData\Index as MasterDataIndex;
use App\Livewire\Transactions\Index as TransactionsIndex;
use App\Livewire\Transactions\Show as TransactionsShow;
use App\Models\DocumentGeneration;
use App\Models\DocumentTemplate;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Models\TransactionDocumentAttachment;
use App\Services\InstitutionService;
use App\Services\TransactionBatchDocumentService;
use App\Services\TransactionDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class DocumentWorkflowRevisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_fr9_and_fr10_documents_page_is_template_manager_plus_read_only_history(): void
    {
        $institution = app(InstitutionService::class)->create([
            'name' => 'SD Konsolidasi',
            'npsn' => '10809100',
        ]);

        Transaction::query()->create([
            'institution_id' => $institution->id,
            'academic_year' => 2026,
            'transaction_date' => '2026-05-01',
            'receipt_number' => 'BPU01',
            'description' => 'Pembelian Kertas',
            'amount' => 100000,
        ]);

        $docPage = Livewire::test(DocumentsIndex::class);
        $html = $docPage->html();

        // Ada daftar template bawaan dan stat cards
        $this->assertStringContainsString('Daftar Template Dokumen', $html);
        $this->assertStringContainsString('BKP (Bukti Kas Pengeluaran)', $html);
        $this->assertStringContainsString('Nota Pembelian', $html);
        $this->assertStringContainsString('Tanda Terima Honor', $html);
        $this->assertStringContainsString('Transaksi Belum Digenerate', $html);

        // Tidak ada tabel/tombol generate per baris transaksi di /dokumen (FR-9)
        $this->assertStringNotContainsString('Transaksi Siap / Menunggu Generate', $html);
        $this->assertStringNotContainsString('Pratinjau &amp; Generate', $html);

        // Template bawaan tidak bisa dihapus
        $builtInBkp = DocumentTemplate::query()
            ->where('institution_id', $institution->id)
            ->where('document_type', DocumentTemplate::TYPE_BKP)
            ->firstOrFail();

        $docPage->call('deleteTemplate', $builtInBkp->id)
            ->assertDispatched('toast', message: 'Template bawaan tidak dapat dihapus.', type: 'error');
        $this->assertDatabaseHas('document_templates', ['id' => $builtInBkp->id]);
    }

    public function test_fr10_and_fr12_custom_template_creation_and_transaction_attachment_inclusion(): void
    {
        Storage::fake('local');

        $institution = app(InstitutionService::class)->create([
            'name' => 'SD BAST Uji',
            'npsn' => '10809101',
            'principal_name' => 'Kepsek BAST',
        ]);

        $toko = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko Jaya',
        ]);

        $tx = Transaction::query()->create([
            'institution_id' => $institution->id,
            'academic_year' => 2026,
            'transaction_date' => '2026-05-10',
            'receipt_number' => 'BPU10',
            'no_nota' => 'BPU10',
            'description' => 'Pengadaan Printer',
            'amount' => 1500000,
            'penyedia_id' => $toko->id,
        ]);

        // 1. Tambah template kustom "BAST" di menu Dokumen (FR-10)
        Livewire::test(DocumentsIndex::class)
            ->call('openCreateCustomTemplate')
            ->set('tpl_name', 'Berita Acara Serah Terima (BAST)')
            ->set('fieldSchema', [
                ['key' => 'nomor_bast', 'label' => 'Nomor BAST', 'type' => 'text', 'required' => true],
                ['key' => 'tanggal_bast', 'label' => 'Tanggal BAST', 'type' => 'date', 'required' => true],
                ['key' => 'catatan', 'label' => 'Keterangan Barang', 'type' => 'textarea', 'required' => false],
            ])
            ->call('saveTemplate')
            ->assertHasNoErrors();

        $bastTemplate = DocumentTemplate::query()
            ->where('institution_id', $institution->id)
            ->where('document_type', DocumentTemplate::TYPE_CUSTOM)
            ->where('template_name', 'Berita Acara Serah Terima (BAST)')
            ->firstOrFail();

        // 2. Di tab "Foto dan Lampiran" detail transaksi, template "BAST" otomatis muncul & bisa digenerate (FR-12)
        $show = Livewire::test(TransactionsShow::class, ['transaction' => $tx])
            ->call('setTab', 'photos');

        $show->assertSee('Foto dan Lampiran')
            ->assertSee('Lampiran Dokumen')
            ->call('openAddCustomAttachmentModal')
            ->assertSee('Berita Acara Serah Terima (BAST)')
            ->set('customAttachmentTemplateId', (string) $bastTemplate->id)
            ->set('customAttachmentData.nomor_bast', 'BAST/010/2026')
            ->set('customAttachmentData.tanggal_bast', '2026-05-10')
            ->set('customAttachmentData.catatan', '1 unit printer lengkap')
            ->call('saveCustomAttachment')
            ->assertHasNoErrors();

        $docAtt = TransactionDocumentAttachment::query()
            ->where('transaction_id', $tx->id)
            ->where('template_id', $bastTemplate->id)
            ->firstOrFail();

        Storage::disk('local')->assertExists($docAtt->file_path);

        // Bisa dilihat/diunduh melalui route lampiran-dokumen
        $this->get(route('transaksi.document-attachments.show', [$tx, $docAtt]))->assertOk();

        // 3. Saat generate Paket PDF transaksi, halaman BAST otomatis ikut tergabung (> 2 halaman: BKP + Nota + BAST)
        $generation = app(TransactionDocumentService::class)->generatePdf($tx, 'BPU10');
        $this->assertSame(3, $generation->metadata['page_count']);
        $this->assertSame(1, $generation->metadata['attachment_count']);
    }

    public function test_fr13_duplicate_nota_template_and_assign_per_penyedia(): void
    {
        Storage::fake('local');

        $institution = app(InstitutionService::class)->create([
            'name' => 'SD Template Nota',
            'npsn' => '10809102',
        ]);

        $defaultNota = DocumentTemplate::query()
            ->where('institution_id', $institution->id)
            ->where('document_type', DocumentTemplate::TYPE_NOTA)
            ->firstOrFail();

        // Duplikat template Nota di menu Dokumen lalu edit gayanya ke 'identitas_penyedia'
        Livewire::test(DocumentsIndex::class)
            ->call('duplicateNotaTemplate', $defaultNota->id);

        $duplicatedNota = DocumentTemplate::query()
            ->where('institution_id', $institution->id)
            ->where('document_type', DocumentTemplate::TYPE_NOTA)
            ->where('is_built_in', false)
            ->latest('id')
            ->firstOrFail();

        Livewire::test(DocumentsIndex::class)
            ->call('openEditTemplate', $duplicatedNota->id)
            ->set('tpl_name', 'Nota Khusus Fotocopy')
            ->set('cfg_nota_style', 'identitas_penyedia')
            ->set('cfg_show_store_stamp', false)
            ->call('saveTemplate')
            ->assertHasNoErrors();

        // Assign ke penyedia "Fotocopy Cemerlang" lewat Master Data
        Livewire::test(MasterDataIndex::class)
            ->call('openCreateModal', Penyedia::TIPE_TOKO)
            ->set('nama', 'Fotocopy Cemerlang')
            ->set('owner', 'Pak Hendro')
            ->set('npwp', '09.111.222.3-444.000')
            ->set('nota_template_id', (string) $duplicatedNota->id)
            ->call('save')
            ->assertHasNoErrors();

        $penyedia = Penyedia::query()
            ->where('institution_id', $institution->id)
            ->where('nama', 'Fotocopy Cemerlang')
            ->firstOrFail();
        $this->assertSame($duplicatedNota->id, $penyedia->nota_template_id);

        $tx = Transaction::query()->create([
            'institution_id' => $institution->id,
            'academic_year' => 2026,
            'transaction_date' => '2026-05-15',
            'receipt_number' => 'BPU18',
            'no_nota' => 'BPU18',
            'description' => 'Fotocopy Soal Ujian',
            'amount' => 300000,
            'penyedia_id' => $penyedia->id,
        ]);

        // Tanpa override nota_style, service otomatis memakai template penyedia ('identitas_penyedia')
        $generation = app(TransactionDocumentService::class)->generatePdf($tx);
        $this->assertSame('identitas_penyedia', $generation->nota_style);
        $this->assertSame($duplicatedNota->id, $generation->metadata['nota_template_id']);
    }

    public function test_fr11_generate_all_batch_and_three_download_formats_including_custom_attachments(): void
    {
        Storage::fake('local');

        $institution = app(InstitutionService::class)->create([
            'name' => 'SD Batch Lengkap',
            'npsn' => '10809103',
        ]);

        $toko = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko Maju',
        ]);

        $guru = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_PERORANGAN,
            'nama' => 'Ibu Sari',
            'deskripsi' => 'Guru Piket',
        ]);

        // Buat template BAST kustom
        $bastTemplate = DocumentTemplate::query()->create([
            'institution_id' => $institution->id,
            'document_type' => DocumentTemplate::TYPE_CUSTOM,
            'template_name' => 'BAST',
            'is_built_in' => false,
            'is_default' => false,
            'field_schema' => [
                ['key' => 'nomor_bast', 'label' => 'Nomor BAST', 'type' => 'text', 'required' => true],
            ],
            'configuration' => ['show_letterhead' => true, 'show_signatures' => true],
        ]);

        $txList = [];
        for ($i = 1; $i <= 5; $i++) {
            $txList[] = Transaction::query()->create([
                'institution_id' => $institution->id,
                'academic_year' => 2026,
                'transaction_date' => '2026-06-0'.$i,
                'receipt_number' => 'BPU0'.$i,
                'no_nota' => 'BPU0'.$i,
                'description' => 'Transaksi Batch '.$i,
                'amount' => 100000 * $i,
                'penyedia_id' => $i === 5 ? $guru->id : $toko->id,
            ]);
        }

        // Tambah lampiran BAST pada BPU01
        app(TransactionDocumentService::class)->generateCustomAttachmentPdf(
            $txList[0],
            $bastTemplate,
            ['nomor_bast' => 'BAST/001']
        );

        // Generate 1 transaksi duluan (BPU02) untuk menguji skip default di Generate Semua
        app(TransactionDocumentService::class)->generatePdf($txList[1]);

        $selectedIds = collect($txList)->pluck('id')->all();

        // Jalankan Generate Semua untuk 5 transaksi tercentang (skip yang sudah ada = 1, dibuat baru = 4)
        $index = Livewire::test(TransactionsIndex::class)
            ->set('selectedIds', $selectedIds)
            ->call('openBatchGenerateModal')
            ->assertSet('batchFromSelection', true)
            ->assertSet('batchTotalCount', 5)
            ->assertSet('batchAlreadyGeneratedCount', 1)
            ->call('generateAllNow')
            ->assertSet('batchStage', 'done')
            ->assertSet('batchGeneratedCount', 4)
            ->assertSet('batchSkippedCount', 1);

        $token = $index->get('batchDownloadToken');
        $this->assertNotNull($token);

        // Opsi 1: Satu PDF gabungan
        $mergedRes = $this->get(route('transaksi.batch.download', [$token, 'format' => TransactionBatchDocumentService::FORMAT_MERGED_PDF]));
        $mergedRes->assertOk();
        $mergedFile = $mergedRes->getFile()->getPathname();
        $this->assertStringStartsWith('%PDF-', (string) file_get_contents($mergedFile));
        @unlink($mergedFile);

        // Opsi 2: ZIP per transaksi (berisi BPU01.pdf .. BPU05.pdf)
        $zipTxRes = $this->get(route('transaksi.batch.download', [$token, 'format' => TransactionBatchDocumentService::FORMAT_ZIP_PER_TX]));
        $zipTxRes->assertOk();
        $zipTxFile = $zipTxRes->getFile()->getPathname();
        $zip1 = new ZipArchive;
        $this->assertTrue($zip1->open($zipTxFile) === true);
        $entries1 = [];
        for ($i = 0; $i < $zip1->numFiles; $i++) {
            $entries1[] = $zip1->getNameIndex($i);
        }
        $zip1->close();
        @unlink($zipTxFile);

        $this->assertCount(5, $entries1);
        $this->assertContains('BPU01.pdf', $entries1);
        $this->assertContains('BPU05.pdf', $entries1);

        // Opsi 3: ZIP per jenis dokumen (BKP/, Nota-Honor/, dan Lampiran/ berisi BAST!)
        $zipTypeRes = $this->get(route('transaksi.batch.download', [$token, 'format' => TransactionBatchDocumentService::FORMAT_ZIP_PER_TYPE]));
        $zipTypeRes->assertOk();
        $zipTypeFile = $zipTypeRes->getFile()->getPathname();
        $zip2 = new ZipArchive;
        $this->assertTrue($zip2->open($zipTypeFile) === true);
        $entries2 = [];
        for ($i = 0; $i < $zip2->numFiles; $i++) {
            $entries2[] = $zip2->getNameIndex($i);
        }
        $zip2->close();
        @unlink($zipTypeFile);

        $this->assertContains('BKP/BPU01-BKP.pdf', $entries2);
        $this->assertContains('Nota-Honor/BPU01-Nota.pdf', $entries2);
        $this->assertContains('Nota-Honor/BPU05-Honor.pdf', $entries2);
        $this->assertContains('Lampiran/BPU01-bast.pdf', $entries2);

        // Uji Regenerate ulang yang sudah ada = true -> men-generate ulang seluruh 5 transaksi (skipped = 0)
        $regen = Livewire::test(TransactionsIndex::class)
            ->set('selectedIds', $selectedIds)
            ->call('openBatchGenerateModal')
            ->set('batchRegenerateExisting', true)
            ->call('generateAllNow')
            ->assertSet('batchGeneratedCount', 5)
            ->assertSet('batchSkippedCount', 0);

        $this->assertNotNull($regen->get('batchDownloadToken'));
        $this->assertSame(2, DocumentGeneration::query()->where('transaction_id', $txList[1]->id)->count());
    }
}
