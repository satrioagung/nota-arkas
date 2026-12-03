<?php

namespace Tests\Feature;

use App\Livewire\MasterData\Index as MasterDataIndex;
use App\Livewire\Transactions\Index as TransactionsIndex;
use App\Livewire\Transactions\Show as TransactionsShow;
use App\Models\DocumentGeneration;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Arkas\ArkasImportService;
use App\Services\InstitutionContext;
use App\Services\InstitutionService;
use App\Services\TransactionDocumentService;
use App\Services\TransactionStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class TransactionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_transaction_list_natural_sort_page_size_no_scroll_and_institution_isolation(): void
    {
        $institutionService = app(InstitutionService::class);
        $context = app(InstitutionContext::class);

        $instA = $institutionService->create(['name' => 'SD Negeri A', 'npsn' => '10801111']);
        $instB = $institutionService->create(['name' => 'SD Negeri B', 'npsn' => '10802222']);

        $penyediaA = Penyedia::query()->create([
            'institution_id' => $instA->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko Mandala',
        ]);

        // Buat BPU10, BPU2, BPU1 untuk verifikasi FR-1 natural sort (BPU1 -> BPU2 -> BPU10)
        foreach (['BPU10', 'BPU2', 'BPU1'] as $noBukti) {
            Transaction::query()->create([
                'institution_id' => $instA->id,
                'transaction_date' => '2026-04-01',
                'receipt_number' => $noBukti,
                'description' => 'Transaksi '.$noBukti,
                'amount' => 100000,
                'penyedia_id' => $penyediaA->id,
            ]);
        }

        // Tambah 12 transaksi lagi agar total 15 -> bisa uji FR-2 pageSize = 10 & FR-3 no-scroll pagination
        for ($i = 11; $i <= 22; $i++) {
            Transaction::query()->create([
                'institution_id' => $instA->id,
                'transaction_date' => '2026-04-02',
                'receipt_number' => 'BPU'.$i,
                'description' => 'Transaksi BPU'.$i,
                'amount' => 100000,
                'penyedia_id' => $penyediaA->id,
            ]);
        }

        $txB = Transaction::query()->create([
            'institution_id' => $instB->id,
            'transaction_date' => '2026-06-01',
            'receipt_number' => 'BPU-B-999',
            'description' => 'Belanja Rahasia Lembaga B',
            'amount' => 999000,
        ]);

        $context->setActive($instA);

        $this->get(route('transaksi.show', $txB))->assertNotFound();

        $component = Livewire::test(TransactionsIndex::class)
            ->assertDontSee('Belanja Rahasia Lembaga B')
            // FR-6: kolom status tidak ada di tabel transaksi
            ->assertDontSee('Status BKP')
            ->assertDontSee('Status Nota')
            ->assertDontSee('Status Foto')
            // FR-1: BPU1 muncul sebelum BPU2, dan BPU2 muncul sebelum BPU10
            ->assertSeeInOrder(['Transaksi BPU1', 'Transaksi BPU2', 'Transaksi BPU10']);

        // FR-2 & FR-3: ubah page size ke 10 -> menampilkan pagination tanpa scrollIntoView
        $component->call('setPageSize', '10')
            ->assertSet('perPage', '10');

        $html = $component->html();
        $this->assertStringNotContainsString('scrollIntoView', $html);
        $this->assertStringContainsString('txTablePageSize', $html);
        $this->assertStringContainsString('Halaman 2', $html);
    }

    public function test_quick_assign_penyedia_and_branching_document_generation_with_prefilled_no_nota(): void
    {
        Storage::fake('local');

        $institution = app(InstitutionService::class)->create([
            'name' => 'SD Bintang Sembilan',
            'npsn' => '69985441',
            'principal_name' => 'Eka Sulistia, S.Pd.',
            'treasurer_name' => 'Agung Satrio, S.Kom.',
        ]);

        $toko = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko Hadi Mandala',
            'owner' => 'Hadi',
            'address' => 'Pasar Mandala',
        ]);

        $guru = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_PERORANGAN,
            'nama' => 'Alfimawati Sa\'diah',
            'deskripsi' => 'Guru Kelas',
            'nip_nuptk' => '198501012010012001',
        ]);

        $tx = Transaction::query()->create([
            'institution_id' => $institution->id,
            'transaction_date' => '2026-03-31',
            'receipt_number' => 'BPU31',
            'description' => 'ALFIMAWATI SA\'DIAH',
            'amount' => 400000,
            'penyedia_id' => $toko->id,
            'source_snapshot' => [
                'kas_umum' => [
                    'no_bukti' => 'BPU31',
                    'tanggal_transaksi' => '2026-03-31',
                    'uraian' => 'ALFIMAWATI SA\'DIAH',
                    'saldo' => 400000,
                ],
                'nota' => [
                    'nama_toko' => 'Toko Hadi Mandala',
                    'no_nota' => null,
                ],
            ],
        ]);

        // FR-6: Quick assign penyedia dari Toko -> Perorangan tanpa merusak source_snapshot
        Livewire::test(TransactionsIndex::class)
            ->call('quickAssignPenyedia', $tx->id, $guru->id)
            ->assertDispatched('toast', message: 'Penyedia diperbarui', type: 'success');

        $tx->refresh();
        $this->assertSame($guru->id, $tx->penyedia_id);
        $this->assertSame('Toko Hadi Mandala', $tx->source_snapshot['nota']['nama_toko']);

        // FR-4 & FR-5: Generate dokumen otomatis bercabang ke BKP + Tanda Terima Honor & prefill No. Nota = BPU31
        $component = Livewire::test(TransactionsIndex::class)
            ->call('openGenerateModal', $tx->id)
            ->assertSet('generateBranchType', Penyedia::TIPE_PERORANGAN)
            ->assertSet('generateBranchLabel', 'BKP + Tanda Terima Honor / Gaji')
            ->assertSet('generateDocNumber', 'BPU31')
            ->call('generateDocument');

        $generation = DocumentGeneration::query()->where('transaction_id', $tx->id)->latest('id')->firstOrFail();
        $this->assertSame(TransactionDocumentService::BRANCH_HONOR, $generation->document_type);
        Storage::disk('local')->assertExists($generation->file_path);

        // Uji unduh PDF
        $this->get(route('transaksi.documents.download', [$tx, $generation]))
            ->assertOk();

        // Uji cabang Toko -> BKP + Nota Pembelian dengan override nomor nota
        $txToko = Transaction::query()->create([
            'institution_id' => $institution->id,
            'transaction_date' => '2026-03-31',
            'receipt_number' => 'BPU01',
            'description' => 'Pembelian Sapu',
            'amount' => 150000,
            'penyedia_id' => $toko->id,
        ]);
        $txToko->items()->create([
            'item_name' => 'Sapu Lantai',
            'quantity' => 5,
            'unit' => 'Buah',
            'unit_price' => 30000,
            'subtotal' => 150000,
        ]);

        Livewire::test(TransactionsIndex::class)
            ->call('openGenerateModal', $txToko->id)
            ->assertSet('generateBranchType', Penyedia::TIPE_TOKO)
            ->assertSet('generateDocNumber', 'BPU01')
            ->set('generateDocNumber', 'NOTA-TOKO-88')
            ->call('generateDocument');

        $genNota = DocumentGeneration::query()->where('transaction_id', $txToko->id)->latest('id')->firstOrFail();
        $this->assertSame(TransactionDocumentService::BRANCH_NOTA, $genNota->document_type);
        $this->assertSame('NOTA-TOKO-88', $txToko->fresh()->manual_data['nota']['no_nota']);
    }

    public function test_manual_editing_preserves_source_snapshot_and_supports_reset_to_arkas(): void
    {
        $institutionService = app(InstitutionService::class);
        $importService = app(ArkasImportService::class);

        $institution = $institutionService->create(['name' => 'SD BINTANG SEMBILAN', 'npsn' => '69985441']);
        $importService->import(base_path('sd-arkas.db'), 'sd-arkas.db', $institution, 2026);

        $tx = Transaction::query()
            ->forInstitution($institution)
            ->whereNotNull('penyedia_id')
            ->with(['penyedia', 'items'])
            ->firstOrFail();

        $originalDescription = $tx->description;
        $originalSnapshot = $tx->source_snapshot;
        $originalPenyediaId = $tx->penyedia_id;
        $originalPenyediaName = $tx->penyedia->nama;

        // 1. Edit Informasi BKP (termasuk no_nota)
        Livewire::test(TransactionsShow::class, ['transaction' => $tx])
            ->set('bkp_description', 'Deskripsi Diedit Manual')
            ->set('nota_no_nota', 'NOTA-MANUAL-99')
            ->set('bkp_amount', '1500000')
            ->call('saveBkp')
            ->assertHasNoErrors();

        $tx->refresh();
        $this->assertSame('Deskripsi Diedit Manual', $tx->description);
        $this->assertSame('NOTA-MANUAL-99', $tx->no_nota);
        $this->assertEquals(1500000.0, (float) $tx->amount);
        $this->assertSame($originalSnapshot, $tx->source_snapshot);
        $this->assertSame('Deskripsi Diedit Manual', $tx->manual_data['bkp']['description']);

        // 2. Ganti penyedia langsung dari dropdown di Tab Informasi BKP (tanpa mengubah master penyedia & source_snapshot)
        $otherPenyedia = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko Pengganti Sementara',
        ]);

        Livewire::test(TransactionsShow::class, ['transaction' => $tx])
            ->call('assignPenyedia', $otherPenyedia->id)
            ->assertDispatched('toast', message: 'Penyedia transaksi diperbarui.', type: 'success');

        $tx->refresh();
        $this->assertSame($otherPenyedia->id, $tx->penyedia_id);
        $this->assertSame($originalSnapshot, $tx->source_snapshot);
        $this->assertSame($originalPenyediaName, Penyedia::query()->findOrFail($originalPenyediaId)->nama);

        // 3. Reset ke data asli ARKAS mengembalikan deskripsi, nominal, dan menghapus manual_data
        Livewire::test(TransactionsShow::class, ['transaction' => $tx])
            ->call('resetToArkas');

        $tx->refresh();
        $this->assertSame($originalDescription, $tx->description);
        $this->assertNull($tx->manual_data);
        $this->assertTrue($tx->audits()->where('action', 'reset_to_arkas')->exists());
    }

    public function test_transaction_items_penyedia_tab_and_automatic_status_transitions(): void
    {
        $institution = app(InstitutionService::class)->create(['name' => 'SD Uji Status', 'npsn' => '10803333']);

        $toko = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko Buku Pelita',
        ]);

        $tx = Transaction::query()->create([
            'institution_id' => $institution->id,
            'transaction_date' => '2026-04-10',
            'receipt_number' => 'BPU10',
            'description' => 'Pembelian ATK',
            'amount' => 250000,
            'manual_data' => ['bkp' => ['kode_rekening' => '5.1.02.01.01.0024']],
            'status' => 'incomplete',
        ]);

        $statusService = app(TransactionStatusService::class);
        $this->assertSame(TransactionStatusService::STATUS_INCOMPLETE, $statusService->sync($tx));

        // Tambah item barang & pilih penyedia dari Informasi BKP -> otomatis jadi "Siap generate"
        Livewire::test(TransactionsShow::class, ['transaction' => $tx])
            ->call('openAddItemModal')
            ->set('item_name', 'Kertas A4')
            ->set('item_quantity', '5')
            ->set('item_unit', 'Rim')
            ->set('item_unit_price', '50000')
            ->call('saveItem')
            ->assertHasNoErrors();

        Livewire::test(TransactionsShow::class, ['transaction' => $tx->fresh()])
            ->call('assignPenyedia', $toko->id);

        $tx->refresh();
        $this->assertSame(TransactionStatusService::STATUS_READY, $tx->status);
        $this->assertCount(1, $tx->items);

        // Edit item & subtotal terhitung otomatis
        $item = $tx->items->first();
        Livewire::test(TransactionsShow::class, ['transaction' => $tx])
            ->call('openEditItemModal', $item->id)
            ->set('item_quantity', '6')
            ->call('saveItem')
            ->assertHasNoErrors();

        $this->assertEquals(300000.0, (float) $item->fresh()->subtotal);

        DocumentGeneration::query()->create([
            'transaction_id' => $tx->id,
            'document_type' => 'bkp_nota',
            'file_path' => 'documents/test.pdf',
            'generated_at' => now(),
            'created_at' => now(),
        ]);

        $this->assertSame(TransactionStatusService::STATUS_GENERATED, $statusService->sync($tx->fresh()));
    }

    public function test_photo_upload_preview_reorder_description_and_delete(): void
    {
        Storage::fake('local');

        $institution = app(InstitutionService::class)->create(['name' => 'SD Foto', 'npsn' => '10804444']);
        $tx = Transaction::query()->create([
            'institution_id' => $institution->id,
            'transaction_date' => '2026-05-01',
            'receipt_number' => 'BPU20',
            'description' => 'Belanja Printer',
            'amount' => 2500000,
        ]);

        $img1 = UploadedFile::fake()->image('nota-fisik.jpg', 800, 600);
        $img2 = UploadedFile::fake()->image('barang-datang.png', 800, 600);

        Livewire::test(TransactionsShow::class, ['transaction' => $tx])
            ->set('photoUploads', [$img1, $img2])
            ->set('photoUploadDescription', 'Dokumentasi awal')
            ->call('uploadPhotos')
            ->assertHasNoErrors();

        $attachments = $tx->attachments()->orderBy('sort_order')->get();
        $this->assertCount(2, $attachments);
        Storage::disk('local')->assertExists($attachments[0]->file_path);

        $this->get(route('transaksi.attachments.show', [$tx, $attachments[0]]))
            ->assertOk();

        $second = $attachments[1];
        Livewire::test(TransactionsShow::class, ['transaction' => $tx])
            ->set("photoDescriptions.{$second->id}", 'Foto barang tiba')
            ->call('savePhotoDescription', $second->id)
            ->call('movePhotoUp', $second->id);

        $reordered = $tx->attachments()->orderBy('sort_order')->get();
        $this->assertSame($second->id, $reordered[0]->id);
        $this->assertSame('Foto barang tiba', $reordered[0]->description);

        $toDelete = $reordered[1];
        Livewire::test(TransactionsShow::class, ['transaction' => $tx])
            ->call('deletePhoto', $toDelete->id);

        $this->assertCount(1, $tx->attachments()->get());
        Storage::disk('local')->assertMissing($toDelete->file_path);
    }

    public function test_master_penyedia_crud_toggle_tipe_and_relation_protection(): void
    {
        $institution = app(InstitutionService::class)->create(['name' => 'SD Master', 'npsn' => '10805555']);

        // Tambah Toko
        Livewire::test(MasterDataIndex::class)
            ->call('openCreateModal', Penyedia::TIPE_TOKO)
            ->set('nama', 'Toko Sejahtera')
            ->set('owner', 'Pak Budi')
            ->set('hp', '08123456')
            ->call('save')
            ->assertHasNoErrors();

        $toko = Penyedia::query()->where('institution_id', $institution->id)->where('nama', 'Toko Sejahtera')->firstOrFail();
        $this->assertSame(Penyedia::TIPE_TOKO, $toko->tipe);

        // Tambah Perorangan
        Livewire::test(MasterDataIndex::class)
            ->call('openCreateModal', Penyedia::TIPE_PERORANGAN)
            ->set('nama', 'Uswatun Hasanah')
            ->set('deskripsi', 'Guru Honorer')
            ->set('nip_nuptk', '99887766')
            ->call('save')
            ->assertHasNoErrors();

        $guru = Penyedia::query()->where('institution_id', $institution->id)->where('nama', 'Uswatun Hasanah')->firstOrFail();
        $this->assertSame(Penyedia::TIPE_PERORANGAN, $guru->tipe);

        // Toggle tipe
        Livewire::test(MasterDataIndex::class)
            ->call('toggleTipe', $toko->id);
        $this->assertSame(Penyedia::TIPE_PERORANGAN, $toko->fresh()->tipe);

        // Kaitkan ke transaksi -> hapus harus diblokir
        $tx = Transaction::query()->create([
            'institution_id' => $institution->id,
            'transaction_date' => '2026-05-05',
            'receipt_number' => 'BPU30',
            'description' => 'Honor Guru',
            'amount' => 400000,
            'penyedia_id' => $guru->id,
        ]);

        Livewire::test(MasterDataIndex::class)
            ->call('confirmDelete', $guru->id)
            ->assertSet('deletingTxCount', 1)
            ->call('delete')
            ->call('showRelatedTransactions', $guru->id)
            ->assertSee('Honor Guru');

        $this->assertDatabaseHas('penyedia', ['id' => $guru->id]);

        $tx->update(['penyedia_id' => null]);

        Livewire::test(MasterDataIndex::class)
            ->call('confirmDelete', $guru->id)
            ->assertSet('deletingTxCount', 0)
            ->call('delete');

        $this->assertDatabaseMissing('penyedia', ['id' => $guru->id]);
    }

    public function test_fr7_penyedia_picker_defaults_to_toko_with_perorangan_toggle_and_current_selection_exception(): void
    {
        $institution = app(InstitutionService::class)->create(['name' => 'SD Picker', 'npsn' => '10806666']);

        $toko = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko Sumber Ilmu',
        ]);

        $guru = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_PERORANGAN,
            'nama' => 'Budi Santoso Honor',
        ]);

        $txToko = Transaction::query()->create([
            'institution_id' => $institution->id,
            'academic_year' => 2026,
            'transaction_date' => '2026-04-01',
            'receipt_number' => 'BPU50',
            'no_nota' => 'BPU50',
            'description' => 'Pembelian ATK',
            'amount' => 100000,
            'penyedia_id' => $toko->id,
        ]);

        $txHonor = Transaction::query()->create([
            'institution_id' => $institution->id,
            'academic_year' => 2026,
            'transaction_date' => '2026-04-02',
            'receipt_number' => 'BPU51',
            'no_nota' => 'BPU51',
            'description' => 'Honor Pembina',
            'amount' => 300000,
            'penyedia_id' => $guru->id,
        ]);

        // Index picker renders FR-7 Alpine combobox defaults & toggle label
        $indexComponent = Livewire::test(TransactionsIndex::class);
        $indexHtml = $indexComponent->html();
        $this->assertStringContainsString('Tampilkan Perorangan (Honor)', $indexHtml);
        $this->assertStringContainsString('showPerorangan: false', $indexHtml);
        $this->assertStringContainsString('Toko Sumber Ilmu', $indexHtml);
        $this->assertStringContainsString('Budi Santoso Honor', $indexHtml);

        // Detail page hanya punya 3 tab (Informasi BKP, Rincian Barang, Foto) dan dropdown penyedia berada di Informasi BKP
        $showComponent = Livewire::test(TransactionsShow::class, ['transaction' => $txHonor]);
        $showHtml = $showComponent->html();
        $this->assertStringContainsString('Informasi BKP', $showHtml);
        $this->assertStringContainsString('Rincian Barang (0)', $showHtml);
        $this->assertStringContainsString('Foto dan Lampiran (0)', $showHtml);
        $this->assertStringNotContainsString("setTab('nota')", $showHtml);
        $this->assertStringNotContainsString("setTab('penyedia')", $showHtml);
        $this->assertStringContainsString('Tampilkan Perorangan (Honor)', $showHtml);
        $this->assertStringContainsString('Budi Santoso Honor', $showHtml);
        $this->assertStringContainsString(route('master-data.index'), $showHtml);

        // Verify filteredOptions logic directly via Blade component view
        $pickerItems = [
            ['id' => $toko->id, 'nama' => $toko->nama, 'tipe' => $toko->tipe, 'owner' => null, 'deskripsi' => null],
            ['id' => $guru->id, 'nama' => $guru->nama, 'tipe' => $guru->tipe, 'owner' => null, 'deskripsi' => null],
        ];
        $renderedForToko = view('components.ui.penyedia-picker', [
            'catalog' => $pickerItems,
            'currentId' => $toko->id,
            'currentNama' => $toko->nama,
            'currentTipe' => $toko->tipe,
        ])->render();
        $this->assertStringContainsString("selectedId: {$toko->id}", $renderedForToko);
        $this->assertStringContainsString('showPerorangan: false', $renderedForToko);
        $this->assertStringContainsString("item.tipe === 'toko'", $renderedForToko);
        $this->assertStringContainsString("(isCurrentPerorangan && q === '')", $renderedForToko);
        $this->assertNotNull($txToko->fresh());
    }

    public function test_fr8_header_grouping_bpu02_review_filter_recalculation_and_multi_item_reset(): void
    {
        Storage::fake('local');

        $institution = app(InstitutionService::class)->create(['name' => 'SD BINTANG SEMBILAN', 'npsn' => '69985441']);
        app(ArkasImportService::class)->import(base_path('sd-arkas.db'), 'sd-arkas.db', $institution, 2026);

        // BPU02 harus terkelompok menjadi 1 header dengan 8 item senilai Rp 1.141.200
        $bpu02 = Transaction::query()
            ->forInstitution($institution)
            ->where('receipt_number', 'BPU02')
            ->with('items')
            ->firstOrFail();

        $this->assertCount(8, $bpu02->items);
        $this->assertEquals(1141200.0, (float) $bpu02->amount);
        $this->assertStringContainsString('+ 7 item lainnya', $bpu02->description);

        // Tandai butuh_review_penyedia = true -> filter Perlu Review Penyedia harus menampilkan BPU02
        $bpu02->update(['butuh_review_penyedia' => true]);

        $filtered = Livewire::test(TransactionsIndex::class)
            ->set('onlyNeedsReview', true);
        $filtered->assertSee('BPU02');
        $this->assertStringContainsString('Perlu review penyedia', $filtered->html());

        // Pilih penyedia via quickAssignPenyedia -> membersihkan flag butuh_review_penyedia
        $toko = Penyedia::query()
            ->where('institution_id', $institution->id)
            ->where('tipe', Penyedia::TIPE_TOKO)
            ->firstOrFail();

        Livewire::test(TransactionsIndex::class)
            ->call('quickAssignPenyedia', $bpu02->id, $toko->id)
            ->assertDispatched('toast', message: 'Penyedia diperbarui', type: 'success');

        $this->assertFalse((bool) $bpu02->fresh()->butuh_review_penyedia);

        // Tambah item baru pada BPU02 -> total header otomatis bertambah
        Livewire::test(TransactionsShow::class, ['transaction' => $bpu02->fresh()])
            ->call('openAddItemModal')
            ->set('item_name', 'Lakban Bening')
            ->set('item_quantity', '2')
            ->set('item_unit', 'Roll')
            ->set('item_unit_price', '15000')
            ->call('saveItem')
            ->assertHasNoErrors();

        $bpu02->refresh();
        $this->assertCount(9, $bpu02->items);
        $this->assertEquals(1171200.0, (float) $bpu02->amount);

        // Reset ke ARKAS mengembalikan 8 item asli & nominal 1.141.200
        Livewire::test(TransactionsShow::class, ['transaction' => $bpu02])
            ->call('resetToArkas');

        $bpu02->refresh();
        $this->assertCount(8, $bpu02->items);
        $this->assertEquals(1141200.0, (float) $bpu02->amount);

        // Generate BKP + Nota untuk BPU02 menghasilkan 1 dokumen untuk 8 item
        Livewire::test(TransactionsIndex::class)
            ->call('openGenerateModal', $bpu02->id)
            ->call('generateDocument');

        $gen = DocumentGeneration::query()->where('transaction_id', $bpu02->id)->latest('id')->firstOrFail();
        $this->assertSame(TransactionDocumentService::BRANCH_NOTA, $gen->document_type);
        Storage::disk('local')->assertExists($gen->file_path);
    }

    public function test_generated_transaction_shows_green_detail_button_and_regenerate_or_download_modal(): void
    {
        Storage::fake('local');

        $institution = app(InstitutionService::class)->create(['name' => 'SD Hijau', 'npsn' => '10807777']);
        $toko = Penyedia::query()->create([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko Berkah',
        ]);

        $tx = Transaction::query()->create([
            'institution_id' => $institution->id,
            'academic_year' => 2026,
            'transaction_date' => '2026-04-15',
            'receipt_number' => 'BPU77',
            'no_nota' => 'BPU77',
            'description' => 'Pembelian Spidol',
            'amount' => 50000,
            'penyedia_id' => $toko->id,
        ]);

        // Sebelum generate: tombol Generate berwarna primary (indigo)
        $before = Livewire::test(TransactionsIndex::class);
        $before->assertSee('Generate')
            ->assertDontSee('bg-emerald-600');

        // Generate dokumen pertama
        $before->call('openGenerateModal', $tx->id)
            ->assertSet('generatedDocumentId', null)
            ->call('generateDocument');

        $firstGen = DocumentGeneration::query()->where('transaction_id', $tx->id)->latest('id')->firstOrFail();

        // Sesudah generate: tombol baris menjadi "Detail" berwarna hijau (bg-emerald-600)
        // dan saat modal dibuka kembali langsung menampilkan opsi "Generate Ulang" dan "Download"
        $after = Livewire::test(TransactionsIndex::class);
        $afterHtml = $after->html();
        $this->assertStringContainsString('bg-emerald-600', $afterHtml);
        $after->assertSee('Detail');

        $reopened = $after->call('openGenerateModal', $tx->id)
            ->assertSet('generatedDocumentId', $firstGen->id);
        $reopenedHtml = $reopened->html();
        $this->assertStringContainsString('Detail Dokumen Transaksi', $reopenedHtml);
        $this->assertStringContainsString('Generate Ulang', $reopenedHtml);
        $this->assertStringContainsString('Download', $reopenedHtml);
        $this->assertStringContainsString(route('transaksi.documents.download', [$tx, $firstGen]), $reopenedHtml);

        // Pada halaman Detail Transaksi juga konsisten
        $show = Livewire::test(TransactionsShow::class, ['transaction' => $tx->fresh()]);
        $show->assertSee('Detail Dokumen')
            ->call('openGenerateModal')
            ->assertSet('generatedDocumentId', $firstGen->id)
            ->assertSee('Generate Ulang')
            ->assertSee('Download');
    }
}
