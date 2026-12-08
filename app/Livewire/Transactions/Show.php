<?php

namespace App\Livewire\Transactions;

use App\Models\DocumentGeneration;
use App\Models\DocumentTemplate;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Models\TransactionAttachment;
use App\Models\TransactionDocumentAttachment;
use App\Models\TransactionItem;
use App\Services\Arkas\ArkasSyncService;
use App\Services\InstitutionContext;
use App\Services\ManualLedgerService;
use App\Services\TransactionAttachmentService;
use App\Services\TransactionDocumentService;
use App\Services\TransactionService;
use App\Services\TransactionStatusService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Detail Transaksi')]
class Show extends Component
{
    use WithFileUploads;

    public Transaction $transaction;

    public string $activeTab = 'bkp';

    // Tab BKP & Penyedia
    public string $bkp_receipt_number = '';

    public string $nota_no_nota = '';

    public string $bkp_transaction_date = '';

    public string $bkp_description = '';

    public string $bkp_amount = '0';

    public string $bkp_kode_rekening = '';

    public string $bkp_nama_rekening = '';

    public string $bkp_sumber_dana = '';

    public string $bkp_uraian_kegiatan = '';

    public string $selectedPenyediaId = '';

    // Tab Rincian Barang
    public bool $showItemModal = false;

    public ?int $editingItemId = null;

    public string $item_name = '';

    public string $item_quantity = '1';

    public string $item_unit = 'Unit';

    public string $item_unit_price = '0';

    public string $item_subtotal = '0';

    // Tab Foto
    /** @var array<int, mixed> */
    public array $photoUploads = [];

    public string $photoUploadDescription = '';

    /** @var array<int, string> */
    public array $photoDescriptions = [];

    public ?int $previewPhotoId = null;

    public bool $showPreviewModal = false;

    // FR-12: Lampiran Dokumen Kustom
    public bool $showCustomAttachmentModal = false;

    public string $customAttachmentTemplateId = '';

    /** @var array<string, mixed> */
    public array $customAttachmentData = [];

    // Modal Generate Dokumen
    public bool $showGenerateModal = false;

    public string $generateDocNumber = '';

    public string $generateNotaStyle = 'kop_toko';

    public bool $showGeneratePreview = false;

    public bool $includeBast = false;

    public bool $includeSuratPesanan = false;

    public bool $includeSuratPenawaran = false;

    public ?int $generatedDocumentId = null;

