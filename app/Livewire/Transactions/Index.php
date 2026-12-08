<?php

namespace App\Livewire\Transactions;

use App\Models\ArkasBudget;
use App\Models\DocumentGeneration;
use App\Models\DocumentTemplate;
use App\Models\ImportBatch;
use App\Models\Institution;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Models\TransactionDocumentAttachment;
use App\Services\InstitutionContext;
use App\Services\ManualLedgerService;
use App\Services\TransactionBatchDocumentService;
use App\Services\TransactionDocumentService;
use App\Services\TransactionService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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

    public string $generateNotaStyle = 'kop_toko';

    public bool $showGeneratePreview = false;

    public bool $includeBast = false;

    public bool $includeSuratPesanan = false;

    public bool $includeSuratPenawaran = false;

    public ?int $generatedDocumentId = null;

    // FR-11: Modal Generate Semua + Pilihan Unduhan
    public bool $showBatchModal = false;

    public string $batchStage = 'confirm'; // 'confirm' | 'running' | 'done'

    public bool $batchFromSelection = false;

    public bool $batchRegenerateExisting = false;

    /** @var list<int> */
    public array $batchTargetIds = [];

    /** @var list<int> */
    public array $batchQueueIds = [];

    public int $batchTotalCount = 0;

    public int $batchAlreadyGeneratedCount = 0;

    public int $batchProcessedCount = 0;

    public int $batchGeneratedCount = 0;

    public int $batchSkippedCount = 0;

    public int $batchFailedCount = 0;

    public bool $batchHasCustomAttachments = false;

    public ?string $batchDownloadToken = null;

    // Modal Tambah Transaksi Manual (khusus lembaga mode Non-ARKAS)
    public bool $showCreateManualModal = false;

    public string $manualTxDate = '';

    public string $manualReceiptNumber = '';

    public string $manualPaymentMethod = 'tunai';

    public string $manualBelanjaType = 'operasi';

    public string $manualBudgetId = '';

    public string $manualDescription = '';

    public string $manualPenyediaId = '';

    /** @var list<array{item_name: string, quantity: string, unit: string, unit_price: string}> */
    public array $manualItems = [
        ['item_name' => '', 'quantity' => '1', 'unit' => 'Unit', 'unit_price' => ''],
    ];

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
        $config = $documentService->resolveConfiguration($transaction);

        $this->resetValidation();
        $this->generateTxId = $transaction->id;
        $this->generateBranchType = $branch['tipe'];
        $this->generateBranchLabel = $branch['label'];
        $this->generateDocNumber = $latestGeneration?->doc_number ?: $branch['default_doc_number'];
        $this->generatePenyediaName = $transaction->penyedia?->nama ?? '-';
        $this->generateNotaStyle = $latestGeneration?->nota_style ?: (string) ($config['nota_style'] ?? 'kop_toko');
        $included = is_array($latestGeneration?->metadata['included_complementary'] ?? null)
            ? $latestGeneration->metadata['included_complementary']
            : [];
        $this->includeBast = in_array(TransactionDocumentService::VARIANT_BAST, $included, true);
        $this->includeSuratPesanan = in_array(TransactionDocumentService::VARIANT_SURAT_PESANAN, $included, true);
        $this->includeSuratPenawaran = in_array(TransactionDocumentService::VARIANT_SURAT_PENAWARAN, $included, true);
        $this->showGeneratePreview = false;
        $this->generatedDocumentId = $latestGeneration?->id;
        $this->showGenerateModal = true;
    }

    public function toggleGeneratePreview(): void
    {
        $this->showGeneratePreview = ! $this->showGeneratePreview;
    }

    public function generateDocument(TransactionDocumentService $documentService): void
    {
        if ($this->generateTxId === null || $this->activeInstitutionId === null) {
            return;
        }

        $validated = $this->validate([
            'generateDocNumber' => ['nullable', 'string', 'max:255'],
            'generateNotaStyle' => ['required', Rule::in(TransactionDocumentService::NOTA_STYLES)],
        ]);

        $transaction = Transaction::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->findOrFail($this->generateTxId);

        $includedVariants = array_keys(array_filter([
            TransactionDocumentService::VARIANT_BAST => $this->includeBast,
            TransactionDocumentService::VARIANT_SURAT_PESANAN => $this->includeSuratPesanan,
            TransactionDocumentService::VARIANT_SURAT_PENAWARAN => $this->includeSuratPenawaran,
        ]));

        $generation = $documentService->generatePdf($transaction, $validated['generateDocNumber'] ?? null, [
            'variant' => TransactionDocumentService::VARIANT_PAKET,
            'nota_style' => $validated['generateNotaStyle'],
            'included_variants' => $includedVariants,
        ]);
        $this->generatedDocumentId = $generation->id;

        $this->dispatch('toast', message: 'Dokumen '.$this->generateBranchLabel.' berhasil digenerate.', type: 'success');
    }

    public function openCreateManualModal(InstitutionContext $context, ManualLedgerService $ledgerService): void
    {
        $institution = $context->active();
        if ($institution === null || ! $institution->isManualMode()) {
            abort(403, 'Input transaksi manual hanya tersedia untuk lembaga Non-ARKAS.');
        }

        $this->resetValidation();
        $this->manualTxDate = now()->format('Y-m-d');
        $this->manualPaymentMethod = 'tunai';
        $this->manualBelanjaType = 'operasi';
        $this->manualReceiptNumber = $ledgerService->suggestNextReceiptNumber($institution, 'BPU');
        $this->manualBudgetId = (string) (ArkasBudget::query()
            ->where('institution_id', $institution->id)
            ->orderByDesc('tahun_anggaran')
            ->value('id') ?? '');
        $this->manualDescription = '';
        $this->manualPenyediaId = '';
        $this->manualItems = [
            ['item_name' => '', 'quantity' => '1', 'unit' => 'Unit', 'unit_price' => ''],
        ];
        $this->showCreateManualModal = true;
    }

    public function addManualItemRow(): void
    {
        $this->manualItems[] = ['item_name' => '', 'quantity' => '1', 'unit' => 'Unit', 'unit_price' => ''];
    }

    public function removeManualItemRow(int $index): void
    {
        if (count($this->manualItems) <= 1) {
            return;
        }
        unset($this->manualItems[$index]);
        $this->manualItems = array_values($this->manualItems);
    }

    public function saveManualTransaction(InstitutionContext $context, ManualLedgerService $ledgerService): void
    {
        $institution = $context->active();
        if ($institution === null || ! $institution->isManualMode()) {
            abort(403, 'Input transaksi manual hanya tersedia untuk lembaga Non-ARKAS.');
        }

        $validated = $this->validate([
            'manualTxDate' => ['required', 'date'],
            'manualReceiptNumber' => ['nullable', 'string', 'max:60'],
            'manualPaymentMethod' => ['required', Rule::in(['tunai', 'non_tunai'])],
            'manualBelanjaType' => ['required', Rule::in(['operasi', 'modal'])],
            'manualBudgetId' => ['nullable', 'integer'],
            'manualDescription' => ['required', 'string', 'max:500'],
            'manualPenyediaId' => ['nullable', 'integer'],
            'manualItems' => ['required', 'array', 'min:1'],
            'manualItems.*.item_name' => ['required', 'string', 'max:255'],
            'manualItems.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'manualItems.*.unit' => ['nullable', 'string', 'max:50'],
            'manualItems.*.unit_price' => ['required', 'numeric', 'min:0'],
        ], [
            'manualTxDate.required' => 'Tanggal transaksi wajib diisi.',
            'manualDescription.required' => 'Uraian transaksi wajib diisi.',
            'manualItems.*.item_name.required' => 'Nama barang/jasa wajib diisi.',
            'manualItems.*.quantity.required' => 'Qty wajib diisi.',
            'manualItems.*.unit_price.required' => 'Harga satuan wajib diisi.',
        ]);

        $ledgerService->createManualTransaction($institution, [
            'transaction_date' => $validated['manualTxDate'],
            'academic_year' => (int) substr($validated['manualTxDate'], 0, 4),
            'receipt_number' => $validated['manualReceiptNumber'] ?? null,
            'payment_method' => $validated['manualPaymentMethod'],
            'belanja_type' => $validated['manualBelanjaType'],
            'arkas_budget_id' => $validated['manualBudgetId'] !== '' ? (int) $validated['manualBudgetId'] : null,
            'description' => $validated['manualDescription'],
            'penyedia_id' => $validated['manualPenyediaId'] !== '' ? (int) $validated['manualPenyediaId'] : null,
            'items' => $validated['manualItems'],
        ]);

        $this->showCreateManualModal = false;
        $this->dispatch('toast', message: 'Transaksi manual berhasil ditambahkan.', type: 'success');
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

    /**
     * FR-11: Buka konfirmasi & opsi Generate Semua berdasarkan baris tercentang atau seluruh hasil filter.
     */
    public function openBatchGenerateModal(): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        if ($this->selectedIds !== []) {
            $ids = Transaction::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->whereIn('id', $this->selectedIds)
                ->orderByRaw('CASE WHEN receipt_prefix IS NULL OR receipt_prefix = "" THEN 1 ELSE 0 END ASC')
                ->orderBy('receipt_prefix')
                ->orderBy('receipt_num')
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $this->batchFromSelection = true;
        } else {
            $ids = $this->baseQuery()
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $this->batchFromSelection = false;
        }

        if ($ids === []) {
            $this->dispatch('toast', message: 'Tidak ada transaksi yang memenuhi filter saat ini.', type: 'error');

            return;
        }

        $this->batchTargetIds = $ids;
        $this->batchQueueIds = [];
        $this->batchTotalCount = count($ids);
        $this->batchAlreadyGeneratedCount = Transaction::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->whereIn('id', $ids)
            ->whereHas('documentGenerations')
            ->count();
        $this->batchHasCustomAttachments = TransactionDocumentAttachment::query()
            ->whereIn('transaction_id', $ids)
            ->exists();
        $this->batchProcessedCount = 0;
        $this->batchGeneratedCount = 0;
        $this->batchSkippedCount = 0;
        $this->batchFailedCount = 0;
        $this->batchDownloadToken = null;
        $this->batchStage = 'confirm';
        $this->showBatchModal = true;
    }

    public function startBatchGenerate(): void
    {
        if ($this->activeInstitutionId === null || $this->batchTargetIds === []) {
            return;
        }

        $this->batchQueueIds = $this->batchTargetIds;
        $this->batchProcessedCount = 0;
        $this->batchGeneratedCount = 0;
        $this->batchSkippedCount = 0;
        $this->batchFailedCount = 0;
        $this->batchDownloadToken = null;
        $this->batchStage = 'running';
    }

    public function processBatchChunk(TransactionBatchDocumentService $batchService, int $chunkSize = 3): void
    {
        if ($this->activeInstitutionId === null || $this->batchStage !== 'running') {
            return;
        }

        $slice = array_slice($this->batchQueueIds, 0, max(1, $chunkSize));
        $this->batchQueueIds = array_slice($this->batchQueueIds, max(1, $chunkSize));

        if ($slice !== []) {
            $transactions = Transaction::query()
                ->with(['institution.setting', 'penyedia.notaTemplate', 'items', 'attachments', 'documentAttachments.template'])
                ->where('institution_id', $this->activeInstitutionId)
                ->whereIn('id', $slice)
                ->get()
                ->keyBy('id');

            foreach ($slice as $txId) {
                $tx = $transactions->get($txId);
                if ($tx === null) {
                    $this->batchFailedCount++;
                    $this->batchProcessedCount++;

                    continue;
                }

                $result = $batchService->processTransaction($tx, $this->batchRegenerateExisting);
                match ($result['status']) {
                    'generated' => $this->batchGeneratedCount++,
                    'skipped' => $this->batchSkippedCount++,
                    default => $this->batchFailedCount++,
                };
                $this->batchProcessedCount++;
            }
        }

        if ($this->batchQueueIds === []) {
            $this->finalizeBatchGenerate();
        }
    }

    public function generateAllNow(TransactionBatchDocumentService $batchService): void
    {
        $this->startBatchGenerate();

        while ($this->batchStage === 'running' && $this->batchQueueIds !== []) {
            $this->processBatchChunk($batchService, 10);
        }
    }

    private function finalizeBatchGenerate(): void
    {
        $token = Str::uuid()->toString();
        session()->put("doc_batch_{$token}", [
            'institution_id' => $this->activeInstitutionId,
            'transaction_ids' => $this->batchTargetIds,
        ]);

        $this->batchHasCustomAttachments = TransactionDocumentAttachment::query()
            ->whereIn('transaction_id', $this->batchTargetIds)
            ->exists();
        $this->batchDownloadToken = $token;
        $this->batchStage = 'done';

        $this->dispatch('toast', message: "Proses selesai: {$this->batchGeneratedCount} digenerate, {$this->batchSkippedCount} dilewati.", type: 'success');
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

    public function render(TransactionDocumentService $documentService): View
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

        $generatePreviewHtml = null;
        $generatedVariants = [];
        if ($this->showGenerateModal && $this->generateTxId !== null && $this->activeInstitutionId !== null) {
            $previewTx = Transaction::query()
                ->with(['institution.setting', 'penyedia', 'items', 'attachments', 'documentGenerations'])
                ->where('institution_id', $this->activeInstitutionId)
                ->find($this->generateTxId);

            if ($previewTx !== null) {
                $generatedVariants = $documentService->getAvailableGeneratedVariants($previewTx);
                if ($this->showGeneratePreview) {
                    $includedVariants = array_keys(array_filter([
                        TransactionDocumentService::VARIANT_BAST => $this->includeBast,
                        TransactionDocumentService::VARIANT_SURAT_PESANAN => $this->includeSuratPesanan,
                        TransactionDocumentService::VARIANT_SURAT_PENAWARAN => $this->includeSuratPenawaran,
                    ]));

                    $generatePreviewHtml = $documentService->renderPreviewHtml($previewTx, $this->generateDocNumber, [
                        'variant' => TransactionDocumentService::VARIANT_PAKET,
                        'nota_style' => $this->generateNotaStyle,
                        'included_variants' => $includedVariants,
                    ]);
                }
            }
        }

        $hasDocxTemplates = $this->activeInstitutionId !== null
            && DocumentTemplate::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->where('source_format', DocumentTemplate::FORMAT_DOCX)
                ->exists();

        $activeInstitution = $this->activeInstitutionId
            ? Institution::query()->find($this->activeInstitutionId)
            : null;
        $isManualMode = $activeInstitution?->isManualMode() ?? false;
        $budgetOptions = $this->activeInstitutionId !== null
            ? ArkasBudget::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->orderByDesc('tahun_anggaran')
                ->get()
                ->mapWithKeys(fn (ArkasBudget $b): array => [
                    (string) $b->id => "{$b->tahun_anggaran} — {$b->sumber_dana_name}",
                ])
                ->all()
            : [];

        return view('livewire.transactions.index', [
            'transactions' => $transactions,
            'isManualMode' => $isManualMode,
            'budgetOptions' => $budgetOptions,
            'penyediaFilterOptions' => $penyediaFilterOptions,
            'penyediaComboboxItems' => $penyediaComboboxItems,
            'needsReviewCount' => $needsReviewCount,
            'years' => $years,
            'generatedDocument' => $generatedDocument,
            'generatedVariants' => $generatedVariants,
            'generatePreviewHtml' => $generatePreviewHtml,
            'hasDocxTemplates' => $hasDocxTemplates,
        ])->layoutData([
            'title' => 'Transaksi',
            'subtitle' => 'Daftar transaksi BKP, pemilihan cepat penyedia, dan pembuatan dokumen Nota/Honor.',
            'breadcrumbs' => [
                ['label' => 'Transaksi'],
            ],
        ]);
    }
}
