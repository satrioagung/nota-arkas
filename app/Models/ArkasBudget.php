<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ArkasBudget extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'source_anggaran_id',
        'tahun_anggaran',
        'id_ref_sumber_dana',
        'sumber_dana_kode',
        'sumber_dana_name',
        'pagu_jumlah',
        'is_approve',
        'is_aktif',
        'is_revisi',
        'principal_name',
        'principal_nip',
        'treasurer_name',
        'treasurer_nip',
        'wilayah_desa',
        'wilayah_kecamatan',
        'wilayah_kabupaten',
        'wilayah_provinsi',
        'aktivasi_periods',
    ];

    protected function casts(): array
    {
        return [
            'tahun_anggaran' => 'integer',
            'id_ref_sumber_dana' => 'integer',
            'pagu_jumlah' => 'decimal:2',
            'is_approve' => 'boolean',
            'is_aktif' => 'boolean',
            'is_revisi' => 'integer',
            'aktivasi_periods' => 'array',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(ArkasLedgerEntry::class);
    }
}
