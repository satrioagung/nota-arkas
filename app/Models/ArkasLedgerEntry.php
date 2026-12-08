<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArkasLedgerEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'arkas_budget_id',
        'source_anggaran_id',
        'tahun_anggaran',
        'bulan',
        'id_ref_bku',
        'kode_bku',
        'tanggal_transaksi',
        'kode_kegiatan',
        'nama_kegiatan',
        'snp_kode',
        'snp_nama',
        'sub_program_kode',
        'sub_program_nama',
        'kode_rekening',
        'nama_rekening',
        'no_bukti',
        'uraian',
        'saldo',
        'is_ppn',
        'is_pph_21',
        'is_pph_22',
        'is_pph_23',
        'is_pph_4',
        'is_sspd',
        'source_kas_umum_id',
        'parent_id_kas_umum',
        'source_create_date',
    ];

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'bulan' => 'integer',
            'id_ref_bku' => 'integer',
            'tanggal_transaksi' => 'date',
            'saldo' => 'decimal:2',
            'is_ppn' => 'decimal:2',
            'is_pph_21' => 'decimal:2',
            'is_pph_22' => 'decimal:2',
            'is_pph_23' => 'decimal:2',
            'is_pph_4' => 'decimal:2',
            'is_sspd' => 'decimal:2',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(ArkasBudget::class, 'arkas_budget_id');
    }
}
