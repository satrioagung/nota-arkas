<?php

namespace Tests\Feature;

use App\Livewire\Components\InstitutionSwitcher;
use App\Livewire\Dashboard\Overview;
use App\Livewire\Institutions\Index as InstitutionsIndex;
use App\Models\DocumentGeneration;
use App\Models\ImportBatch;
use App\Models\Institution;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\InstitutionService;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MultiInstitutionTest extends TestCase
{
    use RefreshDatabase;

    public function test_institution_creation_provisions_settings_and_default_templates(): void
    {
        $service = app(InstitutionService::class);
        $context = app(InstitutionContext::class);

        $institution = $service->create([
            'name' => 'SD Negeri 1 Uman Agung',
            'npsn' => '10801234',
            'education_level' => 'SD',
            'principal_name' => 'Kepala Sekolah A',
            'treasurer_name' => 'Bendahara A',
        ]);

        $this->assertDatabaseHas('institutions', [
            'id' => $institution->id,
            'name' => 'SD Negeri 1 Uman Agung',
            'npsn' => '10801234',
        ]);

        $this->assertNotNull($institution->setting);
        $this->assertSame('A4', $institution->setting->paper_size);
        $this->assertSame('portrait', $institution->setting->paper_orientation);
        $this->assertCount(3, $institution->documentTemplates);
        $this->assertSame($institution->id, $context->id());
    }

    public function test_institution_document_settings_are_isolated_per_institution(): void
    {
        $service = app(InstitutionService::class);

        $sdA = $service->create(['name' => 'SD Negeri A', 'npsn' => '10800001']);
        $sdB = $service->create(['name' => 'SD Negeri B', 'npsn' => '10800002']);

        $service->updateSettings($sdA, [
            'paper_size' => 'F4',
            'paper_orientation' => 'landscape',
            'document_settings' => [
                'city' => 'Bandar Mataram',
                'show_nip' => false,
            ],
        ]);

        $sdA->refresh();
        $sdB->refresh();

        $this->assertSame('F4', $sdA->setting->paper_size);
        $this->assertSame('landscape', $sdA->setting->paper_orientation);
        $this->assertSame('Bandar Mataram', $sdA->setting->document_settings['city']);
        $this->assertFalse($sdA->setting->document_settings['show_nip']);

        $this->assertSame('A4', $sdB->setting->paper_size);
        $this->assertSame('portrait', $sdB->setting->paper_orientation);
        $this->assertNull($sdB->setting->document_settings['city']);
        $this->assertTrue($sdB->setting->document_settings['show_nip']);
    }

    public function test_transaction_relationships_and_audit_trail_work_correctly(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $service = app(InstitutionService::class);
        $institution = $service->create(['name' => 'SD Negeri Uji Relasi', 'npsn' => '10800003']);

        $batch = ImportBatch::query()->create([
            'institution_id' => $institution->id,
            'original_filename' => 'sd-arkas.db',
            'source_hash' => hash('sha256', 'sd-arkas.db'),
            'academic_year' => 2025,
            'total_records' => 1,
            'imported_records' => 1,
            'skipped_records' => 0,
            'status' => 'completed',
            'imported_at' => now(),
        ]);

        $store = Store::query()->create([
            'institution_id' => $institution->id,
            'name' => 'Toko Bangunan Sugeng',
        ]);

        $supplier = Supplier::query()->create([
            'institution_id' => $institution->id,
            'name' => 'CV Mitra Pendidikan',
            'business_type' => 'Badan Usaha',
        ]);

        $transaction = Transaction::query()->create([
            'institution_id' => $institution->id,
            'import_batch_id' => $batch->id,
            'source_transaction_id' => 'TX-001',
            'source_note_id' => 'NOTA-001',
            'source_snapshot' => ['uraian' => 'Semen', 'saldo' => 240000],
            'transaction_date' => '2025-03-18',
            'receipt_number' => 'BPU01',
            'description' => 'Pembelian Semen 3 Sak',
            'amount' => 240000,
            'store_id' => $store->id,
            'supplier_id' => $supplier->id,
            'manual_data' => ['catatan' => 'Sesuai nota'],
            'status' => 'verified',
        ]);

        $transaction->items()->create([
            'item_name' => 'Semen',
            'quantity' => 3,
            'unit' => 'Sak',
            'unit_price' => 80000,
            'subtotal' => 240000,
        ]);

        $transaction->attachments()->create([
            'file_path' => 'attachments/1/foto-1.jpg',
            'original_filename' => 'foto-1.jpg',
            'file_type' => 'image/jpeg',
            'sort_order' => 1,
        ]);

        $transaction->documentGenerations()->create([
            'document_type' => 'paket',
            'file_path' => 'documents/1/paket-bpu01.pdf',
            'generated_at' => now(),
            'created_at' => now(),
        ]);

        $transaction->update(['description' => 'Pembelian Semen 3 Sak (Diperbarui)']);

        $transaction->refresh();

        $this->assertSame($institution->id, $transaction->institution->id);
        $this->assertSame($batch->id, $transaction->importBatch->id);
        $this->assertSame($store->id, $transaction->store->id);
        $this->assertSame($supplier->id, $transaction->supplier->id);
        $this->assertCount(1, $transaction->items);
        $this->assertCount(1, $transaction->attachments);
        $this->assertCount(1, $transaction->documentGenerations);
        $this->assertCount(2, $transaction->audits);

        $latestAudit = $transaction->audits->first();
        $this->assertSame('updated', $latestAudit->action);
        $this->assertSame($user->id, $latestAudit->user_id);
        $this->assertSame('Pembelian Semen 3 Sak', $latestAudit->old_values['description']);
        $this->assertSame('Pembelian Semen 3 Sak (Diperbarui)', $latestAudit->new_values['description']);
    }

    public function test_data_is_isolated_between_institutions_and_context_switches_cleanly(): void
    {
        $service = app(InstitutionService::class);
        $context = app(InstitutionContext::class);

        $instA = $service->create(['name' => 'SD Negeri Satu', 'npsn' => '10800010']);
        $instB = $service->create(['name' => 'SD Negeri Dua', 'npsn' => '10800020']);

        $txA = Transaction::query()->create([
            'institution_id' => $instA->id,
            'transaction_date' => '2025-04-01',
            'receipt_number' => 'BPU01',
            'description' => 'Belanja ATK SD Satu',
            'amount' => 500000,
        ]);

        DocumentGeneration::query()->create([
            'transaction_id' => $txA->id,
            'document_type' => 'bkp',
            'file_path' => 'documents/a/bkp-1.pdf',
            'generated_at' => now(),
            'created_at' => now(),
        ]);

        Transaction::query()->create([
            'institution_id' => $instB->id,
            'transaction_date' => '2025-04-02',
            'receipt_number' => 'BPU02',
            'description' => 'Belanja Buku SD Dua',
            'amount' => 1250000,
        ]);

        $context->setActive($instA);
        $this->assertCount(1, Transaction::query()->forActiveInstitution()->get());
        $this->assertSame('Belanja ATK SD Satu', Transaction::query()->forActiveInstitution()->first()->description);

        Livewire::test(Overview::class)
            ->assertSee('Rp 500.000')
            ->assertDontSee('Rp 1.250.000');

        Livewire::test(InstitutionSwitcher::class)
            ->call('switchInstitution', $instB->id)
            ->assertDispatched('institution-switched', institutionId: $instB->id);

        $this->assertSame($instB->id, $context->id());
        $this->assertCount(1, Transaction::query()->forActiveInstitution()->get());
        $this->assertSame('Belanja Buku SD Dua', Transaction::query()->forActiveInstitution()->first()->description);

        Livewire::test(Overview::class)
            ->assertSee('Rp 1.250.000')
            ->assertDontSee('Rp 500.000');
    }

    public function test_unique_constraint_prevents_duplicate_source_transaction_within_same_institution(): void
    {
        $service = app(InstitutionService::class);
        $instA = $service->create(['name' => 'SD Unique A', 'npsn' => '10800031']);
        $instB = $service->create(['name' => 'SD Unique B', 'npsn' => '10800032']);

        Transaction::query()->create([
            'institution_id' => $instA->id,
            'source_transaction_id' => 'ARKAS-TX-100',
            'transaction_date' => '2025-05-01',
            'description' => 'Transaksi Sumber 1',
            'amount' => 100000,
        ]);

        // Lembaga berbeda boleh memiliki source_transaction_id yang sama
        $otherInstitutionTx = Transaction::query()->create([
            'institution_id' => $instB->id,
            'source_transaction_id' => 'ARKAS-TX-100',
            'transaction_date' => '2025-05-01',
            'description' => 'Transaksi Sumber Lembaga B',
            'amount' => 100000,
        ]);
        $this->assertNotNull($otherInstitutionTx->id);

        // Transaksi manual (source_transaction_id = null) boleh lebih dari satu per lembaga
        Transaction::query()->create([
            'institution_id' => $instA->id,
            'source_transaction_id' => null,
            'transaction_date' => '2025-05-02',
            'description' => 'Transaksi Manual 1',
            'amount' => 50000,
        ]);
        Transaction::query()->create([
            'institution_id' => $instA->id,
            'source_transaction_id' => null,
            'transaction_date' => '2025-05-03',
            'description' => 'Transaksi Manual 2',
            'amount' => 75000,
        ]);

        $this->expectException(QueryException::class);

        Transaction::query()->create([
            'institution_id' => $instA->id,
            'source_transaction_id' => 'ARKAS-TX-100',
            'transaction_date' => '2025-05-04',
            'description' => 'Duplikat Sumber',
            'amount' => 100000,
        ]);
    }

    public function test_institution_deletion_is_protected_when_transactions_exist(): void
    {
        $service = app(InstitutionService::class);
        $protectedInst = $service->create(['name' => 'SD Terproteksi', 'npsn' => '10800041']);
        $emptyInst = $service->create(['name' => 'SD Kosong', 'npsn' => '10800042']);

        Transaction::query()->create([
            'institution_id' => $protectedInst->id,
            'transaction_date' => '2025-06-01',
            'description' => 'Transaksi Aktif',
            'amount' => 200000,
        ]);

        // Lembaga kosong bisa dihapus
        $service->delete($emptyInst);
        $this->assertDatabaseMissing('institutions', ['id' => $emptyInst->id]);

        // Lembaga dengan transaksi wajib ditolak
        $this->expectException(DomainException::class);
        $service->delete($protectedInst);
    }

    public function test_institutions_livewire_crud_filtering_and_settings_work(): void
    {
        Livewire::test(InstitutionsIndex::class)
            ->call('openCreateModal')
            ->set('name', 'SD Negeri Harapan')
            ->set('npsn', '10809999')
            ->set('education_level', 'SD')
            ->set('principal_name', 'Budi Santoso, S.Pd')
            ->set('treasurer_name', 'Siti Aminah')
            ->call('save')
            ->assertHasNoErrors();

        $institution = Institution::query()->where('npsn', '10809999')->firstOrFail();

        Livewire::test(InstitutionsIndex::class)
            ->call('openSettingModal', $institution->id)
            ->set('paper_size', 'F4')
            ->set('paper_orientation', 'landscape')
            ->set('city', 'Metro')
            ->call('saveSettings')
            ->assertHasNoErrors();

        $institution->refresh();
        $this->assertSame('F4', $institution->setting->paper_size);
        $this->assertSame('landscape', $institution->setting->paper_orientation);
        $this->assertSame('Metro', $institution->setting->document_settings['city']);

        Livewire::test(InstitutionsIndex::class)
            ->set('search', 'Harapan')
            ->assertSee('SD Negeri Harapan')
            ->set('search', 'Tidak Ada')
            ->assertSee('Tidak ada lembaga ditemukan');
    }
}
