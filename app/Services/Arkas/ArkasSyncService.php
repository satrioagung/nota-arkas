<?php

namespace App\Services\Arkas;

use App\Models\ImportBatch;
use App\Models\Institution;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Services\TransactionService;
use App\Services\TransactionStatusService;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ArkasSyncService
{
    public function __construct(
        private readonly ArkasDatabaseValidator $validator,
        private readonly ArkasSourceReader $reader,
        private readonly ArkasDatabaseDecryptor $decryptor,
        private readonly TransactionStatusService $statusService,
        private readonly TransactionService $transactionService,
        private readonly ArkasLedgerSyncService $ledgerSyncService,
    ) {}

    /**
     * Bandingkan database ARKAS terbaru dengan data lembaga saat ini tanpa memodifikasi database aplikasi.
     *
     * @return array<string, mixed>
     */
    public function compare(string $sourcePath, Institution $institution, ?int $academicYear = null): array
    {
        $sourceData = $this->readSourceData($sourcePath, $academicYear);

        return $this->buildComparisonResult($sourceData, $institution, $academicYear);
    }

    /**
     * Sinkronisasi database ARKAS ke lembaga tanpa menimpa edit manual dan tanpa menghapus data hilang.
     */
    public function synchronize(
        string $sourcePath,
        string $originalFilename,
        Institution $institution,
        ?int $academicYear = null,
    ): ImportBatch {
        $sourceHash = hash_file('sha256', $sourcePath) ?: '';
        $sourceData = $this->readSourceData($sourcePath, $academicYear, $originalFilename);
        $comparison = $this->buildComparisonResult($sourceData, $institution, $academicYear);

        Log::info('ARKAS sinkronisasi dimulai', [
            'institution_id' => $institution->id,
            'filename' => $originalFilename,
            'academic_year' => $academicYear,
            'counts' => $comparison['counts'],
        ]);

        try {
            return DB::transaction(function () use (
                $sourcePath,
                $institution,
                $originalFilename,
                $sourceHash,
                $academicYear,
                $sourceData,
                $comparison,
            ): ImportBatch {
                $totalRecords = count($sourceData['headers']) + $sourceData['unmapped_count'];
                $counts = $comparison['counts'];

                $batch = ImportBatch::query()->create([
                    'institution_id' => $institution->id,
                    'original_filename' => basename($originalFilename),
                    'source_hash' => $sourceHash,
                    'academic_year' => $academicYear,
                    'total_records' => $totalRecords,
                    'imported_records' => 0,
                    'updated_records' => 0,
                    'skipped_records' => 0,
                    'conflict_records' => 0,
                    'missing_records' => 0,
                    'sync_summary' => null,
                    'status' => 'processing',
                    'imported_at' => null,
                ]);

                $existingTransactions = $this->loadExistingTransactions($institution, $academicYear)
                    ->keyBy('source_transaction_id');

                $penyediaCache = Penyedia::query()
                    ->where('institution_id', $institution->id)
                    ->get()
                    ->keyBy(fn (Penyedia $p) => $this->normalizeName($p->nama))
                    ->all();

                $matchedSourceIds = [];
                $newCount = 0;
                $updatedCount = 0;
                $unchangedCount = 0;
                $conflictCount = 0;
                $missingCount = 0;

                foreach ($sourceData['headers'] as $header) {
                    $sourceTxId = (string) $header['source_transaction_id'];
                    $matchedSourceIds[$sourceTxId] = true;

                    /** @var Transaction|null $existing */
                    $existing = $existingTransactions->get($sourceTxId);

                    if ($existing === null) {
                        $existing = $this->findByKasUmumIds($existingTransactions, $header['kas_umum_ids'] ?? []);
                        if ($existing !== null && $existing->source_transaction_id !== null) {
                            $matchedSourceIds[(string) $existing->source_transaction_id] = true;
                        }
                    }

                    if ($existing === null) {
                        $this->createTransactionFromHeader($institution, $batch, $header, $penyediaCache);
                        $newCount++;

                        continue;
                    }

                    $diffs = $this->computeSourceDiffs($existing, $header);

                    if ($diffs === []) {
                        if ($existing->sync_status === 'missing_in_source') {
                            $existing->updateQuietly(['sync_status' => 'synced']);
                        }
                        $unchangedCount++;

                        continue;
                    }

                    if ($this->hasManualEdits($existing)) {
                        $conflictPayload = [
                            'batch_id' => $batch->id,
                            'detected_at' => now()->toIso8601String(),
                            'academic_year' => $header['academic_year'],
                            'source_note_id' => $header['source_note_id'],
                            'previous_snapshot' => $existing->source_snapshot,
                            'new_snapshot' => $header['source_snapshot'],
                            'new_header' => [
                                'receipt_number' => $header['receipt_number'],
                                'no_nota' => $header['no_nota'],
                                'transaction_date' => $header['transaction_date'],
                                'description' => $header['description'],
                                'amount' => (float) $header['amount'],
                                'store_name' => $header['store']['name'] ?? null,
                                'items_count' => count($header['items']),
                                'items' => $header['items'],
                            ],
                            'diffs' => $diffs,
                        ];

                        $existing->updateQuietly([
                            'import_batch_id' => $batch->id,
                            'sync_status' => 'conflict',
                            'sync_conflict_data' => $conflictPayload,
                        ]);

                        $existing->audits()->create([
                            'user_id' => Auth::id(),
                            'action' => 'sync_conflict',
                            'old_values' => ['diffs' => $diffs],
                            'new_values' => ['batch_id' => $batch->id],
                            'created_at' => now(),
                        ]);

                        $conflictCount++;

                        continue;
                    }

                    $this->updateTransactionFromHeader($institution, $batch, $existing, $header, $penyediaCache, $diffs);
                    $updatedCount++;
                }

                foreach ($existingTransactions as $existing) {
                    $srcId = (string) ($existing->source_transaction_id ?? '');
                    if ($srcId === '' || isset($matchedSourceIds[$srcId])) {
                        continue;
                    }

                    if ($existing->sync_status !== 'missing_in_source') {
                        $existing->updateQuietly(['sync_status' => 'missing_in_source']);
                        $existing->audits()->create([
                            'user_id' => Auth::id(),
                            'action' => 'sync_missing',
                            'old_values' => ['sync_status' => $existing->getOriginal('sync_status') ?? 'synced'],
                            'new_values' => ['sync_status' => 'missing_in_source', 'batch_id' => $batch->id],
                            'created_at' => now(),
                        ]);
                    }
                    $missingCount++;
                }

                $afterTotalAmount = (float) Transaction::query()
                    ->where('institution_id', $institution->id)
                    ->when($academicYear !== null, fn ($q) => $q->where('academic_year', $academicYear))
                    ->sum('amount');

                $summary = [
                    'new' => $newCount,
                    'updated' => $updatedCount,
                    'unchanged' => $unchangedCount,
                    'conflict' => $conflictCount,
                    'missing' => $missingCount,
                    'unmapped' => $sourceData['unmapped_count'],
                    'before_total_amount' => $comparison['before_total_amount'],
                    'after_total_amount' => $afterTotalAmount,
                ];

                $batch->update([
                    'imported_records' => $newCount,
                    'updated_records' => $updatedCount,
                    'skipped_records' => $unchangedCount + $sourceData['unmapped_count'],
                    'conflict_records' => $conflictCount,
                    'missing_records' => $missingCount,
                    'sync_summary' => $summary,
                    'status' => 'completed',
                    'imported_at' => now(),
                ]);

                $this->ledgerSyncService->syncFromFile($sourcePath, $institution);

                Log::info('ARKAS sinkronisasi selesai', [
                    'institution_id' => $institution->id,
                    'batch_id' => $batch->id,
                    'summary' => $summary,
                ]);

                return $batch->fresh();
            });
        } catch (Throwable $e) {
            Log::error('ARKAS sinkronisasi gagal', [
                'institution_id' => $institution->id,
                'filename' => $originalFilename,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Resolusi konflik: pertahankan seluruh edit manual, catat snapshot terbaru agar tidak konflik berulang.
     */
    public function resolveKeepManual(Transaction $transaction): Transaction
    {
        if ($transaction->sync_status !== 'conflict') {
            throw new DomainException('Transaksi ini tidak berada dalam status konflik.');
        }

        return DB::transaction(function () use ($transaction): Transaction {
            $conflictData = $transaction->sync_conflict_data ?? [];
            $newSnapshot = $conflictData['new_snapshot'] ?? null;

            $updates = [
                'sync_status' => 'synced',
                'sync_conflict_data' => null,
            ];

            if (is_array($newSnapshot) && $newSnapshot !== []) {
                $updates['source_snapshot'] = $newSnapshot;
                if (array_key_exists('source_note_id', $conflictData)) {
                    $updates['source_note_id'] = $conflictData['source_note_id'];
                }
            }

            $transaction->updateQuietly($updates);

            $transaction->audits()->create([
                'user_id' => Auth::id(),
                'action' => 'sync_conflict_keep_manual',
                'old_values' => ['sync_status' => 'conflict', 'diffs' => $conflictData['diffs'] ?? []],
                'new_values' => ['sync_status' => 'synced'],
                'created_at' => now(),
            ]);

            return $transaction->fresh(['penyedia', 'items', 'attachments', 'audits']);
        });
    }

    /**
     * Resolusi konflik: timpa edit manual dengan nilai terbaru dari ARKAS.
     */
    public function resolveUseArkas(Transaction $transaction): Transaction
    {
        if ($transaction->sync_status !== 'conflict') {
            throw new DomainException('Transaksi ini tidak berada dalam status konflik.');
        }

        return DB::transaction(function () use ($transaction): Transaction {
            $conflictData = $transaction->sync_conflict_data ?? [];
            $newSnapshot = $conflictData['new_snapshot'] ?? null;

            if (is_array($newSnapshot) && $newSnapshot !== []) {
                $transaction->updateQuietly([
                    'source_snapshot' => $newSnapshot,
                    'source_note_id' => $conflictData['source_note_id'] ?? $transaction->source_note_id,
                    'academic_year' => $conflictData['academic_year'] ?? $transaction->academic_year,
                ]);
                $transaction->refresh();
            }

            $restored = $this->transactionService->resetToArkasSource($transaction);
            $restored->updateQuietly([
                'sync_status' => 'synced',
                'sync_conflict_data' => null,
            ]);

            $restored->audits()->create([
                'user_id' => Auth::id(),
                'action' => 'sync_conflict_use_arkas',
                'old_values' => ['sync_status' => 'conflict', 'diffs' => $conflictData['diffs'] ?? []],
                'new_values' => ['sync_status' => 'synced'],
                'created_at' => now(),
            ]);

            return $restored->fresh(['penyedia', 'items', 'attachments', 'audits']);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function readSourceData(string $sourcePath, ?int $academicYear = null, ?string $originalFilename = null): array
    {
        return $this->decryptor->withReadableDatabase(
            $sourcePath,
            function (string $readablePath) use ($academicYear): array {
                $this->validator->validatePlainSqlite($readablePath);
                $metadata = $this->reader->inspectMetadata($readablePath);
                $mapped = $this->reader->readMappedTransactions($readablePath, $academicYear);
                $headers = $this->reader->groupIntoHeaders($mapped['mappable']);

                return [
                    'metadata' => $metadata,
                    'headers' => $headers,
                    'unmapped_count' => count($mapped['unmapped']),
                    'raw_mappable_count' => count($mapped['mappable']),
                ];
            },
            $originalFilename ?? basename($sourcePath),
        );
    }

    /**
     * @param  array<string, mixed>  $sourceData
     * @return array<string, mixed>
     */
    private function buildComparisonResult(array $sourceData, Institution $institution, ?int $academicYear): array
    {
        $existingCollection = $this->loadExistingTransactions($institution, $academicYear);
        $existingBySource = $existingCollection->keyBy('source_transaction_id');

        $beforeTotal = (float) Transaction::query()
            ->where('institution_id', $institution->id)
            ->when($academicYear !== null, fn ($q) => $q->where('academic_year', $academicYear))
            ->sum('amount');

        $newItems = [];
        $updatedItems = [];
        $conflictItems = [];
        $missingItems = [];
        $unchangedCount = 0;
        $matchedSourceIds = [];
        $deltaAmount = 0.0;

        foreach ($sourceData['headers'] as $header) {
            $sourceTxId = (string) $header['source_transaction_id'];
            $matchedSourceIds[$sourceTxId] = true;

            /** @var Transaction|null $existing */
            $existing = $existingBySource->get($sourceTxId);

            if ($existing === null) {
                $existing = $this->findByKasUmumIds($existingBySource, $header['kas_umum_ids'] ?? []);
                if ($existing !== null && $existing->source_transaction_id !== null) {
                    $matchedSourceIds[(string) $existing->source_transaction_id] = true;
                }
            }

            if ($existing === null) {
                $deltaAmount += (float) $header['amount'];
                $newItems[] = [
                    'source_transaction_id' => $sourceTxId,
                    'receipt_number' => $header['receipt_number'],
                    'transaction_date' => $header['transaction_date'],
                    'description' => $header['description'],
                    'amount' => (float) $header['amount'],
                    'store_name' => $header['store']['name'] ?? null,
                    'has_nota' => (bool) ($header['has_nota'] ?? false),
                ];

                continue;
            }

            $diffs = $this->computeSourceDiffs($existing, $header);

            if ($diffs === []) {
                $unchangedCount++;

                continue;
            }

            if ($this->hasManualEdits($existing)) {
                $conflictItems[] = [
                    'transaction_id' => $existing->id,
                    'source_transaction_id' => $sourceTxId,
                    'receipt_number' => $existing->receipt_number,
                    'description' => $existing->description,
                    'current_amount' => (float) $existing->amount,
                    'new_amount' => (float) $header['amount'],
                    'diffs' => $diffs,
                ];

                continue;
            }

            $deltaAmount += ((float) $header['amount'] - (float) $existing->amount);
            $updatedItems[] = [
                'transaction_id' => $existing->id,
                'source_transaction_id' => $sourceTxId,
                'receipt_number' => $header['receipt_number'],
                'description' => $header['description'],
                'old_amount' => (float) $existing->amount,
                'new_amount' => (float) $header['amount'],
                'diffs' => $diffs,
            ];
        }

        foreach ($existingCollection as $existing) {
            $srcId = (string) ($existing->source_transaction_id ?? '');
            if ($srcId === '' || isset($matchedSourceIds[$srcId])) {
                continue;
            }

            $missingItems[] = [
                'transaction_id' => $existing->id,
                'source_transaction_id' => $srcId,
                'receipt_number' => $existing->receipt_number,
                'transaction_date' => $existing->transaction_date?->format('Y-m-d'),
                'description' => $existing->description,
                'amount' => (float) $existing->amount,
            ];
        }

        return [
            'school' => $sourceData['metadata']['school'] ?? null,
            'academic_years' => $sourceData['metadata']['academic_years'] ?? [],
            'unmapped_count' => $sourceData['unmapped_count'],
            'total_source_transactions' => count($sourceData['headers']),
            'has_existing_data' => $existingCollection->isNotEmpty(),
            'counts' => [
                'new' => count($newItems),
                'updated' => count($updatedItems),
                'unchanged' => $unchangedCount,
                'conflict' => count($conflictItems),
                'missing' => count($missingItems),
            ],
            'before_total_amount' => $beforeTotal,
            'after_total_amount' => round($beforeTotal + $deltaAmount, 2),
            'items' => [
                'new' => $newItems,
                'updated' => $updatedItems,
                'conflict' => $conflictItems,
                'missing' => $missingItems,
            ],
        ];
    }

    /**
     * @return Collection<int, Transaction>
     */
    private function loadExistingTransactions(Institution $institution, ?int $academicYear): Collection
    {
        return Transaction::query()
            ->with(['items', 'penyedia'])
            ->where('institution_id', $institution->id)
            ->whereNotNull('source_transaction_id')
            ->when($academicYear !== null, fn ($q) => $q->where('academic_year', $academicYear))
            ->get();
    }

    /**
     * @param  Collection<string, Transaction>  $existingBySource
     * @param  array<int, string|int>  $kasUmumIds
     */
    private function findByKasUmumIds(Collection $existingBySource, array $kasUmumIds): ?Transaction
    {
        if ($kasUmumIds === []) {
            return null;
        }

        $targetSet = array_flip(array_map('strval', $kasUmumIds));

        foreach ($existingBySource as $tx) {
            $snapIds = $tx->source_snapshot['kas_umum_ids'] ?? [];
            foreach ($snapIds as $id) {
                if (isset($targetSet[(string) $id])) {
                    return $tx;
                }
            }
        }

        return null;
    }

    private function hasManualEdits(Transaction $transaction): bool
    {
        return ! empty($transaction->manual_data);
    }

    /**
     * @param  array<string, mixed>  $newHeader
     * @return array<string, array{label: string, old: mixed, new: mixed}>
     */
    private function computeSourceDiffs(Transaction $existing, array $newHeader): array
    {
        $oldCanonical = $this->canonicalizeExistingTransaction($existing);
        $newCanonical = $this->canonicalizeSnapshot($newHeader['source_snapshot'] ?? [], $newHeader);

        $labels = [
            'receipt_number' => 'Nomor Bukti (BPU)',
            'no_nota' => 'Nomor Nota',
            'transaction_date' => 'Tanggal Transaksi',
            'description' => 'Uraian Transaksi',
            'amount' => 'Nominal Belanja',
            'store_name' => 'Nama Toko / Penyedia',
            'store_address' => 'Alamat Toko',
            'store_phone' => 'Telepon Toko',
            'store_npwp' => 'NPWP Toko',
            'items' => 'Rincian Item Belanja',
        ];

        $diffs = [];

        foreach ($labels as $key => $label) {
            if ($oldCanonical[$key] !== $newCanonical[$key]) {
                $diffs[$key] = [
                    'label' => $label,
                    'old' => $key === 'items' ? $this->summarizeCanonicalItems($oldCanonical[$key]) : $oldCanonical[$key],
                    'new' => $key === 'items' ? $this->summarizeCanonicalItems($newCanonical[$key]) : $newCanonical[$key],
                ];
            }
        }

        return $diffs;
    }

    /**
     * @return array<string, mixed>
     */
    private function canonicalizeExistingTransaction(Transaction $existing): array
    {
        $snapshot = $existing->source_snapshot;

        if (is_array($snapshot) && ! empty($snapshot['kas_umum'])) {
            return $this->canonicalizeSnapshot($snapshot);
        }

        $items = $existing->items->map(fn (TransactionItem $item) => [
            'id' => (string) ($item->source_item_id ?? ''),
            'name' => $this->normalizeText($item->item_name),
            'qty' => round((float) $item->quantity, 4),
            'subtotal' => round((float) $item->subtotal, 2),
        ])->values()->all();

        return [
            'receipt_number' => $this->normalizeText($existing->receipt_number),
            'no_nota' => $this->normalizeText($existing->no_nota ?? $existing->receipt_number),
            'transaction_date' => $existing->transaction_date?->format('Y-m-d'),
            'description' => $this->normalizeText($existing->description),
            'amount' => round((float) $existing->amount, 2),
            'store_name' => $this->normalizeText($existing->penyedia?->nama),
            'store_address' => $this->normalizeText($existing->penyedia?->address),
            'store_phone' => $this->normalizeText($existing->penyedia?->hp),
            'store_npwp' => $this->normalizeText($existing->penyedia?->npwp),
            'items' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>|null  $fallbackHeader
     * @return array<string, mixed>
     */
    private function canonicalizeSnapshot(array $snapshot, ?array $fallbackHeader = null): array
    {
        $kas = $snapshot['kas_umum'] ?? [];
        $nota = $snapshot['nota'] ?? [];
        $rawItems = $snapshot['items'] ?? [];

        $items = [];
        $totalAmount = 0.0;

        if (is_array($rawItems) && $rawItems !== []) {
            foreach ($rawItems as $rawItem) {
                $qty = (float) ($rawItem['volume'] ?: 1);
                if ($qty <= 0) {
                    $qty = 1.0;
                }
                $subtotal = round((float) ($rawItem['saldo'] ?? 0), 2);
                $totalAmount += $subtotal;

                $items[] = [
                    'id' => (string) ($rawItem['id_kas_umum'] ?? ''),
                    'name' => $this->normalizeText($rawItem['uraian'] ?? null) ?? 'Belanja ARKAS',
                    'qty' => round($qty, 4),
                    'subtotal' => $subtotal,
                ];
            }

            $description = count($items) > 1
                ? $items[0]['name'].' + '.(count($items) - 1).' item lainnya'
                : ($items[0]['name'] ?? 'Belanja ARKAS');
        } else {
            $qty = (float) ($kas['volume'] ?: 1);
            if ($qty <= 0) {
                $qty = 1.0;
            }
            $subtotal = round((float) ($kas['saldo'] ?? ($fallbackHeader['amount'] ?? 0)), 2);
            $totalAmount = $subtotal;
            $description = $this->normalizeText($kas['uraian'] ?? ($fallbackHeader['description'] ?? null)) ?? 'Belanja ARKAS';

            $items[] = [
                'id' => (string) ($kas['id_kas_umum'] ?? ''),
                'name' => $description,
                'qty' => round($qty, 4),
                'subtotal' => $subtotal,
            ];
        }

        $receiptNumber = $this->normalizeText($kas['no_bukti'] ?? ($nota['no_bukti'] ?? ($fallbackHeader['receipt_number'] ?? null)));
        $noNota = $this->normalizeText($nota['no_nota'] ?? ($fallbackHeader['no_nota'] ?? null)) ?? $receiptNumber;

        $txDate = null;
        $rawDate = $kas['tanggal_transaksi'] ?? ($fallbackHeader['transaction_date'] ?? null);
        if ($rawDate !== null && trim((string) $rawDate) !== '') {
            $txDate = substr(trim((string) $rawDate), 0, 10);
        }

        return [
            'receipt_number' => $receiptNumber,
            'no_nota' => $noNota,
            'transaction_date' => $txDate,
            'description' => $description,
            'amount' => round($totalAmount, 2),
            'store_name' => $this->normalizeText($nota['nama_toko'] ?? ($fallbackHeader['store']['name'] ?? null)),
            'store_address' => $this->normalizeText($nota['alamat_toko'] ?? ($fallbackHeader['store']['address'] ?? null)),
            'store_phone' => $this->normalizeText($nota['no_telp'] ?? ($fallbackHeader['store']['phone'] ?? null)),
            'store_npwp' => $this->normalizeText($nota['npwp'] ?? ($fallbackHeader['store']['npwp'] ?? null)),
            'items' => $items,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function summarizeCanonicalItems(array $items): string
    {
        if ($items === []) {
            return '0 item';
        }

        $parts = array_map(
            fn (array $item): string => sprintf('%s (x%s = Rp %s)', $item['name'], $item['qty'], number_format((float) $item['subtotal'], 0, ',', '.')),
            $items
        );

        return implode('; ', $parts);
    }

    /**
     * @param  array<string, mixed>  $header
     * @param  array<string, Penyedia>  $penyediaCache
     */
    private function createTransactionFromHeader(
        Institution $institution,
        ImportBatch $batch,
        array $header,
        array &$penyediaCache,
    ): Transaction {
        $penyediaId = $this->resolvePenyediaId($institution, $header['store'] ?? null, $penyediaCache);

        $transaction = Transaction::query()->create([
            'institution_id' => $institution->id,
            'import_batch_id' => $batch->id,
            'academic_year' => $header['academic_year'],
            'source_transaction_id' => $header['source_transaction_id'],
            'source_note_id' => $header['source_note_id'],
            'source_snapshot' => $header['source_snapshot'],
            'transaction_date' => $header['transaction_date'],
            'receipt_number' => $header['receipt_number'],
            'no_nota' => $header['no_nota'],
            'description' => $header['description'],
            'amount' => $header['amount'],
            'penyedia_id' => $penyediaId,
            'butuh_review_penyedia' => false,
            'manual_data' => null,
            'status' => $header['has_nota'] ? 'imported' : 'no_nota',
            'sync_status' => 'synced',
            'sync_conflict_data' => null,
        ]);

        foreach ($header['items'] as $itemData) {
            $transaction->items()->create($itemData);
        }

        $this->statusService->sync($transaction->fresh());

        return $transaction->fresh();
    }

    /**
     * @param  array<string, mixed>  $header
     * @param  array<string, Penyedia>  $penyediaCache
     * @param  array<string, mixed>  $diffs
     */
    private function updateTransactionFromHeader(
        Institution $institution,
        ImportBatch $batch,
        Transaction $existing,
        array $header,
        array &$penyediaCache,
        array $diffs,
    ): Transaction {
        $penyediaId = $this->resolvePenyediaId($institution, $header['store'] ?? null, $penyediaCache);
        $oldAmount = (float) $existing->amount;
        $oldDescription = $existing->description;

        $existing->items()->delete();

        foreach ($header['items'] as $itemData) {
            $existing->items()->create($itemData);
        }

        $parsedReceipt = Transaction::parseReceiptNumber($header['receipt_number']);

        $existing->updateQuietly([
            'import_batch_id' => $batch->id,
            'academic_year' => $header['academic_year'],
            'source_note_id' => $header['source_note_id'],
            'source_snapshot' => $header['source_snapshot'],
            'transaction_date' => $header['transaction_date'],
            'receipt_number' => $header['receipt_number'],
            'receipt_prefix' => $parsedReceipt['prefix'],
            'receipt_num' => $parsedReceipt['number'],
            'no_nota' => $header['no_nota'],
            'description' => $header['description'],
            'amount' => $header['amount'],
            'penyedia_id' => $penyediaId,
            'sync_status' => 'synced',
            'sync_conflict_data' => null,
        ]);

        $this->statusService->sync($existing->fresh());
        $synced = $existing->fresh();

        $synced->audits()->create([
            'user_id' => Auth::id(),
            'action' => 'sync_updated',
            'old_values' => [
                'description' => $oldDescription,
                'amount' => $oldAmount,
            ],
            'new_values' => [
                'description' => $header['description'],
                'amount' => (float) $header['amount'],
                'changed_fields' => array_keys($diffs),
                'batch_id' => $batch->id,
            ],
            'created_at' => now(),
        ]);

        return $synced;
    }

    /**
     * @param  array<string, mixed>|null  $storeInfo
     * @param  array<string, Penyedia>  $penyediaCache
     */
    private function resolvePenyediaId(Institution $institution, ?array $storeInfo, array &$penyediaCache): ?int
    {
        if ($storeInfo === null || empty($storeInfo['name'])) {
            return null;
        }

        $cacheKey = $this->normalizeName((string) $storeInfo['name']);

        if (! isset($penyediaCache[$cacheKey])) {
            $penyediaCache[$cacheKey] = Penyedia::query()->create([
                'institution_id' => $institution->id,
                'tipe' => Penyedia::TIPE_TOKO,
                'nama' => $storeInfo['name'],
                'deskripsi' => ! empty($storeInfo['is_badan_usaha']) ? 'Badan Usaha' : null,
                'hp' => $storeInfo['phone'] ?? null,
                'address' => $storeInfo['address'] ?? null,
                'npwp' => $storeInfo['npwp'] ?? null,
            ]);
        }

        return $penyediaCache[$cacheKey]->id;
    }

    private function normalizeText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim(preg_replace('/\s+/', ' ', (string) $value) ?? (string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function normalizeName(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $name) ?? $name));
    }
}
