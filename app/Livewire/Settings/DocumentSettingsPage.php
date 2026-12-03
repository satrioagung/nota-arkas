<?php

namespace App\Livewire\Settings;

use App\Models\Institution;
use App\Services\InstitutionAssetService;
use App\Services\InstitutionContext;
use App\Services\InstitutionService;
use App\Services\TransactionDocumentService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('components.layouts.app')]
#[Title('Pengaturan Dokumen & Template')]
class DocumentSettingsPage extends Component
{
    use WithFileUploads;

    public ?int $activeInstitutionId = null;

    public string $activeTab = 'assets'; // 'assets' | 'layout' | 'preview'

    // Identitas penanggung jawab lembaga
    public string $principal_name = '';

    public string $principal_nip = '';

    public string $treasurer_name = '';

    public string $treasurer_nip = '';

    // Upload aset dokumen (storage lokal, PNG transparan untuk stempel & TTD)
    public mixed $logo_upload = null;

    public mixed $letterhead_upload = null;

    public mixed $stamp_upload = null;

    public mixed $signature_upload = null;

    public mixed $treasurer_signature_upload = null;

    public ?string $logo_path = null;

    public ?string $letterhead_path = null;

    public ?string $stamp_path = null;

    public ?string $signature_path = null;

    public ?string $treasurer_signature_path = null;

    // Pengaturan kertas, font & tata letak
    public string $paper_size = 'A4';

    public string $paper_orientation = 'portrait';

    public string $photo_orientation = 'portrait';

    public int $margin_top = 15;

    public int $margin_right = 15;

    public int $margin_bottom = 15;

    public int $margin_left = 15;

    public string $font_family = 'dejavusans';

    public int $font_size = 10;

    public string $letterhead_mode = 'auto';

    public string $letterhead_text = '';

    public string $kop_position = 'center';

    public string $stamp_position = 'left';

    public string $signature_position = 'split';

    public string $element_spacing = 'normal';

    public string $nota_style = 'kop_toko';

    public bool $show_nip = true;

    public bool $show_stamp = false;

    public bool $show_signatures = true;

    public bool $show_store_stamp = true;

    public string $city = '';

    public string $footer_text = '';

    public function mount(InstitutionContext $context, InstitutionService $institutionService): void
    {
        $this->activeInstitutionId = $context->id();
        $this->loadActiveInstitution($institutionService);
    }

