<?php

namespace App\Services\Arkas;

use App\Models\Transaction;
use App\Models\TransactionItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema as DbSchema;
use PDO;
use Throwable;

class ArkasSourceReader
{
    /** @var list<int> Jenis transaksi pengeluaran kas (BKP/Nota) pada ref_bku */
    public const EXPENSE_BKU_IDS = [4, 15, 24, 35];

    /** @var list<int> Jenis transaksi pajak belanja pada ref_bku */
    public const TAX_BKU_IDS = [10, 11, 30, 31];

    public function __construct(
        private readonly ArkasDatabaseValidator $validator,
        private readonly ArkasDatabaseDecryptor $decryptor,
    ) {}

    /**
     * Inspeksi metadata sekolah, penanggung jawab, dan tahun anggaran dari database ARKAS.
     *
     * @return array<string, mixed>
     */
    public function inspectMetadata(string $path): array
    {
        return $this->decryptor->withReadableDatabase($path, function (string $readablePath, bool $wasEncrypted): array {
            $this->validator->validatePlainSqlite($readablePath);
            $pdo = $this->validator->openReadOnlyConnection($readablePath);

            $school = $this->readSchool($pdo);
            $penjabByYear = $this->readPenjabByYear($pdo, $school['sekolah_id'] ?? null);
            $years = $this->readYears($pdo);

            $latestPenjab = $penjabByYear !== [] ? reset($penjabByYear) : null;

            if ($school !== null && $latestPenjab !== null) {
                $school['kepsek'] = $latestPenjab['ks'] ?: ($school['kepsek'] ?? null);
                $school['nip_kepsek'] = $latestPenjab['nip_ks'] ?: ($school['nip_kepsek'] ?? null);
                $school['bendahara'] = $latestPenjab['bendahara'] ?: null;
                $school['nip_bendahara'] = $latestPenjab['nip_bendahara'] ?: null;
            }

            $recommendedYear = null;
            foreach ($years as $yearRow) {
                if ($yearRow['tx_count'] > 0) {
                    $recommendedYear = $yearRow['tahun_anggaran'];
                    break;
                }
            }

            if ($recommendedYear === null && $years !== []) {
                $recommendedYear = $years[0]['tahun_anggaran'];
            }

            return [
                'school' => $school,
                'penjab_by_year' => $penjabByYear,
                'years' => $years,
                'recommended_year' => $recommendedYear,
                'was_decrypted' => $wasEncrypted,
            ];
        });
    }

    /**
     * Baca data buku kas lengkap (anggaran, aktivasi_bku, wilayah, dan kas_umum) untuk laporan BKU/SPTJM/K7.
     *
     * @return array<string, mixed>
     */
    public function readLedgerData(string $path, ?int $academicYear = null): array
    {
        return $this->decryptor->withReadableDatabase($path, function (string $readablePath) use ($academicYear): array {
            $this->validator->validatePlainSqlite($readablePath);
            $pdo = $this->validator->openReadOnlyConnection($readablePath);

            return $this->readLedgerDataFromConnection($pdo, $academicYear);
        });
    }

    /**
     * Baca dan petakan seluruh transaksi pengeluaran relevan dari ARKAS tanpa duplikasi.
     *
     * @return array{
     *   mappable: list<array<string, mixed>>,
     *   unmapped: list<array<string, mixed>>
     * }
     */
    public function readMappedTransactions(string $path, ?int $academicYear = null): array
    {
        return $this->decryptor->withReadableDatabase($path, function (string $readablePath) use ($academicYear): array {
            $this->validator->validatePlainSqlite($readablePath);
            $pdo = $this->validator->openReadOnlyConnection($readablePath);

            return $this->readMappedFromConnection($pdo, $academicYear);
        });
    }

