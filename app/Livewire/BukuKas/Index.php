<?php

namespace App\Livewire\BukuKas;

use App\Models\ArkasBudget;
use App\Models\ArkasLedgerEntry;
use App\Models\Institution;
use App\Services\Arkas\ArkasImportService;
use App\Services\Arkas\ArkasLedgerSyncService;
use App\Services\Arkas\ArkasReportService;
use App\Services\InstitutionContext;
use App\Services\ManualLedgerService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Buku Kas')]
class Index extends Component
{
    use WithFileUploads;

    public ?int $activeInstitutionId = null;

    public string $selectedDoc = 'bku';

    /** @var list<string> */
    public array $bundleDocs = ['bku', 'bku-bank', 'bku-tunai', 'bku-pajak', 'sptjm', 'rpd-k7'];

    public int $tahunAnggaran = 2026;

    public string $periodType = 'bulanan';

    public int $periodValue = 1;

    public string $sumberDanaId = '';

    public string $paperSize = 'A4';

    public string $draftMode = 'auto';

    public string $tanggalCetak = '';

    public bool $showTtdKepsek = true;

    public bool $showTtdBendahara = true;

    public bool $showCapKepsek = true;

    public mixed $quickArkasFile = null;

    public ?string $syncMessage = null;

    public ?string $syncError = null;

    // Input Manual Buku Kas & Sumber Dana (khusus Non-ARKAS)
    public bool $showManualPanel = false;

    public string $newBudgetName = '';

    public int $newBudgetYear = 2026;

    public string $newBudgetPagu = '';

    public string $cashMutationType = 'terima_dana';

    public string $cashMutationDate = '';

    public string $cashMutationBudgetId = '';

    public string $cashMutationNoBukti = '';

    public string $cashMutationUraian = '';

    public string $cashMutationAmount = '';

    public string $cashTaxType = 'ppn';

    public function mount(InstitutionContext $context, ArkasReportService $reportService): void
    {
        $institution = $context->active();
        $this->activeInstitutionId = $institution?->id;
        $this->tahunAnggaran = (int) now()->year;
        $this->periodValue = (int) now()->month;
        $this->newBudgetYear = (int) now()->year;
        $this->cashMutationDate = now()->format('Y-m-d');

        if ($institution !== null) {
            $filters = $reportService->getFilterOptions($institution);
            if ($filters['years'] !== []) {
                $this->tahunAnggaran = (int) $filters['years'][0];
            }
            $months = $filters['months_status_by_year'][$this->tahunAnggaran] ?? [];
            for ($m = 12; $m >= 1; $m--) {
                if (! empty($months[$m]['entry_count'])) {
                    $this->periodValue = $m;
                    break;
                }
            }
        }
    }

    public function updatedTahunAnggaran(): void
    {
        $this->sumberDanaId = '';
    }

    public function updatedPeriodType(string $value): void
    {
        if ($value === 'bulanan') {
            $this->periodValue = max(1, min(12, $this->periodValue));
        } elseif ($value === 'semester' || $value === 'tahap') {
            $this->periodValue = $this->periodValue > 6 ? 2 : 1;
        } else {
            $this->periodValue = 1;
        }
    }

    public function selectDocument(string $docType): void
    {
        if (isset(ArkasReportService::DOCUMENT_TYPES[$docType])) {
            $this->selectedDoc = $docType;
        }
    }

    public function toggleManualPanel(): void
    {
        $this->showManualPanel = ! $this->showManualPanel;
    }

    public function saveManualBudget(InstitutionContext $context, ManualLedgerService $ledgerService): void
    {
        $institution = $context->active();
        if ($institution === null || ! $institution->isManualMode()) {
            abort(403);
        }

        $validated = $this->validate([
            'newBudgetName' => ['required', 'string', 'max:150'],
            'newBudgetYear' => ['required', 'integer', 'min:2020', 'max:2099'],
            'newBudgetPagu' => ['required', 'numeric', 'min:0'],
        ], [
            'newBudgetName.required' => 'Nama sumber dana wajib diisi.',
            'newBudgetPagu.required' => 'Nominal pagu wajib diisi.',
        ]);

        $budget = $ledgerService->ensureBudget(
            $institution,
            (int) $validated['newBudgetYear'],
            $validated['newBudgetName'],
            null,
            (float) $validated['newBudgetPagu']
        );
        $budget->update(['pagu_jumlah' => (float) $validated['newBudgetPagu']]);

        $this->tahunAnggaran = (int) $validated['newBudgetYear'];
        $this->newBudgetName = '';
        $this->newBudgetPagu = '';
        $this->syncMessage = "Sumber dana {$budget->sumber_dana_name} ({$budget->tahun_anggaran}) disimpan.";
    }

