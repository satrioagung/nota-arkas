<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Institution extends Model
{
    use HasFactory;

    /** @var list<string> Slug yang dipesan oleh route sistem agar tidak bentrok dengan /{slug} publik */
    public const RESERVED_PUBLIC_SLUGS = [
        'login',
        'register',
        'logout',
        'lembaga',
        'data-arkas',
        'transaksi',
        'master-data',
        'penyedia',
        'dokumen',
        'buku-kas',
        'pengaturan',
        'backup',
        'up',
        'livewire',
        'build',
        'storage',
        'api',
        'admin',
    ];

    /** @var array<string, string> */
    public const CATEGORY_OPTIONS = [
        'Sekolah' => 'Sekolah / Madrasah',
        'Panitia Pembangunan / Revitalisasi' => 'Panitia Pembangunan / Revitalisasi (DAK)',
        'Yayasan / Lembaga Swasta' => 'Yayasan / Lembaga Pendidikan',
        'Lembaga Masyarakat / Lainnya' => 'Lembaga Masyarakat / Lainnya',
    ];

    /** @var array<string, string> */
    public const LEADER_TITLE_OPTIONS = [
        'Kepala Sekolah' => 'Kepala Sekolah',
        'Ketua Panitia' => 'Ketua Panitia',
        'Pimpinan Lembaga' => 'Pimpinan Lembaga',
        'Direktur' => 'Direktur',
        'Ketua' => 'Ketua',
    ];

    protected $fillable = [
        'name',
        'npsn',
        'address',
        'phone',
        'email',
        'education_level',
        'management_mode',
        'institution_category',
        'leader_title',
        'principal_name',
        'principal_nip',
        'treasurer_name',
        'treasurer_nip',
        'is_public_enabled',
        'public_slug',
    ];

    public function isManualMode(): bool
    {
        return ($this->management_mode ?? 'arkas') === 'manual';
    }

    public function resolvedLeaderTitle(): string
    {
        $title = trim((string) ($this->leader_title ?? ''));

        return $title !== '' ? $title : 'Kepala Sekolah';
    }

    protected function casts(): array
    {
        return [
            'is_public_enabled' => 'boolean',
        ];
    }

    public function suggestedPublicSlug(): string
    {
        $base = Str::slug((string) ($this->name ?: 'sekolah'));
        if ($base === '' || in_array($base, self::RESERVED_PUBLIC_SLUGS, true)) {
            $base = 'sekolah-'.($this->npsn ?: $this->id ?: Str::random(4));
        }

        $candidate = $base;
        $counter = 1;
        while (
            in_array($candidate, self::RESERVED_PUBLIC_SLUGS, true)
            || self::query()->where('public_slug', $candidate)->where('id', '!=', $this->id)->exists()
        ) {
            $suffix = $counter === 1 && $this->npsn ? preg_replace('/[^a-z0-9]+/', '', strtolower($this->npsn)) : (string) $counter;
            $candidate = "{$base}-{$suffix}";
            $counter++;
        }

        return $candidate;
    }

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
