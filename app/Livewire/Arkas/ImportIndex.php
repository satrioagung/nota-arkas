<?php

namespace App\Livewire\Arkas;

use App\Models\ImportBatch;
use App\Models\Institution;
use App\Models\Transaction;
use App\Services\Arkas\ArkasImportService;
use App\Services\Arkas\ArkasSourceReader;
use App\Services\Arkas\ArkasSyncService;
use App\Services\InstitutionContext;
use App\Services\InstitutionService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Data ARKAS')]
class ImportIndex extends Component
{
    use WithFileUploads;
    use WithPagination;

    public mixed $databaseFile = null;

    public ?string $stagedPath = null;

    public ?string $originalFilename = null;

    public bool $wasDecrypted = false;

    /** @var array<string, mixed>|null */
    public ?array $preview = null;

    /** @var array<string, mixed>|null */
    public ?array $syncPreview = null;

    public string $selectedYear = '';

    public string $targetMode = 'existing'; // 'existing' | 'create_from_arkas'

    public ?int $targetInstitutionId = null;

    public ?int $activeInstitutionId = null;

    public ?string $errorMessage = null;

    /** @var array<string, mixed>|null */
    public ?array $lastImportSummary = null;

    public function mount(InstitutionContext $context, ArkasImportService $importService): void
    {
        $this->activeInstitutionId = $context->id();
        $this->targetInstitutionId = $this->activeInstitutionId;
        $importService->cleanupStaleTempFiles();
    }

    #[On('institution-switched')]
    #[On('institutions-updated')]
    public function syncInstitution(InstitutionContext $context): void
    {
        $this->activeInstitutionId = $context->id();
        if ($this->targetMode === 'existing' && $this->targetInstitutionId === null) {
            $this->targetInstitutionId = $this->activeInstitutionId;
        }
        $this->resetPage();
        $this->refreshPreview();
    }

    public function updatedDatabaseFile(ArkasImportService $importService, ArkasSourceReader $reader): void
    {
        $this->errorMessage = null;
        $this->lastImportSummary = null;

        if (! $this->databaseFile) {
            return;
        }

        $this->validate([
            'databaseFile' => ['required', 'file', 'max:153600'],
        ], [
            'databaseFile.max' => 'Ukuran file melebihi batas maksimum 150 MB.',
        ]);

        try {
            $this->cleanupStaged($importService);

            $originalName = $this->databaseFile->getClientOriginalName();
            $staged = $importService->stageDatabase($this->databaseFile->getRealPath(), $originalName);

            $this->loadStagedPreview($staged['path'], $originalName, $reader, $staged['decrypted']);
        } catch (Throwable $e) {
            $this->cleanupStaged($importService);
            $this->errorMessage = $e->getMessage();
            $this->dispatch('toast', message: $this->errorMessage, type: 'error');
        } finally {
            $this->databaseFile = null;
        }
    }

    public function prepareStagedUpload(
        string $token,
        string $originalName,
        ArkasImportService $importService,
        ArkasSourceReader $reader,
        bool $decrypted = false,
    ): void {
        $this->errorMessage = null;
        $this->lastImportSummary = null;

        if (! Str::isUuid($token)) {
            $this->errorMessage = 'Token file sementara tidak valid.';

            return;
        }

        $candidatePath = $importService->tempDirectory().DIRECTORY_SEPARATOR.$token.'.sqlite';

        try {
            $this->cleanupStaged($importService);
            $this->loadStagedPreview($candidatePath, basename($originalName), $reader, $decrypted);
        } catch (Throwable $e) {
            $importService->cleanupTempFile($candidatePath);
            $this->cleanupStaged($importService);
            $this->errorMessage = $e->getMessage();
            $this->dispatch('toast', message: $this->errorMessage, type: 'error');
        }
    }

    public function updatedSelectedYear(): void
    {
        $this->refreshPreview();
    }

    public function updatedTargetMode(): void
    {
        if ($this->targetMode === 'existing' && $this->targetInstitutionId === null) {
            $this->targetInstitutionId = $this->activeInstitutionId;
        }
        $this->refreshPreview();
    }

    public function updatedTargetInstitutionId(): void
    {
        $this->refreshPreview();
    }

    public function cancelPreview(ArkasImportService $importService): void
    {
        $this->cleanupStaged($importService);
        $this->preview = null;
        $this->syncPreview = null;
        $this->selectedYear = '';
        $this->errorMessage = null;
        $this->dispatch('toast', message: 'Pratinjau dibatalkan dan file sementara telah dibersihkan.', type: 'info');
    }

    public function confirmSync(
        ArkasImportService $importService,
        ArkasSyncService $syncService,
        InstitutionService $institutionService,
        InstitutionContext $context,
    ): void {
        $this->confirmImport($importService, $syncService, $institutionService, $context);
    }