    public function saveCashMutation(InstitutionContext $context, ManualLedgerService $ledgerService): void
    {
        $institution = $context->active();
        if ($institution === null || ! $institution->isManualMode()) {
            abort(403);
        }

        $validated = $this->validate([
            'cashMutationType' => ['required', Rule::in([
                'terima_dana', 'tarik_tunai', 'setor_tunai',
                'saldo_awal_bank', 'saldo_awal_tunai',
                'bunga_bank', 'pajak_bunga', 'pajak_terima', 'pajak_setor',
            ])],
            'cashMutationDate' => ['required', 'date'],
            'cashMutationBudgetId' => ['nullable', 'integer'],
            'cashMutationNoBukti' => ['nullable', 'string', 'max:100'],
            'cashMutationUraian' => ['required', 'string', 'max:500'],
            'cashMutationAmount' => ['required', 'numeric', 'min:0.01'],
            'cashTaxType' => ['nullable', Rule::in(['ppn', 'pph_21', 'pph_22', 'pph_23', 'pph_4', 'sspd'])],
        ], [
            'cashMutationDate.required' => 'Tanggal mutasi wajib diisi.',
            'cashMutationUraian.required' => 'Uraian mutasi wajib diisi.',
            'cashMutationAmount.required' => 'Nominal wajib diisi.',
        ]);

        $ledgerService->addNonExpenseCashEntry($institution, [
            'jenis_mutasi' => $validated['cashMutationType'],
            'tanggal_transaksi' => $validated['cashMutationDate'],
            'tahun_anggaran' => (int) substr($validated['cashMutationDate'], 0, 4),
            'arkas_budget_id' => $validated['cashMutationBudgetId'] !== '' ? (int) $validated['cashMutationBudgetId'] : null,
            'no_bukti' => $validated['cashMutationNoBukti'] ?? null,
            'uraian' => $validated['cashMutationUraian'],
            'saldo' => (float) $validated['cashMutationAmount'],
            'jenis_pajak' => $validated['cashTaxType'] ?? 'ppn',
        ]);

        $this->tahunAnggaran = (int) substr($validated['cashMutationDate'], 0, 4);
        $this->periodValue = (int) substr($validated['cashMutationDate'], 5, 2);
        $this->cashMutationNoBukti = '';
        $this->cashMutationUraian = '';
        $this->cashMutationAmount = '';
        $this->syncMessage = 'Mutasi kas berhasil dicatat dan langsung masuk ke laporan Buku Kas.';
    }

    public function deleteCashMutation(int $entryId, InstitutionContext $context, ManualLedgerService $ledgerService): void
    {
        $institution = $context->active();
        if ($institution === null || ! $institution->isManualMode()) {
            abort(403);
        }

        $ledgerService->deleteCashEntry($institution, $entryId);
        $this->syncMessage = 'Entri mutasi kas berhasil dihapus.';
    }

    public function toggleManualMonthClose(int $budgetId, int $month, InstitutionContext $context, ManualLedgerService $ledgerService): void
    {
        $institution = $context->active();
        if ($institution === null || ! $institution->isManualMode()) {
            abort(403);
        }

        $ledgerService->toggleMonthClosed($institution, $budgetId, $month);
    }

