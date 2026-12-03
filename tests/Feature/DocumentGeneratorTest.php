<?php

namespace Tests\Feature;

use App\Livewire\Documents\Index as DocumentsIndex;
use App\Livewire\Settings\DocumentSettingsPage;
use App\Livewire\Transactions\Index as TransactionsIndex;
use App\Models\DocumentGeneration;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Models\User;
use App\Services\InstitutionService;
use App\Services\TransactionAttachmentService;
use App\Services\TransactionDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class DocumentGeneratorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_institution_document_settings_uploads_transparent_png_assets_and_renders_live_preview(): void
    {
        Storage::fake('local');

        $institution = app(InstitutionService::class)->create([
            'name' => 'SD Negeri Maju Jaya',
            'npsn' => '10809001',
            'address' => 'Jl. Pendidikan No. 7',
            'principal_name' => 'Drs. Hasanuddin',
            'principal_nip' => '197001011995121001',
            'treasurer_name' => 'Siti Rahayu, S.Pd',
            'treasurer_nip' => '198205052009032002',
        ]);

        $logo = $this->createPngUpload('logo.png', 160, 160, false);
        $stamp = $this->createPngUpload('stempel.png', 200, 200, true);
        $kepsekSig = $this->createPngUpload('ttd-kepsek.png', 220, 100, true);
        $bendaharaSig = $this->createPngUpload('ttd-bendahara.png', 220, 100, true);

        $component = Livewire::test(DocumentSettingsPage::class)
            ->set('city', 'Bandar Lampung')
            ->set('paper_size', 'F4')
            ->set('paper_orientation', 'portrait')
            ->set('photo_orientation', 'landscape')
            ->set('font_family', 'dejavuserif')
            ->set('font_size', 11)
            ->set('kop_position', 'left')
            ->set('stamp_position', 'center')
            ->set('signature_position', 'split')
            ->set('element_spacing', 'spacious')
            ->set('nota_style', 'identitas_penyedia')
            ->set('show_stamp', true)
            ->set('show_signatures', true)
            ->set('show_nip', true)
            ->set('logo_upload', $logo)
            ->set('stamp_upload', $stamp)
            ->set('signature_upload', $kepsekSig)
            ->set('treasurer_signature_upload', $bendaharaSig)
            ->call('save')
            ->assertHasNoErrors();

        $setting = $institution->fresh()->setting;
        $this->assertNotNull($setting->logo_path);
        $this->assertNotNull($setting->stamp_path);
        $this->assertNotNull($setting->signature_path);
        $this->assertNotNull($setting->treasurer_signature_path);
        Storage::disk('local')->assertExists($setting->stamp_path);
        Storage::disk('local')->assertExists($setting->treasurer_signature_path);

        // Verifikasi stempel & tanda tangan tetap berformat PNG (transparan)
        $this->assertStringEndsWith('.png', $setting->stamp_path);
        $this->assertStringEndsWith('.png', $setting->signature_path);
        $this->assertStringEndsWith('.png', $setting->treasurer_signature_path);
        $this->assertSame('F4', $setting->paper_size);
        $this->assertSame('dejavuserif', $setting->document_settings['font_family']);
        $this->assertSame('identitas_penyedia', $setting->document_settings['nota_style']);

        // Akses aset aman via route
        $this->get(route('pengaturan.assets.show', [$institution, 'stamp']))->assertOk();

        // Uji pratinjau langsung pada tab Preview
        $component->call('setTab', 'preview');
        $html = $component->html();
        $this->assertStringContainsString('Pratinjau Dokumen PDF (Live)', $html);
        $this->assertStringContainsString('SD Negeri Maju Jaya', $html);
    }

    public function test_renders_pdf_package_with_kop_transparent_stamp_signatures_resized_ordered_photos_and_page_breaks(): void
    {
        Storage::fake('local');

        $institutionService = app(InstitutionService::class);
        $institution = $institutionService->create([
            'name' => 'SD Harapan Bangsa',
            'npsn' => '10809002',
            'address' => 'Jl. Merdeka No. 1',
            'principal_name' => 'Budi Santoso',
            'principal_nip' => '197102021998011001',
            'treasurer_name' => 'Ani Lestari',
            'treasurer_nip' => '198404042010012003',
        ]);

        // Simpan PNG transparan asli ke storage lokal
        $stampPath = "institutions/{$institution->id}/assets/stamp.png";
        $kepsekPath = "institutions/{$institution->id}/assets/kepsek.png";
        $bendaharaPath = "institutions/{$institution->id}/assets/bendahara.png";
        $logoPath = "institutions/{$institution->id}/assets/logo.png";

        Storage::disk('local')->put($logoPath, $this->createPngBinary(140, 140, false));
        Storage::disk('local')->put($stampPath, $this->createPngBinary(160, 160, true));
        Storage::disk('local')->put($kepsekPath, $this->createPngBinary(180, 80, true));
        Storage::disk('local')->put($bendaharaPath, $this->createPngBinary(180, 80, true));

        $institutionService->updateSettings($institution, [
            'logo_path' => $logoPath,
            'stamp_path' => $stampPath,
            'signature_path' => $kepsekPath,
            'treasurer_signature_path' => $bendaharaPath,
            'paper_size' => 'F4',
            'paper_orientation' => 'portrait',
            'document_settings' => [
                'city' => 'Metro',
                'show_stamp' => true,
                'show_signatures' => true,
                'font_family' => 'dejavuserif',
                'font_size' => 10,
                'kop_position' => 'center',
                'stamp_position' => 'center',
                'signature_position' => 'split',
                'element_spacing' => 'normal',
                'nota_style' => 'kop_toko',
                'photo_orientation' => 'landscape',
            ],
        ]);

        $tokoStampPath = "institutions/{$institution->id}/penyedia/toko-stamp.png";
        Storage::disk('local')->put($tokoStampPath, $this->createPngBinary(140, 140, true));

        $toko = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'CV Karya Mandiri',
            'owner' => 'Rudi Hartono',
            'hp' => '0811223344',
            'address' => 'Jl. Sudirman No. 99',
            'npwp' => '02.111.222.3-444.000',
            'kop' => "CV KARYA MANDIRI\nSupplier ATK & Perlengkapan Sekolah",
            'stempel' => $tokoStampPath,
        ]);

        $tx = Transaction::query()->create([
            'institution_id' => $institution->id,
            'academic_year' => 2026,
            'transaction_date' => '2026-05-12',
            'receipt_number' => 'BPU15',
            'no_nota' => 'NOTA-15',
            'description' => 'Pembelian ATK Kantor',
            'amount' => 125000,
            'penyedia_id' => $toko->id,
            'manual_data' => [
                'bkp' => [
                    'kode_rekening' => '5.1.02.01.01.0024',
                    'sumber_dana' => 'BOS Reguler',
                ],
            ],
        ]);
        $tx->items()->create([
            'item_name' => 'Kertas HVS F4 70gr',
            'quantity' => 2,
            'unit' => 'Rim',
            'unit_price' => 62500,
            'subtotal' => 125000,
            'sort_order' => 1,
        ]);

        // Unggah 2 foto dokumentasi berurutan (termasuk gambar besar untuk uji resize efisiensi PDF)
        $attachmentService = app(TransactionAttachmentService::class);
        $att1 = $attachmentService->upload($tx, UploadedFile::fake()->image('foto-pertama.jpg', 1800, 1200), 'Nota fisik');
        $att2 = $attachmentService->upload($tx, UploadedFile::fake()->image('foto-kedua.jpg', 1600, 1200), 'Barang diterima');

        // Tukar urutan foto lalu cek di pratinjau agar mengikuti urutan upload/reorder
        $attachmentService->moveUp($tx, $att2);

        $docService = app(TransactionDocumentService::class);

        // Uji 3 gaya Nota + format default BKP baru (BUKTI KAS PENGELUARAN, 3 TTD, kotak PPn/PPh/dibukukan)
        foreach (['sederhana', 'kop_toko', 'identitas_penyedia'] as $style) {
            $previewHtml = $docService->renderPreviewHtml($tx, 'NOTA-15', ['nota_style' => $style]);
            $this->assertStringContainsString('BUKTI KAS PENGELUARAN', $previewHtml);
            $this->assertStringContainsString('Terima dari Bendahara', $previewHtml);
            $this->assertStringContainsString('Telah dipungut :', $previewHtml);
            $this->assertStringContainsString('Seratus dua puluh lima ribu rupiah', $previewHtml);
            $this->assertStringContainsString('CV Karya Mandiri', $previewHtml);
            $this->assertStringContainsString('DejaVu Serif', $previewHtml);
            $this->assertStringContainsString('Lampiran Foto Dokumentasi', $previewHtml);
            // Foto #1 sekarang harus 'Barang diterima' karena sudah di-moveUp
            $this->assertTrue(strpos($previewHtml, 'Barang diterima') < strpos($previewHtml, 'Nota fisik'));
        }

        // Generate Paket PDF resmi -> harus minimal 3 halaman (1 BKP, 1 Nota, 1 Foto Dokumentasi)
        $generation = $docService->generatePdf($tx, 'NOTA-15', [
            'variant' => TransactionDocumentService::VARIANT_PAKET,
            'nota_style' => 'identitas_penyedia',
        ]);

        Storage::disk('local')->assertExists($generation->file_path);
        $pdfRaw = Storage::disk('local')->get($generation->file_path);
        $this->assertStringStartsWith('%PDF-', $pdfRaw);
        $this->assertSame(3, $generation->metadata['page_count']);
        $this->assertSame(2, $generation->metadata['photo_count']);
        $this->assertSame('paket', $generation->package_variant);
        $this->assertNotNull($att1->id);
    }

    public function test_download_variants_bkp_nota_paket_zip_and_documents_page_history(): void
    {
        Storage::fake('local');

        $institution = app(InstitutionService::class)->create([
            'name' => 'SD Negeri Nusantara',
            'npsn' => '10809003',
        ]);

        $toko = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko Jaya Abadi',
        ]);

        $tx = Transaction::query()->create([
            'institution_id' => $institution->id,
            'academic_year' => 2026,
            'transaction_date' => '2026-06-01',
            'receipt_number' => 'BPU25',
            'no_nota' => 'BPU25',
            'description' => 'Belanja Spidol & Penghapus',
            'amount' => 240000,
            'penyedia_id' => $toko->id,
        ]);

        $attachmentService = app(TransactionAttachmentService::class);
        $attachmentService->upload($tx, UploadedFile::fake()->image('dokumentasi-1.jpg', 800, 600), 'Foto ke-1');
        $attachmentService->upload($tx, UploadedFile::fake()->image('dokumentasi-2.jpg', 800, 600), 'Foto ke-2');

        // FR-9: Generate individual dilakukan dari menu Transaksi, bukan dari menu Dokumen
        $txPage = Livewire::test(TransactionsIndex::class)
            ->call('openGenerateModal', $tx->id)
            ->call('toggleGeneratePreview')
            ->assertSet('showGeneratePreview', true)
            ->set('generateNotaStyle', 'sederhana')
            ->call('generateDocument');

        $generation = DocumentGeneration::query()->where('transaction_id', $tx->id)->latest('id')->firstOrFail();

        // Uji generate ulang menambah riwayat baru tanpa merusak riwayat sebelumnya
        $txPage->set('generateNotaStyle', 'kop_toko')->call('generateDocument');
        $this->assertSame(2, DocumentGeneration::query()->where('transaction_id', $tx->id)->count());

        // Halaman /dokumen berfokus pada Template Dokumen Utama dan Template Nota Khusus per Penyedia
        $docPage = Livewire::test(DocumentsIndex::class);
        $docPage->assertSee('Daftar Template Dokumen Utama')
            ->assertSee('Template Nota Khusus per Penyedia')
            ->assertDontSee('Transaksi Siap / Menunggu Generate')
            ->assertDontSee('Riwayat Dokumen yang Sudah Dibuat');

        $latestGen = DocumentGeneration::query()->where('transaction_id', $tx->id)->latest('id')->firstOrFail();

        // 1. Download Paket PDF
        $paketRes = $this->get(route('transaksi.documents.download', [$tx, $latestGen, 'variant' => 'paket']));
        $paketRes->assertOk();
        $this->assertStringContainsString('BKP-NOTA-BPU25-sd-negeri-nusantara.pdf', (string) $paketRes->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $paketRes->getContent());

        // 2. Download BKP saja
        $bkpRes = $this->get(route('transaksi.documents.download', [$tx, $latestGen, 'variant' => 'bkp']));
        $bkpRes->assertOk();
        $this->assertStringContainsString('BKP-BPU25-sd-negeri-nusantara.pdf', (string) $bkpRes->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $bkpRes->getContent());

        // 3. Download Nota saja
        $notaRes = $this->get(route('transaksi.documents.download', [$tx, $latestGen, 'variant' => 'nota']));
        $notaRes->assertOk();
        $this->assertStringContainsString('NOTA-BPU25-sd-negeri-nusantara.pdf', (string) $notaRes->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $notaRes->getContent());

        // 4. Download ZIP (PDF + Foto asli berurutan)
        $zipRes = $this->get(route('transaksi.documents.download', [$tx, $latestGen, 'variant' => 'zip']));
        $zipRes->assertOk();
        $this->assertStringContainsString('PAKET-DOKUMEN-BPU25-sd-negeri-nusantara.zip', (string) $zipRes->headers->get('Content-Disposition'));

        $zipFile = $zipRes->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipFile) === true);
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entries[] = $zip->getNameIndex($i);
        }
        $zip->close();

        $this->assertContains('BKP-NOTA-BPU25-sd-negeri-nusantara.pdf', $entries);
        $this->assertContains('foto-dokumentasi/01-dokumentasi-1.jpg', $entries);
        $this->assertContains('foto-dokumentasi/02-dokumentasi-2.jpg', $entries);
    }

    private function createPngBinary(int $width, int $height, bool $transparent): string
    {
        $im = imagecreatetruecolor($width, $height);
        imagesavealpha($im, true);

        if ($transparent) {
            $bg = imagecolorallocatealpha($im, 0, 0, 0, 127);
            imagefill($im, 0, 0, $bg);
            $fg = imagecolorallocatealpha($im, 30, 64, 175, 20);
            imageellipse($im, (int) ($width / 2), (int) ($height / 2), $width - 20, $height - 20, $fg);
        } else {
            $bg = imagecolorallocate($im, 255, 255, 255);
            imagefill($im, 0, 0, $bg);
            $fg = imagecolorallocate($im, 37, 99, 235);
            imagefilledrectangle($im, 15, 15, $width - 15, $height - 15, $fg);
        }

        ob_start();
        imagepng($im);
        $binary = (string) ob_get_clean();
        imagedestroy($im);

        return $binary;
    }

    private function createPngUpload(string $filename, int $width, int $height, bool $transparent): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $filename,
            $this->createPngBinary($width, $height, $transparent)
        );
    }
}
