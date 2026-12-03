<?php

namespace App\Livewire\Auth;

use App\Services\Arkas\ArkasAuthService;
use App\Services\Arkas\ArkasImportService;
use App\Services\Arkas\ArkasSourceReader;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Layout('components.layouts.guest')]
#[Title('Registrasi Lembaga via ARKAS')]
class Register extends Component
{
    use WithFileUploads;

    public mixed $databaseFile = null;

    public ?string $stagedPath = null;

    public ?string $originalFilename = null;

    public bool $wasDecrypted = false;

    public string $selectedYear = '';

    /** @var array<string, mixed>|null */
    public ?array $preview = null;

    /** @var list<array<string, mixed>> */
    public array $arkasUsers = [];

    public bool $alreadyRegistered = false;

    public bool $claimingExistingInstitution = false;

    public ?string $registeredReason = null;

    /** @var list<string> */
    public array $existingEmails = [];

    public ?string $errorMessage = null;

    public function mount(ArkasImportService $importService): void
    {
        $importService->cleanupStaleTempFiles();
    }

    public function updatedDatabaseFile(
        ArkasImportService $importService,
        ArkasSourceReader $reader,
        ArkasAuthService $authService,
    ): void {
        $this->errorMessage = null;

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

            $this->loadStagedRegistration($staged['path'], $originalName, $reader, $authService, $staged['decrypted']);
        } catch (Throwable $e) {
            $this->cleanupStaged($importService);
            $this->resetRegistrationState();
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
        ArkasAuthService $authService,
        bool $decrypted = false,
    ): void {
        $this->errorMessage = null;

        if (! Str::isUuid($token)) {
            $this->errorMessage = 'Token file sementara tidak valid.';

            return;
        }

        $candidatePath = $importService->tempDirectory().DIRECTORY_SEPARATOR.$token.'.sqlite';

        try {
            $this->cleanupStaged($importService);
            $this->loadStagedRegistration($candidatePath, basename($originalName), $reader, $authService, $decrypted);
        } catch (Throwable $e) {
            $importService->cleanupTempFile($candidatePath);
            $this->cleanupStaged($importService);
            $this->resetRegistrationState();
            $this->errorMessage = $e->getMessage();
            $this->dispatch('toast', message: $this->errorMessage, type: 'error');
        }
    }

    public function updatedSelectedYear(ArkasAuthService $authService): void
    {
        $this->refreshInspection($authService);
    }

    public function cancelPreview(ArkasImportService $importService): void
    {
        $this->cleanupStaged($importService);
        $this->resetRegistrationState();
        $this->errorMessage = null;
    }

    public function confirmRegister(
        ArkasImportService $importService,
        ArkasAuthService $authService,
    ): void {
        if ($this->stagedPath === null || $this->originalFilename === null || $this->preview === null) {
            $this->dispatch('toast', message: 'Silakan unggah file database ARKAS terlebih dahulu.', type: 'warning');

            return;
        }

        if ($this->alreadyRegistered) {
            $this->dispatch('toast', message: (string) ($this->registeredReason ?: 'Sekolah atau akun sudah terdaftar.'), type: 'warning');

            return;
        }

        $this->errorMessage = null;

        try {
            $year = $this->selectedYear === 'all' || $this->selectedYear === '' ? null : (int) $this->selectedYear;
            $result = $authService->registerFromArkas($this->stagedPath, $this->originalFilename, $year);

            $institution = $result['institution'];
            $batch = $result['batch'];
            $primaryUser = $result['primary_user'];

            $this->cleanupStaged($importService);
            $this->resetRegistrationState();

            session()->flash('registered_email', $primaryUser->email);
            session()->flash(
                'registered_message',
                "Registrasi berhasil! {$institution->name} dan {$batch->imported_records} transaksi ARKAS telah disiapkan. Silakan masuk menggunakan akun {$primaryUser->email} dan password ARKAS Anda."
            );

            $this->redirect(route('login'), navigate: false);
        } catch (Throwable $e) {
            $this->errorMessage = $e->getMessage();
            $this->dispatch('toast', message: $this->errorMessage, type: 'error');
        }
    }

    private function loadStagedRegistration(
        string $path,
        string $originalName,
        ArkasSourceReader $reader,
        ArkasAuthService $authService,
        bool $decrypted = false,
    ): void {
        $metadata = $reader->inspectMetadata($path);
        $this->stagedPath = $path;
        $this->originalFilename = $originalName;
        $this->wasDecrypted = $decrypted || ($metadata['was_decrypted'] ?? false);
        $this->selectedYear = $metadata['recommended_year'] !== null
            ? (string) $metadata['recommended_year']
            : 'all';

        $this->refreshInspection($authService);
    }

    private function refreshInspection(ArkasAuthService $authService): void
    {
        if ($this->stagedPath === null || ! is_file($this->stagedPath)) {
            return;
        }

        $year = $this->selectedYear === 'all' || $this->selectedYear === '' ? null : (int) $this->selectedYear;

        $inspection = $authService->inspectForRegistration($this->stagedPath, $year);
        $this->preview = $inspection['preview'];
        $this->arkasUsers = $inspection['users'];
        $this->alreadyRegistered = (bool) $inspection['already_registered'];
        $this->claimingExistingInstitution = (bool) ($inspection['claiming_existing_institution'] ?? false);
        $this->registeredReason = $inspection['registered_reason'];
        $this->existingEmails = $inspection['existing_emails'] ?? [];
    }

    private function resetRegistrationState(): void
    {
        $this->preview = null;
        $this->arkasUsers = [];
        $this->alreadyRegistered = false;
        $this->claimingExistingInstitution = false;
        $this->registeredReason = null;
        $this->existingEmails = [];
        $this->selectedYear = '';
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

    public function render(): View
    {
        return view('livewire.auth.register')->layoutData([
            'title' => 'Registrasi via ARKAS',
        ]);
    }
}