    public function syncLedgerFromUpload(
        InstitutionContext $context,
        ArkasImportService $importService,
        ArkasLedgerSyncService $ledgerSyncService,
        ArkasReportService $reportService,
    ): void {
        $this->syncMessage = null;
        $this->syncError = null;

        $institution = $context->active();
        if ($institution === null) {
            $this->syncError = 'Lembaga aktif tidak ditemukan.';

            return;
        }

        $this->validate([
            'quickArkasFile' => ['required', 'file', 'max:153600'],
        ], [
            'quickArkasFile.required' => 'Silakan pilih file arkas.db terlebih dahulu.',
        ]);

        $stagedPath = null;
        try {
            $staged = $importService->stageDatabase(
                $this->quickArkasFile->getRealPath(),
                $this->quickArkasFile->getClientOriginalName()
            );
            $stagedPath = $staged['path'];

            $result = $ledgerSyncService->syncFromFile($stagedPath, $institution);

            $this->quickArkasFile = null;
            $filters = $reportService->getFilterOptions($institution);
            if ($filters['years'] !== []) {
                $this->tahunAnggaran = (int) $filters['years'][0];
                $months = $filters['months_status_by_year'][$this->tahunAnggaran] ?? [];
                for ($m = 12; $m >= 1; $m--) {
                    if (! empty($months[$m]['entry_count'])) {
                        $this->periodValue = $m;
                        break;
                    }
                }
            }

            $this->syncMessage = sprintf(
                'Data Buku Kas berhasil disinkronkan (%d anggaran, %d entri kas).',
                $result['budgets_count'],
                $result['entries_count']
            );
        } catch (Throwable $e) {
            $this->syncError = 'Gagal membaca file ARKAS: '.$e->getMessage();
        } finally {
            $importService->cleanupTempFile($stagedPath);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function currentReportOptions(): array
    {
        return [
            'tahun_anggaran' => $this->tahunAnggaran,
            'period_type' => $this->periodType,
            'period_value' => $this->periodValue,
            'sumber_dana_id' => $this->sumberDanaId !== '' ? (int) $this->sumberDanaId : null,
            'paper_size' => $this->paperSize,
            'draft_mode' => $this->draftMode,
            'tanggal_cetak' => $this->tanggalCetak !== '' ? $this->tanggalCetak : null,
            'show_ttd_kepsek' => $this->showTtdKepsek,
            'show_ttd_bendahara' => $this->showTtdBendahara,
            'show_cap_kepsek' => $this->showCapKepsek,
        ];
    }

    public function buildDownloadUrl(string $docs, string $format = 'pdf', string $disposition = 'attachment'): string
    {
        return route('buku-kas.download', array_filter([
            'docs' => $docs,
            'format' => $format,
            'disposition' => $disposition,
            'tahun_anggaran' => $this->tahunAnggaran,
            'period_type' => $this->periodType,
            'period_value' => $this->periodValue,
            'sumber_dana_id' => $this->sumberDanaId !== '' ? $this->sumberDanaId : null,
            'paper_size' => $this->paperSize,
            'draft_mode' => $this->draftMode,
            'tanggal_cetak' => $this->tanggalCetak !== '' ? $this->tanggalCetak : null,
            'show_ttd_kepsek' => $this->showTtdKepsek ? '1' : '0',
            'show_ttd_bendahara' => $this->showTtdBendahara ? '1' : '0',
            'show_cap_kepsek' => $this->showCapKepsek ? '1' : '0',
        ], static fn ($v) => $v !== null && $v !== ''));
    }

    public function render(InstitutionContext $context, ArkasReportService $reportService): View
    {
        /** @var Institution|null $institution */
        $institution = $context->active();
        $setting = $institution?->setting;

        $filters = $institution !== null
            ? $reportService->getFilterOptions($institution)
            : ['has_data' => false, 'years' => [], 'sumber_dana_by_year' => [], 'months_status_by_year' => []];

        $previewHtml = $institution !== null
            ? $reportService->renderHtml($institution, [$this->selectedDoc], $this->currentReportOptions(), false)
            : '';

        $bundleParam = $this->bundleDocs !== [] ? implode(',', $this->bundleDocs) : 'all';

        $isManualMode = $institution?->isManualMode() ?? false;
        $manualBudgets = $isManualMode && $institution !== null
            ? ArkasBudget::query()
                ->where('institution_id', $institution->id)
                ->orderByDesc('tahun_anggaran')
                ->get()
            : collect();

        $manualCashMutations = $isManualMode && $institution !== null
            ? ArkasLedgerEntry::query()
                ->where('institution_id', $institution->id)
                ->where('tahun_anggaran', $this->tahunAnggaran)
                ->whereNotIn('id_ref_bku', [4, 15, 24, 35])
                ->orderByDesc('tanggal_transaksi')
                ->orderByDesc('id')
                ->limit(25)
                ->get()
            : collect();

        return view('livewire.buku-kas.index', [
            'institution' => $institution,
            'isManualMode' => $isManualMode,
            'leaderTitle' => $institution?->resolvedLeaderTitle() ?? 'Kepala Sekolah',
            'manualBudgets' => $manualBudgets,
            'manualCashMutations' => $manualCashMutations,
            'documentTypes' => ArkasReportService::DOCUMENT_TYPES,
            'monthNames' => ArkasReportService::MONTH_NAMES,
            'filters' => $filters,
            'previewHtml' => $previewHtml,
            'hasKepsekSig' => ! empty($setting?->signature_path),
            'hasBendaharaSig' => ! empty($setting?->treasurer_signature_path),
            'hasStamp' => ! empty($setting?->stamp_path),
            'singlePdfUrl' => $this->buildDownloadUrl($this->selectedDoc, 'pdf', 'attachment'),
            'singlePrintUrl' => $this->buildDownloadUrl($this->selectedDoc, 'pdf', 'inline'),
            'bundlePdfUrl' => $this->buildDownloadUrl($bundleParam, 'pdf', 'attachment'),
            'bundleZipUrl' => $this->buildDownloadUrl($bundleParam, 'zip', 'attachment'),
        ]);
    }
}
