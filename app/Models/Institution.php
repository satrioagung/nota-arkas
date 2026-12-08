<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Institution extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'npsn',
        'address',
        'phone',
        'email',
        'education_level',
        'principal_name',
        'principal_nip',
        'treasurer_name',
        'treasurer_nip',
    ];

    public function setting(): HasOne
    {
        return $this->hasOne(InstitutionSetting::class);
    }

    public function importBatches(): HasMany
    {
        return $this->hasMany(ImportBatch::class);
    }

    public function penyedia(): HasMany
    {
        return $this->hasMany(Penyedia::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function documentTemplates(): HasMany
    {
        return $this->hasMany(DocumentTemplate::class);
    }

    public function arkasBudgets(): HasMany
    {
        return $this->hasMany(ArkasBudget::class);
    }

    public function arkasLedgerEntries(): HasMany
    {
        return $this->hasMany(ArkasLedgerEntry::class);
    }

    public function hasProtectedRecords(): bool
    {
        return $this->transactions()->exists() || $this->importBatches()->exists();
    }
}
