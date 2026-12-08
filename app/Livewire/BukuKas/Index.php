<?php

namespace App\Livewire\BukuKas;

use App\Models\Institution;
use App\Services\Arkas\ArkasImportService;
use App\Services\Arkas\ArkasLedgerSyncService;
use App\Services\Arkas\ArkasReportService;
use App\Services\InstitutionContext;
use Illuminate\Contracts\View\View;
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

    public function mount(InstitutionContext $context, ArkasReportService $reportService): void
    {
        $institution = $context->active();
        $this->activeInstitutionId = $institution?->id;
        $this->tahunAnggaran = (int) now()->year;
        $this->periodValue = (int) now()->month;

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

        return view('livewire.buku-kas.index', [
            'institution' => $institution,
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
