<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\BukuKas\Index as BukuKasIndex;
use App\Livewire\Institutions\Index as InstitutionsIndex;
use App\Livewire\Manual\ExcelImport;
use App\Livewire\Transactions\Index as TransactionsIndex;
use App\Livewire\Transactions\Show as TransactionsShow;
use App\Models\ArkasBudget;
use App\Models\ArkasLedgerEntry;
use App\Models\Institution;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Arkas\ArkasReportService;
use App\Services\InstitutionService;
use App\Services\TransactionDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class NonArkasModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_arkas_registration_and_login_with_dynamic_leader_title_and_fund_name(): void
    {
        Livewire::test(Register::class)
            ->call('setMode', 'manual')
            ->set('manualName', 'Panitia Pembangunan Revitalisasi SDN 1')
            ->set('manualCategory', 'Panitia Pembangunan / Revitalisasi')
            ->set('manualLeaderTitle', 'Ketua Panitia')
            ->set('manualNpsn', '')
            ->set('manualAddress', 'Kec. Bandar Mataram')
            ->set('manualPrincipalName', 'H. Ahmad Fauzi')
            ->set('manualTreasurerName', 'Rina Hartati')
            ->set('manualSumberDana', 'Bantuan DAK Fisik')
            ->set('manualTahun', 2026)
            ->set('manualPagu', '150000000')
            ->set('manualUserName', 'Operator DAK')
            ->set('manualEmail', 'panitia.dak@example.id')
            ->set('manualPassword', 'Rahasia2026!')
            ->set('manualPasswordConfirmation', 'Rahasia2026!')
            ->call('registerManual')
            ->assertHasNoErrors()
            ->assertRedirect(route('login'));

        $institution = Institution::query()->where('name', 'Panitia Pembangunan Revitalisasi SDN 1')->firstOrFail();
        $this->assertTrue($institution->isManualMode());
        $this->assertSame('Ketua Panitia', $institution->resolvedLeaderTitle());
        $this->assertNull($institution->npsn);

        $budget = ArkasBudget::query()->where('institution_id', $institution->id)->firstOrFail();
        $this->assertSame('Bantuan DAK Fisik', $budget->sumber_dana_name);
        $this->assertEquals(150000000.0, (float) $budget->pagu_jumlah);

        $user = User::query()->where('email', 'panitia.dak@example.id')->firstOrFail();
        $this->assertNull($user->arkas_password_md5);
        $this->assertTrue($user->verifyPassword('Rahasia2026!'));

        // Login memakai email & password non-ARKAS
        Livewire::test(Login::class)
            ->set('email', 'panitia.dak@example.id')
            ->set('password', 'Rahasia2026!')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);

        // Lembaga menampilkan tab Impor Data Excel (bukan Data & Sinkronisasi ARKAS)
        Livewire::test(InstitutionsIndex::class)
            ->assertSee('Impor Data Excel')
            ->assertDontSee('Data &amp; Sinkronisasi ARKAS', false);
    }

    public function test_manual_transaction_crud_and_strict_non_arkas_mode_restriction(): void
    {
        $service = app(InstitutionService::class);
        $arkasInst = $service->create([
            'name' => 'Sekolah ARKAS Murni',
            'npsn' => '10801111',
            'management_mode' => 'arkas',
        ]);
        $arkasUser = User::factory()->create(['institution_id' => $arkasInst->id]);

        // Lembaga mode ARKAS dilarang membuka/membuat transaksi manual
        $this->actingAs($arkasUser);
        Livewire::test(TransactionsIndex::class)
            ->assertOk()
            ->assertDontSee('Tambah Transaksi')
            ->call('openCreateManualModal')
            ->assertForbidden();

        // Lembaga mode Non-ARKAS bisa tambah, lihat cetakan BKP dinamis, dan hapus transaksi manual
        $manualInst = $service->create([
            'name' => 'Yayasan Bina Ilmu',
            'management_mode' => 'manual',
            'leader_title' => 'Pimpinan Lembaga',
            'principal_name' => 'Drs. Hasanuddin',
            'treasurer_name' => 'Siti Maryam',
        ]);
        $manualUser = User::factory()->create(['institution_id' => $manualInst->id]);

        $this->actingAs($manualUser);
        Livewire::test(TransactionsIndex::class)
            ->assertOk()
            ->assertSee('Tambah Transaksi')
            ->call('openCreateManualModal')
            ->set('manualTxDate', '2026-03-15')
            ->set('manualReceiptNumber', 'BPU01')
            ->set('manualPaymentMethod', 'tunai')
            ->set('manualBelanjaType', 'modal')
            ->set('manualDescription', 'Pengadaan Meja Belajar')
            ->set('manualItems', [
                ['item_name' => 'Meja Kayu', 'quantity' => '10', 'unit' => 'Unit', 'unit_price' => '300000'],
            ])
            ->call('saveManualTransaction')
            ->assertHasNoErrors();

        $tx = Transaction::query()->where('institution_id', $manualInst->id)->firstOrFail();
        $this->assertEquals(3000000.0, (float) $tx->amount);
        $this->assertNull($tx->source_transaction_id);

        // Otomatis tersinkron ke Buku Kas
        $this->assertDatabaseHas('arkas_ledger_entries', [
            'institution_id' => $manualInst->id,
            'source_kas_umum_id' => 'MANUAL-TX-'.$tx->id,
            'id_ref_bku' => 4,
            'saldo' => 3000000,
        ]);

        // Pratinjau BKP memakai sebutan pimpinan dinamis ("Pimpinan Lembaga")
        $previewHtml = app(TransactionDocumentService::class)->renderPreviewHtml($tx, 'BPU01', ['variant' => 'bkp']);
        $this->assertStringContainsString('Pimpinan Lembaga', $previewHtml);
        $this->assertStringContainsString('Drs. Hasanuddin', $previewHtml);

        // Hapus transaksi manual ikut menghapus baris ledger terkait
        Livewire::test(TransactionsShow::class, ['transaction' => $tx])
            ->call('deleteManualTransaction')
            ->assertRedirect(route('transaksi.index'));

        $this->assertDatabaseMissing('transactions', ['id' => $tx->id]);
        $this->assertDatabaseMissing('arkas_ledger_entries', ['source_kas_umum_id' => 'MANUAL-TX-'.$tx->id]);
    }

    public function test_excel_template_download_import_and_full_manual_buku_kas_reports(): void
    {
        $manualInst = app(InstitutionService::class)->create([
            'name' => 'Panitia Revitalisasi Sekolah',
            'management_mode' => 'manual',
            'institution_category' => 'Panitia Pembangunan / Revitalisasi',
            'leader_title' => 'Ketua Panitia',
            'principal_name' => 'Ir. Suryanto',
            'treasurer_name' => 'Dewi Anggraini',
        ]);
        $budget = ArkasBudget::query()->create([
            'institution_id' => $manualInst->id,
            'source_anggaran_id' => 'MANUAL-BUD-1',
            'tahun_anggaran' => 2026,
            'id_ref_sumber_dana' => 1,
            'sumber_dana_kode' => 'REV',
            'sumber_dana_name' => 'Bantuan Revitalisasi 2026',
            'pagu_jumlah' => 150000000,
            'is_approve' => true,
            'is_aktif' => true,
            'is_revisi' => 0,
            'principal_name' => 'Ir. Suryanto',
            'treasurer_name' => 'Dewi Anggraini',
            'aktivasi_periods' => [],
        ]);
        $user = User::factory()->create(['institution_id' => $manualInst->id]);

        $this->actingAs($user);

        // 1. Download template Excel (.xlsx) resmi
        $tplRes = $this->get(route('manual.excel.template'));
        $tplRes->assertOk();
        $tplBinary = (string) $tplRes->getContent();
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'tpl_').'.xlsx';
        file_put_contents($tmpXlsx, $tplBinary);

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($tmpXlsx) === true);
            $this->assertNotFalse($zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertNotFalse($zip->getFromName('xl/worksheets/sheet2.xml'));
            $zip->close();

            // 2. Upload & impor template Excel berisi 3 baris contoh (menjadi 2 header transaksi: BPU01 Modal 2.8jt & BPU02 Honor 750rb)
            $upload = UploadedFile::fake()->createWithContent('template-impor.xlsx', $tplBinary);

            Livewire::test(ExcelImport::class)
                ->set('excelFile', $upload)
                ->assertSet('preview.new_count', 2)
                ->assertSet('preview.duplicate_count', 0)
                ->assertSet('preview.total_amount', 3550000)
                ->call('confirmImport')
                ->assertSet('lastImportSummary.imported_records', 2);

            $this->assertSame(2, Transaction::query()->where('institution_id', $manualInst->id)->count());
            $this->assertSame(2, Penyedia::query()->where('institution_id', $manualInst->id)->count());
            $this->assertSame(2, ArkasLedgerEntry::query()->where('institution_id', $manualInst->id)->count());

            // Upload ulang file yang sama otomatis terdeteksi sebagai duplikat
            $uploadDup = UploadedFile::fake()->createWithContent('template-impor.xlsx', $tplBinary);
            Livewire::test(ExcelImport::class)
                ->set('excelFile', $uploadDup)
                ->assertSet('preview.new_count', 0)
                ->assertSet('preview.duplicate_count', 2);
        } finally {
            @unlink($tmpXlsx);
        }

        // 3. Catat mutasi kas manual di Buku Kas (Terima Dana, Tarik Tunai, Pajak) + Tutup Bulan Maret
        Livewire::test(BukuKasIndex::class)
            ->call('toggleManualPanel')
            ->set('cashMutationType', 'terima_dana')
            ->set('cashMutationDate', '2026-03-02')
            ->set('cashMutationBudgetId', (string) $budget->id)
            ->set('cashMutationNoBukti', 'BBU01')
            ->set('cashMutationUraian', 'Pencairan Bantuan Revitalisasi Tahap I')
            ->set('cashMutationAmount', '150000000')
            ->call('saveCashMutation')
            ->set('cashMutationType', 'tarik_tunai')
            ->set('cashMutationDate', '2026-03-05')
            ->set('cashMutationBudgetId', (string) $budget->id)
            ->set('cashMutationUraian', 'Tarik Tunai Operasional')
            ->set('cashMutationAmount', '20000000')
            ->call('saveCashMutation')
            ->set('cashMutationType', 'pajak_terima')
            ->set('cashMutationDate', '2026-03-12')
            ->set('cashMutationBudgetId', (string) $budget->id)
            ->set('cashMutationUraian', 'PPh 21 Tukang')
            ->set('cashMutationAmount', '15000')
            ->set('cashTaxType', 'pph_21')
            ->call('saveCashMutation')
            ->call('toggleManualMonthClose', $budget->id, 3);

        /** @var ArkasReportService $reports */
        $reports = app(ArkasReportService::class);
        $opts = ['tahun_anggaran' => 2026, 'period_type' => 'bulanan', 'period_value' => 3, 'draft_mode' => 'auto'];

        $bku = $reports->buildReport($manualInst->fresh(), 'bku', $opts);
        $this->assertFalse($bku['meta']['show_watermark']);
        $this->assertSame('Ketua Panitia', $bku['meta']['leader_title']);
        $this->assertEquals(130000000.0, $bku['closing']['bank']);
        $this->assertEquals(16450000.0, $bku['closing']['tunai']);

        $sptjm = $reports->buildReport($manualInst->fresh(), 'sptjm', $opts);
        $this->assertEquals(750000.0, $sptjm['summary']['belanja_operasi']);
        $this->assertEquals(2800000.0, $sptjm['summary']['belanja_modal']);

        $sptjmHtml = $reports->renderHtml($manualInst->fresh(), ['sptjm'], $opts, false);
        $this->assertStringContainsString('Ketua Panitia', $sptjmHtml);
        $this->assertStringContainsString('Bantuan Revitalisasi 2026', $sptjmHtml);
    }
}
