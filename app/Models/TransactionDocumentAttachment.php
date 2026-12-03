<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionDocumentAttachment extends Model
{
    use HasFactory;

    protected $fillable = [
        'transaction_id',
        'template_id',
        'title',
        'field_data',
        'file_path',
    ];

    protected function casts(): array
    {
        return [
            'field_data' => 'array',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'template_id');
    }
}
