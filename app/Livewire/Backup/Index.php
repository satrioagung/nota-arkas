<?php

namespace App\Livewire\Backup;

use App\Models\Institution;
use App\Services\BackupService;
use App\Services\InstitutionContext;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Backup & Restore')]
class Index extends Component
{
    use WithFileUploads;

    public mixed $backupUpload = null;

    public ?string $stagedZipPath = null;

    public ?string $stagedOriginalName = null;

    /** @var array<string, mixed>|null */
    public ?array $restorePreview = null;

    /** @var array<string, mixed>|null */
    public ?array $lastBackupResult = null;

    /** @var array<string, mixed>|null */
    public ?array $lastRestoreResult = null;

    public ?string $errorMessage = null;

    public function mount(BackupService $backupService): void
    {
        $backupService->cleanupStaleTempFiles();
    }

    public function createBackup(BackupService $backupService): void
    {
        $this->errorMessage = null;
        $this->lastRestoreResult = null;

        try {
            $result = $backupService->createBackup('backup');
            $this->lastBackupResult = $result;
            $this->dispatch('toast', message: "Backup berhasil dibuat: {$result['filename']}", type: 'success');
        } catch (Throwable $e) {
            $this->errorMessage = 'Gagal membuat backup: '.$e->getMessage();
            $this->dispatch('toast', message: $this->errorMessage, type: 'error');
        }
    }

    public function updatedBackupUpload(BackupService $backupService): void
    {
        $this->errorMessage = null;
        $this->lastRestoreResult = null;
        $this->cleanupStagedZip();
        $this->restorePreview = null;

        if (! $this->backupUpload) {
            return;
        }

        $this->validate([
            'backupUpload' => ['required', 'file', 'mimes:zip', 'max:524288'],
        ], [
            'backupUpload.mimes' => 'File backup harus berformat .zip.',
            'backupUpload.max' => 'Ukuran file backup maksimal 512 MB.',
        ]);

        try {
            $stagedDir = $backupService->tempDirectory();
            $stagedPath = $stagedDir.DIRECTORY_SEPARATOR.'upload-'.Str::uuid().'.zip';
            if (! @copy($this->backupUpload->getRealPath(), $stagedPath)) {
                throw new \DomainException('Gagal menyalin file backup yang diunggah ke direktori sementara.');
            }

            $inspection = $backupService->inspectBackup($stagedPath);

            $this->stagedZipPath = $stagedPath;
            $this->stagedOriginalName = $this->backupUpload->getClientOriginalName();
            $this->restorePreview = $inspection;

            $this->dispatch('toast', message: 'File backup valid. Periksa pratinjau sebelum konfirmasi restore.', type: 'info');
        } catch (Throwable $e) {
            $this->cleanupStagedZip();
            $this->errorMessage = 'Validasi backup gagal: '.$e->getMessage();
            $this->dispatch('toast', message: $this->errorMessage, type: 'error');
        } finally {
            $this->backupUpload = null;
        }
    }

    public function previewSavedBackup(string $filename, BackupService $backupService): void
    {
        $this->errorMessage = null;
        $this->lastRestoreResult = null;
        $this->cleanupStagedZip();
        $this->restorePreview = null;

        try {
            $path = $backupService->resolveBackupPath($filename);
            $inspection = $backupService->inspectBackup($path);

            $this->stagedZipPath = $path;
            $this->stagedOriginalName = $filename;
            $this->restorePreview = $inspection;
        } catch (Throwable $e) {
            $this->errorMessage = 'Gagal memeriksa arsip backup: '.$e->getMessage();
            $this->dispatch('toast', message: $this->errorMessage, type: 'error');
        }
    }

    public function cancelRestorePreview(): void
    {
        $this->cleanupStagedZip();
        $this->restorePreview = null;
        $this->errorMessage = null;
    }

    public function confirmRestore(BackupService $backupService, InstitutionContext $context): void
    {
        if ($this->stagedZipPath === null || $this->restorePreview === null || ! is_file($this->stagedZipPath)) {
            $this->dispatch('toast', message: 'Belum ada arsip backup valid yang dipilih untuk direstore.', type: 'warning');

            return;
        }

        $this->errorMessage = null;

        try {
            $result = $backupService->restoreBackup($this->stagedZipPath);
            $this->lastRestoreResult = $result;

            $firstInstitution = Institution::query()->orderBy('id')->first();
            if ($firstInstitution !== null) {
                $context->setActive($firstInstitution);
            } else {
                $context->clear();
            }

            $this->cleanupStagedZip();
            $this->restorePreview = null;

            $this->dispatch('institutions-updated');
            $this->dispatch('institution-switched', institutionId: $firstInstitution?->id);
            $this->dispatch('toast', message: 'Restore data & file aplikasi selesai dan terverifikasi.', type: 'success');
        } catch (Throwable $e) {
            $this->errorMessage = 'Proses restore gagal (data aktif tidak diubah): '.$e->getMessage();
            $this->dispatch('toast', message: $this->errorMessage, type: 'error');
        }
    }

    public function deleteBackup(string $filename, BackupService $backupService): void
    {
        try {
            $backupService->deleteBackup($filename);
            $this->dispatch('toast', message: "Arsip backup {$filename} berhasil dihapus.", type: 'info');
        } catch (Throwable $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        }
    }

    private function cleanupStagedZip(): void
    {
        if ($this->stagedZipPath !== null) {
            $tmpRoot = realpath(storage_path('app/private/backups-tmp'));
            $realTarget = realpath($this->stagedZipPath);

            // Hanya hapus jika file berada di backups-tmp (bukan file backup tersimpan di backups/)
            if ($tmpRoot !== false && $realTarget !== false && str_starts_with($realTarget, $tmpRoot.DIRECTORY_SEPARATOR)) {
                @unlink($realTarget);
            }
        }

        $this->stagedZipPath = null;
        $this->stagedOriginalName = null;
    }

    public function render(BackupService $backupService): View
    {
        $backups = $backupService->listBackups();

        return view('livewire.backup.index', [
            'backups' => $backups,
        ])->layoutData([
            'title' => 'Backup & Restore',
            'subtitle' => 'Cadangkan seluruh database SQLite, aset lembaga, foto transaksi, template, dan dokumen PDF ke satu arsip ZIP konsisten.',
            'breadcrumbs' => [
                ['label' => 'Backup & Restore'],
            ],
        ]);
    }
}
