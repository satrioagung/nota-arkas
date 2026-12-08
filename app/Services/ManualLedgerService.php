<?php

namespace App\Services;

use App\Models\ArkasBudget;
use App\Models\ArkasLedgerEntry;
use App\Models\Institution;
use App\Models\Transaction;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManualLedgerService
{
    public function __construct(
        private readonly TransactionStatusService $statusService,
    ) {}

    public function ensureBudget(
        Institution $institution,
        int $tahun,
        ?string $sumberDanaName = null,
        ?int $budgetId = null,
        float $defaultPagu = 0.0,
    ): ArkasBudget {
        if ($budgetId !== null) {
            $byId = ArkasBudget::query()
                ->where('institution_id', $institution->id)
                ->find($budgetId);
            if ($byId !== null) {
                return $byId;
            }
        }

        $cleanName = trim((string) $sumberDanaName) !== '' ? trim((string) $sumberDanaName) : 'Dana Bantuan / Lainnya';

        $existing = ArkasBudget::query()
            ->where('institution_id', $institution->id)
            ->where('tahun_anggaran', $tahun)
            ->whereRaw('LOWER(TRIM(sumber_dana_name)) = ?', [mb_strtolower($cleanName)])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $nextSumberId = ((int) ArkasBudget::query()
            ->where('institution_id', $institution->id)
            ->max('id_ref_sumber_dana')) + 1;

        return ArkasBudget::query()->create([
            'institution_id' => $institution->id,
            'source_anggaran_id' => 'MANUAL-'.Str::uuid()->toString(),
            'tahun_anggaran' => $tahun,
            'id_ref_sumber_dana' => max(1, $nextSumberId),
            'sumber_dana_kode' => 'MANUAL',
            'sumber_dana_name' => $cleanName,
            'pagu_jumlah' => $defaultPagu,
            'is_approve' => true,
            'is_aktif' => true,
            'is_revisi' => 0,
            'principal_name' => $institution->principal_name,
            'principal_nip' => $institution->principal_nip,
            'treasurer_name' => $institution->treasurer_name,
            'treasurer_nip' => $institution->treasurer_nip,
            'aktivasi_periods' => [],
        ]);
    }

    public function suggestNextReceiptNumber(Institution $institution, string $prefix = 'BPU'): string
    {
        $maxNum = (int) Transaction::query()
            ->where('institution_id', $institution->id)
            ->where('receipt_prefix', strtoupper($prefix))
            ->max('receipt_num');

        return sprintf('%s%02d', strtoupper($prefix), $maxNum + 1);
    }

    /**
     * Buat transaksi belanja manual (khusus lembaga mode Non-ARKAS).
     *
     * @param  array<string, mixed>  $data
     */
    public function createManualTransaction(Institution $institution, array $data): Transaction
    {
        if (! $institution->isManualMode()) {
            throw new DomainException('Input transaksi manual hanya tersedia untuk lembaga Non-ARKAS.');
        }

        return DB::transaction(function () use ($institution, $data): Transaction {
            $txDate = (string) $data['transaction_date'];
            $year = (int) ($data['academic_year'] ?? substr($txDate, 0, 4));
            $paymentMethod = ($data['payment_method'] ?? 'tunai') === 'non_tunai' ? 'non_tunai' : 'tunai';
            $belanjaType = ($data['belanja_type'] ?? 'operasi') === 'modal' ? 'modal' : 'operasi';
            $prefix = $paymentMethod === 'non_tunai' ? 'BNU' : 'BPU';
            $receiptNumber = trim((string) ($data['receipt_number'] ?? '')) ?: $this->suggestNextReceiptNumber($institution, $prefix);

            $budget = $this->ensureBudget(
                $institution,
                $year,
                $data['sumber_dana'] ?? null,
                isset($data['arkas_budget_id']) && $data['arkas_budget_id'] !== '' ? (int) $data['arkas_budget_id'] : null
            );

            $items = is_array($data['items'] ?? null) ? $data['items'] : [];
            $computedAmount = 0.0;
            $preparedItems = [];

            foreach ($items as $idx => $item) {
                $name = trim((string) ($item['item_name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $qty = max(0.001, (float) ($item['quantity'] ?? 1));
                $unit = trim((string) ($item['unit'] ?? '')) ?: 'Unit';
                $price = max(0.0, (float) ($item['unit_price'] ?? 0));
                $subtotal = isset($item['subtotal']) && (float) $item['subtotal'] > 0
                    ? (float) $item['subtotal']
                    : round($qty * $price, 2);

                $computedAmount += $subtotal;
                $preparedItems[] = [
                    'item_name' => $name,
                    'quantity' => $qty,
                    'unit' => $unit,
                    'unit_price' => $price,
                    'subtotal' => $subtotal,
                    'sort_order' => $idx + 1,
                ];
            }

            $amount = $preparedItems !== [] ? $computedAmount : max(0.0, (float) ($data['amount'] ?? 0));

            if ($preparedItems === [] && trim((string) ($data['description'] ?? '')) !== '' && $amount > 0) {
                $preparedItems[] = [
                    'item_name' => trim((string) $data['description']),
                    'quantity' => 1,
                    'unit' => 'Paket',
                    'unit_price' => $amount,
                    'subtotal' => $amount,
                    'sort_order' => 1,
                ];
            }

            $kodeRekening = trim((string) ($data['kode_rekening'] ?? ''))
                ?: ($belanjaType === 'modal' ? '5.2.02.01.01.0001' : '5.1.02.01.01.0001');

            $tx = Transaction::query()->create([
                'institution_id' => $institution->id,
                'import_batch_id' => $data['import_batch_id'] ?? null,
                'academic_year' => $year,
                'source_transaction_id' => null,
                'source_note_id' => null,
                'transaction_date' => $txDate,
                'receipt_number' => $receiptNumber,
                'no_nota' => $receiptNumber,
                'description' => trim((string) $data['description']),
                'amount' => $amount,
                'penyedia_id' => ! empty($data['penyedia_id']) ? (int) $data['penyedia_id'] : null,
                'butuh_review_penyedia' => false,
                'manual_data' => [
                    'bkp' => [
                        'payment_method' => $paymentMethod,
                        'belanja_type' => $belanjaType,
                        'kode_rekening' => $kodeRekening,
                        'sumber_dana' => $budget->sumber_dana_name,
                        'arkas_budget_id' => $budget->id,
                        'uraian_kegiatan' => trim((string) ($data['uraian_kegiatan'] ?? $data['description'])),
                    ],
                ],
                'status' => 'imported',
            ]);

            foreach ($preparedItems as $itemRow) {
                $tx->items()->create($itemRow);
            }

            $this->statusService->sync($tx->fresh());
            $this->syncTransactionToLedger($tx->fresh('institution'));

            return $tx->fresh(['penyedia', 'items']);
        });
    }

    public function syncTransactionToLedger(Transaction $transaction): void
    {
        $transaction->loadMissing('institution');
        $institution = $transaction->institution;

        if ($institution === null || ! $institution->isManualMode() || $transaction->source_transaction_id !== null) {
            return;
        }

        $txDate = $transaction->transaction_date?->format('Y-m-d') ?? now()->format('Y-m-d');
        $year = (int) ($transaction->academic_year ?: substr($txDate, 0, 4));
        $bulan = max(1, min(12, (int) substr($txDate, 5, 2)));

        $bkpMeta = $transaction->manual_data['bkp'] ?? [];
        $paymentMethod = ($bkpMeta['payment_method'] ?? 'tunai') === 'non_tunai' ? 'non_tunai' : 'tunai';
        $belanjaType = ($bkpMeta['belanja_type'] ?? 'operasi') === 'modal' ? 'modal' : 'operasi';

        $budget = $this->ensureBudget(
            $institution,
            $year,
            $bkpMeta['sumber_dana'] ?? null,
            isset($bkpMeta['arkas_budget_id']) ? (int) $bkpMeta['arkas_budget_id'] : null
        );

        $idRefBku = $paymentMethod === 'non_tunai' ? 15 : 4;
        $kodeBku = $paymentMethod === 'non_tunai' ? 'BNU' : 'BPU';
        $kodeRekening = $bkpMeta['kode_rekening']
            ?? ($belanjaType === 'modal' ? '5.2.02.01.01.0001' : '5.1.02.01.01.0001');

        ArkasLedgerEntry::query()->updateOrCreate(
            [
                'institution_id' => $institution->id,
                'source_kas_umum_id' => 'MANUAL-TX-'.$transaction->id,
            ],
            [
                'arkas_budget_id' => $budget->id,
                'source_anggaran_id' => $budget->source_anggaran_id,
                'tahun_anggaran' => $year,
                'bulan' => $bulan,
                'id_ref_bku' => $idRefBku,
                'kode_bku' => $kodeBku,
                'tanggal_transaksi' => $txDate,
                'kode_kegiatan' => '05.05.01.',
                'nama_kegiatan' => $bkpMeta['uraian_kegiatan'] ?? $transaction->description,
                'snp_kode' => '05',
                'snp_nama' => 'Pelaksanaan Kegiatan',
                'sub_program_kode' => '05',
                'sub_program_nama' => 'Administrasi & Pelaksanaan Kegiatan',
                'kode_rekening' => $kodeRekening,
                'nama_rekening' => $belanjaType === 'modal' ? 'Belanja Modal' : 'Belanja Operasi',
                'no_bukti' => $transaction->receipt_number,
                'uraian' => $transaction->description,
                'saldo' => (float) $transaction->amount,
                'source_create_date' => now()->format('Y-m-d H:i:s'),
            ]
        );
    }

    public function deleteManualTransaction(Transaction $transaction): void
    {
        $transaction->loadMissing('institution');
        if ($transaction->institution === null || ! $transaction->institution->isManualMode() || $transaction->source_transaction_id !== null) {
            throw new DomainException('Hanya transaksi input manual pada lembaga Non-ARKAS yang dapat dihapus.');
        }

        DB::transaction(function () use ($transaction): void {
            ArkasLedgerEntry::query()
                ->where('institution_id', $transaction->institution_id)
                ->where('source_kas_umum_id', 'MANUAL-TX-'.$transaction->id)
                ->delete();

            $transaction->items()->delete();
            $transaction->attachments()->delete();
            $transaction->documentAttachments()->delete();
            $transaction->documentGenerations()->delete();
            $transaction->audits()->delete();
            $transaction->delete();
        });
    }

    /**
     * Catat mutasi kas non-belanja untuk Buku Kas mode Non-ARKAS.
     *
     * @param  array<string, mixed>  $data
     */
    public function addNonExpenseCashEntry(Institution $institution, array $data): void
    {
        if (! $institution->isManualMode()) {
            throw new DomainException('Input kas manual hanya tersedia untuk lembaga Non-ARKAS.');
        }

        $date = (string) $data['tanggal_transaksi'];
        $year = (int) ($data['tahun_anggaran'] ?? substr($date, 0, 4));
        $bulan = max(1, min(12, (int) substr($date, 5, 2)));
        $amount = max(0.0, (float) ($data['saldo'] ?? 0));
        $noBukti = trim((string) ($data['no_bukti'] ?? '')) ?: null;
        $uraian = trim((string) $data['uraian']);
        $jenis = (string) $data['jenis_mutasi'];

        $budget = $this->ensureBudget(
            $institution,
            $year,
            $data['sumber_dana'] ?? null,
            isset($data['arkas_budget_id']) && $data['arkas_budget_id'] !== '' ? (int) $data['arkas_budget_id'] : null
        );

        DB::transaction(function () use ($institution, $budget, $year, $bulan, $date, $noBukti, $uraian, $amount, $jenis, $data): void {
            $createRow = function (int $idRefBku, string $kodeBku, string $rowUraian, array $taxFlags = []) use (
                $institution, $budget, $year, $bulan, $date, $noBukti, $amount
            ): void {
                ArkasLedgerEntry::query()->create(array_merge([
                    'institution_id' => $institution->id,
                    'arkas_budget_id' => $budget->id,
                    'source_anggaran_id' => $budget->source_anggaran_id,
                    'tahun_anggaran' => $year,
                    'bulan' => $bulan,
                    'id_ref_bku' => $idRefBku,
                    'kode_bku' => $kodeBku,
                    'tanggal_transaksi' => $date,
                    'no_bukti' => $noBukti,
                    'uraian' => $rowUraian,
                    'saldo' => $amount,
                    'source_kas_umum_id' => 'MANUAL-KAS-'.Str::uuid()->toString(),
                    'source_create_date' => now()->format('Y-m-d H:i:s'),
                ], $taxFlags));
            };

            match ($jenis) {
                'terima_dana' => $createRow(2, 'BBU', $uraian ?: "Terima Dana {$budget->sumber_dana_name}"),
                'tarik_tunai' => (function () use ($createRow, $uraian): void {
                    $label = $uraian ?: 'Tarik Tunai dari Bank';
                    $createRow(3, 'BBU', $label);
                    $createRow(12, 'PBS', 'Pergeseran Uang di Bank ('.$label.')');
                })(),
                'setor_tunai' => (function () use ($createRow, $uraian): void {
                    $label = $uraian ?: 'Setor Tunai ke Bank';
                    $createRow(13, 'PSS', 'Pergeseran Setor ('.$label.')');
                    $createRow(5, 'BBU', $label);
                })(),
                'saldo_awal_bank' => $createRow(8, 'SAB', $uraian ?: 'Saldo Awal Bank'),
                'saldo_awal_tunai' => $createRow(9, 'SAT', $uraian ?: 'Saldo Awal Tunai'),
                'bunga_bank' => $createRow(6, 'BBU', $uraian ?: 'Bunga Bank'),
                'pajak_bunga' => $createRow(7, 'BPU', $uraian ?: 'Pajak Bunga Bank'),
                'pajak_terima' => $createRow(10, 'PBT', $uraian ?: 'Terima / Pungut Pajak', $this->buildTaxFlags((string) ($data['jenis_pajak'] ?? 'ppn'))),
                'pajak_setor' => $createRow(11, 'PBS', $uraian ?: 'Setor Pajak', $this->buildTaxFlags((string) ($data['jenis_pajak'] ?? 'ppn'))),
                default => throw new DomainException('Jenis mutasi kas tidak dikenali.'),
            };
        });
    }

    public function deleteCashEntry(Institution $institution, int $entryId): void
    {
        if (! $institution->isManualMode()) {
            throw new DomainException('Hanya mutasi kas manual pada lembaga Non-ARKAS yang dapat dihapus.');
        }

        $entry = ArkasLedgerEntry::query()
            ->where('institution_id', $institution->id)
            ->whereNotIn('id_ref_bku', [4, 15, 24, 35])
            ->findOrFail($entryId);

        $entry->delete();
    }

    public function toggleMonthClosed(Institution $institution, int $budgetId, int $month): void
    {
        if (! $institution->isManualMode()) {
            return;
        }

        $budget = ArkasBudget::query()
            ->where('institution_id', $institution->id)
            ->findOrFail($budgetId);

        $periods = $budget->aktivasi_periods ?? [];
        $current = $periods[$month] ?? $periods[(string) $month] ?? [];
        $nextClosed = ! (bool) ($current['is_closed'] ?? false);

        $periods[$month] = [
            'id_periode' => 80 + $month,
            'bulan' => $month,
            'is_closed' => $nextClosed,
            'tanggal_finish' => $nextClosed ? now()->format('Y-m-d') : null,
        ];

        $budget->update(['aktivasi_periods' => $periods]);
    }

    /**
     * @return array<string, int>
     */
    private function buildTaxFlags(string $taxType): array
    {
        return [
            'is_ppn' => $taxType === 'ppn' ? 1 : 0,
            'is_pph_21' => $taxType === 'pph_21' ? 1 : 0,
            'is_pph_22' => $taxType === 'pph_22' ? 1 : 0,
            'is_pph_23' => $taxType === 'pph_23' ? 1 : 0,
            'is_pph_4' => $taxType === 'pph_4' ? 1 : 0,
            'is_sspd' => $taxType === 'sspd' ? 1 : 0,
        ];
    }
}
