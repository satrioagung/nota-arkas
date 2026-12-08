<?php

namespace App\Livewire\Documents;

use App\Models\DocumentGeneration;
use App\Models\DocumentTemplate;
use App\Models\Institution;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Services\DocxTemplateService;
use App\Services\InstitutionAssetService;
use App\Services\InstitutionContext;
use App\Services\TransactionDocumentService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Dokumen')]
class Index extends Component
{
    use WithFileUploads;

    public ?int $activeInstitutionId = null;

    // FR-10: Modal Tambah / Edit Template HTML (Kustom & Layout)
    public bool $showTemplateModal = false;

    public ?int $editingTemplateId = null;

    public string $tpl_type = DocumentTemplate::TYPE_CUSTOM;

    public string $tpl_name = '';

    public bool $tpl_is_built_in = false;

    // Layout configuration fields
    public string $cfg_nota_style = 'kop_toko';

    public bool $cfg_show_store_stamp = true;

    public bool $cfg_show_letterhead = true;

    public bool $cfg_show_signatures = true;

    public bool $cfg_show_stamp = false;

    public bool $cfg_show_nip = true;

    public string $cfg_kop_position = 'center';

    public string $cfg_stamp_position = 'left';

    public string $cfg_signature_position = 'split';

    public string $cfg_header_title = '';

    public string $cfg_intro_text = '';

    public string $cfg_closing_text = '';

    public string $cfg_signature_mode = 'institution_and_penyedia';

    // FR-10: Dynamic Field Schema untuk template kustom
    /** @var list<array{key: string, label: string, type: string, required: bool}> */
    public array $fieldSchema = [];

    // Import Template Word (.docx)
    public bool $showDocxImportModal = false;

    public ?int $editingDocxTemplateId = null;

    public string $docx_template_type = DocumentTemplate::TYPE_BKP;

    public string $docx_template_name = '';

    public mixed $docx_upload = null;

    /** @var array<string, mixed>|null */
    public ?array $docx_scan_result = null;

    // Kamus Variabel & Preview Modal
    public bool $showVariablesModal = false;

    public bool $showTemplatePreviewModal = false;

    public ?int $previewTemplateId = null;

    public string $previewTemplateName = '';

    public function mount(InstitutionContext $context): void
    {
        $this->activeInstitutionId = $context->id();
    }

    #[On('institution-switched')]
    #[On('institutions-updated')]
    public function syncInstitution(InstitutionContext $context): void
    {
        $this->activeInstitutionId = $context->id();
    }

