<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Penyedia extends Model
{
    use BelongsToInstitution;
    use HasFactory;

    public const TIPE_TOKO = 'toko';

    public const TIPE_PERORANGAN = 'perorangan';

    protected $table = 'penyedia';

    protected $fillable = [
        'institution_id',
        'tipe',
        'nama',
        'deskripsi',
        'owner',
        'nip_nuptk',
        'hp',
        'address',
        'npwp',
        'rekening_bank',
        'kop',
        'stempel',
        'nota_template_id',
    ];

    public function notaTemplate(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'nota_template_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'penyedia_id');
    }

    public function scopeToko(Builder $query): Builder
    {
        return $query->where('tipe', self::TIPE_TOKO);
    }

    public function scopePerorangan(Builder $query): Builder
    {
        return $query->where('tipe', self::TIPE_PERORANGAN);
    }

    public function isPerorangan(): bool
    {
        return $this->tipe === self::TIPE_PERORANGAN;
    }

    public function isToko(): bool
    {
        return $this->tipe !== self::TIPE_PERORANGAN;
    }
}
