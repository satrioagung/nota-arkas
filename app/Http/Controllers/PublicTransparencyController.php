<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\Transaction;
use App\Models\TransactionAttachment;
use App\Models\TransactionDocumentAttachment;
use App\Services\InstitutionAssetService;
use App\Services\TransactionAttachmentService;
use App\Services\TransactionDocumentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PublicTransparencyController extends Controller
{
    private function resolvePublicInstitution(string $slug): Institution
    {
        return Institution::query()
            ->with('setting')
            ->where('public_slug', $slug)
            ->where('is_public_enabled', true)
            ->firstOrFail();
    }

    public function logo(string $slug, InstitutionAssetService $assetService): BinaryFileResponse
    {
        $institution = $this->resolvePublicInstitution($slug);
        $real = $assetService->resolveLocalImagePath($institution->setting?->logo_path);
        abort_if($real === null, 404);

        return response()->file($real, [
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function transactionDocument(
        Request $request,
        string $slug,
        Transaction $transaction,
        string $variant,
        TransactionDocumentService $documentService,
    ): Response {
        $institution = $this->resolvePublicInstitution($slug);
        abort_if($transaction->institution_id !== $institution->id, 404);

        $allowedVariants = [
            TransactionDocumentService::VARIANT_BKP,
            TransactionDocumentService::VARIANT_NOTA,
            TransactionDocumentService::VARIANT_BAST,
            TransactionDocumentService::VARIANT_SURAT_PESANAN,
            TransactionDocumentService::VARIANT_SURAT_PENAWARAN,
            TransactionDocumentService::VARIANT_PAKET,
        ];
        abort_unless(in_array($variant, $allowedVariants, true), 404);

        $transaction->loadMissing(['institution.setting', 'penyedia.notaTemplate', 'items', 'attachments', 'documentAttachments.template', 'documentGenerations']);

        // Publik hanya boleh mengakses dokumen yang benar-benar sudah digenerate (termasuk ceklis BAST/Pesanan/Penawaran)
        $availableVariants = $documentService->getAvailableGeneratedVariants($transaction);
        abort_unless(in_array($variant, $availableVariants, true), 404);

        $latestGen = $transaction->documentGenerations->sortByDesc('id')->first();

        $options = ['variant' => $variant];
        if ($latestGen?->nota_style) {
            $options['nota_style'] = $latestGen->nota_style;
        }
        if ($variant === TransactionDocumentService::VARIANT_PAKET && is_array($latestGen?->metadata['included_complementary'] ?? null)) {
            $options['included_variants'] = $latestGen->metadata['included_complementary'];
        }

        $rendered = $documentService->renderPdfResult($transaction, $latestGen?->doc_number, $options);
        $filename = $documentService->buildDownloadFilename($transaction, $variant, 'pdf');
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($rendered['binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('%s; filename="%s"', $disposition, $filename),
            'Cache-Control' => 'no-store',
        ]);
    }

    public function transactionPhoto(
        string $slug,
        Transaction $transaction,
        TransactionAttachment $attachment,
        TransactionAttachmentService $attachmentService,
    ): BinaryFileResponse {
        $institution = $this->resolvePublicInstitution($slug);
        abort_if(
            $transaction->institution_id !== $institution->id
            || $attachment->transaction_id !== $transaction->id,
            404
        );

        $path = $attachmentService->resolveSafeAbsolutePath($attachment);

        return response()->file($path, [
            'Content-Type' => $attachment->file_type ?: 'image/jpeg',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function transactionCustomAttachment(
        Request $request,
        string $slug,
        Transaction $transaction,
        TransactionDocumentAttachment $attachment,
        InstitutionAssetService $assetService,
    ): BinaryFileResponse {
        $institution = $this->resolvePublicInstitution($slug);
        abort_if(
            $transaction->institution_id !== $institution->id
            || $attachment->transaction_id !== $transaction->id
            || str_contains($attachment->file_path, '..'),
            404
        );

        $real = $assetService->resolveLocalImagePath($attachment->file_path);
        abort_if($real === null, 404);

        $filename = Str::slug($attachment->title ?: 'lampiran').'-'.($transaction->receipt_number ?: $transaction->id).'.pdf';
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response()->download($real, $filename, [
            'Content-Type' => 'application/pdf',
        ], $disposition);
    }
}