    public function openCreateCustomTemplate(): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $this->resetValidation();
        $this->editingTemplateId = null;
        $this->tpl_type = DocumentTemplate::TYPE_CUSTOM;
        $this->tpl_name = '';
        $this->tpl_is_built_in = false;
        $this->cfg_header_title = '';
        $this->cfg_intro_text = 'Pada hari ini telah dilakukan serah terima barang/pekerjaan dengan rincian sebagai berikut:';
        $this->cfg_closing_text = 'Demikian berita acara ini dibuat untuk dipergunakan sebagaimana mestinya.';
        $this->cfg_signature_mode = 'institution_and_penyedia';
        $this->cfg_show_letterhead = true;
        $this->cfg_show_signatures = true;
        $this->cfg_show_stamp = true;
        $this->fieldSchema = [
            ['key' => 'nomor_surat', 'label' => 'Nomor Dokumen / Surat', 'type' => 'text', 'required' => true],
            ['key' => 'tanggal_serah_terima', 'label' => 'Tanggal Serah Terima', 'type' => 'date', 'required' => true],
            ['key' => 'keterangan', 'label' => 'Catatan Tambahan', 'type' => 'textarea', 'required' => false],
        ];
        $this->showTemplateModal = true;
    }

    public function openEditTemplate(int $templateId): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $template = DocumentTemplate::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->findOrFail($templateId);

        $cfg = is_array($template->configuration) ? $template->configuration : [];

        $this->resetValidation();
        $this->editingTemplateId = $template->id;
        $this->tpl_type = $template->document_type;
        $this->tpl_name = $template->template_name;
        $this->tpl_is_built_in = $template->isBuiltIn();

        $this->cfg_nota_style = (string) ($cfg['nota_style'] ?? 'kop_toko');
        $this->cfg_show_store_stamp = (bool) ($cfg['show_store_stamp'] ?? true);
        $this->cfg_show_letterhead = (bool) ($cfg['show_letterhead'] ?? true);
        $this->cfg_show_signatures = (bool) ($cfg['show_signatures'] ?? true);
        $this->cfg_show_stamp = (bool) ($cfg['show_stamp'] ?? false);
        $this->cfg_show_nip = (bool) ($cfg['show_nip'] ?? true);
        $this->cfg_kop_position = (string) ($cfg['kop_position'] ?? 'center');
        $this->cfg_stamp_position = (string) ($cfg['stamp_position'] ?? 'left');
        $this->cfg_signature_position = (string) ($cfg['signature_position'] ?? 'split');
        $this->cfg_header_title = (string) ($cfg['header_title'] ?? '');
        $this->cfg_intro_text = (string) ($cfg['intro_text'] ?? '');
        $this->cfg_closing_text = (string) ($cfg['closing_text'] ?? '');
        $this->cfg_signature_mode = (string) ($cfg['signature_mode'] ?? 'institution_and_penyedia');

        $this->fieldSchema = collect($template->field_schema ?? [])
            ->map(fn ($f) => [
                'key' => (string) ($f['key'] ?? ''),
                'label' => (string) ($f['label'] ?? ''),
                'type' => (string) ($f['type'] ?? 'text'),
                'required' => (bool) ($f['required'] ?? false),
            ])
            ->values()
            ->all();

        $this->showTemplateModal = true;
    }

    public function addSchemaField(): void
    {
        $this->fieldSchema[] = [
            'key' => '',
            'label' => '',
            'type' => 'text',
            'required' => false,
        ];
    }

    public function removeSchemaField(int $index): void
    {
        if (isset($this->fieldSchema[$index])) {
            unset($this->fieldSchema[$index]);
            $this->fieldSchema = array_values($this->fieldSchema);
        }
    }

    public function saveTemplate(): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $rules = [
            'tpl_name' => ['required', 'string', 'max:120'],
            'cfg_nota_style' => ['required', Rule::in(TransactionDocumentService::NOTA_STYLES)],
            'cfg_kop_position' => ['required', Rule::in(['center', 'left', 'banner'])],
            'cfg_stamp_position' => ['required', Rule::in(['left', 'center', 'right'])],
            'cfg_signature_position' => ['required', Rule::in(['split', 'swapped', 'right_only'])],
            'cfg_signature_mode' => ['required', Rule::in(['institution', 'institution_and_penyedia'])],
        ];

        if ($this->tpl_type === DocumentTemplate::TYPE_CUSTOM) {
            $rules['fieldSchema'] = ['required', 'array', 'min:1'];
            $rules['fieldSchema.*.label'] = ['required', 'string', 'max:120'];
            $rules['fieldSchema.*.type'] = ['required', Rule::in(['text', 'number', 'date', 'textarea'])];
        }

        $this->validate($rules, [
            'tpl_name.required' => 'Nama template wajib diisi.',
            'fieldSchema.required' => 'Template kustom minimal memiliki 1 field isian.',
            'fieldSchema.*.label.required' => 'Label setiap field wajib diisi.',
        ]);

        $schema = null;
        if ($this->tpl_type === DocumentTemplate::TYPE_CUSTOM) {
            $usedKeys = [];
            $schema = [];
            foreach ($this->fieldSchema as $idx => $field) {
                $baseKey = Str::slug((string) ($field['key'] ?: $field['label']), '_');
                if ($baseKey === '') {
                    $baseKey = 'field_'.($idx + 1);
                }
                $uniqueKey = $baseKey;
                $suffix = 2;
                while (in_array($uniqueKey, $usedKeys, true)) {
                    $uniqueKey = $baseKey.'_'.$suffix++;
                }
                $usedKeys[] = $uniqueKey;

                $schema[] = [
                    'key' => $uniqueKey,
                    'label' => trim((string) $field['label']),
                    'type' => (string) ($field['type'] ?? 'text'),
                    'required' => (bool) ($field['required'] ?? false),
                ];
            }
        }

        $config = match ($this->tpl_type) {
            DocumentTemplate::TYPE_NOTA => [
                'nota_style' => $this->cfg_nota_style,
                'show_store_stamp' => $this->cfg_show_store_stamp,
                'show_items' => true,
                'show_tax' => true,
            ],
            DocumentTemplate::TYPE_CUSTOM => [
                'show_letterhead' => $this->cfg_show_letterhead,
                'show_signatures' => $this->cfg_show_signatures,
                'show_stamp' => $this->cfg_show_stamp,
                'signature_mode' => $this->cfg_signature_mode,
                'header_title' => trim($this->cfg_header_title) !== '' ? trim($this->cfg_header_title) : trim($this->tpl_name),
                'intro_text' => trim($this->cfg_intro_text) !== '' ? trim($this->cfg_intro_text) : null,
                'closing_text' => trim($this->cfg_closing_text) !== '' ? trim($this->cfg_closing_text) : null,
            ],
            default => [
                'show_letterhead' => $this->cfg_show_letterhead,
                'show_signatures' => $this->cfg_show_signatures,
                'show_stamp' => $this->cfg_show_stamp,
                'show_store_stamp' => $this->cfg_show_store_stamp,
                'show_nip' => $this->cfg_show_nip,
                'kop_position' => $this->cfg_kop_position,
                'stamp_position' => $this->cfg_stamp_position,
                'signature_position' => $this->cfg_signature_position,
            ],
        };

        if ($this->editingTemplateId !== null) {
            $template = DocumentTemplate::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->findOrFail($this->editingTemplateId);

            $template->update([
                'template_name' => trim($this->tpl_name),
                'field_schema' => $schema,
                'configuration' => array_replace($template->configuration ?? [], $config),
            ]);
            $msg = 'Template dokumen berhasil diperbarui.';
        } else {
            DocumentTemplate::query()->create([
                'institution_id' => $this->activeInstitutionId,
                'document_type' => DocumentTemplate::TYPE_CUSTOM,
                'source_format' => DocumentTemplate::FORMAT_HTML,
                'template_name' => trim($this->tpl_name),
                'is_built_in' => false,
                'is_default' => false,
                'field_schema' => $schema,
                'configuration' => $config,
            ]);
            $msg = 'Template kustom baru berhasil ditambahkan.';
        }

        $this->showTemplateModal = false;
        $this->dispatch('toast', message: $msg, type: 'success');
    }

    public function openDocxImportModal(string $defaultType = DocumentTemplate::TYPE_BKP): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $this->resetValidation();
        $this->editingDocxTemplateId = null;
        $this->docx_template_type = in_array($defaultType, [
            DocumentTemplate::TYPE_BKP,
            DocumentTemplate::TYPE_BKP_HONOR,
            DocumentTemplate::TYPE_NOTA,
            DocumentTemplate::TYPE_HONOR,
            DocumentTemplate::TYPE_BAST,
            DocumentTemplate::TYPE_SURAT_PESANAN,
            DocumentTemplate::TYPE_SURAT_PENAWARAN,
            DocumentTemplate::TYPE_CUSTOM,
        ], true) ? $defaultType : DocumentTemplate::TYPE_BKP;
        $this->docx_template_name = '';
        $this->docx_upload = null;
        $this->docx_scan_result = null;
        $this->showDocxImportModal = true;
    }

    public function openReplaceDocxModal(int $templateId): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $template = DocumentTemplate::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->findOrFail($templateId);

        $this->resetValidation();
        $this->editingDocxTemplateId = $template->id;
        $this->docx_template_type = $template->document_type;
        $this->docx_template_name = $template->template_name;
        $this->docx_upload = null;
        $this->docx_scan_result = null;
        $this->showDocxImportModal = true;
    }

    public function resetTemplateToHtml(int $templateId, InstitutionAssetService $assetService): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $template = DocumentTemplate::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->findOrFail($templateId);

        if ($template->docx_path) {
            $shared = DocumentTemplate::query()
                ->where('docx_path', $template->docx_path)
                ->where('id', '!=', $template->id)
                ->exists();
            if (! $shared) {
                $assetService->deleteLocalFile($template->docx_path);
            }
        }

        $template->update([
            'source_format' => DocumentTemplate::FORMAT_HTML,
            'docx_path' => null,
            'scanned_variables' => null,
        ]);

        $this->dispatch('toast', message: 'Template dikembalikan ke format PDF/HTML bawaan.', type: 'success');
    }

    public function updatedDocxUpload(mixed $file, DocxTemplateService $docxService): void
    {
        $this->docx_scan_result = null;
        if ($file === null) {
            return;
        }

        try {
            $scan = $docxService->inspectDocxFile($file->getRealPath());
            $this->docx_scan_result = $scan;

            if (trim($this->docx_template_name) === '') {
                $baseName = pathinfo((string) $file->getClientOriginalName(), PATHINFO_FILENAME);
                $this->docx_template_name = Str::headline(str_replace(['_', '-'], ' ', $baseName ?: 'Template Word'));
            }
        } catch (Throwable $e) {
            $this->addError('docx_upload', $e->getMessage());
        }
    }

    public function importDocxTemplate(DocxTemplateService $docxService, InstitutionAssetService $assetService): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $validated = $this->validate([
            'docx_template_type' => ['required', Rule::in([
                DocumentTemplate::TYPE_BKP,
                DocumentTemplate::TYPE_BKP_HONOR,
                DocumentTemplate::TYPE_NOTA,
                DocumentTemplate::TYPE_HONOR,
                DocumentTemplate::TYPE_BAST,
                DocumentTemplate::TYPE_SURAT_PESANAN,
                DocumentTemplate::TYPE_SURAT_PENAWARAN,
                DocumentTemplate::TYPE_CUSTOM,
            ])],
            'docx_template_name' => ['required', 'string', 'max:120'],
            'docx_upload' => ['required', 'file', 'mimes:docx', 'max:10240'],
        ], [
            'docx_template_name.required' => 'Nama template wajib diisi.',
            'docx_upload.required' => 'Pilih file Microsoft Word (.docx) terlebih dahulu.',
            'docx_upload.mimes' => 'File harus berformat .docx.',
        ]);

        $institution = Institution::query()->findOrFail($this->activeInstitutionId);
        $scan = $docxService->inspectDocxFile($this->docx_upload->getRealPath());
        $storedPath = $docxService->storeImportedDocx($institution, $this->docx_upload);

        $fieldSchema = $scan['custom_variables'] !== [] ? $scan['custom_variables'] : null;

        if ($this->editingDocxTemplateId !== null) {
            $target = DocumentTemplate::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->findOrFail($this->editingDocxTemplateId);

            if ($target->docx_path) {
                $shared = DocumentTemplate::query()
                    ->where('docx_path', $target->docx_path)
                    ->where('id', '!=', $target->id)
                    ->exists();
                if (! $shared) {
                    $assetService->deleteLocalFile($target->docx_path);
                }
            }

            $target->update([
                'source_format' => DocumentTemplate::FORMAT_DOCX,
                'template_name' => trim($validated['docx_template_name']),
                'field_schema' => $fieldSchema,
                'docx_path' => $storedPath,
                'scanned_variables' => $scan,
            ]);
            $msg = "Template \"{$target->template_name}\" berhasil diperbarui dari file Word (.docx).";
        } else {
            DocumentTemplate::query()->create([
                'institution_id' => $this->activeInstitutionId,
                'document_type' => $validated['docx_template_type'],
                'source_format' => DocumentTemplate::FORMAT_DOCX,
                'template_name' => trim($validated['docx_template_name']),
                'is_built_in' => false,
                'is_default' => false,
                'field_schema' => $fieldSchema,
                'docx_path' => $storedPath,
                'scanned_variables' => $scan,
                'configuration' => [
                    'nota_style' => 'kop_toko',
                    'show_store_stamp' => true,
                ],
            ]);
            $msg = 'Template Word (.docx) berhasil diimpor dan variabel otomatis dipetakan.';
        }

        $this->showDocxImportModal = false;
        $this->editingDocxTemplateId = null;
        $this->docx_upload = null;
        $this->docx_scan_result = null;

        $this->dispatch('toast', message: $msg, type: 'success');
    }

    /**
     * FR-13: Duplikat template Nota default menjadi varian baru khusus penyedia.
     */
    public function duplicateNotaTemplate(int $templateId): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $source = DocumentTemplate::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->where('document_type', DocumentTemplate::TYPE_NOTA)
            ->findOrFail($templateId);

        $copy = DocumentTemplate::query()->create([
            'institution_id' => $this->activeInstitutionId,
            'document_type' => DocumentTemplate::TYPE_NOTA,
            'source_format' => $source->source_format ?: DocumentTemplate::FORMAT_HTML,
            'template_name' => $source->template_name.' (Varian Penyedia)',
            'is_built_in' => false,
            'is_default' => false,
            'field_schema' => $source->field_schema,
            'docx_path' => $source->docx_path,
            'scanned_variables' => $source->scanned_variables,
            'configuration' => $source->configuration,
        ]);

        $this->dispatch('toast', message: "Varian template \"{$copy->template_name}\" berhasil dibuat.", type: 'success');
    }

    public function assignNotaTemplateToPenyedia(int $penyediaId, string $templateId): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $penyedia = Penyedia::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->where('tipe', Penyedia::TIPE_TOKO)
            ->findOrFail($penyediaId);

        $resolvedId = null;
        if ($templateId !== '') {
            $tpl = DocumentTemplate::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->where('document_type', DocumentTemplate::TYPE_NOTA)
                ->findOrFail((int) $templateId);
            $resolvedId = $tpl->id;
        }

        $penyedia->update(['nota_template_id' => $resolvedId]);
        $this->dispatch('toast', message: "Template Nota untuk {$penyedia->nama} diperbarui.", type: 'success');
    }

    public function deleteTemplate(int $templateId, InstitutionAssetService $assetService): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $template = DocumentTemplate::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->findOrFail($templateId);

        if ($template->isBuiltIn()) {
            $this->dispatch('toast', message: 'Template bawaan tidak dapat dihapus.', type: 'error');

            return;
        }

        if ($template->docx_path) {
            // Hapus file .docx fisik hanya jika tidak dipakai template lain
            $shared = DocumentTemplate::query()
                ->where('docx_path', $template->docx_path)
                ->where('id', '!=', $template->id)
                ->exists();
            if (! $shared) {
                $assetService->deleteLocalFile($template->docx_path);
            }
        }

        $template->delete();
        $this->dispatch('toast', message: 'Template dokumen berhasil dihapus.', type: 'success');
    }

    public function previewTemplate(int $templateId): void
    {
        if ($this->activeInstitutionId === null) {
            return;
        }

        $template = DocumentTemplate::query()
            ->where('institution_id', $this->activeInstitutionId)
            ->findOrFail($templateId);

        $this->previewTemplateId = $template->id;
        $this->previewTemplateName = $template->template_name;
        $this->showTemplatePreviewModal = true;
    }

    public function render(TransactionDocumentService $documentService, DocxTemplateService $docxService): View
    {
        $institution = $this->activeInstitutionId
            ? Institution::query()->with('setting')->find($this->activeInstitutionId)
            : null;

        // Bagian Atas: Template Dokumen Utama (BKP Belanja, BKP Honor, Nota Default, Honor, dan Template Kustom/Word — TANPA varian Nota khusus per penyedia)
        $mainTemplates = $this->activeInstitutionId === null
            ? collect()
            : DocumentTemplate::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->where(function ($q): void {
                    $q->whereIn('document_type', [
                        DocumentTemplate::TYPE_BKP,
                        DocumentTemplate::TYPE_BKP_HONOR,
                        DocumentTemplate::TYPE_HONOR,
                        DocumentTemplate::TYPE_BAST,
                        DocumentTemplate::TYPE_SURAT_PESANAN,
                        DocumentTemplate::TYPE_SURAT_PENAWARAN,
                        DocumentTemplate::TYPE_CUSTOM,
                    ])
                        ->orWhere(function ($notaQ): void {
                            $notaQ->where('document_type', DocumentTemplate::TYPE_NOTA)
                                ->where('is_built_in', true);
                        });
                })
                ->withCount('documentAttachments')
                ->orderByDesc('is_built_in')
                ->orderByRaw("CASE document_type WHEN 'bkp' THEN 1 WHEN 'bkp_honor' THEN 2 WHEN 'nota' THEN 3 WHEN 'honor' THEN 4 WHEN 'bast' THEN 5 WHEN 'surat_pesanan' THEN 6 WHEN 'surat_penawaran' THEN 7 ELSE 8 END")
                ->orderBy('id')
                ->get();

        // Bagian Bawah: Khusus Template Nota per Penyedia (FR-13)
        $defaultNotaTemplate = $this->activeInstitutionId === null
            ? null
            : DocumentTemplate::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->where('document_type', DocumentTemplate::TYPE_NOTA)
                ->where('is_default', true)
                ->first();

        $customNotaTemplates = $this->activeInstitutionId === null
            ? collect()
            : DocumentTemplate::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->where('document_type', DocumentTemplate::TYPE_NOTA)
                ->where('is_built_in', false)
                ->withCount('penyedia')
                ->orderBy('template_name')
                ->get();

        $tokoList = $this->activeInstitutionId === null
            ? collect()
            : Penyedia::query()
                ->with('notaTemplate')
                ->where('institution_id', $this->activeInstitutionId)
                ->where('tipe', Penyedia::TIPE_TOKO)
                ->orderBy('nama')
                ->get();

        $stats = [
            'total' => 0,
            'nota' => 0,
            'honor' => 0,
            'pending_tx' => 0,
        ];

        if ($this->activeInstitutionId !== null) {
            $baseGen = DocumentGeneration::query()
                ->whereHas('transaction', fn ($q) => $q->where('institution_id', $this->activeInstitutionId));

            $stats['total'] = (clone $baseGen)->count();
            $stats['nota'] = (clone $baseGen)->where('document_type', TransactionDocumentService::BRANCH_NOTA)->count();
            $stats['honor'] = (clone $baseGen)->where('document_type', TransactionDocumentService::BRANCH_HONOR)->count();
            $stats['pending_tx'] = Transaction::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->whereDoesntHave('documentGenerations')
                ->count();
        }

        $previewTemplateHtml = null;
        if ($this->showTemplatePreviewModal && $this->previewTemplateId !== null && $institution !== null) {
            $tpl = DocumentTemplate::query()
                ->where('institution_id', $institution->id)
                ->find($this->previewTemplateId);

            if ($tpl !== null) {
                $previewTemplateHtml = $documentService->renderTemplatePreviewHtml($tpl, $institution);
            }
        }

        return view('livewire.documents.index', [
            'institution' => $institution,
            'mainTemplates' => $mainTemplates,
            'defaultNotaTemplate' => $defaultNotaTemplate,
            'customNotaTemplates' => $customNotaTemplates,
            'tokoList' => $tokoList,
            'stats' => $stats,
            'previewTemplateHtml' => $previewTemplateHtml,
            'variableDictionary' => $docxService->variableDictionary(),
            'hasLibreOffice' => $docxService->resolveSofficeBinary() !== null,
        ])->layoutData([
            'title' => 'Dokumen',
            'subtitle' => 'Pengelolaan template BKP, Nota Default, Kustom/Word (.docx), dan Template Nota khusus per Penyedia.',
            'breadcrumbs' => [
                ['label' => 'Dokumen'],
            ],
        ]);
    }
}
