<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $institutions = DB::table('institutions')->select('id')->get();

        foreach ($institutions as $inst) {
            // Rapikan nama BKP belanja agar jelas perbedaannya dengan BKP Honor
            DB::table('document_templates')
                ->where('institution_id', $inst->id)
                ->where('document_type', 'bkp')
                ->where('is_built_in', true)
                ->update([
                    'template_name' => 'BKP Belanja (Bukti Kas Pengeluaran)',
                    'updated_at' => $now,
                ]);

            $existsHonorBkp = DB::table('document_templates')
                ->where('institution_id', $inst->id)
                ->where('document_type', 'bkp_honor')
                ->exists();

            if (! $existsHonorBkp) {
                DB::table('document_templates')->insert([
                    'institution_id' => $inst->id,
                    'document_type' => 'bkp_honor',
                    'source_format' => 'html',
                    'template_name' => 'BKP Honor (Bukti Kas Pengeluaran Honor)',
                    'is_built_in' => true,
                    'field_schema' => null,
                    'docx_path' => null,
                    'scanned_variables' => null,
                    'configuration' => json_encode([
                        'show_letterhead' => false,
                        'show_signatures' => true,
                        'show_stamp' => false,
                        'show_nip' => true,
                        'receipt_ack_text' => 'Uang tersebut sudah diterima dengan cukup baik',
                    ]),
                    'is_default' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('document_templates')
            ->where('document_type', 'bkp_honor')
            ->where('is_built_in', true)
            ->delete();
    }
};
