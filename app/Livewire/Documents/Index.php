<?php

namespace App\Livewire\Documents;

use App\Models\DocumentGeneration;
use App\Models\DocumentTemplate;
use App\Models\Institution;
use App\Models\Transaction;
use App\Services\InstitutionContext;
use App\Services\TransactionDocumentService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Dokumen')]
class Index extends Component
{
    use WithPagination;

    public ?int $activeInstitutionId = null;

    public string $search = '';

    public string $filterType = '';

    // FR-10: Modal Tambah / Edit Template (Kustom & Layout)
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

    // Preview Template Modal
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
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterType(): void
    {
        $this->resetPage();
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

    /**
     * FR-13: Duplikat template Nota menjadi varian baru yang bisa dipasangkan ke Penyedia tertentu.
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
            'template_name' => $source->template_name.' (Salinan)',
            'is_built_in' => false,
            'is_default' => false,
            'field_schema' => null,
            'configuration' => $source->configuration,
        ]);

        $this->dispatch('toast', message: "Template \"{$copy->template_name}\" berhasil dibuat.", type: 'success');
    }

    public function deleteTemplate(int $templateId): void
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

    public function render(TransactionDocumentService $documentService): View
    {
        $institution = $this->activeInstitutionId
            ? Institution::query()->with('setting')->find($this->activeInstitutionId)
            : null;

        $templates = $this->activeInstitutionId === null
            ? collect()
            : DocumentTemplate::query()
                ->where('institution_id', $this->activeInstitutionId)
                ->whereIn('document_type', [
                    DocumentTemplate::TYPE_BKP,
                    DocumentTemplate::TYPE_NOTA,
                    DocumentTemplate::TYPE_HONOR,
                    DocumentTemplate::TYPE_CUSTOM,
                ])
                ->withCount(['penyedia', 'documentAttachments'])
                ->orderByDesc('is_built_in')
                ->orderByRaw("CASE document_type WHEN 'bkp' THEN 1 WHEN 'nota' THEN 2 WHEN 'honor' THEN 3 ELSE 4 END")
                ->orderBy('id')
                ->get();

        $generations = $this->activeInstitutionId === null
            ? DocumentGeneration::query()->whereRaw('1 = 0')->paginate(15)
            : DocumentGeneration::query()
                ->with(['transaction.penyedia', 'transaction.attachments'])
                ->whereHas('transaction', function ($q): void {
                    $q->where('institution_id', $this->activeInstitutionId)
                        ->when($this->search !== '', function ($txQ): void {
                            $term = '%'.trim($this->search).'%';
                            $txQ->where(function ($sub) use ($term): void {
                                $sub->where('receipt_number', 'like', $term)
                                    ->orWhere('no_nota', 'like', $term)
                                    ->orWhere('description', 'like', $term);
                            });
                        });
                })
                ->when($this->filterType !== '', fn ($q) => $q->where('document_type', $this->filterType))
                ->latest('generated_at')
                ->latest('id')
                ->paginate(15);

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
            'templates' => $templates,
            'generations' => $generations,
            'stats' => $stats,
            'previewTemplateHtml' => $previewTemplateHtml,
        ])->layoutData([
            'title' => 'Dokumen',
            'subtitle' => 'Pengelolaan template dokumen (BKP, Nota, Honor, Kustom) dan riwayat arsip yang sudah digenerate.',
            'breadcrumbs' => [
                ['label' => 'Dokumen'],
            ],
        ]);
    }
}
