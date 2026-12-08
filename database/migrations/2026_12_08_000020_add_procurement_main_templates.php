<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $institutions = DB::table('institutions')->select('id')->get();

        $templates = [
            [
                'document_type' => 'bast',
                'template_name' => 'Berita Acara Serah Terima (BAST)',
                'configuration' => [
                    'show_store_stamp' => true,
                    'show_signatures' => true,
                    'show_nip' => true,
                    'min_rows' => 5,
                ],
            ],
            [
                'document_type' => 'surat_pesanan',
                'template_name' => 'Surat Pesanan Barang / Jasa',
                'configuration' => [
                    'show_letterhead' => true,
                    'show_signatures' => true,
                    'show_stamp' => false,
                    'show_nip' => true,
                    'min_rows' => 5,
                ],
            ],
            [
                'document_type' => 'surat_penawaran',
                'template_name' => 'Surat Penawaran Harga',
                'configuration' => [
                    'show_store_stamp' => true,
                    'show_signatures' => true,
                    'min_rows' => 5,
                ],
            ],
        ];

        foreach ($institutions as $inst) {
            foreach ($templates as $tpl) {
                $exists = DB::table('document_templates')
                    ->where('institution_id', $inst->id)
                    ->where('document_type', $tpl['document_type'])
                    ->exists();

                if (! $exists) {
                    DB::table('document_templates')->insert([
                        'institution_id' => $inst->id,
                        'document_type' => $tpl['document_type'],
                        'source_format' => 'html',
                        'template_name' => $tpl['template_name'],
                        'is_built_in' => true,
                        'field_schema' => null,
                        'docx_path' => null,
                        'scanned_variables' => null,
                        'configuration' => json_encode($tpl['configuration']),
                        'is_default' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('document_templates')
            ->whereIn('document_type', ['bast', 'surat_pesanan', 'surat_penawaran'])
            ->where('is_built_in', true)
            ->delete();
    }
};
