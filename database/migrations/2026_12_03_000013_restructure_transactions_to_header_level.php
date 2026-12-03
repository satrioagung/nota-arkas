<?php

use App\Models\Transaction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasExistingTransactions = DB::table('transactions')->exists();

        if ($hasExistingTransactions) {
            DB::statement('DROP TABLE IF EXISTS transactions_legacy');
            DB::statement('CREATE TABLE transactions_legacy AS SELECT * FROM transactions');

            DB::statement('DROP TABLE IF EXISTS transaction_items_legacy');
            DB::statement('CREATE TABLE transaction_items_legacy AS SELECT * FROM transaction_items');
        }

        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedSmallInteger('academic_year')->nullable()->after('import_batch_id');
            $table->string('no_nota', 255)->nullable()->after('receipt_num');
            $table->boolean('butuh_review_penyedia')->default(false)->after('penyedia_id');

            $table->index(['institution_id', 'academic_year', 'receipt_number'], 'transactions_inst_year_receipt_idx');
            $table->index(['institution_id', 'butuh_review_penyedia'], 'transactions_review_penyedia_idx');
        });

        Schema::table('transaction_items', function (Blueprint $table) {
            $table->string('source_item_id', 64)->nullable()->after('transaction_id');
            $table->string('id_barang', 64)->nullable()->after('source_item_id');
            $table->unsignedInteger('sort_order')->default(0)->after('subtotal');

            $table->index(['transaction_id', 'sort_order'], 'transaction_items_order_idx');
        });

        if ($hasExistingTransactions) {
            $this->groupExistingTransactionsToHeaders();
        }
    }

    public function down(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->dropIndex('transaction_items_order_idx');
            $table->dropColumn(['source_item_id', 'id_barang', 'sort_order']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('transactions_inst_year_receipt_idx');
            $table->dropIndex('transactions_review_penyedia_idx');
            $table->dropColumn(['academic_year', 'no_nota', 'butuh_review_penyedia']);
        });

        DB::statement('DROP TABLE IF EXISTS transactions_legacy');
        DB::statement('DROP TABLE IF EXISTS transaction_items_legacy');
    }

    private function groupExistingTransactionsToHeaders(): void
    {
        $batches = DB::table('import_batches')->pluck('academic_year', 'id')->all();

        $rows = DB::table('transactions')
            ->orderBy('id')
            ->get();

        $groups = [];
        foreach ($rows as $row) {
            $snapshot = $row->source_snapshot ? json_decode($row->source_snapshot, true) : null;
            $year = $snapshot['academic_year']
                ?? ($row->import_batch_id ? ($batches[$row->import_batch_id] ?? null) : null)
                ?? ($row->transaction_date ? Carbon::parse($row->transaction_date)->year : null);

            $receipt = trim((string) ($row->receipt_number ?? ''));
            $groupKey = $receipt !== ''
                ? "{$row->institution_id}|{$year}|{$receipt}"
                : "{$row->institution_id}|{$year}|ROW:{$row->id}";

            $groups[$groupKey][] = [
                'row' => $row,
                'snapshot' => $snapshot,
                'manual' => $row->manual_data ? json_decode($row->manual_data, true) : null,
                'year' => $year,
            ];
        }

        foreach ($groups as $group) {
            $firstEntry = $group[0];
            $header = $firstEntry['row'];
            $headerId = $header->id;
            $year = $firstEntry['year'];

            // Kumpulkan distribusi penyedia untuk deteksi konflik & ambil mayoritas (modus)
            $penyediaCounts = [];
            $penyediaSubtotals = [];
            $noNotaCandidate = null;
            $allKasUmumIds = [];
            $allItemSnapshots = [];

            foreach ($group as $entry) {
                $r = $entry['row'];
                if ($r->source_transaction_id) {
                    $allKasUmumIds[] = $r->source_transaction_id;
                }
                if (is_array($entry['snapshot'])) {
                    $allItemSnapshots[] = $entry['snapshot']['kas_umum'] ?? $entry['snapshot'];
                }

                if ($r->penyedia_id !== null) {
                    $pid = (int) $r->penyedia_id;
                    $penyediaCounts[$pid] = ($penyediaCounts[$pid] ?? 0) + 1;
                    $penyediaSubtotals[$pid] = ($penyediaSubtotals[$pid] ?? 0.0) + (float) $r->amount;
                }

                if ($noNotaCandidate === null) {
                    $candidate = trim((string) (
                        $entry['manual']['nota']['no_nota']
                        ?? $entry['snapshot']['nota']['no_nota']
                        ?? ''
                    ));
                    if ($candidate !== '') {
                        $noNotaCandidate = $candidate;
                    }
                }
            }

            $distinctPenyediaIds = array_keys($penyediaCounts);
            $hasConflict = count($distinctPenyediaIds) > 1;
            $chosenPenyediaId = null;

            if ($distinctPenyediaIds !== []) {
                uksort($penyediaCounts, function (int $a, int $b) use ($penyediaCounts, $penyediaSubtotals): int {
                    $cmpCount = $penyediaCounts[$b] <=> $penyediaCounts[$a];
                    if ($cmpCount !== 0) {
                        return $cmpCount;
                    }

                    $cmpSubtotal = ($penyediaSubtotals[$b] ?? 0.0) <=> ($penyediaSubtotals[$a] ?? 0.0);

                    return $cmpSubtotal !== 0 ? $cmpSubtotal : ($a <=> $b);
                });
                $chosenPenyediaId = array_key_first($penyediaCounts);
            }

            $resolvedNoNota = $noNotaCandidate ?: (trim((string) ($header->receipt_number ?? '')) ?: null);

            // Pindahkan seluruh rincian barang, lampiran, dokumen, & audit ke header
            $sortOrder = 1;
            $totalAmount = 0.0;
            $itemNames = [];

            foreach ($group as $entry) {
                $r = $entry['row'];
                $existingItems = DB::table('transaction_items')
                    ->where('transaction_id', $r->id)
                    ->orderBy('id')
                    ->get();

                if ($existingItems->isEmpty()) {
                    DB::table('transaction_items')->insert([
                        'transaction_id' => $headerId,
                        'source_item_id' => $r->source_transaction_id,
                        'id_barang' => $entry['snapshot']['rapbs']['id_barang'] ?? null,
                        'item_name' => $r->description,
                        'quantity' => $entry['snapshot']['kas_umum']['volume'] ?? 1,
                        'unit' => $entry['snapshot']['rapbs']['satuan'] ?? 'Unit',
                        'unit_price' => $entry['snapshot']['rapbs']['harga_satuan'] ?? $r->amount,
                        'subtotal' => $r->amount,
                        'sort_order' => $sortOrder++,
                        'created_at' => $r->created_at,
                        'updated_at' => $r->updated_at,
                    ]);
                    $totalAmount += (float) $r->amount;
                    $itemNames[] = $r->description;
                } else {
                    foreach ($existingItems as $item) {
                        DB::table('transaction_items')
                            ->where('id', $item->id)
                            ->update([
                                'transaction_id' => $headerId,
                                'source_item_id' => $item->source_item_id ?: $r->source_transaction_id,
                                'id_barang' => $item->id_barang ?: ($entry['snapshot']['rapbs']['id_barang'] ?? null),
                                'sort_order' => $sortOrder++,
                            ]);
                        $totalAmount += (float) $item->subtotal;
                        $itemNames[] = $item->item_name;
                    }
                }

                if ($r->id !== $headerId) {
                    DB::table('transaction_attachments')
                        ->where('transaction_id', $r->id)
                        ->update(['transaction_id' => $headerId]);

                    DB::table('document_generations')
                        ->where('transaction_id', $r->id)
                        ->update(['transaction_id' => $headerId]);

                    DB::table('transaction_audits')
                        ->where('transaction_id', $r->id)
                        ->update(['transaction_id' => $headerId]);
                }
            }

            $itemCount = count($itemNames);
            $summaryDescription = $itemCount > 1
                ? $itemNames[0].' + '.($itemCount - 1).' item lainnya'
                : ($itemNames[0] ?? $header->description);

            $headerSnapshot = $firstEntry['snapshot'] ?? [];
            if ($allKasUmumIds !== []) {
                $headerSnapshot['kas_umum_ids'] = $allKasUmumIds;
            }
            if ($allItemSnapshots !== []) {
                $headerSnapshot['items'] = $allItemSnapshots;
            }

            $headerManual = $firstEntry['manual'] ?? [];
            if ($hasConflict) {
                $headerManual['migration_conflict'] = [
                    'penyedia_counts' => $penyediaCounts,
                    'chosen_penyedia_id' => $chosenPenyediaId,
                ];
            }

            // Pastikan source_transaction_id tetap unik per lembaga (pakai source_note_id atau id pertama)
            $newSourceTxId = $header->source_note_id ?: $header->source_transaction_id;
            if ($newSourceTxId !== null && $newSourceTxId !== $header->source_transaction_id) {
                $alreadyUsed = DB::table('transactions')
                    ->where('institution_id', $header->institution_id)
                    ->where('source_transaction_id', $newSourceTxId)
                    ->where('id', '!=', $headerId)
                    ->exists();
                if ($alreadyUsed) {
                    $newSourceTxId = $header->source_transaction_id;
                }
            }

            $parsedReceipt = Transaction::parseReceiptNumber($header->receipt_number);

            DB::table('transactions')
                ->where('id', $headerId)
                ->update([
                    'academic_year' => $year,
                    'source_transaction_id' => $newSourceTxId,
                    'source_snapshot' => $headerSnapshot !== [] ? json_encode($headerSnapshot) : $header->source_snapshot,
                    'receipt_prefix' => $parsedReceipt['prefix'],
                    'receipt_num' => $parsedReceipt['number'],
                    'no_nota' => $resolvedNoNota,
                    'description' => $summaryDescription,
                    'amount' => $totalAmount,
                    'penyedia_id' => $chosenPenyediaId,
                    'butuh_review_penyedia' => $hasConflict ? 1 : 0,
                    'manual_data' => $headerManual !== [] ? json_encode($headerManual) : null,
                ]);

            $childIds = array_map(
                fn (array $e) => $e['row']->id,
                array_slice($group, 1)
            );

            if ($childIds !== []) {
                DB::table('transactions')->whereIn('id', $childIds)->delete();
            }
        }
    }
};
