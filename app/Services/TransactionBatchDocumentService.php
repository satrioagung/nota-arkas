<?php

namespace App\Services;

use App\Models\DocumentGeneration;
use App\Models\Institution;
use App\Models\Transaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Mpdf\Mpdf;
use RuntimeException;
use Throwable;
use ZipArchive;

class TransactionBatchDocumentService
{
    public const FORMAT_MERGED_PDF = 'merged_pdf';

    public const FORMAT_ZIP_PER_TX = 'zip_per_tx';

    public const FORMAT_ZIP_PER_TYPE = 'zip_per_type';

    public function __construct(
        private readonly TransactionDocumentService $documentService,
        private readonly InstitutionAssetService $assetService,
    ) {}

    /**
     * Proses generate dokumen paket untuk satu transaksi di dalam batch.
     *
     * @return array{status: 'generated'|'skipped'|'failed', generation_id: ?int, error: ?string}
     */
    public function processTransaction(Transaction $transaction, bool $regenerateExisting = false): array
    {
        try {
            if (! $regenerateExisting) {
                $existing = $transaction->documentGenerations()
                    ->where('package_variant', TransactionDocumentService::VARIANT_PAKET)
                    ->latest('id')
                    ->first();

                if ($existing !== null && $this->assetService->resolveLocalImagePath($existing->file_path) !== null) {
                    return [
                        'status' => 'skipped',
                        'generation_id' => $existing->id,
                        'error' => null,
                    ];
                }
            }

            $generation = $this->documentService->generatePdf($transaction, null, [
                'variant' => TransactionDocumentService::VARIANT_PAKET,
            ]);

            return [
                'status' => 'generated',
                'generation_id' => $generation->id,
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'status' => 'failed',
                'generation_id' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Hasilkan file unduhan batch sesuai format: merged_pdf, zip_per_tx, atau zip_per_type.
     *
     * @param  list<int>  $transactionIds
     * @return array{path: string, filename: string, content_type: string}
     */
    public function exportBatch(Institution $institution, array $transactionIds, string $format): array
    {
        $transactions = Transaction::query()
            ->with([
                'institution.setting',
                'penyedia.notaTemplate',
                'items',
                'attachments',
                'documentAttachments.template',
                'documentGenerations',
            ])
            ->where('institution_id', $institution->id)
            ->whereIn('id', $transactionIds)
            ->orderByRaw('CASE WHEN receipt_prefix IS NULL OR receipt_prefix = "" THEN 1 ELSE 0 END ASC')
            ->orderBy('receipt_prefix')
            ->orderBy('receipt_num')
            ->orderBy('id')
            ->get();

        if ($transactions->isEmpty()) {
            throw new RuntimeException('Tidak ada transaksi valid untuk diunduh.');
        }

        $instSlug = Str::slug($institution->name ?: 'lembaga');
        $dateTag = now('Asia/Jakarta')->format('Ymd-His');

        return match ($format) {
            self::FORMAT_MERGED_PDF => [
                'path' => $this->buildMergedPdf($transactions),
                'filename' => "Gabungan-BKP-Nota-{$instSlug}-{$dateTag}.pdf",
                'content_type' => 'application/pdf',
            ],
            self::FORMAT_ZIP_PER_TX => [
                'path' => $this->buildZipPerTransaction($transactions),
                'filename' => "Dokumen-Per-Transaksi-{$instSlug}-{$dateTag}.zip",
                'content_type' => 'application/zip',
            ],
            self::FORMAT_ZIP_PER_TYPE => [
                'path' => $this->buildZipPerDocumentType($transactions),
                'filename' => "Dokumen-Per-Jenis-{$instSlug}-{$dateTag}.zip",
                'content_type' => 'application/zip',
            ],
            default => throw new RuntimeException('Format unduhan batch tidak dikenali.'),
        };
    }

    /**
     * @param  Collection<int, Transaction>  $transactions
     */
    private function buildMergedPdf(Collection $transactions): string
    {
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'tempDir' => storage_path('framework/cache'),
        ]);

        $tempFiles = [];

        try {
            foreach ($transactions as $transaction) {
                $pdfPath = $this->resolveOrRenderPaketPath($transaction, $tempFiles);
                if ($pdfPath !== null) {
                    $this->documentService->appendPdfFileToMpdf($mpdf, $pdfPath);
                }
            }

            $outputPath = storage_path('framework/cache/batch-merged-'.Str::uuid()->toString().'.pdf');
            file_put_contents($outputPath, $mpdf->Output('', 'S'));
            unset($mpdf);
            gc_collect_cycles();

            return $outputPath;
        } finally {
            foreach ($tempFiles as $tmp) {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }
    }

    /**
     * @param  Collection<int, Transaction>  $transactions
     */
    private function buildZipPerTransaction(Collection $transactions): string
    {
        $zipPath = storage_path('framework/cache/batch-per-tx-'.Str::uuid()->toString().'.zip');
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip ZIP per transaksi.');
        }

        $usedNames = [];
        $tempFiles = [];

        try {
            foreach ($transactions as $transaction) {
                $pdfPath = $this->resolveOrRenderPaketPath($transaction, $tempFiles);
                if ($pdfPath === null) {
                    continue;
                }

                $baseName = $this->sanitizeReceiptName($transaction);
                $fileName = $baseName.'.pdf';
                $counter = 2;
                while (isset($usedNames[$fileName])) {
                    $fileName = "{$baseName}-{$counter}.pdf";
                    $counter++;
                }
                $usedNames[$fileName] = true;

                $zip->addFile($pdfPath, $fileName);
            }
        } finally {
            $zip->close();
            foreach ($tempFiles as $tmp) {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }

        return $zipPath;
    }

    /**
     * @param  Collection<int, Transaction>  $transactions
     */
    private function buildZipPerDocumentType(Collection $transactions): string
    {
        $zipPath = storage_path('framework/cache/batch-per-type-'.Str::uuid()->toString().'.zip');
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip ZIP per jenis dokumen.');
        }

        $usedEntries = [];

        try {
            foreach ($transactions as $transaction) {
                $baseName = $this->sanitizeReceiptName($transaction);
                $docNumber = $transaction->no_nota ?: $transaction->receipt_number;

                // 1. Folder BKP/
                $bkpPdf = $this->documentService->renderPdfResult($transaction, $docNumber, [
                    'variant' => TransactionDocumentService::VARIANT_BKP,
                ])['binary'];
                $bkpEntry = $this->uniqueEntryName($usedEntries, "BKP/{$baseName}-BKP", 'pdf');
                $zip->addFromString($bkpEntry, $bkpPdf);

                // 2. Folder Nota-Honor/
                $notaPdf = $this->documentService->renderPdfResult($transaction, $docNumber, [
                    'variant' => TransactionDocumentService::VARIANT_NOTA,
                ])['binary'];
                $notaSuffix = $transaction->penyedia?->isPerorangan() ? 'Honor' : 'Nota';
                $notaEntry = $this->uniqueEntryName($usedEntries, "Nota-Honor/{$baseName}-{$notaSuffix}", 'pdf');
                $zip->addFromString($notaEntry, $notaPdf);

                // 3. Folder Lampiran/ (hanya bila ada dokumen kustom FR-12)
                foreach ($transaction->documentAttachments as $att) {
                    $attRealPath = $this->assetService->resolveLocalImagePath($att->file_path);
                    if ($attRealPath === null) {
                        continue;
                    }

                    $tplSlug = Str::slug($att->template?->template_name ?: ($att->title ?: 'lampiran'));
                    $attEntry = $this->uniqueEntryName($usedEntries, "Lampiran/{$baseName}-{$tplSlug}", 'pdf');
                    $zip->addFile($attRealPath, $attEntry);
                }
            }
        } finally {
            $zip->close();
        }

        return $zipPath;
    }

    /**
     * @param  list<string>  $tempFiles
     */
    private function resolveOrRenderPaketPath(Transaction $transaction, array &$tempFiles): ?string
    {
        /** @var DocumentGeneration|null $latest */
        $latest = $transaction->documentGenerations
            ->where('package_variant', TransactionDocumentService::VARIANT_PAKET)
            ->sortByDesc('id')
            ->first();

        if ($latest !== null) {
            $real = $this->assetService->resolveLocalImagePath($latest->file_path);
            if ($real !== null) {
                return $real;
            }
        }

        $docNumber = $transaction->no_nota ?: $transaction->receipt_number;
        $binary = $this->documentService->renderPdfResult($transaction, $docNumber, [
            'variant' => TransactionDocumentService::VARIANT_PAKET,
        ])['binary'];

        $tmp = storage_path('framework/cache/paket-tmp-'.Str::uuid()->toString().'.pdf');
        file_put_contents($tmp, $binary);
        $tempFiles[] = $tmp;

        return $tmp;
    }

    private function sanitizeReceiptName(Transaction $transaction): string
    {
        $raw = (string) ($transaction->receipt_number ?: 'TX-'.$transaction->id);
        $sanitized = preg_replace('/[^A-Za-z0-9\-_]/', '-', trim($raw)) ?? ('TX-'.$transaction->id);

        return trim($sanitized, '-') !== '' ? trim($sanitized, '-') : 'TX-'.$transaction->id;
    }

    /**
     * @param  array<string, bool>  $usedEntries
     */
    private function uniqueEntryName(array &$usedEntries, string $basePath, string $ext): string
    {
        $candidate = "{$basePath}.{$ext}";
        $i = 2;
        while (isset($usedEntries[$candidate])) {
            $candidate = "{$basePath}-{$i}.{$ext}";
            $i++;
        }
        $usedEntries[$candidate] = true;

        return $candidate;
    }
}
