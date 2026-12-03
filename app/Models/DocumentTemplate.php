<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentTemplate extends Model
{
    use BelongsToInstitution;
    use HasFactory;

    public const TYPE_BKP = 'bkp';

    public const TYPE_NOTA = 'nota';

    public const TYPE_HONOR = 'honor';

    public const TYPE_PAKET = 'paket';

    public const TYPE_CUSTOM = 'custom';

    protected $fillable = [
        'institution_id',
        'document_type',
        'template_name',
        'is_built_in',
        'field_schema',
        'configuration',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_built_in' => 'boolean',
            'field_schema' => 'array',
            'configuration' => 'array',
            'is_default' => 'boolean',
        ];
    }

    public function penyedia(): HasMany
    {
        return $this->hasMany(Penyedia::class, 'nota_template_id');
    }

    public function documentAttachments(): HasMany
    {
        return $this->hasMany(TransactionDocumentAttachment::class, 'template_id');
    }

    public function isCustom(): bool
    {
        return $this->document_type === self::TYPE_CUSTOM;
    }

    public function isBuiltIn(): bool
    {
        return (bool) $this->is_built_in;
    }

    public function typeLabel(): string
    {
        return match ($this->document_type) {
            self::TYPE_BKP => 'BKP',
            self::TYPE_NOTA => 'Nota',
            self::TYPE_HONOR => 'Honor',
            self::TYPE_PAKET => 'Paket',
            self::TYPE_CUSTOM => 'Kustom',
            default => strtoupper($this->document_type),
        };
    }
}
