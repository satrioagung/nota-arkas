<?php

namespace App\Livewire\Institutions;

use App\Models\Institution;
use App\Services\InstitutionContext;
use App\Services\InstitutionService;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Lembaga')]
class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $filterLevel = '';

    #[Url(as: 'tab')]
    public string $tab = 'profil';

    public ?int $activeInstitutionId = null;

    // Form Tambah / Edit Lembaga
    public bool $showFormModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $npsn = '';

    public string $education_level = '';

    public string $institution_category = '';

    public string $leader_title = 'Kepala Sekolah';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    public string $principal_name = '';

    public string $principal_nip = '';

    public string $treasurer_name = '';

    public string $treasurer_nip = '';

    // Form Pengaturan Dokumen Lembaga
    public bool $showSettingModal = false;

    public ?int $settingInstitutionId = null;

    public string $settingInstitutionName = '';

    public string $paper_size = 'A4';

    public string $paper_orientation = 'portrait';

    public string $city = '';

    public bool $show_nip = true;

    public bool $show_stamp = false;

    public string $footer_text = '';

    // Modal Hapus Lembaga
    public bool $showDeleteModal = false;

    public ?int $deletingId = null;

    public string $deletingName = '';

    public bool $deletingHasProtectedData = false;

    public int $deletingProtectedTxCount = 0;

    public int $deletingProtectedBatchCount = 0;

    // Publikasi Transparansi Publik
    public bool $isPublicEnabled = false;

    public string $publicSlug = '';

    public function mount(InstitutionContext $context): void
    {
        $this->activeInstitutionId = $context->id();
        if (! in_array($this->tab, ['profil', 'arkas'], true)) {
            $this->tab = 'profil';
        }
        $this->loadPublicSettings();
    }

    public function switchTab(string $tab): void
    {
        $this->tab = in_array($tab, ['profil', 'arkas'], true) ? $tab : 'profil';
    }

    #[On('institution-switched')]
    public function syncActiveInstitution(InstitutionContext $context): void
    {
        $this->activeInstitutionId = $context->id();
        $this->loadPublicSettings();
    }

    private function loadPublicSettings(): void
    {
        $inst = $this->activeInstitutionId ? Institution::query()->find($this->activeInstitutionId) : null;
        if ($inst === null) {
            $this->isPublicEnabled = false;
            $this->publicSlug = '';

            return;
        }

        $this->isPublicEnabled = (bool) $inst->is_public_enabled;
        $this->publicSlug = (string) ($inst->public_slug ?: $inst->suggestedPublicSlug());
    }

    public function savePublicSettings(InstitutionContext $context): void
    {
        $active = $context->active();
        if ($active === null) {
            return;
        }

        $restrictedId = $context->restrictedInstitutionId();
        abort_if($restrictedId !== null && $active->id !== $restrictedId, 403);

        $normalized = Str::slug(trim($this->publicSlug));
        if ($normalized === '') {
            $normalized = $active->suggestedPublicSlug();
        }
        $this->publicSlug = $normalized;

        $this->validate([
            'publicSlug' => [
                'required',
                'string',
                'min:3',
                'max:100',
                'regex:/^[a-z0-9-]+$/',
                Rule::notIn(Institution::RESERVED_PUBLIC_SLUGS),
                Rule::unique('institutions', 'public_slug')->ignore($active->id),
            ],
        ], [
            'publicSlug.required' => 'Slug URL publikasi wajib diisi.',
            'publicSlug.min' => 'Slug URL minimal 3 karakter.',
            'publicSlug.regex' => 'Slug URL hanya boleh berisi huruf kecil, angka, dan tanda hubung (-).',
            'publicSlug.not_in' => 'Slug tersebut menggunakan nama route sistem. Gunakan nama lain.',
            'publicSlug.unique' => 'Slug URL sudah digunakan oleh lembaga lain.',
        ]);

        $active->update([
            'is_public_enabled' => $this->isPublicEnabled,
            'public_slug' => $this->publicSlug,
        ]);

        $statusLabel = $this->isPublicEnabled
            ? "Halaman publikasi diaktifkan pada /{$this->publicSlug}."
            : 'Halaman publikasi dinonaktifkan.';

        $this->dispatch('toast', message: $statusLabel, type: 'success');
    }

    public function togglePublicPublication(InstitutionContext $context): void
    {
        $this->isPublicEnabled = ! $this->isPublicEnabled;
        $this->savePublicSettings($context);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterLevel(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->filterLevel = '';
        $this->resetPage();
    }

    public function openCreateModal(InstitutionContext $context): void
    {
        if ($context->restrictedInstitutionId() !== null) {
            $this->dispatch('toast', message: 'Akun Anda hanya dapat mengelola lembaga terdaftar milik Anda.', type: 'warning');

            return;
        }

        $this->resetForm();
        $this->showFormModal = true;
    }

    public function openEditModal(int $id, InstitutionContext $context): void
    {
        $restrictedId = $context->restrictedInstitutionId();
        abort_if($restrictedId !== null && $id !== $restrictedId, 403);

        $institution = Institution::query()->findOrFail($id);

        $this->resetValidation();
        $this->editingId = $institution->id;
        $this->name = (string) $institution->name;
        $this->npsn = (string) ($institution->npsn ?? '');
        $this->education_level = (string) ($institution->education_level ?? '');
        $this->institution_category = (string) ($institution->institution_category ?? 'Sekolah');
        $this->leader_title = $institution->resolvedLeaderTitle();
        $this->phone = (string) ($institution->phone ?? '');
        $this->email = (string) ($institution->email ?? '');
        $this->address = (string) ($institution->address ?? '');
        $this->principal_name = (string) ($institution->principal_name ?? '');
        $this->principal_nip = (string) ($institution->principal_nip ?? '');
        $this->treasurer_name = (string) ($institution->treasurer_name ?? '');
        $this->treasurer_nip = (string) ($institution->treasurer_nip ?? '');

        $this->showFormModal = true;
    }

    public function save(InstitutionService $service, InstitutionContext $context): void
    {
        $restrictedId = $context->restrictedInstitutionId();
        if ($restrictedId !== null && ($this->editingId === null || $this->editingId !== $restrictedId)) {
            abort(403);
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'npsn' => [
                'nullable',
                'string',
                'max:20',
                Rule::unique('institutions', 'npsn')->ignore($this->editingId),
            ],
            'education_level' => ['nullable', 'string', 'max:50'],
            'institution_category' => ['nullable', 'string', 'max:80'],
            'leader_title' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:1000'],
            'principal_name' => ['nullable', 'string', 'max:120'],
            'principal_nip' => ['nullable', 'string', 'max:40'],
            'treasurer_name' => ['nullable', 'string', 'max:120'],
            'treasurer_nip' => ['nullable', 'string', 'max:40'],
        ], [
            'name.required' => 'Nama lembaga wajib diisi.',
            'npsn.unique' => 'NPSN sudah terdaftar pada lembaga lain.',
            'email.email' => 'Format email tidak valid.',
        ]);

        $payload = collect($validated)
            ->map(fn ($value) => is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value))
            ->all();

        if ($this->editingId !== null) {
            $institution = Institution::query()->findOrFail($this->editingId);
            $service->update($institution, $payload);
            $message = 'Data lembaga berhasil diperbarui.';
        } else {
            $institution = $service->create($payload);
            $message = 'Lembaga baru berhasil ditambahkan.';
        }

        $this->activeInstitutionId = $context->id();
        $this->showFormModal = false;
        $this->resetForm();

        $this->dispatch('institutions-updated');
        $this->dispatch('toast', message: $message, type: 'success');
    }

    public function openSettingModal(int $id, InstitutionContext $context): void
    {
        $restrictedId = $context->restrictedInstitutionId();
        abort_if($restrictedId !== null && $id !== $restrictedId, 403);

        $institution = Institution::query()->with('setting')->findOrFail($id);
        $setting = $institution->setting;
        $docSettings = $setting?->document_settings ?? [];

        $this->resetValidation();
        $this->settingInstitutionId = $institution->id;
        $this->settingInstitutionName = $institution->name;
        $this->paper_size = $setting?->paper_size ?? 'A4';
        $this->paper_orientation = $setting?->paper_orientation ?? 'portrait';
        $this->city = (string) ($docSettings['city'] ?? '');
        $this->show_nip = (bool) ($docSettings['show_nip'] ?? true);
        $this->show_stamp = (bool) ($docSettings['show_stamp'] ?? false);
        $this->footer_text = (string) ($docSettings['footer_text'] ?? '');

        $this->showSettingModal = true;
    }

    public function saveSettings(InstitutionService $service, InstitutionContext $context): void
    {
        if ($this->settingInstitutionId === null) {
            return;
        }

        $restrictedId = $context->restrictedInstitutionId();
        abort_if($restrictedId !== null && $this->settingInstitutionId !== $restrictedId, 403);

        $validated = $this->validate([
            'paper_size' => ['required', Rule::in(['A4', 'F4', 'Letter'])],
            'paper_orientation' => ['required', Rule::in(['portrait', 'landscape'])],
            'city' => ['nullable', 'string', 'max:100'],
            'show_nip' => ['boolean'],
            'show_stamp' => ['boolean'],
            'footer_text' => ['nullable', 'string', 'max:255'],
        ]);

        $institution = Institution::query()->findOrFail($this->settingInstitutionId);

        $service->updateSettings($institution, [
            'paper_size' => $validated['paper_size'],
            'paper_orientation' => $validated['paper_orientation'],
            'document_settings' => [
                'city' => trim((string) ($validated['city'] ?? '')) ?: null,
                'show_nip' => (bool) $validated['show_nip'],
                'show_stamp' => (bool) $validated['show_stamp'],
                'footer_text' => trim((string) ($validated['footer_text'] ?? '')) ?: null,
            ],
        ]);

        $this->showSettingModal = false;
        $this->dispatch('toast', message: 'Pengaturan dokumen lembaga berhasil disimpan.', type: 'success');
    }

    public function activate(int $id, InstitutionContext $context): void
    {
        try {
            $institution = $context->setActive($id);
            $this->activeInstitutionId = $institution->id;

            $this->dispatch('institution-switched', institutionId: $institution->id);
            $this->dispatch('toast', message: 'Lembaga aktif diubah ke '.$institution->name, type: 'success');
        } catch (DomainException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function confirmDelete(int $id, InstitutionContext $context): void
    {
        abort_if($context->restrictedInstitutionId() !== null, 403);

        $institution = Institution::query()
            ->withCount(['transactions', 'importBatches'])
            ->findOrFail($id);

        $this->deletingId = $institution->id;
        $this->deletingName = $institution->name;
        $this->deletingProtectedTxCount = (int) $institution->transactions_count;
        $this->deletingProtectedBatchCount = (int) $institution->import_batches_count;
        $this->deletingHasProtectedData = $this->deletingProtectedTxCount > 0 || $this->deletingProtectedBatchCount > 0;

        $this->showDeleteModal = true;
    }

    public function delete(InstitutionService $service, InstitutionContext $context): void
    {
        abort_if($context->restrictedInstitutionId() !== null, 403);

        if ($this->deletingId === null) {
            return;
        }

        $institution = Institution::query()->findOrFail($this->deletingId);

        try {
            $service->delete($institution);
            $this->activeInstitutionId = $context->id();
            $this->showDeleteModal = false;
            $this->deletingId = null;

            $this->dispatch('institutions-updated');
            $this->dispatch('toast', message: 'Lembaga berhasil dihapus.', type: 'success');
        } catch (DomainException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function resetForm(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->name = '';
        $this->npsn = '';
        $this->education_level = '';
        $this->phone = '';
        $this->email = '';
        $this->address = '';
        $this->principal_name = '';
        $this->principal_nip = '';
        $this->treasurer_name = '';
        $this->treasurer_nip = '';
    }

    public function render(InstitutionContext $context): View
    {
        $restrictedId = $context->restrictedInstitutionId();

        $institutions = Institution::query()
            ->with('setting')
            ->withCount(['transactions', 'importBatches', 'penyedia'])
            ->when($restrictedId !== null, fn ($query) => $query->where('id', $restrictedId))
            ->when($this->search !== '', function ($query): void {
                $term = '%'.trim($this->search).'%';
                $query->where(function ($sub) use ($term): void {
                    $sub->where('name', 'like', $term)
                        ->orWhere('npsn', 'like', $term);
                });
            })
            ->when($this->filterLevel !== '', function ($query): void {
                $query->where('education_level', $this->filterLevel);
            })
            ->orderBy('name')
            ->paginate(10);

        $activeInstitution = $this->activeInstitutionId
            ? Institution::query()->find($this->activeInstitutionId)
            : null;

        return view('livewire.institutions.index', [
            'institutions' => $institutions,
            'activeInstitution' => $activeInstitution,
            'canManageMultipleInstitutions' => $restrictedId === null,
            'educationLevels' => [
                'PAUD' => 'PAUD / TK',
                'SD' => 'SD / MI',
                'SMP' => 'SMP / MTs',
                'SMA' => 'SMA / MA',
                'SMK' => 'SMK',
                'PKBM' => 'PKBM / Kesetaraan',
            ],
        ])->layoutData([
            'title' => 'Lembaga',
            'subtitle' => $restrictedId !== null
                ? 'Kelola profil, penanggung jawab, dan konfigurasi dokumen lembaga Anda.'
                : 'Kelola daftar sekolah/lembaga, penanggung jawab, dan konfigurasi dokumen per lembaga.',
            'breadcrumbs' => [
                ['label' => 'Lembaga'],
            ],
            'headerActions' => null,
        ]);
    }
}