    public function mount(
        Transaction $transaction,
        InstitutionContext $context,
        TransactionService $transactionService,
    ): void {
        $activeId = $context->id();
        abort_unless($activeId !== null && $transaction->institution_id === $activeId, 404);

        $this->transaction = $transaction;
        $this->syncFormFields($transactionService);
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['bkp', 'items', 'photos'], true)) {
            $this->activeTab = $tab;
        }
    }

    public function assignPenyedia(?int $penyediaId, TransactionService $transactionService): void
    {
        $this->transaction = $transactionService->quickAssignPenyedia($this->transaction, $penyediaId ?: null);
        $this->selectedPenyediaId = $this->transaction->penyedia_id ? (string) $this->transaction->penyedia_id : '';

        $this->dispatch('toast', message: 'Penyedia transaksi diperbarui.', type: 'success');
    }

    public function saveBkp(TransactionService $transactionService): void
    {
        $validated = $this->validate([
            'bkp_receipt_number' => ['nullable', 'string', 'max:60'],
            'nota_no_nota' => ['nullable', 'string', 'max:255'],
            'bkp_transaction_date' => ['required', 'date'],
            'bkp_description' => ['required', 'string', 'max:1000'],
            'bkp_amount' => ['required', 'numeric', 'min:0'],
            'bkp_kode_rekening' => ['nullable', 'string', 'max:40'],
            'bkp_nama_rekening' => ['nullable', 'string', 'max:255'],
            'bkp_sumber_dana' => ['nullable', 'string', 'max:120'],
            'bkp_uraian_kegiatan' => ['nullable', 'string', 'max:500'],
        ], [
            'bkp_transaction_date.required' => 'Tanggal transaksi wajib diisi.',
            'bkp_description.required' => 'Uraian transaksi wajib diisi.',
            'bkp_amount.required' => 'Nilai transaksi wajib diisi.',
        ]);

        $this->transaction = $transactionService->updateBkp($this->transaction, [
            'receipt_number' => $validated['bkp_receipt_number'],
            'no_nota' => $validated['nota_no_nota'],
            'transaction_date' => $validated['bkp_transaction_date'],
            'description' => $validated['bkp_description'],
            'amount' => $validated['bkp_amount'],
            'kode_rekening' => $validated['bkp_kode_rekening'],
            'nama_rekening' => $validated['bkp_nama_rekening'],
            'sumber_dana' => $validated['bkp_sumber_dana'],
            'uraian_kegiatan' => $validated['bkp_uraian_kegiatan'],
        ]);

        $this->syncFormFields($transactionService);
        $this->dispatch('toast', message: 'Informasi BKP berhasil disimpan (snapshot asli ARKAS tetap terjaga).', type: 'success');
    }

    public function openAddItemModal(): void
    {
        $this->resetValidation();
        $this->editingItemId = null;
        $this->item_name = '';
        $this->item_quantity = '1';
        $this->item_unit = 'Unit';
        $this->item_unit_price = '0';
        $this->item_subtotal = '0';
        $this->showItemModal = true;
    }

    public function openEditItemModal(int $itemId): void
    {
        $item = TransactionItem::query()
            ->where('transaction_id', $this->transaction->id)
            ->findOrFail($itemId);

        $this->resetValidation();
        $this->editingItemId = $item->id;
        $this->item_name = $item->item_name;
        $this->item_quantity = (string) (float) $item->quantity;
        $this->item_unit = (string) ($item->unit ?? 'Unit');
        $this->item_unit_price = (string) (float) $item->unit_price;
        $this->item_subtotal = (string) (float) $item->subtotal;
        $this->showItemModal = true;
    }

    public function updatedItemQuantity(): void
    {
        $this->recalculateItemSubtotal();
    }

    public function updatedItemUnitPrice(): void
    {
        $this->recalculateItemSubtotal();
    }

    private function recalculateItemSubtotal(): void
    {
        $qty = is_numeric($this->item_quantity) ? (float) $this->item_quantity : 0;
        $price = is_numeric($this->item_unit_price) ? (float) $this->item_unit_price : 0;
        $this->item_subtotal = (string) round($qty * $price, 2);
    }

    public function saveItem(TransactionService $transactionService): void
    {
        $validated = $this->validate([
            'item_name' => ['required', 'string', 'max:255'],
            'item_quantity' => ['required', 'numeric', 'gt:0'],
            'item_unit' => ['nullable', 'string', 'max:50'],
            'item_unit_price' => ['required', 'numeric', 'min:0'],
            'item_subtotal' => ['nullable', 'numeric', 'min:0'],
        ], [
            'item_name.required' => 'Nama barang wajib diisi.',
            'item_quantity.gt' => 'Volume harus lebih dari 0.',
        ]);

        $payload = [
            'item_name' => $validated['item_name'],
            'quantity' => $validated['item_quantity'],
            'unit' => $validated['item_unit'],
            'unit_price' => $validated['item_unit_price'],
            'subtotal' => $validated['item_subtotal'],
        ];

        if ($this->editingItemId !== null) {
            $item = TransactionItem::query()
                ->where('transaction_id', $this->transaction->id)
                ->findOrFail($this->editingItemId);
            $transactionService->updateItem($this->transaction, $item, $payload);
            $msg = 'Rincian barang berhasil diperbarui.';
        } else {
            $transactionService->addItem($this->transaction, $payload);
            $msg = 'Rincian barang berhasil ditambahkan.';
        }

        $this->transaction->refresh();
        $this->showItemModal = false;
        $this->dispatch('toast', message: $msg, type: 'success');
    }

    public function deleteItem(int $itemId, TransactionService $transactionService): void
    {
        $item = TransactionItem::query()
            ->where('transaction_id', $this->transaction->id)
            ->findOrFail($itemId);

        $transactionService->deleteItem($this->transaction, $item);
        $this->transaction->refresh();
        $this->dispatch('toast', message: 'Rincian barang berhasil dihapus.', type: 'success');
    }

    public function openGenerateModal(TransactionDocumentService $documentService): void
    {
        $branch = $documentService->resolveBranch($this->transaction);
        $config = $documentService->resolveConfiguration($this->transaction);
        $latest = $this->transaction->documentGenerations()->latest('id')->first();

        $this->generateDocNumber = $latest?->doc_number ?: $branch['default_doc_number'];
        $this->generateNotaStyle = $latest?->nota_style ?: (string) ($config['nota_style'] ?? 'kop_toko');
        $included = is_array($latest?->metadata['included_complementary'] ?? null) ? $latest->metadata['included_complementary'] : [];
        $this->includeBast = in_array(TransactionDocumentService::VARIANT_BAST, $included, true);
        $this->includeSuratPesanan = in_array(TransactionDocumentService::VARIANT_SURAT_PESANAN, $included, true);
        $this->includeSuratPenawaran = in_array(TransactionDocumentService::VARIANT_SURAT_PENAWARAN, $included, true);
        $this->showGeneratePreview = false;
        $this->generatedDocumentId = $latest?->id;
        $this->showGenerateModal = true;
    }

    public function toggleGeneratePreview(): void
    {
        $this->showGeneratePreview = ! $this->showGeneratePreview;
    }

    public function generateDocument(TransactionDocumentService $documentService): void
    {
        $validated = $this->validate([
            'generateDocNumber' => ['nullable', 'string', 'max:255'],
            'generateNotaStyle' => ['required', Rule::in(TransactionDocumentService::NOTA_STYLES)],
        ]);

        $includedVariants = array_keys(array_filter([
            TransactionDocumentService::VARIANT_BAST => $this->includeBast,
            TransactionDocumentService::VARIANT_SURAT_PESANAN => $this->includeSuratPesanan,
            TransactionDocumentService::VARIANT_SURAT_PENAWARAN => $this->includeSuratPenawaran,
        ]));

        $generation = $documentService->generatePdf($this->transaction, $validated['generateDocNumber'] ?? null, [
            'variant' => TransactionDocumentService::VARIANT_PAKET,
            'nota_style' => $validated['generateNotaStyle'],
            'included_variants' => $includedVariants,
        ]);
        $this->generatedDocumentId = $generation->id;
        $this->transaction->refresh();
        $this->syncFormFields(app(TransactionService::class));

        $this->dispatch('toast', message: 'Dokumen PDF berhasil digenerate.', type: 'success');
    }

    public function uploadPhotos(TransactionAttachmentService $attachmentService): void
    {
        $this->validate([
            'photoUploads' => ['required', 'array', 'min:1'],
            'photoUploads.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'photoUploadDescription' => ['nullable', 'string', 'max:255'],
        ], [
            'photoUploads.required' => 'Pilih minimal 1 file foto.',
            'photoUploads.*.image' => 'File harus berupa gambar (JPG, PNG, atau WEBP).',
            'photoUploads.*.max' => 'Ukuran setiap foto maksimal 10 MB.',
        ]);

        foreach ($this->photoUploads as $file) {
            $attachmentService->upload($this->transaction, $file, $this->photoUploadDescription);
        }

        $this->photoUploads = [];
        $this->photoUploadDescription = '';
        $this->transaction->refresh();
        $this->syncPhotoDescriptions();

        $this->dispatch('toast', message: 'Foto dokumentasi berhasil diunggah.', type: 'success');
    }

    public function savePhotoDescription(int $attachmentId, TransactionAttachmentService $attachmentService): void
    {
        $attachment = TransactionAttachment::query()
            ->where('transaction_id', $this->transaction->id)
            ->findOrFail($attachmentId);

        $attachmentService->updateDescription(
            $this->transaction,
            $attachment,
            $this->photoDescriptions[$attachmentId] ?? null
        );

        $this->transaction->refresh();
        $this->dispatch('toast', message: 'Keterangan foto diperbarui.', type: 'success');
    }

    public function movePhotoUp(int $attachmentId, TransactionAttachmentService $attachmentService): void
    {
        $attachment = TransactionAttachment::query()
            ->where('transaction_id', $this->transaction->id)
            ->findOrFail($attachmentId);

        $attachmentService->moveUp($this->transaction, $attachment);
        $this->transaction->refresh();
    }

    public function movePhotoDown(int $attachmentId, TransactionAttachmentService $attachmentService): void
    {
        $attachment = TransactionAttachment::query()
            ->where('transaction_id', $this->transaction->id)
            ->findOrFail($attachmentId);

        $attachmentService->moveDown($this->transaction, $attachment);
        $this->transaction->refresh();
    }

    public function deletePhoto(int $attachmentId, TransactionAttachmentService $attachmentService): void
    {
        $attachment = TransactionAttachment::query()
            ->where('transaction_id', $this->transaction->id)
            ->findOrFail($attachmentId);

        $attachmentService->delete($this->transaction, $attachment);
        $this->transaction->refresh();
        $this->syncPhotoDescriptions();
        $this->dispatch('toast', message: 'Foto dokumentasi dihapus.', type: 'success');
    }

    public function openPhotoPreview(int $attachmentId): void
    {
        $this->previewPhotoId = $attachmentId;
        $this->showPreviewModal = true;
    }

    public function openAddCustomAttachmentModal(): void
    {
        $this->resetValidation();
        $firstCustom = DocumentTemplate::query()
            ->where('institution_id', $this->transaction->institution_id)
            ->where('document_type', DocumentTemplate::TYPE_CUSTOM)
            ->orderBy('template_name')
            ->first();

        $this->customAttachmentTemplateId = $firstCustom ? (string) $firstCustom->id : '';
        $this->hydrateCustomAttachmentFields($firstCustom);
        $this->showCustomAttachmentModal = true;
    }

    public function updatedCustomAttachmentTemplateId(string $value): void
    {
        $template = $value !== ''
            ? DocumentTemplate::query()
                ->where('institution_id', $this->transaction->institution_id)
                ->where('document_type', DocumentTemplate::TYPE_CUSTOM)
                ->find((int) $value)
            : null;

        $this->hydrateCustomAttachmentFields($template);
    }

    public function saveCustomAttachment(TransactionDocumentService $documentService): void
    {
        $this->validate([
            'customAttachmentTemplateId' => ['required', 'integer'],
        ], [
            'customAttachmentTemplateId.required' => 'Pilih template dokumen kustom terlebih dahulu.',
        ]);

        $template = DocumentTemplate::query()
            ->where('institution_id', $this->transaction->institution_id)
            ->where('document_type', DocumentTemplate::TYPE_CUSTOM)
            ->findOrFail((int) $this->customAttachmentTemplateId);

        $rules = [];
        $messages = [];
        foreach (($template->field_schema ?? []) as $field) {
            $key = $field['key'] ?? '';
            if ($key === '') {
                continue;
            }
            $fieldRules = [! empty($field['required']) ? 'required' : 'nullable'];
            $type = $field['type'] ?? 'text';
            if ($type === 'date') {
                $fieldRules[] = 'date';
            } elseif ($type === 'number') {
                $fieldRules[] = 'numeric';
            } else {
                $fieldRules[] = 'string';
            }
            $rules["customAttachmentData.{$key}"] = $fieldRules;
            $messages["customAttachmentData.{$key}.required"] = ($field['label'] ?? $key).' wajib diisi.';
        }

        if ($rules !== []) {
            $this->validate($rules, $messages);
        }

        $documentService->generateCustomAttachmentPdf($this->transaction, $template, $this->customAttachmentData);
        $this->transaction->refresh();
        $this->showCustomAttachmentModal = false;
        $this->customAttachmentData = [];
        $this->dispatch('toast', message: 'Lampiran dokumen kustom berhasil dibuat & dilampirkan.', type: 'success');
    }

    public function deleteCustomAttachment(int $attachmentId, TransactionDocumentService $documentService): void
    {
        $attachment = TransactionDocumentAttachment::query()
            ->where('transaction_id', $this->transaction->id)
            ->findOrFail($attachmentId);

        $documentService->deleteCustomAttachment($this->transaction, $attachment);
        $this->transaction->refresh();
        $this->dispatch('toast', message: 'Lampiran dokumen kustom dihapus.', type: 'success');
    }

    private function hydrateCustomAttachmentFields(?DocumentTemplate $template): void
    {
        $this->customAttachmentData = [];
        if ($template === null) {
            return;
        }

        foreach (($template->field_schema ?? []) as $field) {
            $key = $field['key'] ?? '';
            if ($key === '') {
                continue;
            }
            $this->customAttachmentData[$key] = ($field['type'] ?? 'text') === 'date'
                ? ($this->transaction->transaction_date?->format('Y-m-d') ?? now()->format('Y-m-d'))
                : '';
        }
    }

    public function resetToArkas(TransactionService $transactionService): void
    {
        try {
            $this->transaction = $transactionService->resetToArkasSource($this->transaction);
            $this->syncFormFields($transactionService);
            $this->dispatch('toast', message: 'Transaksi dikembalikan ke data asli ARKAS.', type: 'success');
        } catch (Throwable $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function deleteManualTransaction(ManualLedgerService $ledgerService): void
    {
        try {
            $ledgerService->deleteManualTransaction($this->transaction);

            session()->flash('toast', [
                'message' => 'Transaksi manual berhasil dihapus.',
                'type' => 'success',
            ]);

            $this->redirect(route('transaksi.index'), navigate: false);
        } catch (Throwable $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function resolveKeepManual(ArkasSyncService $syncService, TransactionService $transactionService): void
    {
        try {
            $this->transaction = $syncService->resolveKeepManual($this->transaction);
            $this->syncFormFields($transactionService);
            $this->dispatch('toast', message: 'Konflik diselesaikan: edit manual dipertahankan.', type: 'success');
        } catch (Throwable $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function resolveUseArkas(ArkasSyncService $syncService, TransactionService $transactionService): void
    {
        try {
            $this->transaction = $syncService->resolveUseArkas($this->transaction);
            $this->syncFormFields($transactionService);
            $this->dispatch('toast', message: 'Konflik diselesaikan: nilai terbaru ARKAS diterapkan.', type: 'success');
        } catch (Throwable $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        }
    }

    private function syncFormFields(TransactionService $transactionService): void
    {
        $effective = $transactionService->effectiveData($this->transaction);
        $bkp = $effective['bkp'];
        $nota = $effective['nota'];

        $this->bkp_receipt_number = (string) ($bkp['receipt_number'] ?? '');
        $this->bkp_transaction_date = (string) ($bkp['transaction_date'] ?? '');
        $this->bkp_description = (string) ($bkp['description'] ?? '');
        $this->bkp_amount = (string) ($bkp['amount'] ?? '0');
        $this->bkp_kode_rekening = (string) ($bkp['kode_rekening'] ?? '');
        $this->bkp_nama_rekening = (string) ($bkp['nama_rekening'] ?? '');
        $this->bkp_sumber_dana = (string) ($bkp['sumber_dana'] ?? '');
        $this->bkp_uraian_kegiatan = (string) ($bkp['uraian_kegiatan'] ?? '');

        $this->selectedPenyediaId = $this->transaction->penyedia_id ? (string) $this->transaction->penyedia_id : '';
        $this->nota_no_nota = (string) ($nota['no_nota'] ?? '');

        $this->syncPhotoDescriptions();
    }

    private function syncPhotoDescriptions(): void
    {
        $this->photoDescriptions = $this->transaction->attachments()
            ->orderBy('sort_order')
            ->get()
            ->mapWithKeys(fn (TransactionAttachment $att) => [$att->id => (string) ($att->description ?? '')])
            ->all();
    }

    public function render(
        TransactionStatusService $statusService,
        TransactionService $transactionService,
        TransactionDocumentService $documentService,
    ): View {
        $this->transaction->load(['penyedia.notaTemplate', 'items', 'attachments', 'documentAttachments.template', 'audits.user', 'importBatch', 'documentGenerations']);

        $evaluation = $statusService->evaluate($this->transaction);
        $effective = $transactionService->effectiveData($this->transaction);
        $branchInfo = $documentService->resolveBranch($this->transaction);

        $penyediaList = Penyedia::query()
            ->where('institution_id', $this->transaction->institution_id)
            ->orderBy('nama')
            ->get(['id', 'nama', 'tipe', 'owner', 'deskripsi']);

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

        $previewPhoto = $this->previewPhotoId
            ? $this->transaction->attachments->firstWhere('id', $this->previewPhotoId)
            : null;

        $generatedDocument = $this->generatedDocumentId
            ? DocumentGeneration::query()->find($this->generatedDocumentId)
            : null;

        $generatePreviewHtml = null;
        if ($this->showGenerateModal && $this->showGeneratePreview) {
            $includedVariants = array_keys(array_filter([
                TransactionDocumentService::VARIANT_BAST => $this->includeBast,
                TransactionDocumentService::VARIANT_SURAT_PESANAN => $this->includeSuratPesanan,
                TransactionDocumentService::VARIANT_SURAT_PENAWARAN => $this->includeSuratPenawaran,
            ]));

            $generatePreviewHtml = $documentService->renderPreviewHtml($this->transaction, $this->generateDocNumber, [
                'variant' => TransactionDocumentService::VARIANT_PAKET,
                'nota_style' => $this->generateNotaStyle,
                'included_variants' => $includedVariants,
            ]);
        }

        $customTemplates = DocumentTemplate::query()
            ->where('institution_id', $this->transaction->institution_id)
            ->where('document_type', DocumentTemplate::TYPE_CUSTOM)
            ->orderBy('template_name')
            ->get();

        $selectedCustomTemplate = $this->customAttachmentTemplateId !== ''
            ? $customTemplates->firstWhere('id', (int) $this->customAttachmentTemplateId)
            : null;

        $hasDocxTemplates = DocumentTemplate::query()
            ->where('institution_id', $this->transaction->institution_id)
            ->where('source_format', DocumentTemplate::FORMAT_DOCX)
            ->exists();

        return view('livewire.transactions.show', [
            'evaluation' => $evaluation,
            'effective' => $effective,
            'branchInfo' => $branchInfo,
            'penyediaComboboxItems' => $penyediaComboboxItems,
            'previewPhoto' => $previewPhoto,
            'generatedDocument' => $generatedDocument,
            'generatedVariants' => $documentService->getAvailableGeneratedVariants($this->transaction),
            'generatePreviewHtml' => $generatePreviewHtml,
            'customTemplates' => $customTemplates,
            'selectedCustomTemplate' => $selectedCustomTemplate,
            'hasDocxTemplates' => $hasDocxTemplates,
        ])->layoutData([
            'title' => 'Transaksi '.($this->transaction->receipt_number ?: '#'.$this->transaction->id),
            'subtitle' => $this->transaction->description,
            'breadcrumbs' => [
                ['label' => 'Transaksi', 'url' => route('transaksi.index')],
                ['label' => $this->transaction->receipt_number ?: 'Detail #'.$this->transaction->id],
            ],
        ]);
    }
}
