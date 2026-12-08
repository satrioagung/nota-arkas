<?php

namespace App\Services;

use App\Models\Penyedia;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TransactionService
{
    public function __construct(
        private readonly TransactionStatusService $statusService,
    ) {}

    /**
     * Ambil nilai efektif BKP, Nota, dan Penyedia (menggabungkan source_snapshot, relasi, dan manual_data).
     *
     * @return array<string, mixed>
     */
    public function effectiveData(Transaction $transaction): array
    {
        $transaction->loadMissing(['penyedia', 'importBatch']);

        $snap = $transaction->source_snapshot ?? [];
        $snapKas = $snap['kas_umum'] ?? [];
        $snapNota = $snap['nota'] ?? [];
        $snapAnggaran = $snap['anggaran'] ?? [];
        $snapRapbs = $snap['rapbs'] ?? [];

        $manual = $transaction->manual_data ?? [];
        $manualBkp = $manual['bkp'] ?? [];
        $manualNota = $manual['nota'] ?? [];
        $manualPenyedia = $manual['penyedia'] ?? [];

        $receiptNumber = $transaction->receipt_number ?? ($snapKas['no_bukti'] ?? null);

        $bkp = [
            'receipt_number' => $receiptNumber,
            'transaction_date' => $transaction->transaction_date?->format('Y-m-d'),
            'description' => $transaction->description,
            'amount' => (float) $transaction->amount,
            'kode_rekening' => $manualBkp['kode_rekening'] ?? ($snapKas['kode_rekening'] ?? null),
            'nama_rekening' => $manualBkp['nama_rekening'] ?? ($snapKas['nama_rekening'] ?? null),
            'academic_year' => $transaction->academic_year ?? $snap['academic_year'] ?? $transaction->importBatch?->academic_year ?? $transaction->transaction_date?->year,
            'sumber_dana' => $manualBkp['sumber_dana'] ?? ($snapAnggaran['nama_sumber_dana'] ?? null),
            'uraian_kegiatan' => $manualBkp['uraian_kegiatan'] ?? ($snapRapbs['uraian_kegiatan'] ?? null),
        ];

        $rawNotaNumber = $this->nullableTrim($manualNota['no_nota'] ?? null)
            ?? $this->nullableTrim($transaction->no_nota ?? null)
            ?? $this->nullableTrim($snapNota['no_nota'] ?? null);

        // FR-5: Default nomor nota = nomor bukti transaksi apabila belum diisi/override
        $defaultNotaNumber = $rawNotaNumber ?? $this->nullableTrim($receiptNumber);

        $penyediaModel = $transaction->penyedia;

        $nota = [
            'no_nota' => $defaultNotaNumber,
            'no_nota_raw' => $rawNotaNumber,
            'tanggal_nota' => $manualNota['tanggal_nota'] ?? ($snapNota['tanggal_nota'] ?? $transaction->transaction_date?->format('Y-m-d')),
            'nama_toko' => $manualNota['nama_toko'] ?? $penyediaModel?->nama ?? ($snapNota['nama_toko'] ?? null),
            'alamat_toko' => $manualNota['alamat_toko'] ?? $penyediaModel?->address ?? ($snapNota['alamat_toko'] ?? null),
            'no_telp' => $manualNota['no_telp'] ?? $penyediaModel?->hp ?? ($snapNota['no_telp'] ?? null),
            'npwp' => $manualNota['npwp'] ?? $penyediaModel?->npwp ?? ($snapNota['npwp'] ?? null),
            'total' => isset($manualNota['total']) ? (float) $manualNota['total'] : (float) $transaction->amount,
            'is_badan_usaha' => array_key_exists('is_badan_usaha', $manualNota)
                ? (bool) $manualNota['is_badan_usaha']
                : (bool) ($snapNota['is_badan_usaha'] ?? false),
        ];

        $penyedia = [
            'id' => $penyediaModel?->id,
            'tipe' => $manualPenyedia['tipe'] ?? $penyediaModel?->tipe ?? Penyedia::TIPE_TOKO,
            'nama' => $manualPenyedia['nama'] ?? $penyediaModel?->nama ?? ($snapNota['nama_toko'] ?? null),
            'deskripsi' => $manualPenyedia['deskripsi'] ?? $penyediaModel?->deskripsi ?? (($snapNota['is_badan_usaha'] ?? false) ? 'Badan Usaha' : null),
            'owner' => $manualPenyedia['owner'] ?? $penyediaModel?->owner,
            'nip_nuptk' => $manualPenyedia['nip_nuptk'] ?? $penyediaModel?->nip_nuptk,
            'hp' => $manualPenyedia['hp'] ?? $penyediaModel?->hp ?? ($snapNota['no_telp'] ?? null),
            'address' => $manualPenyedia['address'] ?? $penyediaModel?->address ?? ($snapNota['alamat_toko'] ?? null),
            'npwp' => $manualPenyedia['npwp'] ?? $penyediaModel?->npwp ?? ($snapNota['npwp'] ?? null),
            'rekening_bank' => $manualPenyedia['rekening_bank'] ?? $penyediaModel?->rekening_bank,
            'kop' => $manualPenyedia['kop'] ?? $penyediaModel?->kop,
            'stempel' => $manualPenyedia['stempel'] ?? $penyediaModel?->stempel,
        ];

        return [
            'bkp' => $bkp,
            'nota' => $nota,
            'penyedia' => $penyedia,
            'has_manual_override' => ! empty($manual),
        ];
    }

    /**
     * FR-6 / FR-8: Ganti cepat penyedia header transaksi langsung dari dropdown inline di tabel.
     */
    public function quickAssignPenyedia(Transaction $transaction, ?int $penyediaId): Transaction
    {
        return DB::transaction(function () use ($transaction, $penyediaId): Transaction {
            $penyedia = null;

            if ($penyediaId !== null) {
                $penyedia = Penyedia::query()
                    ->where('institution_id', $transaction->institution_id)
                    ->findOrFail($penyediaId);
            }

            $manual = $transaction->manual_data ?? [];
            $manual['edited_flags']['penyedia'] = true;
            $manual['last_edited_at'] = now()->toIso8601String();

            if ($penyedia !== null) {
                $manual['penyedia'] = [
                    'tipe' => $penyedia->tipe,
                    'nama' => $penyedia->nama,
                    'deskripsi' => $penyedia->deskripsi,
                    'owner' => $penyedia->owner,
                    'nip_nuptk' => $penyedia->nip_nuptk,
                    'hp' => $penyedia->hp,
                    'address' => $penyedia->address,
                    'npwp' => $penyedia->npwp,
                    'rekening_bank' => $penyedia->rekening_bank,
                    'kop' => $penyedia->kop,
                ];
                $manual['nota']['nama_toko'] = $penyedia->nama;
                $manual['nota']['alamat_toko'] = $penyedia->address;
                $manual['nota']['no_telp'] = $penyedia->hp;
                $manual['nota']['npwp'] = $penyedia->npwp;
            } else {
                unset($manual['penyedia']);
            }

            $transaction->update([
                'penyedia_id' => $penyedia?->id,
                'butuh_review_penyedia' => false,
                'manual_data' => $manual,
            ]);

            $this->statusService->sync($transaction->fresh());

            return $transaction->fresh(['penyedia', 'items', 'attachments', 'audits']);
        });
    }

    public function updateBkp(Transaction $transaction, array $data): Transaction
    {
        return DB::transaction(function () use ($transaction, $data): Transaction {
            $manual = $transaction->manual_data ?? [];
            $manual['bkp'] = [
                'receipt_number' => $this->nullableTrim($data['receipt_number'] ?? null),
                'transaction_date' => $data['transaction_date'],
                'description' => trim((string) $data['description']),
                'amount' => (float) $data['amount'],
                'kode_rekening' => $this->nullableTrim($data['kode_rekening'] ?? null),
                'nama_rekening' => $this->nullableTrim($data['nama_rekening'] ?? null),
                'sumber_dana' => $this->nullableTrim($data['sumber_dana'] ?? null),
                'uraian_kegiatan' => $this->nullableTrim($data['uraian_kegiatan'] ?? null),
            ];
            $manual['edited_flags']['bkp'] = true;
            $manual['last_edited_at'] = now()->toIso8601String();

            $updatePayload = [
                'receipt_number' => $manual['bkp']['receipt_number'],
                'transaction_date' => $manual['bkp']['transaction_date'],
                'description' => $manual['bkp']['description'],
                'amount' => $manual['bkp']['amount'],
                'manual_data' => $manual,
            ];

            if (array_key_exists('no_nota', $data)) {
                $noNota = $this->nullableTrim($data['no_nota']) ?? $manual['bkp']['receipt_number'];
                $manual['nota']['no_nota'] = $noNota;
                $updatePayload['no_nota'] = $noNota;
                $updatePayload['manual_data'] = $manual;
            }

            $transaction->update($updatePayload);

            $this->statusService->sync($transaction);
            app(ManualLedgerService::class)->syncTransactionToLedger($transaction->fresh('institution'));

            return $transaction->fresh(['penyedia', 'items', 'attachments', 'audits']);
        });
    }

    /**
     * @param  'transaction_only'|'update_master'  $saveMode
     */
    public function updateNota(Transaction $transaction, array $data, string $saveMode = 'transaction_only'): Transaction
    {
        return DB::transaction(function () use ($transaction, $data, $saveMode): Transaction {
            $noNota = $this->nullableTrim($data['no_nota'] ?? null);

            $notaPayload = [
                'no_nota' => $noNota,
                'tanggal_nota' => $this->nullableTrim($data['tanggal_nota'] ?? null),
                'nama_toko' => $this->nullableTrim($data['nama_toko'] ?? null),
                'alamat_toko' => $this->nullableTrim($data['alamat_toko'] ?? null),
                'no_telp' => $this->nullableTrim($data['no_telp'] ?? null),
                'npwp' => $this->nullableTrim($data['npwp'] ?? null),
                'total' => is_numeric($data['total'] ?? null) ? (float) $data['total'] : (float) $transaction->amount,
                'is_badan_usaha' => (bool) ($data['is_badan_usaha'] ?? false),
            ];

            $manual = $transaction->manual_data ?? [];
            $manual['nota'] = $notaPayload;
            $manual['edited_flags']['nota'] = true;
            $manual['last_edited_at'] = now()->toIso8601String();

            $penyediaId = isset($data['penyedia_id']) && $data['penyedia_id'] !== ''
                ? (int) $data['penyedia_id']
                : $transaction->penyedia_id;

            if ($penyediaId !== null) {
                $penyedia = Penyedia::query()
                    ->where('institution_id', $transaction->institution_id)
                    ->findOrFail($penyediaId);
                $penyediaId = $penyedia->id;
            }

            if ($saveMode === 'update_master' && $notaPayload['nama_toko'] !== null) {
                if ($penyediaId !== null) {
                    $penyedia = Penyedia::query()
                        ->where('institution_id', $transaction->institution_id)
                        ->findOrFail($penyediaId);

                    $penyedia->update([
                        'nama' => $notaPayload['nama_toko'],
                        'address' => $notaPayload['alamat_toko'],
                        'hp' => $notaPayload['no_telp'],
                        'npwp' => $notaPayload['npwp'],
                    ]);
                } else {
                    $penyedia = Penyedia::query()->create([
                        'institution_id' => $transaction->institution_id,
                        'tipe' => Penyedia::TIPE_TOKO,
                        'nama' => $notaPayload['nama_toko'],
                        'address' => $notaPayload['alamat_toko'],
                        'hp' => $notaPayload['no_telp'],
                        'npwp' => $notaPayload['npwp'],
                    ]);
                    $penyediaId = $penyedia->id;
                }
            }

            $transaction->update([
                'penyedia_id' => $penyediaId,
                'no_nota' => $noNota ?: $transaction->receipt_number,
                'butuh_review_penyedia' => false,
                'manual_data' => $manual,
            ]);

            $this->statusService->sync($transaction);

            return $transaction->fresh(['penyedia', 'items', 'attachments', 'audits']);
        });
    }

    /**
     * @param  'transaction_only'|'update_master'  $saveMode
     */
    public function updatePenyedia(Transaction $transaction, array $data, string $saveMode = 'transaction_only'): Transaction
    {
        return DB::transaction(function () use ($transaction, $data, $saveMode): Transaction {
            $tipe = in_array($data['tipe'] ?? null, [Penyedia::TIPE_TOKO, Penyedia::TIPE_PERORANGAN], true)
                ? $data['tipe']
                : Penyedia::TIPE_TOKO;

            $penyediaPayload = [
                'tipe' => $tipe,
                'nama' => $this->nullableTrim($data['nama'] ?? null),
                'deskripsi' => $this->nullableTrim($data['deskripsi'] ?? null),
                'owner' => $tipe === Penyedia::TIPE_TOKO ? $this->nullableTrim($data['owner'] ?? null) : null,
                'nip_nuptk' => $tipe === Penyedia::TIPE_PERORANGAN ? $this->nullableTrim($data['nip_nuptk'] ?? null) : null,
                'hp' => $this->nullableTrim($data['hp'] ?? null),
                'address' => $this->nullableTrim($data['address'] ?? null),
                'npwp' => $this->nullableTrim($data['npwp'] ?? null),
                'rekening_bank' => $tipe === Penyedia::TIPE_PERORANGAN ? $this->nullableTrim($data['rekening_bank'] ?? null) : null,
                'kop' => $tipe === Penyedia::TIPE_TOKO ? $this->nullableTrim($data['kop'] ?? null) : null,
            ];

            $manual = $transaction->manual_data ?? [];
            $manual['penyedia'] = $penyediaPayload;
            $manual['edited_flags']['penyedia'] = true;
            $manual['last_edited_at'] = now()->toIso8601String();

            $penyediaId = isset($data['penyedia_id']) && $data['penyedia_id'] !== ''
                ? (int) $data['penyedia_id']
                : $transaction->penyedia_id;

            if ($penyediaId !== null) {
                $penyedia = Penyedia::query()
                    ->where('institution_id', $transaction->institution_id)
                    ->findOrFail($penyediaId);
                $penyediaId = $penyedia->id;
            }

            if ($saveMode === 'update_master' && $penyediaPayload['nama'] !== null) {
                if ($penyediaId !== null) {
                    $penyedia = Penyedia::query()
                        ->where('institution_id', $transaction->institution_id)
                        ->findOrFail($penyediaId);

                    $penyedia->update($penyediaPayload);
                } else {
                    $penyedia = Penyedia::query()->create([
                        ...$penyediaPayload,
                        'institution_id' => $transaction->institution_id,
                    ]);
                    $penyediaId = $penyedia->id;
                }
            }

            $transaction->update([
                'penyedia_id' => $penyediaId,
                'butuh_review_penyedia' => false,
                'manual_data' => $manual,
            ]);

            $this->statusService->sync($transaction);

            return $transaction->fresh(['penyedia', 'items', 'attachments', 'audits']);
        });
    }

    public function addItem(Transaction $transaction, array $data): TransactionItem
    {
        return DB::transaction(function () use ($transaction, $data): TransactionItem {
            $qty = (float) $data['quantity'];
            $price = (float) $data['unit_price'];
            $subtotal = isset($data['subtotal']) && is_numeric($data['subtotal']) && (float) $data['subtotal'] > 0
                ? (float) $data['subtotal']
                : round($qty * $price, 2);

            $nextSort = ((int) $transaction->items()->max('sort_order')) + 1;

            $item = $transaction->items()->create([
                'item_name' => trim((string) $data['item_name']),
                'quantity' => $qty,
                'unit' => $this->nullableTrim($data['unit'] ?? null) ?? 'Unit',
                'unit_price' => $price,
                'subtotal' => $subtotal,
                'sort_order' => $nextSort,
            ]);

            $this->recalculateHeaderFromItems($transaction);
            $this->markItemsEditedAndAudit($transaction, 'item_added', null, $item->toArray());

            return $item;
        });
    }

    public function updateItem(Transaction $transaction, TransactionItem $item, array $data): TransactionItem
    {
        if ($item->transaction_id !== $transaction->id) {
            throw new DomainException('Rincian barang tidak milik transaksi ini.');
        }

        return DB::transaction(function () use ($transaction, $item, $data): TransactionItem {
            $oldValues = $item->only(['item_name', 'quantity', 'unit', 'unit_price', 'subtotal']);
            $qty = (float) $data['quantity'];
            $price = (float) $data['unit_price'];
            $subtotal = isset($data['subtotal']) && is_numeric($data['subtotal']) && (float) $data['subtotal'] > 0
                ? (float) $data['subtotal']
                : round($qty * $price, 2);

            $item->update([
                'item_name' => trim((string) $data['item_name']),
                'quantity' => $qty,
                'unit' => $this->nullableTrim($data['unit'] ?? null) ?? 'Unit',
                'unit_price' => $price,
                'subtotal' => $subtotal,
            ]);

            $this->recalculateHeaderFromItems($transaction);
            $this->markItemsEditedAndAudit(
                $transaction,
                'item_updated',
                $oldValues,
                $item->only(['item_name', 'quantity', 'unit', 'unit_price', 'subtotal'])
            );

            return $item->fresh();
        });
    }

    public function deleteItem(Transaction $transaction, TransactionItem $item): void
    {
        if ($item->transaction_id !== $transaction->id) {
            throw new DomainException('Rincian barang tidak milik transaksi ini.');
        }

        DB::transaction(function () use ($transaction, $item): void {
            $oldValues = $item->only(['item_name', 'quantity', 'unit', 'unit_price', 'subtotal']);
            $item->delete();

            $this->recalculateHeaderFromItems($transaction);
            $this->markItemsEditedAndAudit($transaction, 'item_deleted', $oldValues, null);
        });
    }

    public function resetToArkasSource(Transaction $transaction): Transaction
    {
        $snapshot = $transaction->source_snapshot;

        if (empty($snapshot) || empty($snapshot['kas_umum'])) {
            throw new DomainException('Transaksi ini tidak memiliki data snapshot asli ARKAS.');
        }

        return DB::transaction(function () use ($transaction, $snapshot): Transaction {
            $oldValues = [
                'receipt_number' => $transaction->receipt_number,
                'no_nota' => $transaction->no_nota,
                'transaction_date' => $transaction->transaction_date?->format('Y-m-d'),
                'description' => $transaction->description,
                'amount' => (float) $transaction->amount,
                'penyedia_id' => $transaction->penyedia_id,
                'manual_data' => $transaction->manual_data,
            ];

            $kas = $snapshot['kas_umum'];
            $nota = $snapshot['nota'] ?? null;
            $rapbs = $snapshot['rapbs'] ?? [];
            $rawItems = $snapshot['items'] ?? null;

            $date = Carbon::parse($kas['tanggal_transaksi'])->format('Y-m-d');
            $receiptNumber = $this->nullableTrim($kas['no_bukti'] ?? ($nota['no_bukti'] ?? null));
            $noNota = $this->nullableTrim($nota['no_nota'] ?? null) ?? $receiptNumber;

            $penyediaId = null;
            $storeName = $this->nullableTrim($nota['nama_toko'] ?? null);

            if ($storeName !== null) {
                $penyedia = Penyedia::query()
                    ->where('institution_id', $transaction->institution_id)
                    ->whereRaw('LOWER(TRIM(nama)) = ?', [mb_strtolower($storeName)])
                    ->first();

                if ($penyedia === null) {
                    $penyedia = Penyedia::query()->create([
                        'institution_id' => $transaction->institution_id,
                        'tipe' => Penyedia::TIPE_TOKO,
                        'nama' => $storeName,
                        'deskripsi' => ! empty($nota['is_badan_usaha']) ? 'Badan Usaha' : null,
                        'address' => $this->nullableTrim($nota['alamat_toko'] ?? null),
                        'hp' => $this->nullableTrim($nota['no_telp'] ?? null),
                        'npwp' => $this->nullableTrim($nota['npwp'] ?? null),
                    ]);
                }
                $penyediaId = $penyedia->id;
            }

            $transaction->items()->delete();
            $restoredItems = [];

            if (is_array($rawItems) && $rawItems !== []) {
                $totalAmount = 0.0;
                foreach ($rawItems as $idx => $itemSnap) {
                    $itemName = $this->nullableTrim($itemSnap['uraian'] ?? null) ?? 'Belanja ARKAS';
                    $qty = (float) ($itemSnap['volume'] ?: 1);
                    if ($qty <= 0) {
                        $qty = 1.0;
                    }
                    $subtotal = (float) ($itemSnap['saldo'] ?? 0);
                    $unitPrice = round($subtotal / $qty, 2);

                    $transaction->items()->create([
                        'source_item_id' => $itemSnap['id_kas_umum'] ?? null,
                        'item_name' => $itemName,
                        'quantity' => $qty,
                        'unit' => $this->nullableTrim($rapbs['satuan'] ?? null) ?? 'Unit',
                        'unit_price' => $unitPrice,
                        'subtotal' => $subtotal,
                        'sort_order' => $idx + 1,
                    ]);
                    $totalAmount += $subtotal;
                    $restoredItems[] = $itemName;
                }
                $amount = $totalAmount;
                $description = count($restoredItems) > 1
                    ? $restoredItems[0].' + '.(count($restoredItems) - 1).' item lainnya'
                    : ($restoredItems[0] ?? 'Belanja ARKAS');
            } else {
                $description = $this->nullableTrim($kas['uraian'] ?? ($rapbs['uraian'] ?? null)) ?? 'Belanja ARKAS';
                $amount = (float) ($kas['saldo'] ?? 0);
                $qty = (float) ($kas['volume'] ?: 1);
                if ($qty <= 0) {
                    $qty = 1.0;
                }
                $unit = $this->nullableTrim($rapbs['satuan'] ?? null) ?? 'Unit';
                $unitPrice = is_numeric($rapbs['harga_satuan'] ?? null) && (float) $rapbs['harga_satuan'] > 0
                    ? (float) $rapbs['harga_satuan']
                    : round($amount / $qty, 2);

                $transaction->items()->create([
                    'source_item_id' => $kas['id_kas_umum'] ?? null,
                    'item_name' => $description,
                    'quantity' => $qty,
                    'unit' => $unit,
                    'unit_price' => $unitPrice,
                    'subtotal' => $amount,
                    'sort_order' => 1,
                ]);
            }

            $parsedReceipt = Transaction::parseReceiptNumber($receiptNumber);

            $transaction->updateQuietly([
                'receipt_number' => $receiptNumber,
                'receipt_prefix' => $parsedReceipt['prefix'],
                'receipt_num' => $parsedReceipt['number'],
                'no_nota' => $noNota,
                'transaction_date' => $date,
                'description' => $description,
                'amount' => $amount,
                'penyedia_id' => $penyediaId,
                'butuh_review_penyedia' => false,
                'manual_data' => null,
            ]);

            $this->statusService->sync($transaction->fresh());

            $transaction->audits()->create([
                'user_id' => Auth::id(),
                'action' => 'reset_to_arkas',
                'old_values' => $oldValues,
                'new_values' => [
                    'receipt_number' => $receiptNumber,
                    'no_nota' => $noNota,
                    'transaction_date' => $date,
                    'description' => $description,
                    'amount' => $amount,
                    'penyedia_id' => $penyediaId,
                    'manual_data' => null,
                ],
                'created_at' => now(),
            ]);

            return $transaction->fresh(['penyedia', 'items', 'attachments', 'audits']);
        });
    }

    private function recalculateHeaderFromItems(Transaction $transaction): void
    {
        $items = $transaction->items()->orderBy('sort_order')->orderBy('id')->get();
        if ($items->isEmpty()) {
            return;
        }

        $total = (float) $items->sum('subtotal');
        $updates = ['amount' => $total];

        if (empty($transaction->manual_data['edited_flags']['bkp'])) {
            $count = $items->count();
            $updates['description'] = $count > 1
                ? $items->first()->item_name.' + '.($count - 1).' item lainnya'
                : $items->first()->item_name;
        }

        $transaction->updateQuietly($updates);
    }

    private function markItemsEditedAndAudit(Transaction $transaction, string $action, ?array $oldValues, ?array $newValues): void
    {
        $manual = $transaction->manual_data ?? [];
        $manual['edited_flags']['items'] = true;
        $manual['last_edited_at'] = now()->toIso8601String();

        $transaction->updateQuietly(['manual_data' => $manual]);
        $this->statusService->sync($transaction->fresh());
        app(ManualLedgerService::class)->syncTransactionToLedger($transaction->fresh('institution'));

        $transaction->audits()->create([
            'user_id' => Auth::id(),
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'created_at' => now(),
        ]);
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
