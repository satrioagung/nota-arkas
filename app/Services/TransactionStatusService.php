<?php

namespace App\Services;

use App\Models\Penyedia;
use App\Models\Transaction;

class TransactionStatusService
{
    public const STATUS_INCOMPLETE = 'incomplete';

    public const STATUS_READY = 'ready';

    public const STATUS_GENERATED = 'generated';

    /**
     * Evaluasi kelengkapan BKP, Nota/Honor, Foto, dan status keseluruhan transaksi.
     *
     * @return array{
     *   bkp_complete: bool,
     *   nota_complete: bool,
     *   has_photos: bool,
     *   photo_count: int,
     *   items_count: int,
     *   overall_status: string,
     *   missing_bkp: list<string>,
     *   missing_nota: list<string>
     * }
     */
    public function evaluate(Transaction $transaction): array
    {
        $transaction->loadMissing(['penyedia', 'items', 'attachments', 'documentGenerations']);

        $manualBkp = $transaction->manual_data['bkp'] ?? [];
        $snapKas = $transaction->source_snapshot['kas_umum'] ?? [];

        $kodeRekening = trim((string) ($manualBkp['kode_rekening'] ?? $snapKas['kode_rekening'] ?? ''));

        $missingBkp = [];
        if (trim((string) ($transaction->receipt_number ?? '')) === '') {
            $missingBkp[] = 'Nomor bukti';
        }
        if ($transaction->transaction_date === null) {
            $missingBkp[] = 'Tanggal transaksi';
        }
        if (trim((string) ($transaction->description ?? '')) === '') {
            $missingBkp[] = 'Uraian transaksi';
        }
        if ((float) $transaction->amount <= 0) {
            $missingBkp[] = 'Nilai transaksi';
        }
        if ($kodeRekening === '') {
            $missingBkp[] = 'Kode rekening';
        }

        $bkpComplete = $missingBkp === [];

        $manualNota = $transaction->manual_data['nota'] ?? [];
        $manualPenyedia = $transaction->manual_data['penyedia'] ?? [];
        $snapNota = $transaction->source_snapshot['nota'] ?? [];

        $penyediaName = trim((string) (
            $manualNota['nama_toko']
            ?? $manualPenyedia['nama']
            ?? $transaction->penyedia?->nama
            ?? $snapNota['nama_toko']
            ?? ''
        ));
        $notaDate = trim((string) (
            $manualNota['tanggal_nota']
            ?? $snapNota['tanggal_nota']
            ?? ($transaction->transaction_date?->format('Y-m-d') ?? '')
        ));

        $itemsCount = $transaction->items->count();
        $isPerorangan = $transaction->penyedia?->tipe === Penyedia::TIPE_PERORANGAN;

        $missingNota = [];
        if ($penyediaName === '') {
            $missingNota[] = $isPerorangan ? 'Nama penerima honor' : 'Nama penyedia/toko';
        }
        if ($notaDate === '') {
            $missingNota[] = 'Tanggal nota/tanda terima';
        }
        if (! $isPerorangan && $itemsCount === 0) {
            $missingNota[] = 'Minimal 1 rincian barang';
        }

        $notaComplete = $missingNota === [];
        $photoCount = $transaction->attachments->count();
        $hasPhotos = $photoCount > 0;

        $hasGenerations = $transaction->documentGenerations->isNotEmpty()
            || $transaction->status === self::STATUS_GENERATED;

        if ($hasGenerations) {
            $overallStatus = self::STATUS_GENERATED;
        } elseif ($bkpComplete && $notaComplete) {
            $overallStatus = self::STATUS_READY;
        } else {
            $overallStatus = self::STATUS_INCOMPLETE;
        }

        return [
            'bkp_complete' => $bkpComplete,
            'nota_complete' => $notaComplete,
            'has_photos' => $hasPhotos,
            'photo_count' => $photoCount,
            'items_count' => $itemsCount,
            'overall_status' => $overallStatus,
            'missing_bkp' => $missingBkp,
            'missing_nota' => $missingNota,
        ];
    }

    public function sync(Transaction $transaction): string
    {
        $evaluation = $this->evaluate($transaction);
        $targetStatus = $evaluation['overall_status'];

        if ($transaction->status !== $targetStatus) {
            $transaction->update(['status' => $targetStatus]);
        }

        return $targetStatus;
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::STATUS_GENERATED => 'Sudah digenerate',
            self::STATUS_READY => 'Siap generate',
            default => 'Belum lengkap',
        };
    }

    public static function statusVariant(string $status): string
    {
        return match ($status) {
            self::STATUS_GENERATED => 'success',
            self::STATUS_READY => 'info',
            default => 'warning',
        };
    }
}
