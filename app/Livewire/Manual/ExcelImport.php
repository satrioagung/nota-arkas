<?php

namespace App\Livewire\Manual;

use App\Models\ImportBatch;
use App\Models\Institution;
use App\Services\InstitutionContext;
use App\Services\Manual\ExcelTransactionService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Throwable;

class ExcelImport extends Component
{
    use WithFileUploads;
    use WithPagination;

    public ?int $activeInstitutionId = null;

    public mixed $excelFile = null;

    public string $originalFilename = '';

    public string $sourceHash = '';

    /** @var array<string, mixed>|null */
    public ?array $preview = null;

    /** @var array<string, mixed>|null */
    public ?array $lastImportSummary = null;

    public ?string $errorMessage = null;

    public function mount(InstitutionContext $context): void
    {
        $this->activeInstitutionId = $context->id();
    }

    #[On('institution-switched')]
    public function syncInstitution(InstitutionContext $context): void
    {
        $this->activeInstitutionId = $context->id();
        $this->resetImportState();
    }

    public function updatedExcelFile(InstitutionContext $context, ExcelTransactionService $excelService): void
    {
        $this->errorMessage = null;
        $this->lastImportSummary = null;
        $this->preview = null;

        if (! $this->excelFile) {
            return;
        }

        $institution = $context->active();
        if ($institution === null || ! $institution->isManualMode()) {
            $this->errorMessage = 'Fitur impor Excel hanya tersedia untuk lembaga mode Non-ARKAS.';
            $this->excelFile = null;

            return;
        }

        $this->validate([
            'excelFile' => ['required', 'file', 'mimes:xlsx', 'max:20480'],
        ], [
            'excelFile.mimes' => 'Format file harus Microsoft Excel (.xlsx).',
            'excelFile.max' => 'Ukuran file Excel maksimal 20 MB.',
        ]);

        try {
            $realPath = $this->excelFile->getRealPath();
            $this->originalFilename = $this->excelFile->getClientOriginalName();
            $this->sourceHash = hash_file('sha256', $realPath) ?: '';
            $this->preview = $excelService->parseUploadedXlsx($realPath, $institution);
        } catch (Throwable $e) {
            $this->preview = null;
            $this->errorMessage = $e->getMessage();
            $this->dispatch('toast', message: $this->errorMessage, type: 'error');
        } finally {
            $this->excelFile = null;
        }
    }

    public function confirmImport(InstitutionContext $context, ExcelTransactionService $excelService): void
    {
        $institution = $context->active();
        if ($institution === null || ! $institution->isManualMode() || empty($this->preview['groups'])) {
            return;
        }

        try {
            $batch = $excelService->importParsedGroups(
                $institution,
                $this->preview['groups'],
                $this->originalFilename ?: 'impor-transaksi.xlsx',
                $this->sourceHash
            );

            $this->lastImportSummary = [
                'filename' => $batch->original_filename,
                'institution_name' => $institution->name,
                'imported_records' => $batch->imported_records,
                'skipped_records' => $batch->skipped_records,
            ];

            $this->preview = null;
            $this->originalFilename = '';
            $this->sourceHash = '';

            $this->dispatch('toast', message: "{$batch->imported_records} transaksi berhasil diimpor dari Excel.", type: 'success');
        } catch (Throwable $e) {
            $this->errorMessage = $e->getMessage();
            $this->dispatch('toast', message: $this->errorMessage, type: 'error');
        }
    }

    public function cancelPreview(): void
    {
        $this->resetImportState();
    }

    private function resetImportState(): void
    {
        $this->excelFile = null;
        $this->originalFilename = '';
        $this->sourceHash = '';
        $this->preview = null;
        $this->errorMessage = null;
    }

    public function render(InstitutionContext $context): View
    {
        /** @var Institution|null $institution */
        $institution = $context->active();
        $batches = $institution !== null
            ? ImportBatch::query()->where('institution_id', $institution->id)->latest('id')->paginate(8)
            : ImportBatch::query()->whereRaw('1 = 0')->paginate(8);

        return view('livewire.manual.excel-import', [
            'institution' => $institution,
            'batches' => $batches,
        ]);
    }
}