    /**
     * @return array{
     *   mappable: list<array<string, mixed>>,
     *   unmapped: list<array<string, mixed>>
     * }
     */
    private function readMappedFromConnection(PDO $pdo, ?int $academicYear = null): array
    {

        $school = $this->readSchool($pdo);
        $bentukPendidikanId = isset($school['bentuk_pendidikan_id']) ? (int) $school['bentuk_pendidikan_id'] : null;

        $refKodeMap = $this->loadRefKodeMap($pdo, $academicYear, $bentukPendidikanId);
        $notaPajakMap = $this->loadNotaPajakMap($pdo);
        $taxRowsByNota = $this->loadTaxRowsByNota($pdo);

        $expensePlaceholders = implode(',', array_fill(0, count(self::EXPENSE_BKU_IDS), '?'));
        $params = self::EXPENSE_BKU_IDS;

        $yearFilterSql = '';
        if ($academicYear !== null) {
            $yearFilterSql = ' AND a.tahun_anggaran = ?';
            $params[] = $academicYear;
        }

        $rapbsIdBarangSelect = $this->columnExists($pdo, 'rapbs', 'id_barang')
            ? 'r.id_barang AS rapbs_id_barang'
            : 'NULL AS rapbs_id_barang';

        $sql = <<<SQL
            SELECT
                k.id_kas_umum,
                k.id_kas_nota,
                k.id_rapbs_periode,
                k.kode_rekening,
                k.id_ref_bku,
                k.id_anggaran,
                k.parent_id_kas_umum,
                k.tanggal_transaksi,
                k.no_bukti,
                k.uraian,
                k.uraian_pajak,
                k.saldo,
                k.volume,
                k.is_ppn,
                k.is_pph_21,
                k.is_pph_22,
                k.is_pph_23,
                k.is_pph_4,
                k.is_sspd,
                k.status_bku,
                rb.kode_bku,
                rb.bku AS bku_label,
                a.sekolah_id,
                a.tahun_anggaran,
                a.id_ref_sumber_dana,
                rsd.kode AS sumber_dana_kode,
                rsd.nama_sumber_dana,
                n.id_kas_nota AS matched_nota_id,
                n.no_bukti AS nota_no_bukti,
                n.tanggal_nota,
                n.no_nota,
                n.nama_toko,
                n.alamat_toko,
                n.no_telp AS nota_telp,
                n.is_badan_usaha,
                n.npwp AS nota_npwp,
                n.total AS nota_total,
                n.kode_rekening AS nota_kode_rekening,
                n.id_ref_kode AS nota_id_ref_kode,
                n.has_ppn AS nota_has_ppn,
                n.has_pph_22 AS nota_has_pph_22,
                n.alasan_pecah_nota,
                n.is_beli_di_siplah,
                n.details AS nota_details,
                rp.id_rapbs,
                rp.id_periode AS rapbs_periode_id,
                rp.volume AS rp_volume,
                rp.satuan AS rp_satuan,
                rp.harga_satuan AS rp_harga_satuan,
                rp.jumlah AS rp_jumlah,
                r.id_ref_kode AS rapbs_id_ref_kode,
                {$rapbsIdBarangSelect},
                r.uraian AS rapbs_uraian,
                r.satuan AS rapbs_satuan,
                r.harga_satuan AS rapbs_harga_satuan,
                r.jumlah AS rapbs_jumlah,
                (
                    SELECT rr.rekening
                    FROM ref_rekening rr
                    WHERE rr.kode_rekening = k.kode_rekening
                      AND rr.tahun = a.tahun_anggaran
                    LIMIT 1
                ) AS nama_rekening
            FROM kas_umum k
            LEFT JOIN anggaran a
                ON a.id_anggaran = k.id_anggaran
                AND COALESCE(a.soft_delete, 0) = 0
            LEFT JOIN ref_bku rb
                ON rb.id_ref_bku = k.id_ref_bku
            LEFT JOIN ref_sumber_dana rsd
                ON rsd.id_ref_sumber_dana = a.id_ref_sumber_dana
            LEFT JOIN kas_umum_nota n
                ON n.id_kas_nota = k.id_kas_nota
                AND COALESCE(n.soft_delete, 0) = 0
            LEFT JOIN rapbs_periode rp
                ON rp.id_rapbs_periode = k.id_rapbs_periode
                AND COALESCE(rp.soft_delete, 0) = 0
            LEFT JOIN rapbs r
                ON r.id_rapbs = rp.id_rapbs
                AND COALESCE(r.soft_delete, 0) = 0
            WHERE COALESCE(k.soft_delete, 0) = 0
              AND k.id_ref_bku IN ({$expensePlaceholders})
              {$yearFilterSql}
            ORDER BY k.tanggal_transaksi ASC, k.no_bukti ASC, k.id_kas_umum ASC
        SQL;

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $seen = [];
        $mappable = [];
        $unmapped = [];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $sourceTxId = trim((string) ($row['id_kas_umum'] ?? ''));

            if ($sourceTxId === '') {
                $unmapped[] = [
                    'source_transaction_id' => null,
                    'receipt_number' => $row['no_bukti'] ?? null,
                    'description' => $row['uraian'] ?? '-',
                    'amount' => (float) ($row['saldo'] ?? 0),
                    'reason' => 'id_kas_umum kosong',
                ];

                continue;
            }

            if (isset($seen[$sourceTxId])) {
                continue;
            }
            $seen[$sourceTxId] = true;

            if ($row['tahun_anggaran'] === null) {
                $unmapped[] = [
                    'source_transaction_id' => $sourceTxId,
                    'receipt_number' => $row['no_bukti'] ?? null,
                    'description' => $row['uraian'] ?? '-',
                    'amount' => (float) ($row['saldo'] ?? 0),
                    'reason' => 'Data anggaran tidak ditemukan untuk id_anggaran '.$row['id_anggaran'],
                ];

                continue;
            }

            $parsedDate = $this->parseDate($row['tanggal_transaksi'] ?? null);

            if ($parsedDate === null) {
                $unmapped[] = [
                    'source_transaction_id' => $sourceTxId,
                    'receipt_number' => $row['no_bukti'] ?? null,
                    'description' => $row['uraian'] ?? '-',
                    'amount' => (float) ($row['saldo'] ?? 0),
                    'reason' => 'Format tanggal transaksi tidak valid',
                ];

                continue;
            }

            $tahunAnggaran = (int) $row['tahun_anggaran'];
            $sumberDanaId = $row['id_ref_sumber_dana'] !== null ? (int) $row['id_ref_sumber_dana'] : null;
            $refKodeId = $row['rapbs_id_ref_kode'] ?: ($row['nota_id_ref_kode'] ?: null);
            $kegiatanLabel = $this->resolveRefKodeLabel($refKodeMap, $refKodeId, $tahunAnggaran, $sumberDanaId, $bentukPendidikanId);

            $matchedNotaId = $this->nullableTrim($row['matched_nota_id'] ?? null);
            $hasNota = $matchedNotaId !== null;
            $rawNotaId = $this->nullableTrim($row['id_kas_nota'] ?? null);

            $quantity = (float) ($row['volume'] ?: ($row['rp_volume'] ?: 1));
            if ($quantity <= 0) {
                $quantity = 1.0;
            }

            $unit = $this->nullableTrim($row['rp_satuan'] ?? null)
                ?? $this->nullableTrim($row['rapbs_satuan'] ?? null)
                ?? 'Unit';

            $subtotal = (float) ($row['saldo'] ?? 0);
            $rawUnitPrice = $row['rp_harga_satuan'] ?? $row['rapbs_harga_satuan'] ?? null;
            $unitPrice = is_numeric($rawUnitPrice) && (float) $rawUnitPrice > 0
                ? (float) $rawUnitPrice
                : round($subtotal / $quantity, 2);

            $description = $this->nullableTrim($row['uraian'] ?? null)
                ?? $this->nullableTrim($row['rapbs_uraian'] ?? null)
                ?? 'Belanja ARKAS';

            $receiptNumber = $this->nullableTrim($row['no_bukti'] ?? null)
                ?? $this->nullableTrim($row['nota_no_bukti'] ?? null);

            $storeName = $this->nullableTrim($row['nama_toko'] ?? null);
            $notaDetails = $this->decodeJsonSafely($row['nota_details'] ?? null);

            $snapshot = [
                'source_system' => 'ARKAS',
                'academic_year' => $tahunAnggaran,
                'kas_umum' => [
                    'id_kas_umum' => $sourceTxId,
                    'id_kas_nota' => $rawNotaId,
                    'id_rapbs_periode' => $row['id_rapbs_periode'],
                    'id_anggaran' => $row['id_anggaran'],
                    'id_ref_bku' => (int) $row['id_ref_bku'],
                    'kode_bku' => $row['kode_bku'],
                    'bku_label' => $row['bku_label'],
                    'kode_rekening' => $row['kode_rekening'],
                    'nama_rekening' => $row['nama_rekening'],
                    'tanggal_transaksi' => $row['tanggal_transaksi'],
                    'no_bukti' => $row['no_bukti'],
                    'uraian' => $row['uraian'],
                    'uraian_pajak' => $row['uraian_pajak'],
                    'saldo' => $subtotal,
                    'volume' => $row['volume'] !== null ? (float) $row['volume'] : null,
                    'status_bku' => $row['status_bku'],
                    'flags' => [
                        'is_ppn' => (bool) $row['is_ppn'],
                        'is_pph_21' => (bool) $row['is_pph_21'],
                        'is_pph_22' => (bool) $row['is_pph_22'],
                        'is_pph_23' => (bool) $row['is_pph_23'],
                        'is_pph_4' => (bool) $row['is_pph_4'],
                        'is_sspd' => (bool) $row['is_sspd'],
                    ],
                ],
                'anggaran' => [
                    'id_anggaran' => $row['id_anggaran'],
                    'tahun_anggaran' => $tahunAnggaran,
                    'id_ref_sumber_dana' => $sumberDanaId,
                    'sumber_dana_kode' => $row['sumber_dana_kode'],
                    'nama_sumber_dana' => $row['nama_sumber_dana'],
                ],
                'rapbs' => [
                    'id_rapbs' => $row['id_rapbs'],
                    'id_rapbs_periode' => $row['id_rapbs_periode'],
                    'id_periode' => $row['rapbs_periode_id'] !== null ? (int) $row['rapbs_periode_id'] : null,
                    'id_ref_kode' => $refKodeId,
                    'id_barang' => $this->nullableTrim($row['rapbs_id_barang'] ?? null),
                    'uraian_kegiatan' => $kegiatanLabel,
                    'uraian' => $row['rapbs_uraian'],
                    'satuan' => $unit,
                    'harga_satuan' => $unitPrice,
                ],
                'nota' => $hasNota ? [
                    'id_kas_nota' => $matchedNotaId,
                    'no_bukti' => $row['nota_no_bukti'],
                    'tanggal_nota' => $row['tanggal_nota'],
                    'no_nota' => $row['no_nota'],
                    'nama_toko' => $storeName,
                    'alamat_toko' => $this->nullableTrim($row['alamat_toko'] ?? null),
                    'no_telp' => $this->nullableTrim($row['nota_telp'] ?? null),
                    'is_badan_usaha' => (bool) $row['is_badan_usaha'],
                    'npwp' => $this->nullableTrim($row['nota_npwp'] ?? null),
                    'total' => $row['nota_total'] !== null ? (float) $row['nota_total'] : null,
                    'has_ppn' => (bool) $row['nota_has_ppn'],
                    'has_pph_22' => (bool) $row['nota_has_pph_22'],
                    'alasan_pecah_nota' => $this->nullableTrim($row['alasan_pecah_nota'] ?? null),
                    'is_beli_di_siplah' => (bool) $row['is_beli_di_siplah'],
                    'details' => $notaDetails,
                ] : null,
                'pajak' => [
                    'ntpn' => $hasNota ? ($notaPajakMap[$matchedNotaId] ?? []) : [],
                    'kas_umum_pajak' => $hasNota ? ($taxRowsByNota[$matchedNotaId] ?? []) : [],
                ],
            ];

            $mappable[] = [
                'source_transaction_id' => $sourceTxId,
                'source_note_id' => $matchedNotaId,
                'academic_year' => $tahunAnggaran,
                'transaction_date' => $parsedDate,
                'receipt_number' => $receiptNumber,
                'description' => $description,
                'amount' => $subtotal,
                'bku_code' => $row['kode_bku'] ?: 'BPU',
                'bku_label' => $row['bku_label'] ?: 'Kas Keluar',
                'has_nota' => $hasNota,
                'has_rapbs' => $row['id_rapbs'] !== null,
                'store' => $hasNota && $storeName !== null ? [
                    'name' => $storeName,
                    'address' => $this->nullableTrim($row['alamat_toko'] ?? null),
                    'phone' => $this->nullableTrim($row['nota_telp'] ?? null),
                    'npwp' => $this->nullableTrim($row['nota_npwp'] ?? null),
                    'is_badan_usaha' => (bool) $row['is_badan_usaha'],
                ] : null,
                'item' => [
                    'source_item_id' => $sourceTxId,
                    'id_barang' => $this->nullableTrim($row['rapbs_id_barang'] ?? null),
                    'item_name' => $description,
                    'quantity' => $quantity,
                    'unit' => $unit,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                ],
                'source_snapshot' => $snapshot,
            ];
        }

