<?php

namespace App\Services\Arkas;

use App\Models\ImportBatch;
use App\Models\Institution;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ArkasImportService
{
    public const TMP_DIR_RELATIVE = 'app/private/arkas-tmp';

    public function __construct(
        private readonly ArkasDatabaseValidator $validator,
        private readonly ArkasSourceReader $reader,
        private readonly ArkasDatabaseDecryptor $decryptor,
        private readonly ArkasLedgerSyncService $ledgerSyncService,
    ) {}

    public function tempDirectory(): string
    {
        $dir = storage_path(self::TMP_DIR_RELATIVE);

        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        return $dir;
    }

    /**
     * Siapkan file upload ke direktori sementara (dekripsi otomatis jika SQLCipher, lalu validasi).
     *
     * @return array{path: string, decrypted: bool}
     */
    public function stageDatabase(string $sourcePath, string $originalFilename): array
    {
        $staged = $this->decryptor->decryptIfNeededToTemp($sourcePath, $originalFilename);

        try {
            $this->validator->validatePlainSqlite($staged['path']);
        } catch (Throwable $e) {
            $this->cleanupTempFile($staged['path']);
            throw $e;
        }

        return $staged;
    }

    /**
     * Salin dan validasi file upload ke direktori sementara yang terisolasi.
     */
    public function stageFile(string $sourcePath, string $originalFilename): string
    {
        return $this->stageDatabase($sourcePath, $originalFilename)['path'];
    }

    public function cleanupTempFile(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        $tmpDir = realpath($this->tempDirectory());
        $target = realpath($path);

        if ($tmpDir === false || $target === false) {
            return;
        }

        if (str_starts_with($target, $tmpDir.DIRECTORY_SEPARATOR) && is_file($target)) {
            @unlink($target);
        }
    }

    public function cleanupStaleTempFiles(int $maxAgeSeconds = 7200): void
    {
        $dir = $this->tempDirectory();
        $files = glob($dir.DIRECTORY_SEPARATOR.'*') ?: [];
        $threshold = time() - $maxAgeSeconds;

        foreach ($files as $file) {
            if (is_file($file) && filemtime($file) < $threshold) {
                @unlink($file);
            }
        }
    }

    public function import(
        string $sourcePath,
        string $originalFilename,
        Institution $institution,
        ?int $academicYear = null,
    ): ImportBatch {
        $sourceHash = hash_file('sha256', $sourcePath) ?: '';

        $mapped = $this->decryptor->withReadableDatabase(
            $sourcePath,
            function (string $readablePath) use ($academicYear): array {
                $this->validator->validatePlainSqlite($readablePath);

                return $this->reader->readMappedTransactions($readablePath, $academicYear);
            },
            $originalFilename
        );

        $headers = $this->reader->groupIntoHeaders($mapped['mappable']);
        $unmappedCount = count($mapped['unmapped']);
        $totalRecords = count($headers) + $unmappedCount;

        Log::info('ARKAS import dimulai', [
            'institution_id' => $institution->id,
            'filename' => $originalFilename,
            'academic_year' => $academicYear,
            'total_headers' => $totalRecords,
            'total_items' => count($mapped['mappable']),
            'unmapped_records' => $unmappedCount,
        ]);

        try {
            return DB::transaction(function () use (
                $sourcePath,
                $institution,
                $originalFilename,
                $sourceHash,
                $academicYear,
                $headers,
                $unmappedCount,
                $totalRecords,
            ): ImportBatch {
                $batch = ImportBatch::query()->create([
                    'institution_id' => $institution->id,
                    'original_filename' => basename($originalFilename),
                    'source_hash' => $sourceHash,
                    'academic_year' => $academicYear,
                    'total_records' => $totalRecords,
                    'imported_records' => 0,
                    'skipped_records' => 0,
                    'status' => 'processing',
                    'imported_at' => null,
                ]);

                $existingSourceIds = Transaction::query()
                    ->where('institution_id', $institution->id)
                    ->whereNotNull('source_transaction_id')
                    ->pluck('id', 'source_transaction_id')
                    ->all();

                $existingItemIds = TransactionItem::query()
                    ->whereHas('transaction', fn ($q) => $q->where('institution_id', $institution->id))
                    ->whereNotNull('source_item_id')
                    ->pluck('id', 'source_item_id')
                    ->all();

                $penyediaCache = Penyedia::query()
                    ->where('institution_id', $institution->id)
                    ->get()
                    ->keyBy(fn (Penyedia $p) => $this->normalizeName($p->nama))
                    ->all();

                $importedCount = 0;
                $skippedCount = $unmappedCount;

                foreach ($headers as $header) {
                    $headerSourceTxId = $header['source_transaction_id'];
                    $alreadyImported = isset($existingSourceIds[$headerSourceTxId]);

                    if (! $alreadyImported) {
                        foreach ($header['kas_umum_ids'] as $kasUmumId) {
                            if (isset($existingItemIds[$kasUmumId])) {
                                $alreadyImported = true;
                                break;
                            }
                        }
                    }

                    if ($alreadyImported) {
                        $skippedCount++;

                        continue;
                    }

                    $penyediaId = null;

                    if ($header['store'] !== null) {
                        $storeInfo = $header['store'];
                        $cacheKey = $this->normalizeName($storeInfo['name']);

                        if (! isset($penyediaCache[$cacheKey])) {
                            $penyediaCache[$cacheKey] = Penyedia::query()->create([
                                'institution_id' => $institution->id,
                                'tipe' => Penyedia::TIPE_TOKO,
                                'nama' => $storeInfo['name'],
                                'deskripsi' => $storeInfo['is_badan_usaha'] ? 'Badan Usaha' : null,
                                'hp' => $storeInfo['phone'],
                                'address' => $storeInfo['address'],
                                'npwp' => $storeInfo['npwp'],
                            ]);
                        }
                        $penyediaId = $penyediaCache[$cacheKey]->id;
                    }

                    $transaction = Transaction::query()->create([
                        'institution_id' => $institution->id,
                        'import_batch_id' => $batch->id,
                        'academic_year' => $header['academic_year'],
                        'source_transaction_id' => $headerSourceTxId,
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
                    ]);

                    foreach ($header['items'] as $itemData) {
                        $transaction->items()->create($itemData);
                        if (! empty($itemData['source_item_id'])) {
                            $existingItemIds[$itemData['source_item_id']] = true;
                        }
                    }

                    $existingSourceIds[$headerSourceTxId] = $transaction->id;
                    $importedCount++;
                }

                $this->ledgerSyncService->syncFromFile($sourcePath, $institution);

                $batch->update([
                    'imported_records' => $importedCount,
                    'skipped_records' => $skippedCount,
                    'status' => 'completed',
                    'imported_at' => now(),
                ]);

                Log::info('ARKAS import selesai', [
                    'institution_id' => $institution->id,
                    'batch_id' => $batch->id,
                    'imported_records' => $importedCount,
                    'skipped_records' => $skippedCount,
                ]);

                return $batch->fresh();
            });
        } catch (Throwable $e) {
            Log::error('ARKAS import gagal', [
                'institution_id' => $institution->id,
                'filename' => $originalFilename,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    private function normalizeName(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $name) ?? $name));
    }
}
