<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InstitutionSetting extends Model
{
    use BelongsToInstitution;
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'letterhead_path',
        'logo_path',
        'stamp_path',
        'signature_path',
        'treasurer_signature_path',
        'paper_size',
        'paper_orientation',
        'document_settings',
    ];

    protected function casts(): array
    {
        return [
            'document_settings' => 'array',
        ];
    }
}
