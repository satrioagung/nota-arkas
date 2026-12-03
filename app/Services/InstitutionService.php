<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\InstitutionSetting;
use DomainException;
use Illuminate\Support\Facades\DB;

class InstitutionService
{
    public function __construct(
        private readonly InstitutionContext $context,
    ) {}

    public function create(array $data): Institution
    {
        return DB::transaction(function () use ($data): Institution {
            $institution = Institution::query()->create($data);

            $institution->setting()->create([
                'paper_size' => 'A4',
                'paper_orientation' => 'portrait',
                'document_settings' => $this->defaultDocumentSettings(),
            ]);

            foreach ($this->defaultTemplates() as $template) {
                $institution->documentTemplates()->create($template);
            }

            if ($this->context->id() === null) {
                $this->context->setActive($institution);
            }

            return $institution->load('setting');
        });
    }

    public function update(Institution $institution, array $data): Institution
    {
        return DB::transaction(function () use ($institution, $data): Institution {
            $institution->update($data);

            return $institution->fresh(['setting']);
        });
    }

    public function updateSettings(Institution $institution, array $data): InstitutionSetting
    {
        return DB::transaction(function () use ($institution, $data): InstitutionSetting {
            $setting = $institution->setting()->firstOrCreate(
                ['institution_id' => $institution->id],
                [
                    'paper_size' => 'A4',
                    'paper_orientation' => 'portrait',
                    'document_settings' => $this->defaultDocumentSettings(),
                ]
            );

            $mergedDocumentSettings = array_replace_recursive(
                $this->defaultDocumentSettings(),
                $setting->document_settings ?? [],
                $data['document_settings'] ?? []
            );

            $setting->update([
                'letterhead_path' => $data['letterhead_path'] ?? $setting->letterhead_path,
                'stamp_path' => $data['stamp_path'] ?? $setting->stamp_path,
                'signature_path' => $data['signature_path'] ?? $setting->signature_path,
                'paper_size' => $data['paper_size'] ?? $setting->paper_size,
                'paper_orientation' => $data['paper_orientation'] ?? $setting->paper_orientation,
                'document_settings' => $mergedDocumentSettings,
            ]);

            return $setting->fresh();
        });
    }

    public function delete(Institution $institution): void
    {
        DB::transaction(function () use ($institution): void {
            if ($institution->hasProtectedRecords()) {
                throw new DomainException(
                    'Lembaga tidak dapat dihapus karena masih memiliki transaksi atau riwayat impor ARKAS.'
                );
            }

            $wasActive = $this->context->id() === $institution->id;

            $institution->delete();

            if ($wasActive) {
                $this->context->clear();
                $this->context->id();
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultDocumentSettings(): array
    {
        return [
            'city' => null,
            'show_nip' => true,
            'show_stamp' => false,
            'footer_text' => null,
            'margins' => [
                'top' => 15,
                'right' => 15,
                'bottom' => 15,
                'left' => 15,
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function defaultTemplates(): array
    {
        return [
            [
                'document_type' => 'bkp',
                'template_name' => 'Template BKP Standar',
                'configuration' => ['show_letterhead' => true, 'show_signatures' => true],
                'is_default' => true,
            ],
            [
                'document_type' => 'nota',
                'template_name' => 'Template Nota Pembelian Standar',
                'configuration' => ['show_items' => true, 'show_tax' => true],
                'is_default' => true,
            ],
            [
                'document_type' => 'honor',
                'template_name' => 'Template Tanda Terima Honor / Gaji',
                'configuration' => ['show_nip' => true, 'show_terbilang' => true],
                'is_default' => true,
            ],
            [
                'document_type' => 'paket',
                'template_name' => 'Paket Lengkap BKP + Nota + Dokumentasi',
                'configuration' => ['include_bkp' => true, 'include_nota' => true, 'include_photos' => true],
                'is_default' => true,
            ],
        ];
    }
}