        return [
            'mappable' => $mappable,
            'unmapped' => $unmapped,
        ];
    }

    /**
     * Kelompokkan item transaksi ARKAS per (tahun_anggaran, no_bukti / nota) menjadi header transaksi.
     *
     * @param  list<array<string, mixed>>  $mappableRows
     * @return list<array<string, mixed>>
     */
    public function groupIntoHeaders(array $mappableRows): array
    {
        $grouped = [];

        foreach ($mappableRows as $row) {
            $year = $row['academic_year'];
            $notaId = $row['source_note_id'];
            $receipt = $this->nullableTrim($row['receipt_number'] ?? null);

            if ($notaId !== null) {
                $groupKey = "{$year}|NOTA:{$notaId}";
            } elseif ($receipt !== null) {
                $groupKey = "{$year}|BPU:{$receipt}";
            } else {
                $groupKey = "{$year}|TX:{$row['source_transaction_id']}";
            }

            $grouped[$groupKey][] = $row;
        }

        $headers = [];

        foreach ($grouped as $rows) {
            $first = $rows[0];
            $notaId = $first['source_note_id'];
            $receipt = $this->nullableTrim($first['receipt_number'] ?? null);
            $year = $first['academic_year'];

            $headerSourceTxId = $notaId
                ?: ($receipt !== null ? "BPU:{$year}:{$receipt}" : $first['source_transaction_id']);

            $items = [];
            $kasUmumIds = [];
            $itemSnapshots = [];
            $totalAmount = 0.0;

            foreach ($rows as $idx => $r) {
                $item = $r['item'];
                $item['sort_order'] = $idx + 1;
                $items[] = $item;
                $kasUmumIds[] = $r['source_transaction_id'];
                $itemSnapshots[] = $r['source_snapshot']['kas_umum'] ?? [];
                $totalAmount += (float) $r['amount'];
            }

            $itemCount = count($items);
            $summaryDescription = $itemCount > 1
                ? $items[0]['item_name'].' + '.($itemCount - 1).' item lainnya'
                : $items[0]['item_name'];

            $notaSnap = $first['source_snapshot']['nota'] ?? null;
            $noNota = $this->nullableTrim($notaSnap['no_nota'] ?? null) ?? $receipt;

            $headerSnapshot = $first['source_snapshot'];
            $headerSnapshot['kas_umum_ids'] = $kasUmumIds;
            $headerSnapshot['items'] = $itemSnapshots;

            $headers[] = [
                'source_transaction_id' => $headerSourceTxId,
                'source_note_id' => $notaId,
                'academic_year' => $year,
                'transaction_date' => $first['transaction_date'],
                'receipt_number' => $receipt,
                'no_nota' => $noNota,
                'description' => $summaryDescription,
                'amount' => $totalAmount,
                'bku_code' => $first['bku_code'],
                'bku_label' => $first['bku_label'],
                'has_nota' => $first['has_nota'],
                'has_rapbs' => $first['has_rapbs'],
                'store' => $first['store'],
                'items' => $items,
                'kas_umum_ids' => $kasUmumIds,
                'source_snapshot' => $headerSnapshot,
            ];
        }

        return $headers;
    }

    /**
     * Buat ringkasan preview import untuk UI dan konfirmasi (berbasis header No. Bukti / Nota).
     *
     * @return array<string, mixed>
     */
    public function buildPreview(string $path, ?int $academicYear = null, ?int $institutionId = null): array
    {
        return $this->decryptor->withReadableDatabase($path, function (string $readablePath, bool $wasEncrypted) use ($academicYear, $institutionId): array {
            $metadata = $this->inspectMetadata($readablePath);
            $selectedYear = $academicYear;
            $mapped = $this->readMappedTransactions($readablePath, $selectedYear);
            $headers = $this->groupIntoHeaders($mapped['mappable']);

            $existingSourceIds = [];
            $existingItemIds = [];
            if ($institutionId !== null && DbSchema::hasTable('transactions')) {
                $existingSourceIds = Transaction::query()
                    ->where('institution_id', $institutionId)
                    ->whereNotNull('source_transaction_id')
                    ->pluck('source_transaction_id')
                    ->flip()
                    ->all();

                if (DbSchema::hasTable('transaction_items')) {
                    $existingItemIds = TransactionItem::query()
                        ->whereHas('transaction', fn ($q) => $q->where('institution_id', $institutionId))
                        ->whereNotNull('source_item_id')
                        ->pluck('source_item_id')
                        ->flip()
                        ->all();
                }
            }

            $totalTransactions = count($headers);
            $totalItems = count($mapped['mappable']);
            $withNota = 0;
            $withoutNota = 0;
            $totalNominal = 0.0;
            $duplicateCount = 0;
            $sampleRows = [];

            foreach ($headers as $index => $header) {
                $isDuplicate = isset($existingSourceIds[$header['source_transaction_id']]);
                if (! $isDuplicate) {
                    foreach ($header['kas_umum_ids'] as $kId) {
                        if (isset($existingItemIds[$kId])) {
                            $isDuplicate = true;
                            break;
                        }
                    }
                }

                if ($header['has_nota']) {
                    $withNota++;
                } else {
                    $withoutNota++;
                }

                if ($isDuplicate) {
                    $duplicateCount++;
                }

                $totalNominal += $header['amount'];

                if ($index < 25) {
                    $sampleRows[] = [
                        'source_transaction_id' => $header['source_transaction_id'],
                        'source_note_id' => $header['source_note_id'],
                        'transaction_date' => $header['transaction_date'],
                        'receipt_number' => $header['receipt_number'],
                        'description' => $header['description'],
                        'items_count' => count($header['items']),
                        'amount' => $header['amount'],
                        'bku_code' => $header['bku_code'],
                        'bku_label' => $header['bku_label'],
                        'store_name' => $header['store']['name'] ?? null,
                        'has_nota' => $header['has_nota'],
                        'has_rapbs' => $header['has_rapbs'],
                        'is_duplicate' => $isDuplicate,
                    ];
                }
            }

            return [
                'school' => $metadata['school'],
                'years' => $metadata['years'],
                'selected_year' => $selectedYear,
                'was_decrypted' => $wasEncrypted || ($metadata['was_decrypted'] ?? false),
                'total_transactions' => $totalTransactions,
                'total_items' => $totalItems,
                'with_nota_count' => $withNota,
                'without_nota_count' => $withoutNota,
                'total_amount' => $totalNominal,
                'duplicate_count' => $duplicateCount,
                'new_count' => $totalTransactions - $duplicateCount,
                'unmapped_count' => count($mapped['unmapped']),
                'unmapped_samples' => array_slice($mapped['unmapped'], 0, 20),
                'sample_rows' => $sampleRows,
            ];
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readSchool(PDO $pdo): ?array
    {
        $row = $pdo->query(
            'SELECT sekolah_id, nama, npsn, alamat, telepon, bentuk_pendidikan_id, kepsek, nip_kepsek
             FROM mst_sekolah
             WHERE COALESCE(soft_delete, 0) = 0
             LIMIT 1'
        )->fetch(PDO::FETCH_ASSOC);

        if (! $row) {
            $row = $pdo->query(
                'SELECT sekolah_id, nama, npsn, alamat, telepon, bentuk_pendidikan_id, kepsek, nip_kepsek
                 FROM mst_sekolah
                 LIMIT 1'
            )->fetch(PDO::FETCH_ASSOC);
        }

        if (! $row) {
            return null;
        }

        return [
            'sekolah_id' => $this->nullableTrim($row['sekolah_id'] ?? null),
            'nama' => $this->nullableTrim($row['nama'] ?? null),
            'npsn' => $this->nullableTrim($row['npsn'] ?? null),
            'alamat' => $this->nullableTrim($row['alamat'] ?? null),
            'telepon' => $this->nullableTrim($row['telepon'] ?? null),
            'bentuk_pendidikan_id' => $row['bentuk_pendidikan_id'] !== null ? (int) $row['bentuk_pendidikan_id'] : null,
            'kepsek' => $this->nullableTrim($row['kepsek'] ?? null),
            'nip_kepsek' => $this->nullableTrim($row['nip_kepsek'] ?? null),
            'bendahara' => null,
            'nip_bendahara' => null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function readPenjabByYear(PDO $pdo, ?string $sekolahId): array
    {
        if (! $this->tableExists($pdo, 'sekolah_penjab')) {
            return [];
        }

        $sql = 'SELECT tahun, ks, nip_ks, bendahara, nip_bendahara
                FROM sekolah_penjab
                WHERE COALESCE(soft_delete, 0) = 0';
        $params = [];

        if ($sekolahId !== null) {
            $sql .= ' AND sekolah_id = ?';
            $params[] = $sekolahId;
        }

        $sql .= ' ORDER BY tahun DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $result = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $year = (int) $row['tahun'];
            $result[$year] = [
                'tahun' => $year,
                'ks' => $this->nullableTrim($row['ks'] ?? null),
                'nip_ks' => $this->nullableTrim($row['nip_ks'] ?? null),
                'bendahara' => $this->nullableTrim($row['bendahara'] ?? null),
                'nip_bendahara' => $this->nullableTrim($row['nip_bendahara'] ?? null),
            ];
        }

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function readYears(PDO $pdo): array
    {
        $placeholders = implode(',', array_fill(0, count(self::EXPENSE_BKU_IDS), '?'));
        $sql = <<<SQL
            SELECT
                a.tahun_anggaran,
                COUNT(DISTINCT k.id_kas_umum) AS tx_count,
                COALESCE(SUM(k.saldo), 0) AS total_amount
            FROM anggaran a
            LEFT JOIN kas_umum k
                ON k.id_anggaran = a.id_anggaran
                AND COALESCE(k.soft_delete, 0) = 0
                AND k.id_ref_bku IN ({$placeholders})
            WHERE COALESCE(a.soft_delete, 0) = 0
              AND a.tahun_anggaran > 0
            GROUP BY a.tahun_anggaran
            ORDER BY a.tahun_anggaran DESC
        SQL;

        $stmt = $pdo->prepare($sql);
        $stmt->execute(self::EXPENSE_BKU_IDS);

        $years = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $years[] = [
                'tahun_anggaran' => (int) $row['tahun_anggaran'],
                'tx_count' => (int) $row['tx_count'],
                'total_amount' => (float) $row['total_amount'],
            ];
        }

        return $years;
    }

    /**
     * @return array<string, string>
     */
    private function loadRefKodeMap(PDO $pdo, ?int $academicYear = null, ?int $bentukPendidikanId = null): array
    {
        if (! $this->tableExists($pdo, 'ref_kode')) {
            return [];
        }

        $sql = 'SELECT id_ref_kode, uraian_kode, bentuk_pendidikan_id, tahun, sumber_dana_id
                FROM ref_kode
                WHERE id_ref_kode IN (
                    SELECT DISTINCT id_ref_kode FROM rapbs WHERE id_ref_kode IS NOT NULL
                    UNION
                    SELECT DISTINCT id_ref_kode FROM kas_umum_nota WHERE id_ref_kode IS NOT NULL
                )';
        $params = [];

        if ($academicYear !== null) {
            $sql .= ' AND tahun = ?';
            $params[] = $academicYear;
        }

        if ($bentukPendidikanId !== null) {
            $sql .= ' AND bentuk_pendidikan_id = ?';
            $params[] = $bentukPendidikanId;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $map = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $id = $row['id_ref_kode'];
            $label = $row['uraian_kode'];
            $exactKey = "{$id}|{$row['tahun']}|{$row['sumber_dana_id']}|{$row['bentuk_pendidikan_id']}";
            $yearKey = "{$id}|{$row['tahun']}";
            $map[$exactKey] = $label;
            $map[$yearKey] ??= $label;
            $map[$id] ??= $label;
        }

        return $map;
    }

    private function resolveRefKodeLabel(
        array $map,
        ?string $idRefKode,
        int $tahun,
        ?int $sumberDanaId,
        ?int $bentukPendidikanId
    ): ?string {
        if ($idRefKode === null) {
            return null;
        }

        if ($sumberDanaId !== null && $bentukPendidikanId !== null) {
            $exactKey = "{$idRefKode}|{$tahun}|{$sumberDanaId}|{$bentukPendidikanId}";
            if (isset($map[$exactKey])) {
                return $map[$exactKey];
            }
        }

        return $map["{$idRefKode}|{$tahun}"] ?? $map[$idRefKode] ?? null;
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function loadNotaPajakMap(PDO $pdo): array
    {
        if (! $this->tableExists($pdo, 'kas_umum_nota_pajak')) {
            return [];
        }

        $rows = $pdo->query(
            'SELECT id_kas_nota, ntpn, tanggal_lapor
             FROM kas_umum_nota_pajak
             WHERE COALESCE(soft_delete, 0) = 0'
        )->fetchAll(PDO::FETCH_ASSOC);

        $map = [];
        foreach ($rows as $row) {
            $map[$row['id_kas_nota']][] = [
                'ntpn' => $row['ntpn'],
                'tanggal_lapor' => $row['tanggal_lapor'],
            ];
        }

        return $map;
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function loadTaxRowsByNota(PDO $pdo): array
    {
        $placeholders = implode(',', array_fill(0, count(self::TAX_BKU_IDS), '?'));
        $stmt = $pdo->prepare(
            "SELECT k.id_kas_umum, k.id_kas_nota, k.id_ref_bku, rb.kode_bku, rb.bku, k.tanggal_transaksi, k.no_bukti, k.uraian, k.uraian_pajak, k.saldo
             FROM kas_umum k
             LEFT JOIN ref_bku rb ON rb.id_ref_bku = k.id_ref_bku
             WHERE COALESCE(k.soft_delete, 0) = 0
               AND k.id_kas_nota IS NOT NULL
               AND k.id_ref_bku IN ({$placeholders})"
        );
        $stmt->execute(self::TAX_BKU_IDS);

        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[$row['id_kas_nota']][] = [
                'id_kas_umum' => $row['id_kas_umum'],
                'kode_bku' => $row['kode_bku'],
                'bku' => $row['bku'],
                'tanggal_transaksi' => $row['tanggal_transaksi'],
                'no_bukti' => $row['no_bukti'],
                'uraian' => $row['uraian'],
                'uraian_pajak' => $row['uraian_pajak'],
                'saldo' => (float) $row['saldo'],
            ];
        }

        return $map;
    }

    private function tableExists(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
        $stmt->execute([$table]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Ekstrak akun pengguna sekolah aktif dari tabel pengguna (& instansi_pengguna) pada database ARKAS.
     *
     * @return list<array<string, mixed>>
     */
    public function readSchoolUsers(string $path): array
    {
        return $this->decryptor->withReadableDatabase($path, function (string $readablePath): array {
            $this->validator->validatePlainSqlite($readablePath);
            $pdo = $this->validator->openReadOnlyConnection($readablePath);

            if (! $this->tableExists($pdo, 'pengguna')) {
                throw new \InvalidArgumentException('Database ARKAS tidak memiliki tabel akun pengguna (pengguna).');
            }

            $school = $this->readSchool($pdo);
            $sekolahId = $school['sekolah_id'] ?? null;
            $hasInstansiPengguna = $this->tableExists($pdo, 'instansi_pengguna');

            $rows = [];

            if ($hasInstansiPengguna && $sekolahId !== null) {
                $stmt = $pdo->prepare('
                    SELECT p.pengguna_id, p.nama, p.email, p.password, p.nip, p.telepon, ip.jabatan_id
                    FROM pengguna p
                    INNER JOIN instansi_pengguna ip ON ip.pengguna_id = p.pengguna_id
                    WHERE p.soft_delete = 0
                      AND ip.soft_delete = 0
                      AND ip.instansi_id = :sekolah_id
                    ORDER BY p.create_date ASC
                ');
                $stmt->execute([':sekolah_id' => $sekolahId]);
                $rows = $stmt->fetchAll() ?: [];
            }

            if ($rows === []) {
                $stmt = $pdo->query("
                    SELECT pengguna_id, nama, email, password, nip, telepon, NULL AS jabatan_id
                    FROM pengguna
                    WHERE soft_delete = 0
                      AND LOWER(TRIM(email)) != 'admin@dikpora.gk'
                    ORDER BY create_date ASC
                ");
                $rows = $stmt ? ($stmt->fetchAll() ?: []) : [];
            }

            if ($rows === []) {
                $stmt = $pdo->query('
                    SELECT pengguna_id, nama, email, password, nip, telepon, NULL AS jabatan_id
                    FROM pengguna
                    WHERE soft_delete = 0
                    ORDER BY create_date ASC
                ');
                $rows = $stmt ? ($stmt->fetchAll() ?: []) : [];
            }

            $users = [];
            $seenEmails = [];

            foreach ($rows as $row) {
                $email = mb_strtolower((string) ($this->nullableTrim($row['email'] ?? null) ?? ''));
                $password = trim((string) ($row['password'] ?? ''));

                if ($email === '' || $password === '' || isset($seenEmails[$email])) {
                    continue;
                }

                $seenEmails[$email] = true;
                $users[] = [
                    'pengguna_id' => $this->nullableTrim($row['pengguna_id'] ?? null),
                    'nama' => $this->nullableTrim($row['nama'] ?? null) ?? $email,
                    'email' => $email,
                    'password' => $password,
                    'nip' => $this->nullableTrim($row['nip'] ?? null),
                    'telepon' => $this->nullableTrim($row['telepon'] ?? null),
                    'jabatan_id' => isset($row['jabatan_id']) ? (int) $row['jabatan_id'] : null,
                ];
            }

            return $users;
        });
    }

    private function columnExists(PDO $pdo, string $table, string $column): bool
    {
        if (! preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            return false;
        }

        $stmt = $pdo->query("PRAGMA table_info({$table})");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
            if (($col['name'] ?? null) === $column) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function readLedgerDataFromConnection(PDO $pdo, ?int $academicYear = null): array
    {
        $school = $this->readSchool($pdo);
        $penjabByYear = $this->readPenjabByYear($pdo, $school['sekolah_id'] ?? null);
        $wilayah = $this->readWilayah($pdo);

        if ($school !== null) {
            $latestPenjab = $penjabByYear !== [] ? reset($penjabByYear) : null;
            if ($latestPenjab !== null) {
                $school['kepsek'] = $latestPenjab['ks'] ?: ($school['kepsek'] ?? null);
                $school['nip_kepsek'] = $latestPenjab['nip_ks'] ?: ($school['nip_kepsek'] ?? null);
                $school['bendahara'] = $latestPenjab['bendahara'] ?: null;
                $school['nip_bendahara'] = $latestPenjab['nip_bendahara'] ?: null;
            }
        }

        $yearFilterSql = '';
        $params = [];
        if ($academicYear !== null) {
            $yearFilterSql = ' AND a.tahun_anggaran = ?';
            $params[] = $academicYear;
        }

        if (! $this->tableExists($pdo, 'anggaran') || ! $this->tableExists($pdo, 'kas_umum')) {
            return [
                'school' => $school,
                'penjab_by_year' => $penjabByYear,
                'wilayah' => $wilayah,
                'budgets' => [],
                'entries' => [],
            ];
        }

        $colOr = fn (string $table, string $alias, string $col, string $fallback): string => $this->columnExists($pdo, $table, $col)
            ? "{$alias}.{$col} AS {$col}"
            : "{$fallback} AS {$col}";

        $hasRefSumberDana = $this->tableExists($pdo, 'ref_sumber_dana');
        $rsdSelect = $hasRefSumberDana
            ? 'rsd.kode AS sumber_dana_kode, rsd.nama_sumber_dana'
            : 'NULL AS sumber_dana_kode, NULL AS nama_sumber_dana';
        $rsdJoin = $hasRefSumberDana
            ? 'LEFT JOIN ref_sumber_dana rsd ON rsd.id_ref_sumber_dana = a.id_ref_sumber_dana'
            : '';

        $orderRevisiSql = $this->columnExists($pdo, 'anggaran', 'is_revisi')
            ? 'a.is_revisi DESC,'
            : '';

        $budgetStmt = $pdo->prepare(<<<SQL
            SELECT
                a.id_anggaran,
                a.tahun_anggaran,
                {$colOr('anggaran', 'a', 'id_ref_sumber_dana', 'NULL')},
                {$colOr('anggaran', 'a', 'jumlah', '0')},
                {$colOr('anggaran', 'a', 'is_approve', '1')},
                {$colOr('anggaran', 'a', 'is_aktif', '1')},
                {$colOr('anggaran', 'a', 'is_revisi', '0')},
                {$rsdSelect}
            FROM anggaran a
            {$rsdJoin}
            WHERE COALESCE(a.soft_delete, 0) = 0
              AND a.tahun_anggaran > 0
              {$yearFilterSql}
            ORDER BY a.tahun_anggaran DESC, {$orderRevisiSql} a.id_anggaran ASC
        SQL);
        $budgetStmt->execute($params);
        $budgetRows = $budgetStmt->fetchAll(PDO::FETCH_ASSOC);

        if ($budgetRows === []) {
            return [
                'school' => $school,
                'penjab_by_year' => $penjabByYear,
                'wilayah' => $wilayah,
                'budgets' => [],
                'entries' => [],
            ];
        }

        $aktivasiByBudget = [];
        if ($this->tableExists($pdo, 'aktivasi_bku')) {
            $aktSql = <<<SQL
                SELECT
                    ab.id_anggaran,
                    ab.id_periode,
                    ab.tanggal_aktivasi,
                    ab.tanggal_finish,
                    ab.saldo_awal_bank,
                    ab.saldo_awal_tunai,
                    ab.saldo_akhir_bank,
                    ab.saldo_akhir_tunai,
                    ab.status_pengiriman
                FROM aktivasi_bku ab
                JOIN anggaran a ON a.id_anggaran = ab.id_anggaran
                WHERE COALESCE(ab.soft_delete, 0) = 0
                  AND COALESCE(a.soft_delete, 0) = 0
                  {$yearFilterSql}
                ORDER BY ab.id_periode ASC
            SQL;
            $aktStmt = $pdo->prepare($aktSql);
            $aktStmt->execute($params);

            foreach ($aktStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $periode = (int) ($row['id_periode'] ?? 0);
                if ($periode < 81 || $periode > 92) {
                    continue;
                }
                $bulan = $periode - 80;
                $finish = $this->nullableTrim($row['tanggal_finish'] ?? null);
                $aktivasiByBudget[(string) $row['id_anggaran']][$bulan] = [
                    'id_periode' => $periode,
                    'bulan' => $bulan,
                    'tanggal_aktivasi' => $this->parseDate($row['tanggal_aktivasi'] ?? null),
                    'tanggal_finish' => $this->parseDate($finish),
                    'saldo_awal_bank' => (float) ($row['saldo_awal_bank'] ?? 0),
                    'saldo_awal_tunai' => (float) ($row['saldo_awal_tunai'] ?? 0),
                    'saldo_akhir_bank' => (float) ($row['saldo_akhir_bank'] ?? 0),
                    'saldo_akhir_tunai' => (float) ($row['saldo_akhir_tunai'] ?? 0),
                    'status_pengiriman' => (int) ($row['status_pengiriman'] ?? 0),
                    'is_closed' => $finish !== null,
                ];
            }
        }

        $budgets = [];
        $budgetIds = [];
        foreach ($budgetRows as $row) {
            $idAnggaran = (string) $row['id_anggaran'];
            $budgetIds[$idAnggaran] = true;
            $budgets[] = [
                'source_anggaran_id' => $idAnggaran,
                'tahun_anggaran' => (int) $row['tahun_anggaran'],
                'id_ref_sumber_dana' => $row['id_ref_sumber_dana'] !== null ? (int) $row['id_ref_sumber_dana'] : null,
                'sumber_dana_kode' => $this->nullableTrim($row['sumber_dana_kode'] ?? null),
                'sumber_dana_name' => $this->nullableTrim($row['nama_sumber_dana'] ?? null) ?? 'BOS Reguler',
                'pagu_jumlah' => (float) ($row['jumlah'] ?? 0),
                'is_approve' => (bool) ($row['is_approve'] ?? true),
                'is_aktif' => (bool) ($row['is_aktif'] ?? true),
                'is_revisi' => (int) ($row['is_revisi'] ?? 0),
                'aktivasi_periods' => $aktivasiByBudget[$idAnggaran] ?? [],
            ];
        }

        $bentukPendidikanId = isset($school['bentuk_pendidikan_id']) ? (int) $school['bentuk_pendidikan_id'] : null;
        $refKodeMeta = $this->loadLedgerRefKodeMeta($pdo, $bentukPendidikanId);
        $rekeningMap = $this->loadNamaRekeningMap($pdo);

        $createDateSelect = $this->columnExists($pdo, 'kas_umum', 'create_date')
            ? 'k.create_date AS entry_create_date'
            : 'NULL AS entry_create_date';

        $hasRefBku = $this->tableExists($pdo, 'ref_bku');
        $hasNota = $this->tableExists($pdo, 'kas_umum_nota') && $this->columnExists($pdo, 'kas_umum_nota', 'id_ref_kode');
        $hasRapbs = $this->tableExists($pdo, 'rapbs_periode') && $this->tableExists($pdo, 'rapbs') && $this->columnExists($pdo, 'kas_umum', 'id_rapbs_periode');

        $notaSelect = $hasNota ? 'n.id_ref_kode AS nota_id_ref_kode' : 'NULL AS nota_id_ref_kode';
        $notaJoin = $hasNota
            ? 'LEFT JOIN kas_umum_nota n ON n.id_kas_nota = k.id_kas_nota AND COALESCE(n.soft_delete, 0) = 0'
            : '';

        $rapbsSelect = $hasRapbs ? 'r.id_ref_kode AS rapbs_id_ref_kode' : 'NULL AS rapbs_id_ref_kode';
        $rapbsJoin = $hasRapbs
            ? 'LEFT JOIN rapbs_periode rp ON rp.id_rapbs_periode = k.id_rapbs_periode AND COALESCE(rp.soft_delete, 0) = 0 LEFT JOIN rapbs r ON r.id_rapbs = rp.id_rapbs AND COALESCE(r.soft_delete, 0) = 0'
            : '';

        $refBkuSelect = $hasRefBku ? 'rb.kode_bku' : 'NULL AS kode_bku';
        $refBkuJoin = $hasRefBku ? 'LEFT JOIN ref_bku rb ON rb.id_ref_bku = k.id_ref_bku' : '';

        $entryStmt = $pdo->prepare(<<<SQL
            SELECT
                k.id_kas_umum,
                k.id_anggaran,
                {$colOr('kas_umum', 'k', 'parent_id_kas_umum', 'NULL')},
                k.id_ref_bku,
                k.tanggal_transaksi,
                {$colOr('kas_umum', 'k', 'kode_rekening', 'NULL')},
                {$colOr('kas_umum', 'k', 'no_bukti', 'NULL')},
                k.uraian,
                k.saldo,
                {$colOr('kas_umum', 'k', 'is_ppn', '0')},
                {$colOr('kas_umum', 'k', 'is_pph_21', '0')},
                {$colOr('kas_umum', 'k', 'is_pph_22', '0')},
                {$colOr('kas_umum', 'k', 'is_pph_23', '0')},
                {$colOr('kas_umum', 'k', 'is_pph_4', '0')},
                {$colOr('kas_umum', 'k', 'is_sspd', '0')},
                {$createDateSelect},
                {$colOr('anggaran', 'a', 'id_ref_sumber_dana', 'NULL')},
                a.tahun_anggaran,
                {$rapbsSelect},
                {$notaSelect},
                {$refBkuSelect}
            FROM kas_umum k
            JOIN anggaran a ON a.id_anggaran = k.id_anggaran
            {$refBkuJoin}
            {$notaJoin}
            {$rapbsJoin}
            WHERE COALESCE(k.soft_delete, 0) = 0
              AND COALESCE(a.soft_delete, 0) = 0
              {$yearFilterSql}
            ORDER BY k.tanggal_transaksi ASC, entry_create_date ASC, k.id_kas_umum ASC
        SQL);
        $entryStmt->execute($params);

        $entries = [];
        while ($row = $entryStmt->fetch(PDO::FETCH_ASSOC)) {
            $idAnggaran = (string) ($row['id_anggaran'] ?? '');
            if (! isset($budgetIds[$idAnggaran])) {
                continue;
            }

            $txDate = $this->parseDate($row['tanggal_transaksi'] ?? null);
            $tahun = (int) $row['tahun_anggaran'];
            $bulan = $txDate !== null ? (int) substr($txDate, 5, 2) : 1;
            $sumberDanaId = $row['id_ref_sumber_dana'] !== null ? (int) $row['id_ref_sumber_dana'] : null;

            $idRefKode = $this->nullableTrim($row['rapbs_id_ref_kode'] ?? null)
                ?? $this->nullableTrim($row['nota_id_ref_kode'] ?? null);

            $kodeInfo = $this->resolveRefKodeHierarchy($refKodeMeta, $idRefKode, $tahun, $sumberDanaId, $bentukPendidikanId);
            $kodeRekening = $this->nullableTrim($row['kode_rekening'] ?? null);
            $namaRekening = $kodeRekening !== null
                ? ($rekeningMap["{$kodeRekening}|{$tahun}"] ?? $rekeningMap[$kodeRekening] ?? null)
                : null;

            $entries[] = [
                'source_kas_umum_id' => (string) $row['id_kas_umum'],
                'parent_id_kas_umum' => $this->nullableTrim($row['parent_id_kas_umum'] ?? null),
                'source_anggaran_id' => $idAnggaran,
                'tahun_anggaran' => $tahun,
                'bulan' => max(1, min(12, $bulan)),
                'id_ref_bku' => (int) ($row['id_ref_bku'] ?? 0),
                'kode_bku' => $this->nullableTrim($row['kode_bku'] ?? null),
                'tanggal_transaksi' => $txDate,
                'kode_kegiatan' => $kodeInfo['id_kode'],
                'nama_kegiatan' => $kodeInfo['uraian_kode'],
                'snp_kode' => $kodeInfo['snp_kode'],
                'snp_nama' => $kodeInfo['snp_nama'],
                'sub_program_kode' => $kodeInfo['sub_kode'],
                'sub_program_nama' => $kodeInfo['sub_nama'],
                'kode_rekening' => $kodeRekening,
                'nama_rekening' => $namaRekening,
                'no_bukti' => $this->nullableTrim($row['no_bukti'] ?? null),
                'uraian' => $this->nullableTrim($row['uraian'] ?? null),
                'saldo' => (float) ($row['saldo'] ?? 0),
                'is_ppn' => (float) ($row['is_ppn'] ?? 0),
                'is_pph_21' => (float) ($row['is_pph_21'] ?? 0),
                'is_pph_22' => (float) ($row['is_pph_22'] ?? 0),
                'is_pph_23' => (float) ($row['is_pph_23'] ?? 0),
                'is_pph_4' => (float) ($row['is_pph_4'] ?? 0),
                'is_sspd' => (float) ($row['is_sspd'] ?? 0),
                'source_create_date' => $this->nullableTrim($row['entry_create_date'] ?? null),
            ];
        }

        return [
            'school' => $school,
            'penjab_by_year' => $penjabByYear,
            'wilayah' => $wilayah,
            'budgets' => $budgets,
            'entries' => $entries,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function readWilayah(PDO $pdo): array
    {
        $result = [
            'desa' => null,
            'kecamatan' => null,
            'kabupaten' => null,
            'provinsi' => null,
        ];

        if (! $this->tableExists($pdo, 'mst_wilayah') || ! $this->columnExists($pdo, 'mst_sekolah', 'kode_wilayah')) {
            return $result;
        }

        $kode = $pdo->query(
            'SELECT kode_wilayah FROM mst_sekolah WHERE COALESCE(soft_delete, 0) = 0 LIMIT 1'
        )->fetchColumn();

        if (! $kode) {
            return $result;
        }

        $stmt = $pdo->prepare('SELECT kode_wilayah, nama, mst_kode_wilayah, id_level_wilayah FROM mst_wilayah WHERE kode_wilayah = ? LIMIT 1');
        $seen = [];

        for ($i = 0; $i < 6 && $kode; $i++) {
            $kodeStr = trim((string) $kode);
            if ($kodeStr === '' || isset($seen[$kodeStr])) {
                break;
            }
            $seen[$kodeStr] = true;

            $stmt->execute([$kodeStr]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (! $row) {
                break;
            }

            $nama = $this->nullableTrim($row['nama'] ?? null);
            $level = (int) ($row['id_level_wilayah'] ?? 0);

            if ($nama !== null) {
                $lower = mb_strtolower($nama);
                if (str_starts_with($lower, 'prov.') || $level === 1) {
                    $result['provinsi'] ??= $nama;
                } elseif (str_starts_with($lower, 'kab.') || str_starts_with($lower, 'kota ') || $level === 2) {
                    $result['kabupaten'] ??= $nama;
                } elseif (str_starts_with($lower, 'kec.') || $level === 3 || ($level === 0 && $result['kecamatan'] === null && $lower !== 'indonesia')) {
                    $result['kecamatan'] ??= $nama;
                } elseif (str_starts_with($lower, 'desa') || str_starts_with($lower, 'kel.') || $level === 4) {
                    $result['desa'] ??= $nama;
                }
            }

            $kode = $row['mst_kode_wilayah'] ?? null;
        }

        return $result;
    }

    /**
     * @return array{by_id: array<string, array<string, mixed>>, level1: array<string, string>, level2: array<string, string>}
     */
    private function loadLedgerRefKodeMeta(PDO $pdo, ?int $bentukPendidikanId = null): array
    {
        if (! $this->tableExists($pdo, 'ref_kode')) {
            return ['by_id' => [], 'level1' => [], 'level2' => []];
        }

        $rows = $pdo->query(
            'SELECT id_ref_kode, id_kode, uraian_kode, id_level_kode, bentuk_pendidikan_id, tahun, sumber_dana_id
             FROM ref_kode
             WHERE id_level_kode IN (1, 2)
                OR id_ref_kode IN (
                    SELECT DISTINCT id_ref_kode FROM rapbs WHERE id_ref_kode IS NOT NULL
                    UNION
                    SELECT DISTINCT id_ref_kode FROM kas_umum_nota WHERE id_ref_kode IS NOT NULL
                )'
        )->fetchAll(PDO::FETCH_ASSOC);

        $byId = [];
        $level1 = [];
        $level2 = [];

        foreach ($rows as $row) {
            $id = (string) ($row['id_ref_kode'] ?? '');
            $idKode = $this->nullableTrim($row['id_kode'] ?? null);
            $uraian = $this->nullableTrim($row['uraian_kode'] ?? null);
            $tahun = (int) ($row['tahun'] ?? 0);
            $sd = $row['sumber_dana_id'] !== null ? (int) $row['sumber_dana_id'] : 0;
            $bp = $row['bentuk_pendidikan_id'] !== null ? (int) $row['bentuk_pendidikan_id'] : 0;
            $level = (int) ($row['id_level_kode'] ?? 0);

            $payload = ['id_kode' => $idKode, 'uraian_kode' => $uraian];

            if ($id !== '') {
                $byId["{$id}|{$tahun}|{$sd}|{$bp}"] = $payload;
                $byId["{$id}|{$tahun}"] ??= $payload;
                $byId[$id] ??= $payload;
            }

            if ($idKode !== null && $uraian !== null) {
                $cleanKode = rtrim($idKode, '.');
                if ($level === 1) {
                    $prefix = substr($cleanKode, 0, 2);
                    if ($bentukPendidikanId === null || $bp === $bentukPendidikanId || ! isset($level1["{$prefix}|{$tahun}"])) {
                        $level1["{$prefix}|{$tahun}"] = $uraian;
                    }
                    $level1[$prefix] ??= $uraian;
                } elseif ($level === 2) {
                    $subKey = substr($cleanKode, 0, 5); // e.g. "03.01"
                    $shortSub = strlen($cleanKode) >= 5 ? substr($cleanKode, 3, 2) : null;
                    if ($bentukPendidikanId === null || $bp === $bentukPendidikanId || ! isset($level2["{$subKey}|{$tahun}"])) {
                        $level2["{$subKey}|{$tahun}"] = $uraian;
                    }
                    $level2[$subKey] ??= $uraian;
                    if ($shortSub !== null) {
                        $level2["sub:{$shortSub}|{$tahun}"] ??= $uraian;
                    }
                }
            }
        }

        return ['by_id' => $byId, 'level1' => $level1, 'level2' => $level2];
    }

    /**
     * @param  array{by_id: array<string, array<string, mixed>>, level1: array<string, string>, level2: array<string, string>}  $meta
     * @return array{id_kode: ?string, uraian_kode: ?string, snp_kode: ?string, snp_nama: ?string, sub_kode: ?string, sub_nama: ?string}
     */
    private function resolveRefKodeHierarchy(
        array $meta,
        ?string $idRefKode,
        int $tahun,
        ?int $sumberDanaId,
        ?int $bentukPendidikanId
    ): array {
        $found = null;
        if ($idRefKode !== null) {
            if ($sumberDanaId !== null && $bentukPendidikanId !== null) {
                $found = $meta['by_id']["{$idRefKode}|{$tahun}|{$sumberDanaId}|{$bentukPendidikanId}"] ?? null;
            }
            $found ??= $meta['by_id']["{$idRefKode}|{$tahun}"] ?? $meta['by_id'][$idRefKode] ?? null;
        }

        $idKode = $found['id_kode'] ?? null;
        $uraianKode = $found['uraian_kode'] ?? null;

        $snpKode = null;
        $snpNama = null;
        $subKode = null;
        $subNama = null;

        if ($idKode !== null) {
            $clean = rtrim($idKode, '.');
            $parts = explode('.', $clean);
            if (! empty($parts[0])) {
                $snpKode = str_pad($parts[0], 2, '0', STR_PAD_LEFT);
                $snpNama = $meta['level1']["{$snpKode}|{$tahun}"] ?? $meta['level1'][$snpKode] ?? null;
            }
            if (! empty($parts[1])) {
                $subKode = str_pad($parts[1], 2, '0', STR_PAD_LEFT);
                $fullSub = ($snpKode ?? '00').'.'.$subKode;
                $subNama = $meta['level2']["{$fullSub}|{$tahun}"]
                    ?? $meta['level2'][$fullSub]
                    ?? $meta['level2']["sub:{$subKode}|{$tahun}"]
                    ?? null;
            }
        }

        return [
            'id_kode' => $idKode,
            'uraian_kode' => $uraianKode,
            'snp_kode' => $snpKode,
            'snp_nama' => $snpNama,
            'sub_kode' => $subKode,
            'sub_nama' => $subNama,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function loadNamaRekeningMap(PDO $pdo): array
    {
        if (! $this->tableExists($pdo, 'ref_rekening')) {
            return [];
        }

        $map = [];
        $rows = $pdo->query('SELECT kode_rekening, rekening, tahun FROM ref_rekening')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $kode = $this->nullableTrim($row['kode_rekening'] ?? null);
            $nama = $this->nullableTrim($row['rekening'] ?? null);
            $tahun = (int) ($row['tahun'] ?? 0);
            if ($kode !== null && $nama !== null) {
                $map["{$kode}|{$tahun}"] = $nama;
                $map[$kode] ??= $nama;
            }
        }

        return $map;
    }

    private function parseDate(?string $value): ?string
    {
        $trimmed = $this->nullableTrim($value);
        if ($trimmed === null) {
            return null;
        }

        try {
            return Carbon::parse($trimmed)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    private function decodeJsonSafely(?string $raw): mixed
    {
        $trimmed = $this->nullableTrim($raw);
        if ($trimmed === null) {
            return null;
        }

        $decoded = json_decode($trimmed, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $trimmed;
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
