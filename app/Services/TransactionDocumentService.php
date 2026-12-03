<?php

namespace App\Services;

use App\Models\DocumentGeneration;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Support\Format;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mpdf\Mpdf;

class TransactionDocumentService
{
    public const BRANCH_NOTA = 'bkp_nota';

    public const BRANCH_HONOR = 'bkp_honor';

    public function __construct(
        private readonly TransactionService $transactionService,
        private readonly TransactionStatusService $statusService,
    ) {}

    /**
     * Tentukan cabang template dokumen berdasarkan tipe penyedia (toko vs perorangan).
     *
     * @return array{
     *   branch: string,
     *   tipe: string,
     *   label: string,
     *   default_doc_number: string
     * }
     */
    public function resolveBranch(Transaction $transaction): array
    {
        $transaction->loadMissing(['penyedia', 'institution']);
        $effective = $this->transactionService->effectiveData($transaction);
        $tipe = $effective['penyedia']['tipe'] ?? Penyedia::TIPE_TOKO;

        // FR-5: Nomor nota default = nomor bukti
        $defaultDocNumber = (string) ($effective['nota']['no_nota'] ?: ($transaction->receipt_number ?? ''));

        if ($tipe === Penyedia::TIPE_PERORANGAN) {
            return [
                'branch' => self::BRANCH_HONOR,
                'tipe' => Penyedia::TIPE_PERORANGAN,
                'label' => 'BKP + Tanda Terima Honor / Gaji',
                'default_doc_number' => $defaultDocNumber,
            ];
        }

        return [
            'branch' => self::BRANCH_NOTA,
            'tipe' => Penyedia::TIPE_TOKO,
            'label' => 'BKP + Nota Pembelian',
            'default_doc_number' => $defaultDocNumber,
        ];
    }

    /**
     * Bangun data siap-cetak untuk BKP + Nota (toko) atau BKP + Tanda Terima Honor (perorangan).
     *
     * @return array<string, mixed>
     */
    public function buildViewData(Transaction $transaction, ?string $docNumberOverride = null): array
    {
        $transaction->loadMissing(['institution.setting', 'penyedia', 'items']);
        $effective = $this->transactionService->effectiveData($transaction);
        $branchInfo = $this->resolveBranch($transaction);

        $docNumber = trim((string) ($docNumberOverride ?? $branchInfo['default_doc_number']));
        if ($docNumber === '') {
            $docNumber = (string) ($transaction->receipt_number ?? '-');
        }

        $dateObj = $transaction->transaction_date
            ? Carbon::parse($transaction->transaction_date)->locale('id')
            : now()->locale('id');

        return [
            'transaction' => $transaction,
            'institution' => $transaction->institution,
            'setting' => $transaction->institution?->setting,
            'effective' => $effective,
            'branch' => $branchInfo,
            'docNumber' => $docNumber,
            'terbilang' => ucfirst(Format::terbilang($effective['bkp']['amount'])),
            'bulanPembayaran' => $dateObj->translatedFormat('F Y'),
            'tanggalDokumen' => $dateObj->translatedFormat('d F Y'),
        ];
    }

    public function generatePdf(Transaction $transaction, ?string $docNumberOverride = null): DocumentGeneration
    {
        $branchInfo = $this->resolveBranch($transaction);
        $trimmedOverride = $docNumberOverride !== null ? trim($docNumberOverride) : null;

        if ($trimmedOverride !== null && $trimmedOverride !== '') {
            $manual = $transaction->manual_data ?? [];
            $manual['nota']['no_nota'] = $trimmedOverride;
            $transaction->updateQuietly(['manual_data' => $manual]);
            $transaction->refresh();
        }

        $viewData = $this->buildViewData($transaction, $trimmedOverride);
        $viewName = $branchInfo['branch'] === self::BRANCH_HONOR
            ? 'documents.bkp-honor'
            : 'documents.bkp-nota';

        $html = view($viewName, $viewData)->render();

        $setting = $transaction->institution?->setting;
        $paperSize = $setting?->paper_size ?: 'A4';
        $orientation = $setting?->paper_orientation === 'landscape' ? 'L' : 'P';
        $format = $paperSize === 'F4' ? [215, 330] : $paperSize;

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $format,
            'orientation' => $orientation,
            'tempDir' => storage_path('framework/cache'),
            'margin_top' => 15,
            'margin_right' => 15,
            'margin_bottom' => 15,
            'margin_left' => 15,
        ]);

        $mpdf->WriteHTML($html);
        $pdfBinary = $mpdf->Output('', 'S');

        $relativePath = sprintf(
            'documents/%d/%d/%s-%s.pdf',
            $transaction->institution_id,
            $transaction->id,
            $branchInfo['branch'],
            Str::uuid()->toString()
        );

        Storage::disk('local')->put($relativePath, $pdfBinary);

        return DB::transaction(function () use ($transaction, $branchInfo, $relativePath): DocumentGeneration {
            $generation = $transaction->documentGenerations()->create([
                'document_type' => $branchInfo['branch'],
                'file_path' => $relativePath,
                'generated_at' => now(),
                'created_at' => now(),
            ]);

            $this->statusService->sync($transaction->fresh());

            return $generation;
        });
    }
}
