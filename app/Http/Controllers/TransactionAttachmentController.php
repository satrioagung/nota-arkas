<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\TransactionAttachment;
use App\Services\InstitutionContext;
use App\Services\TransactionAttachmentService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TransactionAttachmentController extends Controller
{
    public function show(
        Transaction $transaction,
        TransactionAttachment $attachment,
        InstitutionContext $context,
        TransactionAttachmentService $attachmentService,
    ): BinaryFileResponse {
        $activeInstitutionId = $context->id();

        abort_if(
            $activeInstitutionId === null
            || $transaction->institution_id !== $activeInstitutionId
            || $attachment->transaction_id !== $transaction->id,
            404
        );

        $path = $attachmentService->resolveSafeAbsolutePath($attachment);

        return response()->file($path, [
            'Content-Type' => $attachment->file_type ?: 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
