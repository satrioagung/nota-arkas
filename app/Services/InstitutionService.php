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
                'letterhead_path' => array_key_exists('letterhead_path', $data) ? $data['letterhead_path'] : $setting->letterhead_path,
                'logo_path' => array_key_exists('logo_path', $data) ? $data['logo_path'] : $setting->logo_path,
                'stamp_path' => array_key_exists('stamp_path', $data) ? $data['stamp_path'] : $setting->stamp_path,
                'signature_path' => array_key_exists('signature_path', $data) ? $data['signature_path'] : $setting->signature_path,
                'treasurer_signature_path' => array_key_exists('treasurer_signature_path', $data) ? $data['treasurer_signature_path'] : $setting->treasurer_signature_path,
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
    public function defaultDocumentSettings(): array
    {
        return [
            'city' => null,
            'show_nip' => true,
            'show_stamp' => false,
            'show_signatures' => true,
            'show_store_stamp' => true,
            'footer_text' => null,
            'letterhead_mode' => 'auto',
            'letterhead_text' => null,
            'font_family' => 'dejavusans',
            'font_size' => 10,
            'kop_position' => 'center',
            'stamp_position' => 'left',
            'signature_position' => 'split',
            'element_spacing' => 'normal',
            'nota_style' => 'kop_toko',
            'photo_orientation' => 'portrait',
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
                'source_format' => 'html',
                'template_name' => 'BKP Belanja (Bukti Kas Pengeluaran)',
                'is_built_in' => true,
                'field_schema' => null,
                'configuration' => [
                    'show_letterhead' => false,
                    'show_signatures' => true,
                    'show_stamp' => false,
                    'show_nip' => true,
                    'receipt_ack_text' => 'Barang Tersebut Telah diterima dengan cukup baik',
                ],
                'is_default' => true,
            ],
            [
                'document_type' => 'bkp_honor',
                'source_format' => 'html',
                'template_name' => 'BKP Honor (Bukti Kas Pengeluaran Honor)',
                'is_built_in' => true,
                'field_schema' => null,
                'configuration' => [
                    'show_letterhead' => false,
                    'show_signatures' => true,
                    'show_stamp' => false,
                    'show_nip' => true,
                    'receipt_ack_text' => 'Uang tersebut sudah diterima dengan cukup baik',
                ],
                'is_default' => true,
            ],
            [
                'document_type' => 'nota',
                'source_format' => 'html',
                'template_name' => 'Nota Pembelian',
                'is_built_in' => true,
                'field_schema' => null,
                'configuration' => [
                    'nota_style' => 'kop_toko',
                    'show_store_stamp' => true,
                    'show_items' => true,
                    'show_tax' => true,
                ],
                'is_default' => true,
            ],
            [
                'document_type' => 'honor',
                'source_format' => 'html',
                'template_name' => 'Tanda Terima Honor',
                'is_built_in' => true,
                'field_schema' => null,
                'configuration' => [
                    'show_nip' => true,
                    'show_terbilang' => true,
                    'show_stamp' => false,
                ],
                'is_default' => true,
            ],
            [
                'document_type' => 'bast',
                'source_format' => 'html',
                'template_name' => 'Berita Acara Serah Terima (BAST)',
                'is_built_in' => true,
                'field_schema' => null,
                'configuration' => [
                    'show_store_stamp' => true,
                    'show_signatures' => true,
                    'show_nip' => true,
                    'min_rows' => 5,
                ],
                'is_default' => true,
            ],
            [
                'document_type' => 'surat_pesanan',
                'source_format' => 'html',
                'template_name' => 'Surat Pesanan Barang / Jasa',
                'is_built_in' => true,
                'field_schema' => null,
                'configuration' => [
                    'show_letterhead' => true,
                    'show_signatures' => true,
                    'show_stamp' => false,
                    'show_nip' => true,
                    'min_rows' => 5,
                ],
                'is_default' => true,
            ],
            [
                'document_type' => 'surat_penawaran',
                'source_format' => 'html',
                'template_name' => 'Surat Penawaran Harga',
                'is_built_in' => true,
                'field_schema' => null,
                'configuration' => [
                    'show_store_stamp' => true,
                    'show_signatures' => true,
                    'min_rows' => 5,
                ],
                'is_default' => true,
            ],
            [
                'document_type' => 'paket',
                'source_format' => 'html',
                'template_name' => 'Paket Lengkap BKP + Nota + Dokumentasi',
                'is_built_in' => true,
                'field_schema' => null,
                'configuration' => [
                    'include_bkp' => true,
                    'include_nota' => true,
                    'include_photos' => true,
                ],
                'is_default' => true,
            ],
        ];
    }
}