    #[On('institution-switched')]
    #[On('institutions-updated')]
    public function syncInstitution(InstitutionContext $context, InstitutionService $institutionService): void
    {
        $this->activeInstitutionId = $context->id();
        $this->loadActiveInstitution($institutionService);
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['assets', 'layout', 'preview'], true)) {
            $this->activeTab = $tab;
        }
    }

    public function removeAsset(
        string $assetType,
        InstitutionAssetService $assetService,
        InstitutionService $institutionService,
    ): void {
        $institution = $this->getActiveInstitution();
        $column = InstitutionAssetService::ASSET_COLUMNS[$assetType] ?? null;

        if ($institution === null || $column === null) {
            return;
        }

        $currentPath = $institution->setting?->{$column};
        if ($currentPath) {
            $assetService->deleteLocalFile($currentPath);
        }

        $institutionService->updateSettings($institution, [$column => null]);
        $this->loadActiveInstitution($institutionService);
        $this->dispatch('toast', message: 'Aset gambar berhasil dihapus.', type: 'success');
    }

    public function save(InstitutionService $institutionService, InstitutionAssetService $assetService): void
    {
        $institution = $this->getActiveInstitution();
        if ($institution === null) {
            return;
        }

        $validated = $this->validate([
            'principal_name' => ['nullable', 'string', 'max:120'],
            'principal_nip' => ['nullable', 'string', 'max:40'],
            'treasurer_name' => ['nullable', 'string', 'max:120'],
            'treasurer_nip' => ['nullable', 'string', 'max:40'],
            'logo_upload' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'letterhead_upload' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'stamp_upload' => ['nullable', 'image', 'mimes:png', 'max:4096'],
            'signature_upload' => ['nullable', 'image', 'mimes:png', 'max:4096'],
            'treasurer_signature_upload' => ['nullable', 'image', 'mimes:png', 'max:4096'],
            'paper_size' => ['required', Rule::in(['A4', 'F4'])],
            'paper_orientation' => ['required', Rule::in(['portrait', 'landscape'])],
            'photo_orientation' => ['required', Rule::in(['portrait', 'landscape'])],
            'margin_top' => ['required', 'integer', 'min:5', 'max:40'],
            'margin_right' => ['required', 'integer', 'min:5', 'max:40'],
            'margin_bottom' => ['required', 'integer', 'min:5', 'max:40'],
            'margin_left' => ['required', 'integer', 'min:5', 'max:40'],
            'font_family' => ['required', Rule::in(['dejavusans', 'dejavuserif', 'dejavusansmono'])],
            'font_size' => ['required', 'integer', 'min:8', 'max:14'],
            'letterhead_mode' => ['required', Rule::in(['auto', 'image'])],
            'letterhead_text' => ['nullable', 'string', 'max:500'],
            'kop_position' => ['required', Rule::in(['center', 'left', 'banner'])],
            'stamp_position' => ['required', Rule::in(['left', 'center', 'right'])],
            'signature_position' => ['required', Rule::in(['split', 'swapped', 'right_only'])],
            'element_spacing' => ['required', Rule::in(['compact', 'normal', 'spacious'])],
            'nota_style' => ['required', Rule::in(TransactionDocumentService::NOTA_STYLES)],
            'show_nip' => ['boolean'],
            'show_stamp' => ['boolean'],
            'show_signatures' => ['boolean'],
            'show_store_stamp' => ['boolean'],
            'city' => ['nullable', 'string', 'max:80'],
            'footer_text' => ['nullable', 'string', 'max:255'],
        ], [
            'stamp_upload.mimes' => 'Stempel sekolah harus berupa file PNG transparan.',
            'signature_upload.mimes' => 'Tanda tangan Kepala Sekolah harus berupa file PNG transparan.',
            'treasurer_signature_upload.mimes' => 'Tanda tangan Bendahara harus berupa file PNG transparan.',
        ]);

        $institutionService->update($institution, [
            'principal_name' => $this->nullableTrim($validated['principal_name']),
            'principal_nip' => $this->nullableTrim($validated['principal_nip']),
            'treasurer_name' => $this->nullableTrim($validated['treasurer_name']),
            'treasurer_nip' => $this->nullableTrim($validated['treasurer_nip']),
        ]);

        $settingPayload = [
            'paper_size' => $validated['paper_size'],
            'paper_orientation' => $validated['paper_orientation'],
            'document_settings' => [
                'city' => $this->nullableTrim($validated['city']),
                'footer_text' => $this->nullableTrim($validated['footer_text']),
                'show_nip' => $validated['show_nip'],
                'show_stamp' => $validated['show_stamp'],
                'show_signatures' => $validated['show_signatures'],
                'show_store_stamp' => $validated['show_store_stamp'],
                'letterhead_mode' => $validated['letterhead_mode'],
                'letterhead_text' => $this->nullableTrim($validated['letterhead_text']),
                'font_family' => $validated['font_family'],
                'font_size' => (int) $validated['font_size'],
                'kop_position' => $validated['kop_position'],
                'stamp_position' => $validated['stamp_position'],
                'signature_position' => $validated['signature_position'],
                'element_spacing' => $validated['element_spacing'],
                'nota_style' => $validated['nota_style'],
                'photo_orientation' => $validated['photo_orientation'],
                'margins' => [
                    'top' => (int) $validated['margin_top'],
                    'right' => (int) $validated['margin_right'],
                    'bottom' => (int) $validated['margin_bottom'],
                    'left' => (int) $validated['margin_left'],
                ],
            ],
        ];

        $uploadMap = [
            'logo' => $this->logo_upload,
            'letterhead' => $this->letterhead_upload,
            'stamp' => $this->stamp_upload,
            'signature' => $this->signature_upload,
            'treasurer_signature' => $this->treasurer_signature_upload,
        ];

        $existingSetting = $institution->setting;
        foreach ($uploadMap as $type => $file) {
            if ($file === null) {
                continue;
            }

            $column = InstitutionAssetService::ASSET_COLUMNS[$type];
            $oldPath = $existingSetting?->{$column};
            if ($oldPath) {
                $assetService->deleteLocalFile($oldPath);
            }

            $settingPayload[$column] = $assetService->storeInstitutionAsset($institution, $type, $file, true);
        }

        $institutionService->updateSettings($institution, $settingPayload);
        $this->resetUploads();
        $this->loadActiveInstitution($institutionService);

        $this->dispatch('toast', message: 'Pengaturan dokumen & template berhasil disimpan.', type: 'success');
    }

    private function loadActiveInstitution(InstitutionService $institutionService): void
    {
        $institution = $this->getActiveInstitution();
        if ($institution === null) {
            return;
        }

        $institution->loadMissing('setting');
        $setting = $institution->setting;
        $doc = array_replace_recursive($institutionService->defaultDocumentSettings(), $setting?->document_settings ?? []);

        $this->principal_name = (string) ($institution->principal_name ?? '');
        $this->principal_nip = (string) ($institution->principal_nip ?? '');
        $this->treasurer_name = (string) ($institution->treasurer_name ?? '');
        $this->treasurer_nip = (string) ($institution->treasurer_nip ?? '');

        $this->logo_path = $setting?->logo_path;
        $this->letterhead_path = $setting?->letterhead_path;
        $this->stamp_path = $setting?->stamp_path;
        $this->signature_path = $setting?->signature_path;
        $this->treasurer_signature_path = $setting?->treasurer_signature_path;

        $this->paper_size = (string) ($setting?->paper_size ?? 'A4');
        $this->paper_orientation = (string) ($setting?->paper_orientation ?? 'portrait');
        $this->photo_orientation = (string) ($doc['photo_orientation'] ?? 'portrait');

        $margins = $doc['margins'] ?? [];
        $this->margin_top = (int) ($margins['top'] ?? 15);
        $this->margin_right = (int) ($margins['right'] ?? 15);
        $this->margin_bottom = (int) ($margins['bottom'] ?? 15);
        $this->margin_left = (int) ($margins['left'] ?? 15);

        $this->font_family = (string) ($doc['font_family'] ?? 'dejavusans');
        $this->font_size = (int) ($doc['font_size'] ?? 10);
        $this->letterhead_mode = (string) ($doc['letterhead_mode'] ?? 'auto');
        $this->letterhead_text = (string) ($doc['letterhead_text'] ?? '');
        $this->kop_position = (string) ($doc['kop_position'] ?? 'center');
        $this->stamp_position = (string) ($doc['stamp_position'] ?? 'left');
        $this->signature_position = (string) ($doc['signature_position'] ?? 'split');
        $this->element_spacing = (string) ($doc['element_spacing'] ?? 'normal');
        $this->nota_style = (string) ($doc['nota_style'] ?? 'kop_toko');
        $this->show_nip = (bool) ($doc['show_nip'] ?? true);
        $this->show_stamp = (bool) ($doc['show_stamp'] ?? false);
        $this->show_signatures = (bool) ($doc['show_signatures'] ?? true);
        $this->show_store_stamp = (bool) ($doc['show_store_stamp'] ?? true);
        $this->city = (string) ($doc['city'] ?? '');
        $this->footer_text = (string) ($doc['footer_text'] ?? '');
    }

    private function resetUploads(): void
    {
        $this->logo_upload = null;
        $this->letterhead_upload = null;
        $this->stamp_upload = null;
        $this->signature_upload = null;
        $this->treasurer_signature_upload = null;
    }

    private function getActiveInstitution(): ?Institution
    {
        if ($this->activeInstitutionId === null) {
            return null;
        }

        return Institution::query()->with('setting')->find($this->activeInstitutionId);
    }

    private function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    public function render(TransactionDocumentService $documentService): View
    {
        $institution = $this->getActiveInstitution();
        $previewHtml = null;

        if ($institution !== null && $this->activeTab === 'preview') {
            $sampleTx = $documentService->buildSampleTransactionForPreview($institution);
            $previewHtml = $documentService->renderPreviewHtml($sampleTx, null, [
                'paper_size' => $this->paper_size,
                'paper_orientation' => $this->paper_orientation,
                'photo_orientation' => $this->photo_orientation,
                'font_family' => $this->font_family,
                'font_size' => $this->font_size,
                'letterhead_mode' => $this->letterhead_mode,
                'letterhead_text' => $this->nullableTrim($this->letterhead_text),
                'kop_position' => $this->kop_position,
                'stamp_position' => $this->stamp_position,
                'signature_position' => $this->signature_position,
                'element_spacing' => $this->element_spacing,
                'nota_style' => $this->nota_style,
                'show_nip' => $this->show_nip,
                'show_stamp' => $this->show_stamp,
                'show_signatures' => $this->show_signatures,
                'show_store_stamp' => $this->show_store_stamp,
                'city' => $this->nullableTrim($this->city),
                'footer_text' => $this->nullableTrim($this->footer_text),
            ]);
        }

        return view('livewire.settings.document-settings-page', [
            'institution' => $institution,
            'previewHtml' => $previewHtml,
        ])->layoutData([
            'title' => 'Pengaturan',
            'subtitle' => 'Konfigurasi kop sekolah, logo, stempel PNG transparan, tanda tangan, kertas, dan tata letak PDF.',
            'breadcrumbs' => [
                ['label' => 'Pengaturan'],
            ],
        ]);
    }
}
