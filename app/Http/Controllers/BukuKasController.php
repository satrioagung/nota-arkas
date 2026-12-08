<?php

namespace App\Http\Controllers;

use App\Services\Arkas\ArkasReportService;
use App\Services\InstitutionContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BukuKasController extends Controller
{
    public function download(
        Request $request,
        ArkasReportService $reportService,
        InstitutionContext $context,
    ): Response|BinaryFileResponse {
        $institution = $context->active();
        abort_if($institution === null, 403, 'Akses lembaga tidak valid.');

        $rawDocs = trim((string) $request->query('docs', (string) $request->query('doc', 'bku')));
        if ($rawDocs === 'all') {
            $types = array_keys(ArkasReportService::DOCUMENT_TYPES);
            $filenameSlug = 'all';
        } else {
            $requested = array_values(array_filter(array_map('trim', explode(',', $rawDocs))));
            $types = array_values(array_filter(
                $requested,
                static fn (string $t): bool => isset(ArkasReportService::DOCUMENT_TYPES[$t])
            ));
            if ($types === []) {
                $types = ['bku'];
            }
            $filenameSlug = count($types) === 1 ? $types[0] : 'all';
        }

        $options = [
            'tahun_anggaran' => (int) $request->query('tahun_anggaran', now()->year),
            'period_type' => (string) $request->query('period_type', 'bulanan'),
            'period_value' => (int) $request->query('period_value', now()->month),
            'sumber_dana_id' => $request->filled('sumber_dana_id') ? (int) $request->query('sumber_dana_id') : null,
            'paper_size' => in_array($request->query('paper_size', 'A4'), ['A4', 'F4'], true)
                ? (string) $request->query('paper_size', 'A4')
                : 'A4',
            'draft_mode' => in_array($request->query('draft_mode', 'auto'), ['auto', 'always', 'never'], true)
                ? (string) $request->query('draft_mode', 'auto')
                : 'auto',
            'show_ttd_kepsek' => $request->boolean('show_ttd_kepsek', true),
            'show_ttd_bendahara' => $request->boolean('show_ttd_bendahara', true),
            'show_cap_kepsek' => $request->boolean('show_cap_kepsek', true),
            'tanggal_cetak' => $request->filled('tanggal_cetak') ? (string) $request->query('tanggal_cetak') : null,
        ];

        $format = (string) $request->query('format', 'pdf');
        if ($format === 'zip') {
            $zipPath = $reportService->renderZipFile($institution, $types, $options);
            $filename = $reportService->buildSuggestedFilename($institution, $filenameSlug, $options, 'zip');

            return response()->download($zipPath, $filename, [
                'Content-Type' => 'application/zip',
            ])->deleteFileAfterSend(true);
        }

        $pdf = $reportService->renderPdfBinary($institution, $types, $options);
        $filename = $reportService->buildSuggestedFilename($institution, $filenameSlug, $options, 'pdf');
        $disposition = $request->query('disposition', 'attachment') === 'inline' ? 'inline' : 'attachment';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('%s; filename="%s"', $disposition, $filename),
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