    public function confirmImport(
        ArkasImportService $importService,
        ArkasSyncService $syncService,
        InstitutionService $institutionService,
        InstitutionContext $context,
    ): void {
        if ($this->stagedPath === null || $this->originalFilename === null || $this->preview === null) {
            $this->dispatch('toast', message: 'Belum ada database ARKAS yang siap diimpor.', type: 'warning');

            return;
        }

        $this->errorMessage = null;

        try {
            $institution = $this->resolveTargetInstitution($institutionService, $context);
            $year = $this->selectedYear === 'all' || $this->selectedYear === '' ? null : (int) $this->selectedYear;
            $isSync = (bool) ($this->syncPreview['has_existing_data'] ?? false);

            $batch = $syncService->synchronize(
                $this->stagedPath,
                $this->originalFilename,
                $institution,
                $year
            );

            $summary = $batch->sync_summary ?? [];

            $this->lastImportSummary = [
                'batch_id' => $batch->id,
                'institution_name' => $institution->name,
                'filename' => $batch->original_filename,
                'academic_year' => $batch->academic_year,
                'total_records' => $batch->total_records,
                'imported_records' => $batch->imported_records,
                'updated_records' => $batch->updated_records,
                'skipped_records' => $batch->skipped_records,
                'conflict_records' => $batch->conflict_records,
                'missing_records' => $batch->missing_records,
                'unchanged_records' => $summary['unchanged'] ?? 0,
                'before_total_amount' => $summary['before_total_amount'] ?? 0,
                'after_total_amount' => $summary['after_total_amount'] ?? 0,
                'is_sync' => $isSync,
            ];

            $this->cleanupStaged($importService);
            $this->preview = null;
            $this->syncPreview = null;
            $this->selectedYear = '';
            $this->activeInstitutionId = $context->id();
            $this->targetInstitutionId = $this->activeInstitutionId;

            $this->dispatch('institutions-updated');
            $this->dispatch('institution-switched', institutionId: $institution->id);

            $toastMessage = $isSync
                ? "Sinkronisasi selesai: {$batch->imported_records} baru, {$batch->updated_records} diperbarui, {$batch->conflict_records} konflik, {$batch->missing_records} hilang."
                : "Impor selesai: {$batch->imported_records} transaksi baru disimpan, {$batch->skipped_records} dilewati.";

            $this->dispatch('toast', message: $toastMessage, type: $batch->conflict_records > 0 ? 'warning' : 'success');
        } catch (Throwable $e) {
            $this->errorMessage = 'Gagal mengimpor data ARKAS: '.$e->getMessage();
            $this->dispatch('toast', message: $this->errorMessage, type: 'error');
        }
    }

    public function resolveConflictKeepManual(int $transactionId, ArkasSyncService $syncService): void
    {
        if (! $this->activeInstitutionId) {
            return;
        }

        $transaction = Transaction::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->findOrFail($transactionId);

        $syncService->resolveKeepManual($transaction);
        $this->dispatch('toast', message: "Konflik {$transaction->receipt_number} diselesaikan: edit manual dipertahankan.", type: 'success');
    }

    public function resolveConflictUseArkas(int $transactionId, ArkasSyncService $syncService): void
    {
        if (! $this->activeInstitutionId) {
            return;
        }

        $transaction = Transaction::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->findOrFail($transactionId);

        $syncService->resolveUseArkas($transaction);
        $this->dispatch('toast', message: "Konflik {$transaction->receipt_number} diselesaikan: nilai terbaru ARKAS diterapkan.", type: 'success');
    }

    private function loadStagedPreview(string $path, string $originalName, ArkasSourceReader $reader, bool $decrypted = false): void
    {
        $metadata = $reader->inspectMetadata($path);
        $this->stagedPath = $path;
        $this->originalFilename = $originalName;
        $this->wasDecrypted = $decrypted || ($metadata['was_decrypted'] ?? false);
        $this->selectedYear = $metadata['recommended_year'] !== null
            ? (string) $metadata['recommended_year']
            : 'all';

        $restrictedId = app(InstitutionContext::class)->restrictedInstitutionId();

        if ($restrictedId !== null) {
            $this->targetMode = 'existing';
            $this->targetInstitutionId = $restrictedId;
            $this->activeInstitutionId = $restrictedId;
        } else {
            $npsn = $metadata['school']['npsn'] ?? null;
            if ($npsn !== null) {
                $matched = Institution::query()->where('npsn', $npsn)->first();
                if ($matched !== null) {
                    $this->targetMode = 'existing';
                    $this->targetInstitutionId = $matched->id;
                } elseif ($this->activeInstitutionId === null) {
                    $this->targetMode = 'create_from_arkas';
                    $this->targetInstitutionId = null;
                } else {
                    $this->targetMode = 'existing';
                    $this->targetInstitutionId = $this->activeInstitutionId;
                }
            } elseif ($this->activeInstitutionId === null) {
                $this->targetMode = 'create_from_arkas';
                $this->targetInstitutionId = null;
            }
        }

        $this->refreshPreview($reader);
    }

