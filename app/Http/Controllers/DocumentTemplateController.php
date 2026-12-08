<?php

namespace App\Http\Controllers;

use App\Models\DocumentTemplate;
use App\Models\Transaction;
use App\Services\DocxTemplateService;
use App\Services\InstitutionAssetService;
use App\Services\InstitutionContext;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentTemplateController extends Controller
{
    public function downloadStarterDocx(string $type, DocxTemplateService $docxService): BinaryFileResponse
    {
        $allowed = ['bkp', 'bkp_honor', 'nota', 'honor', 'bast', 'surat_pesanan', 'surat_penawaran', 'custom'];
        $normalized = in_array($type, $allowed, true) ? $type : 'bkp';
        $path = $docxService->buildStarterDocx($normalized);

        return response()->download($path, "contoh-template-{$normalized}.docx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }

    public function downloadTemplateDocx(
        DocumentTemplate $template,
        InstitutionContext $context,
        InstitutionAssetService $assetService,
        DocxTemplateService $docxService,
    ): BinaryFileResponse {
        $activeInstitutionId = $context->id();
        abort_if($activeInstitutionId === null || $template->institution_id !== $activeInstitutionId, 404);

        $filename = Str::slug($template->template_name ?: 'template').'.docx';

        if ($template->isDocx()) {
            $real = $assetService->resolveLocalImagePath($template->docx_path);
            abort_if($real === null, 404);

            return response()->download($real, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ]);
        }

        // Ekspor starter .docx sesuai jenis template utama agar langsung bisa diedit di Word
        $starterType = in_array($template->document_type, ['bkp', 'bkp_honor', 'nota', 'honor', 'bast', 'surat_pesanan', 'surat_penawaran', 'custom'], true)
            ? $template->document_type
            : 'bkp';
        $starterPath = $docxService->buildStarterDocx($starterType);

        return response()->download($starterPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }

    public function downloadTransactionDocx(
        Request $request,
        Transaction $transaction,
        InstitutionContext $context,
        DocxTemplateService $docxService,
    ): BinaryFileResponse {
        $activeInstitutionId = $context->id();
        abort_if($activeInstitutionId === null || $transaction->institution_id !== $activeInstitutionId, 404);

        $transaction->loadMissing('penyedia.notaTemplate');
        $templateId = $request->query('template_id');
        $template = null;

        if ($templateId !== null && $templateId !== '') {
            $template = DocumentTemplate::query()
                ->where('institution_id', $activeInstitutionId)
                ->findOrFail((int) $templateId);
        } elseif ($transaction->penyedia?->isPerorangan()) {
            $template = DocumentTemplate::query()
                ->where('institution_id', $activeInstitutionId)
                ->whereIn('document_type', [DocumentTemplate::TYPE_BKP_HONOR, DocumentTemplate::TYPE_HONOR])
                ->where('source_format', DocumentTemplate::FORMAT_DOCX)
                ->orderByRaw("CASE document_type WHEN 'bkp_honor' THEN 1 ELSE 2 END")
                ->latest('id')
                ->first();
        } elseif ($transaction->penyedia?->notaTemplate?->isDocx()) {
            $template = $transaction->penyedia->notaTemplate;
        } else {
            $template = DocumentTemplate::query()
                ->where('institution_id', $activeInstitutionId)
                ->where('source_format', DocumentTemplate::FORMAT_DOCX)
                ->orderByRaw("CASE document_type WHEN 'bkp' THEN 1 WHEN 'nota' THEN 2 ELSE 3 END")
                ->latest('id')
                ->first();
        }

        abort_if($template === null || ! $template->isDocx(), 404);

        $filledPath = $docxService->fillDocxTemplate($template, $transaction);
        $receipt = Str::slug((string) ($transaction->receipt_number ?: 'TX-'.$transaction->id));
        $tplSlug = Str::slug($template->template_name ?: 'dokumen');

        return response()->download($filledPath, "{$tplSlug}-{$receipt}.docx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }
}
