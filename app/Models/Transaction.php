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
        'academic_year',
        'source_transaction_id',
        'source_note_id',
        'source_snapshot',
        'transaction_date',
        'receipt_number',
        'receipt_prefix',
        'receipt_num',
        'no_nota',
        'description',
        'amount',
        'penyedia_id',
        'butuh_review_penyedia',
        'manual_data',
        'status',
        'sync_status',
        'sync_conflict_data',
    ];

    protected function casts(): array
    {
        return [
            'academic_year' => 'integer',
            'source_snapshot' => 'array',
            'manual_data' => 'array',
            'sync_conflict_data' => 'array',
            'transaction_date' => 'date',
            'amount' => 'decimal:2',
            'receipt_num' => 'integer',
            'butuh_review_penyedia' => 'boolean',
        ];
    }

    /**
     * Pecah nomor bukti alfanumerik (mis. "BPU10") menjadi prefix dan angka untuk natural sort.
     *
     * @return array{prefix: string, number: int}
     */
    public static function parseReceiptNumber(?string $receiptNumber): array
    {
        $trimmed = trim((string) $receiptNumber);

        if ($trimmed === '') {
            return ['prefix' => '', 'number' => 0];
        }

        if (preg_match('/^(.*?)(\d+)$/', $trimmed, $matches) === 1) {
            return [
                'prefix' => strtoupper(trim($matches[1])),
                'number' => (int) $matches[2],
            ];
        }

        return ['prefix' => strtoupper($trimmed), 'number' => 0];
    }

    protected static function booted(): void
    {
        static::saving(function (Transaction $transaction): void {
            $parsed = self::parseReceiptNumber($transaction->receipt_number);
            $transaction->receipt_prefix = $parsed['prefix'];
            $transaction->receipt_num = $parsed['number'];

            if (($transaction->no_nota === null || trim((string) $transaction->no_nota) === '')
                && $transaction->receipt_number !== null
                && trim((string) $transaction->receipt_number) !== ''
            ) {
                $transaction->no_nota = trim((string) $transaction->receipt_number);
            }

            if ($transaction->academic_year === null && $transaction->transaction_date !== null) {
                $transaction->academic_year = (int) $transaction->transaction_date->year;
            }
        });

        static::created(function (Transaction $transaction): void {
            $transaction->audits()->create([
                'user_id' => Auth::id(),
                'action' => 'created',
                'old_values' => null,
                'new_values' => $transaction->only([
                    'institution_id',
                    'import_batch_id',
                    'academic_year',
                    'source_transaction_id',
                    'source_note_id',
                    'transaction_date',
                    'receipt_number',
                    'no_nota',
                    'description',
                    'amount',
                    'penyedia_id',
                    'manual_data',
                    'status',
                ]),
                'created_at' => now(),
            ]);
        });

        static::updated(function (Transaction $transaction): void {
            $changes = Arr::except($transaction->getChanges(), ['updated_at', 'receipt_prefix', 'receipt_num']);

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

    public function penyedia(): BelongsTo
    {
        return $this->belongsTo(Penyedia::class, 'penyedia_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransactionItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TransactionAttachment::class)->orderBy('sort_order');
    }

    public function documentAttachments(): HasMany
    {
        return $this->hasMany(TransactionDocumentAttachment::class)->latest('id');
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
