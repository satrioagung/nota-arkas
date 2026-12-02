<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DocumentTemplate extends Model
{
    use BelongsToInstitution;
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'document_type',
        'template_name',
        'configuration',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'configuration' => 'array',
            'is_default' => 'boolean',
        ];
    }
}
