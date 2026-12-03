<?php

namespace App\Services\Arkas;

use App\Models\ImportBatch;
use App\Models\Institution;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Transaction;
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

        $mappable = $mapped['mappable'];
        $unmappedCount = count($mapped['unmapped']);
        $totalRecords = count($mappable) + $unmappedCount;

        Log::info('ARKAS import dimulai', [
            'institution_id' => $institution->id,
            'filename' => $originalFilename,
            'academic_year' => $academicYear,
            'total_records' => $totalRecords,
            'unmapped_records' => $unmappedCount,
        ]);

        try {
            return DB::transaction(function () use (
                $institution,
                $originalFilename,
                $sourceHash,
                $academicYear,
                $mappable,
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

                $storeCache = Store::query()
                    ->where('institution_id', $institution->id)
                    ->get()
                    ->keyBy(fn (Store $store) => $this->normalizeName($store->name))
                    ->all();

                $supplierCache = Supplier::query()
                    ->where('institution_id', $institution->id)
                    ->get()
                    ->keyBy(fn (Supplier $supplier) => $this->normalizeName($supplier->name))
                    ->all();

                $importedCount = 0;
                $skippedCount = $unmappedCount;

                foreach ($mappable as $row) {
                    $sourceTxId = $row['source_transaction_id'];

                    if (isset($existingSourceIds[$sourceTxId])) {
                        $skippedCount++;

                        continue;
                    }

                    $storeId = null;
                    $supplierId = null;

                    if ($row['store'] !== null) {
                        $storeInfo = $row['store'];
                        $cacheKey = $this->normalizeName($storeInfo['name']);

                        if (! isset($storeCache[$cacheKey])) {
                            $storeCache[$cacheKey] = Store::query()->create([
                                'institution_id' => $institution->id,
                                'name' => $storeInfo['name'],
                                'address' => $storeInfo['address'],
                                'phone' => $storeInfo['phone'],
                                'npwp' => $storeInfo['npwp'],
                            ]);
                        }
                        $storeId = $storeCache[$cacheKey]->id;

                        if ($storeInfo['is_badan_usaha'] || $storeInfo['npwp'] !== null) {
                            if (! isset($supplierCache[$cacheKey])) {
                                $supplierCache[$cacheKey] = Supplier::query()->create([
                                    'institution_id' => $institution->id,
                                    'name' => $storeInfo['name'],
                                    'address' => $storeInfo['address'],
                                    'phone' => $storeInfo['phone'],
                                    'npwp' => $storeInfo['npwp'],
                                    'business_type' => $storeInfo['is_badan_usaha'] ? 'Badan Usaha' : 'Perorangan',
                                ]);
                            }
                            $supplierId = $supplierCache[$cacheKey]->id;
                        }
                    }

                    $transaction = Transaction::query()->create([
                        'institution_id' => $institution->id,
                        'import_batch_id' => $batch->id,
                        'source_transaction_id' => $sourceTxId,
                        'source_note_id' => $row['source_note_id'],
                        'source_snapshot' => $row['source_snapshot'],
                        'transaction_date' => $row['transaction_date'],
                        'receipt_number' => $row['receipt_number'],
                        'description' => $row['description'],
                        'amount' => $row['amount'],
                        'store_id' => $storeId,
                        'supplier_id' => $supplierId,
                        'manual_data' => null,
                        'status' => $row['has_nota'] ? 'imported' : 'no_nota',
                    ]);

                    $transaction->items()->create($row['item']);

                    $existingSourceIds[$sourceTxId] = $transaction->id;
                    $importedCount++;
                }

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
