<?php

namespace App\Http\Controllers;

use App\Models\DocumentGeneration;
use App\Models\Institution;
use App\Models\Transaction;
use App\Models\TransactionDocumentAttachment;
use App\Services\InstitutionAssetService;
use App\Services\InstitutionContext;
use App\Services\TransactionBatchDocumentService;
use App\Services\TransactionDocumentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TransactionDocumentController extends Controller
{
    public function download(
        Request $request,
        Transaction $transaction,
        DocumentGeneration $generation,
        InstitutionContext $context,
        TransactionDocumentService $documentService,
        InstitutionAssetService $assetService,
    ): BinaryFileResponse|Response {
        $activeInstitutionId = $context->id();

        abort_if(
            $activeInstitutionId === null
            || $transaction->institution_id !== $activeInstitutionId
            || $generation->transaction_id !== $transaction->id
            || str_contains($generation->file_path, '..'),
            404
        );

        $variant = (string) $request->query('variant', 'stored');

        if ($variant === 'zip') {
            $zipPath = $documentService->createPackageZip($transaction, $generation);
            $filename = $documentService->buildDownloadFilename($transaction, 'zip', 'zip');

            return response()->download($zipPath, $filename, [
                'Content-Type' => 'application/zip',
            ])->deleteFileAfterSend(true);
        }

        if (in_array($variant, [
            TransactionDocumentService::VARIANT_BKP,
            TransactionDocumentService::VARIANT_NOTA,
            TransactionDocumentService::VARIANT_PAKET,
            TransactionDocumentService::VARIANT_BAST,
            TransactionDocumentService::VARIANT_SURAT_PESANAN,
            TransactionDocumentService::VARIANT_SURAT_PENAWARAN,
        ], true)) {
            $options = ['variant' => $variant];
            if ($generation->nota_style) {
                $options['nota_style'] = $generation->nota_style;
            }

            $rendered = $documentService->renderPdfResult($transaction, $generation->doc_number, $options);
            $filename = $documentService->buildDownloadFilename($transaction, $variant, 'pdf');

            return response($rendered['binary'], 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            ]);
        }

        $real = $assetService->resolveLocalImagePath($generation->file_path);
        abort_if($real === null, 404);

        $effectiveVariant = $generation->package_variant ?: TransactionDocumentService::VARIANT_PAKET;
        $filename = $documentService->buildDownloadFilename($transaction, $effectiveVariant, 'pdf');

        return response()->download($real, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function showCustomAttachment(
        Request $request,
        Transaction $transaction,
        TransactionDocumentAttachment $attachment,
        InstitutionContext $context,
        InstitutionAssetService $assetService,
    ): BinaryFileResponse {
        $activeInstitutionId = $context->id();

        abort_if(
            $activeInstitutionId === null
            || $transaction->institution_id !== $activeInstitutionId
            || $attachment->transaction_id !== $transaction->id
            || str_contains($attachment->file_path, '..'),
            404
        );

        $real = $assetService->resolveLocalImagePath($attachment->file_path);
        abort_if($real === null, 404);

        $filename = Str::slug($attachment->title ?: 'lampiran').'-'.($transaction->receipt_number ?: $transaction->id).'.pdf';

        if ($request->boolean('download')) {
            return response()->download($real, $filename, [
                'Content-Type' => 'application/pdf',
            ]);
        }

        return response()->file($real, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function batchDownload(
        Request $request,
        string $token,
        InstitutionContext $context,
        TransactionBatchDocumentService $batchService,
    ): BinaryFileResponse {
        $activeInstitutionId = $context->id();
        $payload = $request->session()->get("doc_batch_{$token}");

        abort_if(
            $activeInstitutionId === null
            || ! is_array($payload)
            || ($payload['institution_id'] ?? null) !== $activeInstitutionId
            || empty($payload['transaction_ids']),
            404
        );

        $institution = Institution::query()->with('setting')->findOrFail($activeInstitutionId);
        $format = (string) $request->query('format', TransactionBatchDocumentService::FORMAT_MERGED_PDF);
        $export = $batchService->exportBatch($institution, $payload['transaction_ids'], $format);

        return response()->download($export['path'], $export['filename'], [
            'Content-Type' => $export['content_type'],
        ])->deleteFileAfterSend(true);
    }
}
