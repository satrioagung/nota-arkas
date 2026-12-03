<?php

namespace App\Livewire\Transactions;

use App\Models\DocumentGeneration;
use App\Models\ImportBatch;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Services\InstitutionContext;
use App\Services\TransactionDocumentService;
use App\Services\TransactionService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Transaksi')]
class Index extends Component
{
    use WithPagination;

    public ?int $activeInstitutionId = null;

    public string $search = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $filterYear = '';

    public string $filterPenyediaId = '';

    public string $filterTipe = '';

    public bool $onlyNeedsReview = false;

    public string $sortField = 'receipt_number';

    public string $sortDirection = 'asc';

    public string $perPage = '25';

    /** @var list<int> */
    public array $selectedIds = [];

    public bool $selectPage = false;

    // Modal Generate Dokumen (FR-4 & FR-5)
    public bool $showGenerateModal = false;

    public ?int $generateTxId = null;

    public string $generateDocNumber = '';

    public string $generateBranchLabel = '';

    public string $generateBranchType = 'nota';

    public string $generatePenyediaName = '';

    public ?int $generatedDocumentId = null;

    public function mount(InstitutionContext $context): void
    {
        $this->activeInstitutionId = $context->id();
    }

    public function paginationView(): string
    {
        return 'vendor.livewire.tailwind-no-scroll';
    }

    #[On('institution-switched')]
    #[On('institutions-updated')]
    public function syncInstitution(InstitutionContext $context): void
    {
        $this->activeInstitutionId = $context->id();
        $this->selectedIds = [];
        $this->selectPage = false;
        $this->resetFilters();
    }

    public function updatedSearch(): void
    {
        $this->resetSelectionAndPage();
    }

    public function updatedDateFrom(): void
    {
        $this->resetSelectionAndPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetSelectionAndPage();
    }

    public function updatedFilterYear(): void
    {
        $this->resetSelectionAndPage();
    }

    public function updatedFilterPenyediaId(): void
    {
        $this->resetSelectionAndPage();
    }

    public function updatedFilterTipe(): void
    {
        $this->resetSelectionAndPage();
    }

    public function updatedOnlyNeedsReview(): void
    {
        $this->resetSelectionAndPage();
    }

    public function setPageSize(string $size): void
    {
        if (! in_array($size, ['10', '25', '50', '100', 'all'], true)) {
            return;
        }

        $this->perPage = $size;
        $this->resetSelectionAndPage();
    }

    public function updatedSelectPage(bool $value): void
    {
        if (! $value) {
            $this->selectedIds = [];

            return;
        }

        $query = $this->baseQuery();
        $limit = $this->resolvePerPage($query);

        $this->selectedIds = $query
            ->paginate($limit)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function sortBy(string $field): void
    {
        $allowed = ['receipt_number', 'transaction_date', 'amount', 'description'];
        if (! in_array($field, $allowed, true)) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = $field === 'transaction_date' ? 'desc' : 'asc';
        }

        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->filterYear = '';
        $this->filterPenyediaId = '';
        $this->filterTipe = '';
        $this->onlyNeedsReview = false;
        $this->sortField = 'receipt_number';
        $this->sortDirection = 'asc';
        $this->selectedIds = [];
        $this->selectPage = false;
        $this->resetPage();
    }

    /**
     * FR-6: Update cepat penyedia transaksi langsung dari dropdown inline di tabel.
     */
    public function quickAssignPenyedia(int $transactionId, ?int $penyediaId, TransactionService $transactionService): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $transaction = Transaction::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->findOrFail($transactionId);

        $transactionService->quickAssignPenyedia($transaction, $penyediaId ?: null);

