<?php

namespace App\Livewire\Auth;

use App\Models\ArkasBudget;
use App\Models\User;
use App\Services\Arkas\ArkasAuthService;
use App\Services\Arkas\ArkasImportService;
use App\Services\Arkas\ArkasSourceReader;
use App\Services\InstitutionService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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

    public string $registrationMode = 'arkas'; // 'arkas' | 'manual'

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

    // Mode Registrasi Tanpa ARKAS (Non-Sekolah / DAK / Bantuan Lain)
    public string $manualName = '';

    public string $manualCategory = 'Panitia Pembangunan / Revitalisasi';

    public string $manualLeaderTitle = 'Ketua Panitia';

    public string $manualNpsn = '';

    public string $manualAddress = '';

    public string $manualPrincipalName = '';

    public string $manualPrincipalNip = '';

    public string $manualTreasurerName = '';

    public string $manualTreasurerNip = '';

    public string $manualSumberDana = 'Bantuan DAK / Revitalisasi';

    public int $manualTahun = 2026;

    public string $manualPagu = '0';

    public string $manualUserName = '';

    public string $manualEmail = '';

    public string $manualPassword = '';

    public string $manualPasswordConfirmation = '';

    public function mount(ArkasImportService $importService): void
    {
        $importService->cleanupStaleTempFiles();
        $this->manualTahun = (int) now()->year;
    }

    public function setMode(string $mode): void
    {
        $this->registrationMode = in_array($mode, ['arkas', 'manual'], true) ? $mode : 'arkas';
        $this->resetValidation();
        $this->errorMessage = null;
    }

    public function registerManual(InstitutionService $institutionService): void
    {
        $this->errorMessage = null;
        $this->manualEmail = mb_strtolower(trim($this->manualEmail));

        $validated = $this->validate([
            'manualName' => ['required', 'string', 'max:255'],
            'manualCategory' => ['nullable', 'string', 'max:80'],
            'manualLeaderTitle' => ['required', 'string', 'max:80'],
            'manualNpsn' => ['nullable', 'string', 'max:20', Rule::unique('institutions', 'npsn')],
            'manualAddress' => ['nullable', 'string', 'max:1000'],
            'manualPrincipalName' => ['required', 'string', 'max:120'],
            'manualPrincipalNip' => ['nullable', 'string', 'max:40'],
            'manualTreasurerName' => ['required', 'string', 'max:120'],
            'manualTreasurerNip' => ['nullable', 'string', 'max:40'],
            'manualSumberDana' => ['required', 'string', 'max:150'],
            'manualTahun' => ['required', 'integer', 'min:2020', 'max:2099'],
            'manualPagu' => ['nullable', 'numeric', 'min:0'],
            'manualUserName' => ['required', 'string', 'max:120'],
            'manualEmail' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'manualPassword' => ['required', 'string', 'min:6', 'same:manualPasswordConfirmation'],
        ], [
            'manualName.required' => 'Nama lembaga / panitia wajib diisi.',
            'manualLeaderTitle.required' => 'Sebutan jabatan pimpinan wajib diisi.',
            'manualNpsn.unique' => 'NPSN / kode identitas sudah terdaftar.',
            'manualPrincipalName.required' => 'Nama pimpinan / ketua wajib diisi.',
            'manualTreasurerName.required' => 'Nama bendahara wajib diisi.',
            'manualSumberDana.required' => 'Nama sumber dana / program wajib diisi.',
            'manualUserName.required' => 'Nama operator login wajib diisi.',
            'manualEmail.required' => 'Email login wajib diisi.',
            'manualEmail.email' => 'Format email login tidak valid.',
            'manualEmail.unique' => 'Email tersebut sudah terdaftar.',
            'manualPassword.required' => 'Password wajib diisi.',
            'manualPassword.min' => 'Password minimal 6 karakter.',
            'manualPassword.same' => 'Konfirmasi password tidak cocok.',
        ]);

        try {
            $result = DB::transaction(function () use ($institutionService, $validated): array {
                $institution = $institutionService->create([
                    'name' => trim($validated['manualName']),
                    'npsn' => ($validated['manualNpsn'] ?? '') !== '' ? trim((string) $validated['manualNpsn']) : null,
                    'address' => ($validated['manualAddress'] ?? '') !== '' ? trim((string) $validated['manualAddress']) : null,
                    'management_mode' => 'manual',
                    'institution_category' => ($validated['manualCategory'] ?? '') !== '' ? trim((string) $validated['manualCategory']) : 'Lainnya',
                    'leader_title' => trim($validated['manualLeaderTitle']),
                    'principal_name' => trim($validated['manualPrincipalName']),
                    'principal_nip' => ($validated['manualPrincipalNip'] ?? '') !== '' ? trim((string) $validated['manualPrincipalNip']) : null,
                    'treasurer_name' => trim($validated['manualTreasurerName']),
                    'treasurer_nip' => ($validated['manualTreasurerNip'] ?? '') !== '' ? trim((string) $validated['manualTreasurerNip']) : null,
                ]);

                $budget = ArkasBudget::query()->create([
                    'institution_id' => $institution->id,
                    'source_anggaran_id' => 'MANUAL-'.Str::uuid()->toString(),
                    'tahun_anggaran' => (int) $validated['manualTahun'],
                    'id_ref_sumber_dana' => 1,
                    'sumber_dana_kode' => 'MANUAL',
                    'sumber_dana_name' => trim($validated['manualSumberDana']),
                    'pagu_jumlah' => (float) ($validated['manualPagu'] ?? 0),
                    'is_approve' => true,
                    'is_aktif' => true,
                    'is_revisi' => 0,
                    'principal_name' => $institution->principal_name,
                    'principal_nip' => $institution->principal_nip,
                    'treasurer_name' => $institution->treasurer_name,
                    'treasurer_nip' => $institution->treasurer_nip,
                    'aktivasi_periods' => [],
                ]);

                $user = User::query()->create([
                    'institution_id' => $institution->id,
                    'arkas_pengguna_id' => null,
                    'name' => trim($validated['manualUserName']),
                    'email' => $validated['manualEmail'],
                    'arkas_password_md5' => null,
                    'password' => $validated['manualPassword'],
                    'email_verified_at' => now(),
                ]);

                return ['institution' => $institution, 'budget' => $budget, 'user' => $user];
            });

            session()->flash('registered_email', $result['user']->email);
            session()->flash(
                'registered_message',
                "Registrasi Non-ARKAS berhasil! Lembaga {$result['institution']->name} siap digunakan. Silakan masuk dengan email {$result['user']->email}."
            );

            $this->redirect(route('login'), navigate: false);
        } catch (Throwable $e) {
            $this->errorMessage = 'Registrasi gagal: '.$e->getMessage();
            $this->dispatch('toast', message: $this->errorMessage, type: 'error');
        }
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