    private function refreshPreview(?ArkasSourceReader $reader = null): void
    {
        if ($this->stagedPath === null || ! is_file($this->stagedPath)) {
            $this->syncPreview = null;

            return;
        }

        $reader ??= app(ArkasSourceReader::class);
        $syncService = app(ArkasSyncService::class);

        $year = $this->selectedYear === 'all' || $this->selectedYear === '' ? null : (int) $this->selectedYear;
        $institutionId = $this->targetMode === 'create_from_arkas' ? null : $this->targetInstitutionId;

        try {
            $this->preview = $reader->buildPreview($this->stagedPath, $year, $institutionId);

            if ($institutionId !== null) {
                $targetInst = Institution::query()->find($institutionId);
                $this->syncPreview = $targetInst
                    ? $syncService->compare($this->stagedPath, $targetInst, $year)
                    : null;
            } else {
                $this->syncPreview = null;
            }
        } catch (Throwable $e) {
            $this->syncPreview = null;
            $this->errorMessage = $e->getMessage();
        }
    }

    private function resolveTargetInstitution(InstitutionService $institutionService, InstitutionContext $context): Institution
    {
        $restrictedId = $context->restrictedInstitutionId();
        if ($restrictedId !== null) {
            $institution = Institution::query()->findOrFail($restrictedId);
            $sourceNpsn = trim((string) ($this->preview['school']['npsn'] ?? ''));

            if ($sourceNpsn !== '' && $institution->npsn !== null && $sourceNpsn !== $institution->npsn) {
                throw new \InvalidArgumentException(
                    "Database ARKAS ini milik NPSN {$sourceNpsn}, tidak sesuai dengan lembaga akun Anda ({$institution->name} • NPSN {$institution->npsn})."
                );
            }

            return $context->setActive($institution);
        }

        if ($this->targetMode === 'create_from_arkas') {
            $school = $this->preview['school'] ?? [];
            $npsn = $school['npsn'] ?? null;

            if ($npsn !== null) {
                $existing = Institution::query()->where('npsn', $npsn)->first();
                if ($existing !== null) {
                    return $context->setActive($existing);
                }
            }

            $institution = $institutionService->create([
                'name' => $school['nama'] ?? 'Sekolah Impor ARKAS',
                'npsn' => $npsn,
                'address' => $school['alamat'] ?? null,
                'phone' => $school['telepon'] ?? null,
                'education_level' => $this->mapEducationLevel($school['bentuk_pendidikan_id'] ?? null),
                'principal_name' => $school['kepsek'] ?? null,
                'principal_nip' => $school['nip_kepsek'] ?? null,
                'treasurer_name' => $school['bendahara'] ?? null,
                'treasurer_nip' => $school['nip_bendahara'] ?? null,
            ]);

            return $context->setActive($institution);
        }

        $id = $this->targetInstitutionId ?: $this->activeInstitutionId;

        if ($id === null) {
            throw new \InvalidArgumentException('Silakan pilih lembaga target atau buat lembaga otomatis dari data ARKAS.');
        }

        $institution = Institution::query()->findOrFail($id);

        return $context->setActive($institution);
    }

    private function mapEducationLevel(?int $bentukPendidikanId): ?string
    {
        return match ($bentukPendidikanId) {
            1, 2, 3, 4 => 'PAUD',
            5, 9 => 'SD',
            6, 10 => 'SMP',
            13, 14 => 'SMA',
            15 => 'SMK',
            27 => 'PKBM',
            default => null,
        };
    }

    private function cleanupStaged(ArkasImportService $importService): void
    {
        if ($this->stagedPath !== null) {
            $importService->cleanupTempFile($this->stagedPath);
            $this->stagedPath = null;
            $this->originalFilename = null;
            $this->wasDecrypted = false;
        }
    }

    public function render(InstitutionContext $context): View
    {
        $restrictedId = $context->restrictedInstitutionId();
        $institutions = Institution::query()
            ->when($restrictedId !== null, fn ($q) => $q->where('id', $restrictedId))
            ->orderBy('name')
            ->get(['id', 'name', 'npsn']);

        $batches = $this->activeInstitutionId
            ? ImportBatch::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->latest('id')
                ->paginate(10)
            : ImportBatch::query()->whereRaw('1 = 0')->paginate(10);

        $conflictTransactions = $this->activeInstitutionId
            ? Transaction::query()
                ->with('penyedia')
                ->where('institution_id', $this->activeInstitutionId)
                ->where('sync_status', 'conflict')
                ->latest('id')
                ->get()
            : collect();

        $missingTransactions = $this->activeInstitutionId
            ? Transaction::query()
                ->with('penyedia')
                ->where('institution_id', $this->activeInstitutionId)
                ->where('sync_status', 'missing_in_source')
                ->latest('id')
                ->get()
            : collect();

        return view('livewire.arkas.import-index', [
            'institutions' => $institutions,
            'batches' => $batches,
            'conflictTransactions' => $conflictTransactions,
            'missingTransactions' => $missingTransactions,
            'isInstitutionLocked' => $restrictedId !== null,
        ])->layoutData([
            'title' => 'Data & Sinkronisasi ARKAS',
            'subtitle' => 'Unggah file database SQLite ARKAS secara aman (read-only) untuk impor awal maupun sinkronisasi pembaruan data tanpa menghapus edit manual.',
            'breadcrumbs' => [
                ['label' => 'Data ARKAS'],
            ],
        ]);
    }
}
