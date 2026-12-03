<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    use BelongsToInstitution;
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'original_filename',
        'source_hash',
        'academic_year',
        'total_records',
        'imported_records',
        'updated_records',
        'skipped_records',
        'conflict_records',
        'missing_records',
        'sync_summary',
        'status',
        'imported_at',
    ];

    protected function casts(): array
    {
        return [
            'academic_year' => 'integer',
            'total_records' => 'integer',
            'imported_records' => 'integer',
            'updated_records' => 'integer',
            'skipped_records' => 'integer',
            'conflict_records' => 'integer',
            'missing_records' => 'integer',
            'sync_summary' => 'array',
            'imported_at' => 'datetime',
        ];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
