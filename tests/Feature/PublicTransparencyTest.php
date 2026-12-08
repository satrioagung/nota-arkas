<?php

namespace Tests\Feature;

use App\Livewire\Institutions\Index as InstitutionsIndex;
use App\Livewire\Public\TransparencyPortal;
use App\Livewire\Transactions\Show as TransactionsShow;
use App\Models\ArkasBudget;
use App\Models\ArkasLedgerEntry;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Models\TransactionAttachment;
use App\Models\User;
use App\Services\TransactionDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PublicTransparencyTest extends TestCase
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

    public function test_public_page_is_disabled_by_default_and_controlled_from_lembaga_menu(): void
    {
        $inst = Institution::query()->create([
            'name' => 'SDN Harapan Bangsa',
            'npsn' => '10801234',
        ]);
        $instOther = Institution::query()->create([
            'name' => 'SDN Merdeka',
            'npsn' => '10805678',
            'is_public_enabled' => true,
            'public_slug' => 'sdn-merdeka',
        ]);

        $user = User::factory()->create(['institution_id' => $inst->id]);

        // Secara default nonaktif -> 404 walaupun slug ditebak
        $this->get('/sdn-harapan-bangsa')->assertNotFound();

        $this->actingAs($user);

        // Slug reserved / duplikat ditolak
        Livewire::test(InstitutionsIndex::class)
            ->set('publicSlug', 'login')
            ->call('savePublicSettings')
            ->assertHasErrors(['publicSlug']);

        Livewire::test(InstitutionsIndex::class)
            ->set('publicSlug', 'sdn-merdeka')
            ->call('savePublicSettings')
            ->assertHasErrors(['publicSlug']);

        // Aktifkan publikasi dengan slug valid
        Livewire::test(InstitutionsIndex::class)
            ->set('publicSlug', 'sdn-harapan-bangsa')
            ->call('togglePublicPublication')
            ->assertHasNoErrors()
            ->assertSet('isPublicEnabled', true)
            ->assertSet('publicSlug', 'sdn-harapan-bangsa');

        $inst->refresh();
        $this->assertTrue($inst->is_public_enabled);
        $this->assertSame('sdn-harapan-bangsa', $inst->public_slug);

        // Guest tanpa login bisa akses sekarang
        auth()->logout();
        $this->get('/sdn-harapan-bangsa')
            ->assertOk()
            ->assertSee('SDN Harapan Bangsa')
            ->assertSee('Transparansi Publik');

        // Jika dimatikan lagi dari Lembaga, langsung kembali 404
        $this->actingAs($user);
        Livewire::test(InstitutionsIndex::class)
            ->call('togglePublicPublication')
            ->assertSet('isPublicEnabled', false);

        auth()->logout();
        $this->get('/sdn-harapan-bangsa')->assertNotFound();
    }

    public function test_public_portal_renders_five_tabs_pagination_detail_documents_and_enforces_isolation(): void
    {
        Storage::fake('local');

        $instA = Institution::query()->create([
            'name' => 'TK Bintang Sembilan',
            'npsn' => '69985036',
            'education_level' => 'PAUD',
            'address' => 'Bandar Mataram',
            'principal_name' => 'Siti Aminah',
            'treasurer_name' => 'Dewi Lestari',
            'is_public_enabled' => true,
            'public_slug' => 'tk-bintang-sembilan',
        ]);

        $this->createDummyPng('institutions/1/assets/sig-kepsek.png');
        $this->createDummyPng('institutions/1/assets/sig-bendahara.png');
        $this->createDummyPng('institutions/1/assets/stamp.png');

        InstitutionSetting::query()->create([
            'institution_id' => $instA->id,
            'signature_path' => 'institutions/1/assets/sig-kepsek.png',
            'treasurer_signature_path' => 'institutions/1/assets/sig-bendahara.png',
            'stamp_path' => 'institutions/1/assets/stamp.png',
        ]);

        $instB = Institution::query()->create([
            'name' => 'Sekolah Lain',
            'npsn' => '99999999',
            'is_public_enabled' => false,
            'public_slug' => 'sekolah-lain',
        ]);

        $budget = ArkasBudget::query()->create([
            'institution_id' => $instA->id,
            'source_anggaran_id' => 'ANG-2026',
            'tahun_anggaran' => 2026,
            'id_ref_sumber_dana' => 1,
            'sumber_dana_kode' => '3.01',
            'sumber_dana_name' => 'BOS Reguler',
            'pagu_jumlah' => 22800000,
            'is_approve' => true,
            'is_aktif' => true,
            'is_revisi' => 0,
            'wilayah_kecamatan' => 'Kec. Bandar Mataram',
            'wilayah_kabupaten' => 'Kab. Lampung Tengah',
            'wilayah_provinsi' => 'Prov. Lampung',
        ]);

        // Entri Buku Bank, Tunai, dan Pajak
        ArkasLedgerEntry::query()->insert([
            [
                'institution_id' => $instA->id,
                'arkas_budget_id' => $budget->id,
                'source_anggaran_id' => 'ANG-2026',
                'tahun_anggaran' => 2026,
                'bulan' => 2,
                'id_ref_bku' => 2,
                'kode_bku' => 'BBU',
                'tanggal_transaksi' => '2026-02-05',
                'no_bukti' => 'BBU01',
                'uraian' => 'Terima Dana BOSP Tahap 1',
                'saldo' => 11400000,
                'is_pph_23' => 0,
                'source_kas_umum_id' => 'KU-B1',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'institution_id' => $instA->id,
                'arkas_budget_id' => $budget->id,
                'source_anggaran_id' => 'ANG-2026',
                'tahun_anggaran' => 2026,
                'bulan' => 2,
                'id_ref_bku' => 12,
                'kode_bku' => 'PBS',
                'tanggal_transaksi' => '2026-02-10',
                'no_bukti' => null,
                'uraian' => 'Pergeseran Uang di Bank',
                'saldo' => 11400000,
                'is_pph_23' => 0,
                'source_kas_umum_id' => 'KU-T1',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'institution_id' => $instA->id,
                'arkas_budget_id' => $budget->id,
                'source_anggaran_id' => 'ANG-2026',
                'tahun_anggaran' => 2026,
                'bulan' => 2,
                'id_ref_bku' => 10,
                'kode_bku' => 'PBT',
                'tanggal_transaksi' => '2026-02-15',
                'no_bukti' => 'PAJ01',
                'uraian' => 'Terima PPh 23 Jasa',
                'saldo' => 40000,
                'is_pph_23' => 1,
                'source_kas_umum_id' => 'KU-P1',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $penyedia = Penyedia::query()->create([
            'institution_id' => $instA->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'CV Inti Sari Niaga',
        ]);

        // 17 transaksi agar menguji pagination (>15 per halaman)
        $txList = [];
        for ($i = 1; $i <= 17; $i++) {
            $tx = Transaction::query()->create([
                'institution_id' => $instA->id,
                'academic_year' => 2026,
                'source_transaction_id' => 'TX-'.$i,
                'transaction_date' => sprintf('2026-02-%02d', min(28, $i)),
                'receipt_number' => sprintf('BPU%02d', $i),
                'description' => 'Pembelian Perlengkapan '.$i,
                'amount' => 100000,
                'penyedia_id' => $penyedia->id,
                'status' => $i <= 2 ? 'generated' : 'ready',
            ]);
            $tx->items()->create([
                'item_name' => 'Barang Item '.$i,
                'quantity' => 2,
                'unit' => 'pcs',
                'unit_price' => 50000,
                'total_price' => 100000,
            ]);
            $txList[$i] = $tx;
        }

        // TX-1: digenerate TANPA ceklis BAST / Pesanan / Penawaran -> hanya BKP, Nota, Paket
        $docService = app(TransactionDocumentService::class);
        $docService->generatePdf($txList[1], 'BPU01', [
            'variant' => TransactionDocumentService::VARIANT_PAKET,
        ]);

        // TX-2: digenerate DENGAN ceklis BAST saja lewat halaman detail transaksi
        $userA = User::factory()->create(['institution_id' => $instA->id]);
        $this->actingAs($userA);
        Livewire::test(TransactionsShow::class, ['transaction' => $txList[2]])
            ->call('openGenerateModal')
            ->set('includeBast', true)
            ->call('generateDocument');
        auth()->logout();

        // TX-3: BELUM pernah digenerate sama sekali -> modal detail publik harus kosong ("Belum ada dokumen yang digenerate")
        $firstTx = $txList[1];
        $photoPath = 'transactions/'.$firstTx->id.'/foto-1.png';
        $this->createDummyPng($photoPath);
        $attachment = TransactionAttachment::query()->create([
            'transaction_id' => $firstTx->id,
            'file_path' => $photoPath,
            'file_type' => 'image/png',
            'original_filename' => 'foto-1.png',
            'description' => 'Foto barang diterima',
            'sort_order' => 1,
        ]);

        $foreignTx = Transaction::query()->create([
            'institution_id' => $instB->id,
            'academic_year' => 2026,
            'source_transaction_id' => 'FOREIGN-1',
            'transaction_date' => '2026-02-01',
            'receipt_number' => 'BPU99',
            'description' => 'Rahasia Sekolah Lain',
            'amount' => 999999,
            'status' => 'imported',
        ]);

        // Guest tanpa login mengakses Portal Publik Tab 1..5
        $this->assertGuest();

        Livewire::test(TransparencyPortal::class, ['slug' => 'tk-bintang-sembilan'])
            ->assertOk()
            ->assertSee('TK Bintang Sembilan')
            ->assertSee('BOS Reguler')
            ->assertSee('22.800.000')
            ->assertSee('Grafik Transaksi Bulanan')
            ->assertSee('Nilai Belanja per Bulan')
            // Tab 2: BKU (pagination, tanpa kolom Status, ada Detail modal)
            ->call('setTab', 'bku')
            ->assertSee('Daftar Transaksi BKU')
            ->assertSee('BPU17')
            ->assertDontSee('Siap Generate')
            // TX-1 (tanpa BAST): hanya tampil BKP, Nota, Paket, Foto — BAST / Pesanan / Penawaran TIDAK tampil
            ->call('openTransactionDetail', $txList[1]->id)
            ->assertSet('detailTransactionId', $txList[1]->id)
            ->assertSee('Barang Item 1')
            ->assertSee('BKP (Bukti Kas Pengeluaran)')
            ->assertSee('Nota / Kwitansi')
            ->assertSee('Paket Lengkap PDF')
            ->assertSee('Foto Dokumentasi (1)')
            ->assertDontSeeHtml('setDetailDocTab(\'bast\')')
            ->assertDontSeeHtml('setDetailDocTab(\'surat_pesanan\')')
            // TX-2 (diceklis BAST): BAST muncul, Surat Pesanan tetap tidak muncul
            ->call('openTransactionDetail', $txList[2]->id)
            ->assertSeeHtml('setDetailDocTab(\'bast\')')
            ->assertDontSeeHtml('setDetailDocTab(\'surat_pesanan\')')
            // TX-3 (belum digenerate): kosong
            ->call('openTransactionDetail', $txList[3]->id)
            ->assertSee('Belum ada dokumen yang digenerate')
            // Tab 3, 4, 5
            ->call('setTab', 'bank')
            ->assertSee('Terima Dana BOSP Tahap 1')
            ->call('setTab', 'tunai')
            ->assertSee('Pergeseran Uang di Bank')
            ->call('setTab', 'pajak')
            ->assertSee('Terima PPh 23 Jasa');

        // TX-1 BKP 200 OK, tapi TX-1 BAST wajib 404 karena tidak diceklis & digenerate pakai BAST
        $docResp = $this->get(route('publikasi.transaction.document', [
            'slug' => 'tk-bintang-sembilan',
            'transaction' => $txList[1]->id,
            'variant' => 'bkp',
        ]));
        $docResp->assertOk();
        $docResp->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $docResp->getContent());

        $this->get(route('publikasi.transaction.document', [
            'slug' => 'tk-bintang-sembilan',
            'transaction' => $txList[1]->id,
            'variant' => 'bast',
        ]))->assertNotFound();

        // TX-2 BAST 200 OK karena memang diceklis & digenerate pakai BAST
        $this->get(route('publikasi.transaction.document', [
            'slug' => 'tk-bintang-sembilan',
            'transaction' => $txList[2]->id,
            'variant' => 'bast',
        ]))->assertOk();

        // TX-3 BKP wajib 404 karena belum pernah digenerate
        $this->get(route('publikasi.transaction.document', [
            'slug' => 'tk-bintang-sembilan',
            'transaction' => $txList[3]->id,
            'variant' => 'bkp',
        ]))->assertNotFound();

        $this->get(route('publikasi.transaction.photo', [
            'slug' => 'tk-bintang-sembilan',
            'transaction' => $firstTx->id,
            'attachment' => $attachment->id,
        ]))->assertOk();

        // Isolasi lintas lembaga: transaksi milik Sekolah Lain lewat slug InstA wajib 404
        $this->get(route('publikasi.transaction.document', [
            'slug' => 'tk-bintang-sembilan',
            'transaction' => $foreignTx->id,
            'variant' => 'bkp',
        ]))->assertNotFound();
    }
}
