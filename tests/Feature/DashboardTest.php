<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\Overview;
use App\Models\DocumentGeneration;
use App\Models\Institution;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Services\InstitutionContext;
use App\Services\InstitutionService;
use App\Services\TransactionStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_displays_actual_institution_scoped_metrics_charts_and_filters(): void
    {
        $institutionService = app(InstitutionService::class);
        $context = app(InstitutionContext::class);

        $instA = $institutionService->create(['name' => 'SD Negeri Alpha', 'npsn' => '11111111']);
        $instB = $institutionService->create(['name' => 'SD Negeri Beta', 'npsn' => '22222222']);

        $toko1 = Penyedia::query()->create([
            'institution_id' => $instA->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko Cahaya',
        ]);
        $toko2 = Penyedia::query()->create([
            'institution_id' => $instA->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko Abadi',
        ]);
        $perorangan1 = Penyedia::query()->create([
            'institution_id' => $instA->id,
            'tipe' => Penyedia::TIPE_PERORANGAN,
            'nama' => 'Pak Budi (Honor)',
        ]);

        // Institution B has its own toko & transactions that must NOT bleed into Institution A
        $tokoB = Penyedia::query()->create([
            'institution_id' => $instB->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko Beta Saja',
        ]);
        Transaction::query()->create([
            'institution_id' => $instB->id,
            'penyedia_id' => $tokoB->id,
            'academic_year' => 2026,
            'transaction_date' => '2026-04-01',
            'receipt_number' => 'BPU99',
            'description' => 'Belanja Beta',
            'amount' => 9999000,
            'status' => TransactionStatusService::STATUS_READY,
        ]);

        // Institution A transactions (2026 & 2025)
        $tx1 = Transaction::query()->create([
            'institution_id' => $instA->id,
            'penyedia_id' => $toko1->id,
            'source_note_id' => 'N-1',
            'academic_year' => 2026,
            'transaction_date' => '2026-01-15',
            'receipt_number' => 'BPU01',
            'description' => 'Pembelian ATK Januari',
            'amount' => 1500000,
            'status' => TransactionStatusService::STATUS_GENERATED,
        ]);
        DocumentGeneration::query()->create([
            'transaction_id' => $tx1->id,
            'document_type' => 'paket',
            'package_variant' => 'paket',
            'doc_number' => 'BPU01',
            'nota_style' => 'kop_toko',
            'file_path' => 'documents/test.pdf',
            'generated_at' => now(),
        ]);

        Transaction::query()->create([
            'institution_id' => $instA->id,
            'penyedia_id' => $toko2->id,
            'source_note_id' => 'N-2',
            'academic_year' => 2026,
            'transaction_date' => '2026-03-10',
            'receipt_number' => 'BPU02',
            'description' => 'Seragam Maret',
            'amount' => 2500000,
            'status' => TransactionStatusService::STATUS_READY,
        ]);

        Transaction::query()->create([
            'institution_id' => $instA->id,
            'penyedia_id' => null,
            'source_note_id' => null,
            'academic_year' => 2026,
            'transaction_date' => '2026-03-22',
            'receipt_number' => 'BPU03',
            'description' => 'Tanpa Nota Maret',
            'amount' => 500000,
            'status' => TransactionStatusService::STATUS_INCOMPLETE,
        ]);

        Transaction::query()->create([
            'institution_id' => $instA->id,
            'penyedia_id' => $toko1->id,
            'source_note_id' => 'N-0',
            'academic_year' => 2025,
            'transaction_date' => '2025-11-10',
            'receipt_number' => 'BPU00',
            'description' => 'Belanja Tahun 2025',
            'amount' => 800000,
            'status' => TransactionStatusService::STATUS_GENERATED,
        ]);

        $context->setActive($instA);

        $component = Livewire::test(Overview::class)
            ->assertViewHas('totalTransaksi', 4)
            ->assertViewHas('totalNominalTransaksi', 5300000.0)
            ->assertViewHas('totalMemilikiNota', 3)
            ->assertViewHas('totalBelumLengkap', 1)
            ->assertViewHas('totalDokumen', 1)
            ->assertViewHas('totalToko', 2)
            ->assertViewHas('totalPenyedia', 3)
            ->assertViewHas('totalLembaga', 2)
            ->assertViewHas('statusDistribution', [
                'labels' => ['Sudah Digenerate', 'Siap Generate', 'Belum Lengkap'],
                'series' => [2, 1, 1],
            ])
            ->assertViewHas('topStores', [
                'labels' => ['Toko Abadi', 'Toko Cahaya'],
                'series' => [2500000.0, 2300000.0],
                'counts' => [1, 2],
            ]);

        // Filter by Tahun Anggaran 2026
        $component->set('filterYear', '2026')
            ->assertViewHas('totalTransaksi', 3)
            ->assertViewHas('totalNominalTransaksi', 4500000.0)
            ->assertViewHas('monthlyTxCounts', [1, 0, 2, 0, 0, 0, 0, 0, 0, 0, 0, 0])
            ->assertViewHas('monthlySpendTotals', [1500000.0, 0.0, 3000000.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0]);

        // Filter by Bulan 3 (Maret)
        $component->set('filterMonth', '3')
            ->assertViewHas('totalTransaksi', 2)
            ->assertViewHas('totalNominalTransaksi', 3000000.0)
            ->assertViewHas('totalMemilikiNota', 1)
            ->assertViewHas('totalBelumLengkap', 1)
            ->assertViewHas('totalDokumen', 0);

        // Reset filters & switch to Lembaga Beta
        $component->call('resetFilters')
            ->assertViewHas('totalTransaksi', 4)
            ->set('selectedInstitutionId', $instB->id)
            ->assertViewHas('totalTransaksi', 1)
            ->assertViewHas('totalNominalTransaksi', 9999000.0)
            ->assertViewHas('totalToko', 1)
            ->assertViewHas('totalPenyedia', 1);

        $this->assertSame($instB->id, app(InstitutionContext::class)->id());
    }
}
