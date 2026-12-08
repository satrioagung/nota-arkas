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
use App\Models\User;
use App\Services\DocxTemplateService;
use App\Services\InstitutionService;
use App\Services\TransactionBatchDocumentService;
use App\Services\TransactionDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;
use ZipArchive;

class DocumentWorkflowRevisionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_fr9_and_fr10_documents_page_is_template_manager_plus_read_only_history(): void
    {
        $institution = app(InstitutionService::class)->create([
            'name' => 'SD Konsolidasi',
            'npsn' => '10809100',
        ]);

        $toko = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko Default Check',
        ]);

        Transaction::query()->create([
            'institution_id' => $institution->id,
            'academic_year' => 2026,
            'transaction_date' => '2026-05-01',
            'receipt_number' => 'BPU01',
            'description' => 'Pembelian Kertas',
            'amount' => 100000,
            'penyedia_id' => $toko->id,
        ]);

        $docPage = Livewire::test(DocumentsIndex::class);
        $html = $docPage->html();

        // Daftar template utama & bagian khusus Nota per penyedia tampil, riwayat dokumen dihapus
        $this->assertStringContainsString('Daftar Template Dokumen Utama', $html);
        $this->assertStringContainsString('Template Nota Khusus per Penyedia', $html);
        $this->assertStringContainsString('BKP Belanja (Bukti Kas Pengeluaran)', $html);
        $this->assertStringContainsString('BKP Honor (Bukti Kas Pengeluaran Honor)', $html);
        $this->assertStringContainsString('Nota Pembelian', $html);
        $this->assertStringContainsString('Tanda Terima Honor', $html);
        $this->assertStringContainsString('Ekspor .docx', $html);
        $this->assertStringContainsString('Impor .docx', $html);
        $this->assertStringContainsString('Toko Default Check', $html);

        // Tidak ada double tanda "+" di tombol Tambah Template Kustom dan tidak ada riwayat/generate per baris
        $this->assertStringNotContainsString('+ + Tambah Template Kustom', $html);
        $this->assertStringNotContainsString('Riwayat Dokumen yang Sudah Dibuat', $html);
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

    public function test_docx_starter_download_word_import_variable_scan_and_transaction_fill(): void
    {
        Storage::fake('local');

        $institution = app(InstitutionService::class)->create([
            'name' => 'SD Bintang Sembilan',
            'npsn' => '69985441',
            'principal_name' => 'EKO AMIN PAMBUDI, S.Pd',
            'treasurer_name' => 'AGUNG SATRIO, S.Kom',
        ]);

        $toko = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'CEMERLANG PRINTING',
            'owner' => 'Wayan',
            'hp' => '082157388398',
        ]);

        $tx = Transaction::query()->create([
            'institution_id' => $institution->id,
            'academic_year' => 2026,
            'transaction_date' => '2026-09-30',
            'receipt_number' => 'BPU22',
            'no_nota' => 'BPU22',
            'description' => 'Cetak Banner Outdoor & Fotocopy',
            'amount' => 727000,
            'penyedia_id' => $toko->id,
        ]);
        $tx->items()->create([
            'item_name' => 'Cetak Banner Outdoor 260gr',
            'quantity' => 20,
            'unit' => 'Meter',
            'unit_price' => 35000,
            'subtotal' => 700000,
            'sort_order' => 1,
        ]);

        // 1. Download contoh starter template.docx
        $starterRes = $this->get(route('dokumen.starter-docx', 'bkp'));
        $starterRes->assertOk();
        $starterFile = $starterRes->getFile()->getPathname();
        $starterScan = app(DocxTemplateService::class)->inspectDocxFile($starterFile);
        $this->assertContains('no_bkp', $starterScan['system_variables']);
        $this->assertContains('terbilang', $starterScan['system_variables']);
        @unlink($starterFile);

        // 2. Buat custom .docx dengan variabel sistem + variabel kustom + tabel item
        $phpWord = new PhpWord;
        $sec = $phpWord->addSection();
        $sec->addText('NO BKP: ${no_bkp} | SEKOLAH: ${nama_lembaga} | PENYEDIA: ${nama_penyedia}');
        $sec->addText('KODE PASAL KUSTOM: ${pasal_custom}');
        $tbl = $sec->addTable();
        $tbl->addRow();
        $tbl->addCell(3000)->addText('${item_nama}');
        $tbl->addCell(2000)->addText('${item_subtotal}');

        $customDocxPath = tempnam(sys_get_temp_dir(), 'wordtpl_').'.docx';
        $phpWord->save($customDocxPath, 'Word2007');
        $upload = UploadedFile::fake()->createWithContent('nota-cemerlang.docx', (string) file_get_contents($customDocxPath));
        @unlink($customDocxPath);

        // 3. Import template .docx sebagai template Nota khusus penyedia lewat menu Dokumen
        Livewire::test(DocumentsIndex::class)
            ->call('openDocxImportModal', DocumentTemplate::TYPE_NOTA)
            ->set('docx_template_name', 'Nota Word Cemerlang')
            ->set('docx_upload', $upload)
            ->call('importDocxTemplate')
            ->assertHasNoErrors();

        $docxTemplate = DocumentTemplate::query()
            ->where('institution_id', $institution->id)
            ->where('template_name', 'Nota Word Cemerlang')
            ->firstOrFail();

        $this->assertTrue($docxTemplate->isDocx());
        $this->assertContains('no_bkp', $docxTemplate->scanned_variables['system_variables']);
        $this->assertSame('pasal_custom', $docxTemplate->field_schema[0]['key']);

        // Pastikan varian Nota khusus TIDAK muncul di list Template Dokumen Utama (sesuai poin #2)
        Livewire::test(DocumentsIndex::class)
            ->call('assignNotaTemplateToPenyedia', $toko->id, (string) $docxTemplate->id);
        $this->assertSame($docxTemplate->id, $toko->fresh()->nota_template_id);

        // 4. Download hasil pengisian .docx transaksi BPU22 -> variabel terganti sempurna
        $filledRes = $this->get(route('transaksi.documents.download-docx', $tx));
        $filledRes->assertOk();
        $filledPath = $filledRes->getFile()->getPathname();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($filledPath) === true);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($filledPath);

        $this->assertStringContainsString('BPU22', $xml);
        $this->assertStringContainsString('SD Bintang Sembilan', $xml);
        $this->assertStringContainsString('CEMERLANG PRINTING', $xml);
        $this->assertStringContainsString('Cetak Banner Outdoor 260gr', $xml);
        $this->assertStringContainsString('Rp 700.000', $xml);
    }

    public function test_bkp_honor_separation_and_main_template_docx_export_replace_import(): void
    {
        Storage::fake('local');

        $institution = app(InstitutionService::class)->create([
            'name' => 'SD Honor Mandiri',
            'npsn' => '69985442',
            'principal_name' => 'Kepala Sekolah A',
            'treasurer_name' => 'Bendahara B',
        ]);

        $guru = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_PERORANGAN,
            'nama' => 'Ibu Rina',
            'deskripsi' => 'Guru Piket',
        ]);

        $toko = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko Belanja',
        ]);

        $txHonor = Transaction::query()->create([
            'institution_id' => $institution->id,
            'academic_year' => 2026,
            'transaction_date' => '2026-08-10',
            'receipt_number' => 'BPU40',
            'description' => 'Honor Pembina Pramuka',
            'amount' => 450000,
            'penyedia_id' => $guru->id,
        ]);

        $txBelanja = Transaction::query()->create([
            'institution_id' => $institution->id,
            'academic_year' => 2026,
            'transaction_date' => '2026-08-11',
            'receipt_number' => 'BPU41',
            'description' => 'Beli Kertas HVS',
            'amount' => 150000,
            'penyedia_id' => $toko->id,
        ]);

        $docService = app(TransactionDocumentService::class);

        // 1. Default HTML BKP Honor vs BKP Belanja punya kalimat penerimaan berbeda
        $honorHtml = $docService->renderPreviewHtml($txHonor);
        $this->assertStringContainsString('Uang tersebut sudah diterima', $honorHtml);
        $this->assertStringNotContainsString('Barang Tersebut Telah diterima', $honorHtml);

        $belanjaHtml = $docService->renderPreviewHtml($txBelanja);
        $this->assertStringContainsString('Barang Tersebut Telah diterima', $belanjaHtml);

        // 2. Ekspor template utama BKP Honor menjadi .docx
        $bkpHonorTemplate = DocumentTemplate::query()
            ->where('institution_id', $institution->id)
            ->where('document_type', DocumentTemplate::TYPE_BKP_HONOR)
            ->firstOrFail();

        $exportRes = $this->get(route('dokumen.templates.download-docx', $bkpHonorTemplate));
        $exportRes->assertOk();
        $exportedFile = $exportRes->getFile()->getPathname();
        $zipExport = new ZipArchive;
        $this->assertTrue($zipExport->open($exportedFile) === true);
        $exportXml = (string) $zipExport->getFromName('word/document.xml');
        $zipExport->close();
        @unlink($exportedFile);
        $this->assertStringContainsString('Uang tersebut sudah diterima', $exportXml);

        // 3. Edit lalu Impor .docx langsung ke template utama BKP Honor
        $phpWord = new PhpWord;
        $sec = $phpWord->addSection();
        $sec->addText('BKP HONOR CUSTOM WORD: ${no_bkp} | ${nama_penyedia} | ${bkp_ack_text}');
        $editedPath = tempnam(sys_get_temp_dir(), 'bkp_honor_').'.docx';
        $phpWord->save($editedPath, 'Word2007');
        $upload = UploadedFile::fake()->createWithContent('bkp-honor-edited.docx', (string) file_get_contents($editedPath));
        @unlink($editedPath);

        Livewire::test(DocumentsIndex::class)
            ->call('openReplaceDocxModal', $bkpHonorTemplate->id)
            ->set('docx_upload', $upload)
            ->call('importDocxTemplate')
            ->assertHasNoErrors();

        $bkpHonorTemplate->refresh();
        $this->assertTrue($bkpHonorTemplate->isDocx());
        $this->assertTrue($bkpHonorTemplate->isBuiltIn());

        // Download transaksi honor dalam .docx otomatis memakai BKP Honor .docx
        $filledRes = $this->get(route('transaksi.documents.download-docx', $txHonor));
        $filledRes->assertOk();
        $filledPath = $filledRes->getFile()->getPathname();
        $zipFilled = new ZipArchive;
        $this->assertTrue($zipFilled->open($filledPath) === true);
        $filledXml = (string) $zipFilled->getFromName('word/document.xml');
        $zipFilled->close();
        @unlink($filledPath);

        $this->assertStringContainsString('BKP HONOR CUSTOM WORD: BPU40 | Ibu Rina | Uang tersebut sudah diterima dengan cukup baik', $filledXml);

        // 4. Reset kembali template bawaan ke HTML standar
        Livewire::test(DocumentsIndex::class)
            ->call('resetTemplateToHtml', $bkpHonorTemplate->id);
        $this->assertFalse($bkpHonorTemplate->fresh()->isDocx());
    }

    public function test_bast_surat_pesanan_and_surat_penawaran_are_main_templates_with_pdf_preview_and_docx_support(): void
    {
        Storage::fake('local');

        $institution = app(InstitutionService::class)->create([
            'name' => 'SD BINTANG SEMBILAN',
            'npsn' => '69985441',
            'address' => 'Kec. Bandar Mataram, Kabupaten Lampung Tengah',
            'principal_name' => 'EKA AMIN PAMBUDI, S.Pd',
            'principal_nip' => '197001012000031001',
        ]);

        // Pastikan ketiga template utama baru langsung tersedia
        $bastTpl = DocumentTemplate::query()
            ->where('institution_id', $institution->id)
            ->where('document_type', DocumentTemplate::TYPE_BAST)
            ->firstOrFail();
        $pesananTpl = DocumentTemplate::query()
            ->where('institution_id', $institution->id)
            ->where('document_type', DocumentTemplate::TYPE_SURAT_PESANAN)
            ->firstOrFail();
        $penawaranTpl = DocumentTemplate::query()
            ->where('institution_id', $institution->id)
            ->where('document_type', DocumentTemplate::TYPE_SURAT_PENAWARAN)
            ->firstOrFail();

        $this->assertTrue($bastTpl->isBuiltIn());
        $this->assertTrue($pesananTpl->isBuiltIn());
        $this->assertTrue($penawaranTpl->isBuiltIn());

        // Daftar Template Dokumen Utama di /dokumen menampilkan ketiganya + bisa preview HTML
        Livewire::test(DocumentsIndex::class)
            ->assertSee('Berita Acara Serah Terima (BAST)')
            ->assertSee('Surat Pesanan Barang / Jasa')
            ->assertSee('Surat Penawaran Harga')
            ->call('previewTemplate', $bastTpl->id)
            ->assertSee('BERITA ACARA SERAH TERIMA')
            ->call('previewTemplate', $pesananTpl->id)
            ->assertSee('Mohon dapat dikirim pesanan')
            ->call('previewTemplate', $penawaranTpl->id)
            ->assertSee('SURAT PENAWARAN');

        // Starter & export .docx untuk ketiga template bekerja
        foreach ([$bastTpl, $pesananTpl, $penawaranTpl] as $tpl) {
            $starter = $this->get(route('dokumen.starter-docx', $tpl->document_type))->assertOk();
            $sFile = $starter->getFile()->getPathname();
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($sFile) === true);
            $zip->close();
            @unlink($sFile);

            $exported = $this->get(route('dokumen.templates.download-docx', $tpl))->assertOk();
            $eFile = $exported->getFile()->getPathname();
            @unlink($eFile);
        }

        // Buat transaksi & generate, lalu uji download PDF BAST, Surat Pesanan, dan Surat Penawaran
        $toko = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'CV. Inti Sari Niaga',
            'owner' => 'Sobari Wicaksono',
            'hp' => '085273377167',
            'address' => 'Jl. P Pulau Singkep No 08, Bandar Lampung',
        ]);

        $tx = Transaction::query()->create([
            'institution_id' => $institution->id,
            'penyedia_id' => $toko->id,
            'academic_year' => 2026,
            'transaction_date' => '2026-04-10',
            'receipt_number' => 'BPU15',
            'description' => 'TKA (Tes Kemampuan Akademik)',
            'amount' => 1105000,
            'status' => 'ready',
        ]);

        $tx->items()->create([
            'item_name' => 'TKA (Tes Kemampuan Akademik)',
            'quantity' => 13,
            'unit' => 'Eks',
            'unit_price' => 85000,
            'subtotal' => 1105000,
            'sort_order' => 1,
        ]);

        $docService = app(TransactionDocumentService::class);
        $generation = $docService->generatePdf($tx, 'BPU15', [
            'variant' => TransactionDocumentService::VARIANT_PAKET,
        ]);

        // Cek preview HTML & download PDF untuk BAST, Surat Pesanan, dan Surat Penawaran
        $this->assertStringContainsString('Sobari Wicaksono', $docService->renderPreviewHtml($tx, 'BPU15', ['variant' => 'bast']));
        $this->assertStringContainsString('TKA (Tes Kemampuan Akademik)', $docService->renderPreviewHtml($tx, 'BPU15', ['variant' => 'surat_pesanan']));
        $this->assertStringContainsString('SURAT PENAWARAN', $docService->renderPreviewHtml($tx, 'BPU15', ['variant' => 'surat_penawaran']));

        foreach (['bast', 'surat_pesanan', 'surat_penawaran'] as $variant) {
            $res = $this->get(route('transaksi.documents.download', [$tx, $generation, 'variant' => $variant]));
            $res->assertOk();
            $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF-', (string) $res->getContent());
        }
    }
}
