<?php

namespace App\Http\Controllers;

use App\Models\DocumentGeneration;
use App\Models\Transaction;
use App\Services\InstitutionContext;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TransactionDocumentController extends Controller
{
    public function download(
        Transaction $transaction,
        DocumentGeneration $generation,
        InstitutionContext $context,
    ): BinaryFileResponse {
        $activeInstitutionId = $context->id();

        abort_if(
            $activeInstitutionId === null
            || $transaction->institution_id !== $activeInstitutionId
            || $generation->transaction_id !== $transaction->id
            || str_contains($generation->file_path, '..'),
            404
        );

        $diskRoot = realpath(Storage::disk('local')->path(''));
        $real = realpath(Storage::disk('local')->path($generation->file_path));

        abort_if(
            $diskRoot === false || $real === false || ! str_starts_with($real, $diskRoot.DIRECTORY_SEPARATOR) || ! is_file($real),
            404
        );

        $prefix = $generation->document_type === 'bkp_honor' ? 'BKP-Honor' : 'BKP-Nota';
        $receipt = preg_replace('/[^A-Za-z0-9\-_]/', '-', (string) ($transaction->receipt_number ?: $transaction->id));

        return response()->download($real, "{$prefix}-{$receipt}.pdf", [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
