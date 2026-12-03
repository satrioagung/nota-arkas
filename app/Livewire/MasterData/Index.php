<?php

namespace App\Livewire\MasterData;

use App\Models\DocumentTemplate;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Services\InstitutionAssetService;
use App\Services\InstitutionContext;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Master Data')]
class Index extends Component
{
    use WithFileUploads;
    use WithPagination;

    public ?int $activeInstitutionId = null;

    public string $filterTipe = ''; // '' | 'toko' | 'perorangan'

    public string $search = '';

    // Form Modal
    public bool $showFormModal = false;

    public ?int $editingId = null;

    public string $tipe = Penyedia::TIPE_TOKO;

    public string $nama = '';

    public string $deskripsi = '';

    public string $owner = '';

    public string $nip_nuptk = '';

    public string $hp = '';

    public string $address = '';

    public string $npwp = '';

    public string $rekening_bank = '';

    public string $kop = '';

    public mixed $stempel_upload = null;

    public ?string $existing_stempel_path = null;

    public bool $remove_stempel = false;

    public string $nota_template_id = '';

    // Delete Confirmation Modal
    public bool $showDeleteModal = false;

    public ?int $deletingId = null;

    public string $deletingName = '';

    public int $deletingTxCount = 0;

    // Related Transactions Modal
    public bool $showTransactionsModal = false;

    public string $relatedEntityName = '';

    public ?int $relatedEntityId = null;

    public function mount(InstitutionContext $context): void
    {
        $this->activeInstitutionId = $context->id();
    }

    #[On('institution-switched')]
    #[On('institutions-updated')]
    public function syncInstitution(InstitutionContext $context): void
    {
        $this->activeInstitutionId = $context->id();
        $this->resetPage();
    }

    public function paginationView(): string
    {
        return 'vendor.livewire.tailwind-no-scroll';
    }

    public function setFilterTipe(string $tipe): void
    {
        if (in_array($tipe, ['', Penyedia::TIPE_TOKO, Penyedia::TIPE_PERORANGAN], true)) {
            $this->filterTipe = $tipe;
            $this->resetPage();
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openCreateModal(string $defaultTipe = Penyedia::TIPE_TOKO): void
    {
        $this->resetForm();
        $this->tipe = in_array($defaultTipe, [Penyedia::TIPE_TOKO, Penyedia::TIPE_PERORANGAN], true)
            ? $defaultTipe
            : Penyedia::TIPE_TOKO;
        $this->showFormModal = true;
    }

    public function openEditModal(int $id): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $record = Penyedia::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->findOrFail($id);

        $this->resetValidation();
        $this->editingId = $record->id;
        $this->tipe = $record->tipe;
        $this->nama = $record->nama;
        $this->deskripsi = (string) ($record->deskripsi ?? '');
        $this->owner = (string) ($record->owner ?? '');
        $this->nip_nuptk = (string) ($record->nip_nuptk ?? '');
        $this->hp = (string) ($record->hp ?? '');
        $this->address = (string) ($record->address ?? '');
        $this->npwp = (string) ($record->npwp ?? '');
        $this->rekening_bank = (string) ($record->rekening_bank ?? '');
        $this->kop = (string) ($record->kop ?? '');
        $this->stempel_upload = null;
        $this->existing_stempel_path = $record->stempel;
        $this->remove_stempel = false;
        $this->nota_template_id = $record->nota_template_id ? (string) $record->nota_template_id : '';

        $this->showFormModal = true;
    }

    public function markRemoveStamp(): void
    {
        $this->remove_stempel = true;
        $this->stempel_upload = null;
    }

    public function save(InstitutionAssetService $assetService): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $validated = $this->validate([
            'tipe' => ['required', Rule::in([Penyedia::TIPE_TOKO, Penyedia::TIPE_PERORANGAN])],
            'nama' => ['required', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string', 'max:255'],
            'owner' => ['nullable', 'string', 'max:120'],
            'nip_nuptk' => ['nullable', 'string', 'max:40'],
            'hp' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:2000'],
            'npwp' => ['nullable', 'string', 'max:30'],
            'rekening_bank' => ['nullable', 'string', 'max:100'],
            'kop' => ['nullable', 'string', 'max:2000'],
            'nota_template_id' => [
                'nullable',
                'integer',
                Rule::exists('document_templates', 'id')
                    ->where('institution_id', $this->activeInstitutionId)
                    ->where('document_type', DocumentTemplate::TYPE_NOTA),
            ],
            'stempel_upload' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ], [
            'nama.required' => 'Nama penyedia wajib diisi.',
        ]);

        unset($validated['stempel_upload']);

        $payload = collect($validated)
            ->map(fn ($v) => is_string($v) && trim($v) === '' ? null : (is_string($v) ? trim($v) : $v))
            ->all();

        $payload['nota_template_id'] = ! empty($payload['nota_template_id']) ? (int) $payload['nota_template_id'] : null;

        if ($payload['tipe'] === Penyedia::TIPE_PERORANGAN) {
            $payload['owner'] = null;
            $payload['kop'] = null;
            $payload['stempel'] = null;
            $payload['nota_template_id'] = null;
        } else {
            $payload['nip_nuptk'] = null;
            $payload['rekening_bank'] = null;
        }

        if ($this->editingId !== null) {
            $penyedia = Penyedia::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->findOrFail($this->editingId);
            $penyedia->update($payload);
            $msg = 'Data penyedia berhasil diperbarui.';
        } else {
            $penyedia = Penyedia::query()->create([
                ...$payload,
                'institution_id' => $this->activeInstitutionId,
            ]);
            $msg = 'Penyedia baru berhasil ditambahkan.';
        }

        if ($payload['tipe'] === Penyedia::TIPE_TOKO) {
            if ($this->remove_stempel && $penyedia->stempel) {
                $assetService->deleteLocalFile($penyedia->stempel);
                $penyedia->update(['stempel' => null]);
            } elseif ($this->stempel_upload !== null) {
                if ($penyedia->stempel) {
                    $assetService->deleteLocalFile($penyedia->stempel);
                }
                $stampPath = $assetService->storePenyediaStamp($penyedia, $this->stempel_upload);
                $penyedia->update(['stempel' => $stampPath]);
            }
        } elseif ($this->existing_stempel_path) {
            $assetService->deleteLocalFile($this->existing_stempel_path);
        }

        $this->showFormModal = false;
        $this->resetForm();
        $this->dispatch('toast', message: $msg, type: 'success');
    }

    public function toggleTipe(int $id): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $penyedia = Penyedia::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->findOrFail($id);

        $newTipe = $penyedia->isPerorangan() ? Penyedia::TIPE_TOKO : Penyedia::TIPE_PERORANGAN;
        $penyedia->update(['tipe' => $newTipe]);

        $label = $newTipe === Penyedia::TIPE_PERORANGAN ? 'Perorangan (Honor)' : 'Toko';
        $this->dispatch('toast', message: "Tipe {$penyedia->nama} diubah ke {$label}.", type: 'success');
    }

