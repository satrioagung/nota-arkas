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

    public const TYPE_BKP_HONOR = 'bkp_honor';

    public const TYPE_NOTA = 'nota';

    public const TYPE_HONOR = 'honor';

    public const TYPE_BAST = 'bast';

    public const TYPE_SURAT_PESANAN = 'surat_pesanan';

    public const TYPE_SURAT_PENAWARAN = 'surat_penawaran';

    public const TYPE_PAKET = 'paket';

    public const TYPE_CUSTOM = 'custom';

    public const FORMAT_HTML = 'html';

    public const FORMAT_DOCX = 'docx';

    protected $fillable = [
        'institution_id',
        'document_type',
        'source_format',
        'template_name',
        'is_built_in',
        'field_schema',
        'docx_path',
        'scanned_variables',
        'configuration',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_built_in' => 'boolean',
            'field_schema' => 'array',
            'scanned_variables' => 'array',
            'configuration' => 'array',
            'is_default' => 'boolean',
        ];
    }

    public function isDocx(): bool
    {
        return $this->source_format === self::FORMAT_DOCX && ! empty($this->docx_path);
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
            self::TYPE_BKP => 'BKP Belanja',
            self::TYPE_BKP_HONOR => 'BKP Honor',
            self::TYPE_NOTA => 'Nota',
            self::TYPE_HONOR => 'Tanda Terima Honor',
            self::TYPE_BAST => 'BAST',
            self::TYPE_SURAT_PESANAN => 'Surat Pesanan',
            self::TYPE_SURAT_PENAWARAN => 'Surat Penawaran',
            self::TYPE_PAKET => 'Paket',
            self::TYPE_CUSTOM => 'Kustom',
            default => strtoupper($this->document_type),
        };
    }
}
