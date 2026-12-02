<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

class Transaction extends Model
{
    use BelongsToInstitution;
    use HasFactory;

    protected $fillable = [
        'institution_id',
        'import_batch_id',
        'source_transaction_id',
        'source_note_id',
        'source_snapshot',
        'transaction_date',
        'receipt_number',
        'description',
        'amount',
        'store_id',
        'supplier_id',
        'manual_data',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'source_snapshot' => 'array',
            'manual_data' => 'array',
            'transaction_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Transaction $transaction): void {
            $transaction->audits()->create([
                'user_id' => Auth::id(),
                'action' => 'created',
                'old_values' => null,
                'new_values' => $transaction->only([
                    'institution_id',
                    'import_batch_id',
                    'source_transaction_id',
                    'source_note_id',
                    'transaction_date',
                    'receipt_number',
                    'description',
                    'amount',
                    'store_id',
                    'supplier_id',
                    'manual_data',
                    'status',
                ]),
                'created_at' => now(),
            ]);
        });

        static::updated(function (Transaction $transaction): void {
            $changes = Arr::except($transaction->getChanges(), ['updated_at']);

            if ($changes === []) {
                return;
            }

            $oldValues = Arr::only($transaction->getOriginal(), array_keys($changes));

            $transaction->audits()->create([
                'user_id' => Auth::id(),
                'action' => 'updated',
                'old_values' => $oldValues,
                'new_values' => $changes,
                'created_at' => now(),
            ]);
        });
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransactionItem::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TransactionAttachment::class)->orderBy('sort_order');
    }

    public function documentGenerations(): HasMany
    {
        return $this->hasMany(DocumentGeneration::class);
    }

    public function audits(): HasMany
    {
        return $this->hasMany(TransactionAudit::class)->latest('id');
    }
}