        $this->dispatch('toast', message: 'Penyedia diperbarui', type: 'success');
    }

    /**
     * FR-4 & FR-5: Buka modal generate dokumen dengan cabang otomatis berdasarkan tipe penyedia & prefill No. Nota = No. Bukti.
     */
    public function openGenerateModal(int $transactionId, TransactionDocumentService $documentService): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $transaction = Transaction::query()
            ->with(['penyedia', 'documentGenerations' => fn ($q) => $q->latest('id')])
            ->where('institution_id', $this->activeInstitutionId)
            ->findOrFail($transactionId);

        $latestGeneration = $transaction->documentGenerations->first();
        $branch = $documentService->resolveBranch($transaction);

        $this->resetValidation();
        $this->generateTxId = $transaction->id;
        $this->generateBranchType = $branch['tipe'];
        $this->generateBranchLabel = $branch['label'];
        $this->generateDocNumber = $branch['default_doc_number'];
        $this->generatePenyediaName = $transaction->penyedia?->nama ?? '-';
        $this->generatedDocumentId = $latestGeneration?->id;
        $this->showGenerateModal = true;
    }

    public function generateDocument(TransactionDocumentService $documentService): void
    {
        if ($this->generateTxId === null || $this->activeInstitutionId === null) {
            return;
        }

        $validated = $this->validate([
            'generateDocNumber' => ['nullable', 'string', 'max:255'],
        ]);

        $transaction = Transaction::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->findOrFail($this->generateTxId);

        $generation = $documentService->generatePdf($transaction, $validated['generateDocNumber'] ?? null);
        $this->generatedDocumentId = $generation->id;

        $this->dispatch('toast', message: 'Dokumen '.$this->generateBranchLabel.' berhasil digenerate.', type: 'success');
    }

    public function bulkResetToArkas(TransactionService $transactionService): void
    {
        if ($this->selectedIds === [] || $this->activeInstitutionId === null) {
            return;
        }

        $transactions = Transaction::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->whereIn('id', $this->selectedIds)
            ->whereNotNull('source_snapshot')
            ->get();

        $count = 0;
        foreach ($transactions as $tx) {
            try {
                $transactionService->resetToArkasSource($tx);
                $count++;
            } catch (Throwable) {
                // Lewati baris tanpa snapshot valid
            }
        }

        $this->selectedIds = [];
        $this->selectPage = false;

        $this->dispatch('toast', message: "{$count} transaksi dikembalikan ke data asli ARKAS.", type: 'success');
    }

    private function resetSelectionAndPage(): void
    {
        $this->selectedIds = [];
        $this->selectPage = false;
        $this->resetPage();
    }

    private function resolvePerPage(Builder $query): int
    {
        if ($this->perPage === 'all') {
            return max(1, (clone $query)->count());
        }

        return (int) $this->perPage;
    }

    private function baseQuery(): Builder
    {
        if ($this->activeInstitutionId === null) {
            return Transaction::query()->whereRaw('1 = 0');
        }

        $query = Transaction::query()
            ->with(['penyedia', 'items', 'importBatch', 'documentGenerations'])
            ->where('institution_id', $this->activeInstitutionId)
            ->when($this->search !== '', function (Builder $query): void {
                $term = '%'.trim($this->search).'%';
                $query->where(function (Builder $sub) use ($term): void {
                    $sub->where('receipt_number', 'like', $term)
                        ->orWhere('description', 'like', $term)
                        ->orWhere('source_transaction_id', 'like', $term)
                        ->orWhereHas('penyedia', fn (Builder $pq) => $pq->where('nama', 'like', $term));
                });
            })
            ->when($this->dateFrom !== '', fn (Builder $q) => $q->whereDate('transaction_date', '>=', $this->dateFrom))
            ->when($this->dateTo !== '', fn (Builder $q) => $q->whereDate('transaction_date', '<=', $this->dateTo))
            ->when($this->filterYear !== '', function (Builder $q): void {
                $year = (int) $this->filterYear;
                $q->where(function (Builder $sub) use ($year): void {
                    $sub->where('academic_year', $year)
                        ->orWhere(function (Builder $fallback) use ($year): void {
                            $fallback->whereNull('academic_year')
                                ->whereYear('transaction_date', $year);
                        });
                });
            })
            ->when($this->filterPenyediaId !== '', fn (Builder $q) => $q->where('penyedia_id', (int) $this->filterPenyediaId))
            ->when($this->filterTipe !== '', function (Builder $q): void {
                $q->whereHas('penyedia', fn (Builder $pq) => $pq->where('tipe', $this->filterTipe));
            })
            ->when($this->onlyNeedsReview, fn (Builder $q) => $q->where('butuh_review_penyedia', true));

        if ($this->sortField === 'receipt_number') {
            $dir = $this->sortDirection === 'desc' ? 'desc' : 'asc';
            $query
                ->orderByRaw('CASE WHEN receipt_prefix IS NULL OR receipt_prefix = "" THEN 1 ELSE 0 END ASC')
                ->orderBy('receipt_prefix', $dir)
                ->orderBy('receipt_num', $dir)
                ->orderBy('id', $dir);
        } else {
            $query->orderBy($this->sortField, $this->sortDirection)
                ->orderBy('id', 'asc');
        }

        return $query;
    }

    public function render(): View
    {
        $query = $this->baseQuery();
        $transactions = $query->paginate($this->resolvePerPage($query));

        $penyediaList = $this->activeInstitutionId
            ? Penyedia::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->orderBy('nama')
                ->get(['id', 'nama', 'tipe', 'owner', 'deskripsi'])
            : collect();

        $penyediaFilterOptions = $penyediaList
            ->mapWithKeys(fn (Penyedia $p) => [(string) $p->id => $p->nama.' ('.($p->isPerorangan() ? 'Perorangan' : 'Toko').')'])
            ->all();

        $penyediaComboboxItems = $penyediaList
            ->map(fn (Penyedia $p) => [
                'id' => $p->id,
                'nama' => $p->nama,
                'tipe' => $p->tipe,
                'owner' => $p->owner,
                'deskripsi' => $p->deskripsi,
            ])
            ->values()
            ->all();

        $needsReviewCount = $this->activeInstitutionId
            ? Transaction::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->where('butuh_review_penyedia', true)
                ->count()
            : 0;

        $years = $this->activeInstitutionId
            ? ImportBatch::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->whereNotNull('academic_year')
                ->distinct()
                ->orderByDesc('academic_year')
                ->pluck('academic_year')
                ->mapWithKeys(fn ($yr) => [(string) $yr => 'Tahun '.$yr])
                ->all()
            : [];

        if ($years === [] && $this->activeInstitutionId !== null) {
            $years = Transaction::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->selectRaw("DISTINCT strftime('%Y', transaction_date) as yr")
                ->orderByDesc('yr')
                ->pluck('yr')
                ->filter()
                ->mapWithKeys(fn ($yr) => [(string) $yr => 'Tahun '.$yr])
                ->all();
        }

        $generatedDocument = $this->generatedDocumentId
            ? DocumentGeneration::query()->find($this->generatedDocumentId)
            : null;

        return view('livewire.transactions.index', [
            'transactions' => $transactions,
            'penyediaFilterOptions' => $penyediaFilterOptions,
            'penyediaComboboxItems' => $penyediaComboboxItems,
            'needsReviewCount' => $needsReviewCount,
            'years' => $years,
            'generatedDocument' => $generatedDocument,
        ])->layoutData([
            'title' => 'Transaksi',
            'subtitle' => 'Daftar transaksi BKP, pemilihan cepat penyedia, dan pembuatan dokumen Nota/Honor.',
            'breadcrumbs' => [
                ['label' => 'Transaksi'],
            ],
        ]);
    }
}