    public function confirmDelete(int $id): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $model = Penyedia::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->withCount('transactions')
            ->findOrFail($id);

        $this->deletingId = $model->id;
        $this->deletingName = $model->nama;
        $this->deletingTxCount = (int) $model->transactions_count;
        $this->showDeleteModal = true;
    }

    public function delete(): void
    {
        if ($this->deletingId === null || $this->activeInstitutionId === null) {
            return;
        }

        $model = Penyedia::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->withCount('transactions')
            ->findOrFail($this->deletingId);

        if ($model->transactions_count > 0) {
            $this->dispatch('toast', message: "Tidak dapat menghapus karena masih terhubung ke {$model->transactions_count} transaksi.", type: 'error');

            return;
        }

        $model->delete();
        $this->showDeleteModal = false;
        $this->deletingId = null;

        $this->dispatch('toast', message: 'Master penyedia berhasil dihapus.', type: 'success');
    }

    public function showRelatedTransactions(int $id): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $model = Penyedia::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->findOrFail($id);

        $this->relatedEntityId = $model->id;
        $this->relatedEntityName = $model->nama;
        $this->showTransactionsModal = true;
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->tipe = Penyedia::TIPE_TOKO;
        $this->nama = '';
        $this->deskripsi = '';
        $this->owner = '';
        $this->nip_nuptk = '';
        $this->hp = '';
        $this->address = '';
        $this->npwp = '';
        $this->rekening_bank = '';
        $this->kop = '';
        $this->stempel_upload = null;
        $this->existing_stempel_path = null;
        $this->remove_stempel = false;
        $this->nota_template_id = '';
    }

    public function render(): View
    {
        $records = $this->activeInstitutionId === null
            ? Penyedia::query()->whereRaw('1 = 0')->paginate(10)
            : Penyedia::query()
                ->with('notaTemplate')
                ->where('institution_id', $this->activeInstitutionId)
                ->withCount('transactions')
                ->when($this->filterTipe !== '', fn ($q) => $q->where('tipe', $this->filterTipe))
                ->when($this->search !== '', function ($q): void {
                    $term = '%'.trim($this->search).'%';
                    $q->where(function ($sub) use ($term): void {
                        $sub->where('nama', 'like', $term)
                            ->orWhere('deskripsi', 'like', $term)
                            ->orWhere('owner', 'like', $term)
                            ->orWhere('nip_nuptk', 'like', $term)
                            ->orWhere('npwp', 'like', $term);
                    });
                })
                ->orderBy('tipe')
                ->orderBy('nama')
                ->paginate(10);

        $relatedTransactions = collect();
        if ($this->showTransactionsModal && $this->relatedEntityId !== null && $this->activeInstitutionId !== null) {
            $relatedTransactions = Transaction::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->where('penyedia_id', $this->relatedEntityId)
                ->orderBy('receipt_prefix')
                ->orderBy('receipt_num')
                ->limit(25)
                ->get();
        }

        $notaTemplates = $this->activeInstitutionId === null
            ? []
            : DocumentTemplate::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->where('document_type', DocumentTemplate::TYPE_NOTA)
                ->orderByDesc('is_default')
                ->orderBy('template_name')
                ->get()
                ->mapWithKeys(fn (DocumentTemplate $tpl) => [(string) $tpl->id => $tpl->template_name])
                ->all();

        return view('livewire.master-data.index', [
            'records' => $records,
            'relatedTransactions' => $relatedTransactions,
            'notaTemplates' => $notaTemplates,
        ])->layoutData([
            'title' => 'Master Data Penyedia',
            'subtitle' => 'Pengelolaan terpadu Master Penyedia (Toko & Perorangan penerima honor) per lembaga.',
            'breadcrumbs' => [
                ['label' => 'Master Data'],
            ],
        ]);
    }
}
