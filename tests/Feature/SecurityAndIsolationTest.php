<?php

namespace Tests\Feature;

use App\Livewire\Settings\DocumentSettingsPage;
use App\Livewire\Transactions\Show as TransactionShow;
use App\Models\DocumentGeneration;
use App\Models\DocumentTemplate;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Models\TransactionAttachment;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\InstitutionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SecurityAndIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_file_access_and_routes_enforce_strict_institution_isolation(): void
    {
        Storage::fake('local');

        $instService = app(InstitutionService::class);
        $context = app(InstitutionContext::class);

        $instA = $instService->create(['name' => 'Sekolah A', 'npsn' => '10101010']);
        $instB = $instService->create(['name' => 'Sekolah B', 'npsn' => '20202020']);

        Storage::disk('local')->put("institutions/{$instA->id}/stamp.png", 'stamp-a');
        $instA->setting()->update(['stamp_path' => "institutions/{$instA->id}/stamp.png"]);

        $penyediaA = Penyedia::query()->create([
            'institution_id' => $instA->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko A',
            'stempel' => "institutions/{$instA->id}/penyedia-stamp.png",
        ]);
        Storage::disk('local')->put("institutions/{$instA->id}/penyedia-stamp.png", 'pstamp-a');

        $txA = Transaction::query()->create([
            'institution_id' => $instA->id,
            'penyedia_id' => $penyediaA->id,
            'transaction_date' => '2026-03-01',
            'receipt_number' => 'BPU01',
            'description' => 'Belanja Rahasia Sekolah A',
            'amount' => 100000,
            'status' => 'ready',
        ]);

        Storage::disk('local')->put("transactions/{$instA->id}/{$txA->id}/foto.jpg", 'jpg-a');
        $attA = TransactionAttachment::query()->create([
            'transaction_id' => $txA->id,
            'file_path' => "transactions/{$instA->id}/{$txA->id}/foto.jpg",
            'original_filename' => 'foto.jpg',
            'file_type' => 'image/jpeg',
            'sort_order' => 1,
        ]);

        Storage::disk('local')->put("documents/{$instA->id}/{$txA->id}/doc.pdf", '%PDF-1.4 a');
        $genA = DocumentGeneration::query()->create([
            'transaction_id' => $txA->id,
            'document_type' => 'paket',
            'package_variant' => 'paket',
            'doc_number' => 'BPU01',
            'nota_style' => 'kop_toko',
            'file_path' => "documents/{$instA->id}/{$txA->id}/doc.pdf",
            'generated_at' => now(),
        ]);

        $tplA = DocumentTemplate::query()->create([
            'institution_id' => $instA->id,
            'document_type' => DocumentTemplate::TYPE_BKP,
            'template_name' => 'Template A',
            'source_format' => DocumentTemplate::FORMAT_HTML,
            'layout_json' => ['html' => '<p>A</p>'],
            'is_default' => true,
        ]);

        // Ketika lembaga aktif adalah Sekolah B, seluruh akses file & halaman milik Sekolah A wajib ditolak (404)
        $this->actingAs(User::factory()->create());
        $context->setActive($instB);

        $this->get(route('transaksi.show', $txA))->assertNotFound();
        $this->get(route('transaksi.attachments.show', [$txA, $attA]))->assertNotFound();
        $this->get(route('transaksi.documents.download', [$txA, $genA]))->assertNotFound();
        $this->get(route('pengaturan.assets.show', [$instA, 'stamp']))->assertNotFound();
        $this->get(route('master-data.penyedia.stamp', $penyediaA))->assertNotFound();
        $this->get(route('dokumen.templates.download-docx', $tplA))->assertNotFound();
        $this->get(route('transaksi.documents.download-docx', $txA))->assertNotFound();

        // Ketika aktif kembali ke Sekolah A, akses berjalan normal
        $context->setActive($instA);

        $this->get(route('transaksi.show', $txA))->assertOk();
        $this->get(route('transaksi.attachments.show', [$txA, $attA]))->assertOk();
        $this->get(route('transaksi.documents.download', [$txA, $genA]))->assertOk();
        $this->get(route('pengaturan.assets.show', [$instA, 'stamp']))->assertOk();
        $this->get(route('master-data.penyedia.stamp', $penyediaA))->assertOk();
        $this->get(route('dokumen.templates.download-docx', $tplA))->assertOk();
    }

    public function test_upload_validation_rejects_disallowed_file_types(): void
    {
        $inst = app(InstitutionService::class)->create(['name' => 'SD Validasi Upload', 'npsn' => '30303030']);
        app(InstitutionContext::class)->setActive($inst);

        $tx = Transaction::query()->create([
            'institution_id' => $inst->id,
            'transaction_date' => '2026-03-01',
            'receipt_number' => 'BPU01',
            'description' => 'Item',
            'amount' => 10000,
            'status' => 'incomplete',
        ]);

        // Foto transaksi menolak file non-gambar (.php / .txt)
        $badPhoto = UploadedFile::fake()->create('script.php', 10, 'text/x-php');
        Livewire::test(TransactionShow::class, ['transaction' => $tx])
            ->set('photoUploads', [$badPhoto])
            ->call('uploadPhotos')
            ->assertHasErrors(['photoUploads.*']);

        // Pengaturan stempel menolak file non-gambar/non-PNG
        $badAsset = UploadedFile::fake()->create('fake.exe', 10, 'application/octet-stream');
        Livewire::test(DocumentSettingsPage::class)
            ->set('stamp_upload', $badAsset)
            ->call('save')
            ->assertHasErrors(['stamp_upload']);
    }
}
