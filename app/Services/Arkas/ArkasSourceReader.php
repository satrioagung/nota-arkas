<?php

namespace App\Services\Arkas;

use App\Models\Transaction;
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

        $refKodeMap = $this->loadRefKodeMap($pdo);
        $notaPajakMap = $this->loadNotaPajakMap($pdo);
        $taxRowsByNota = $this->loadTaxRowsByNota($pdo);

        $expensePlaceholders = implode(',', array_fill(0, count(self::EXPENSE_BKU_IDS), '?'));
        $params = self::EXPENSE_BKU_IDS;

        $yearFilterSql = '';
        if ($academicYear !== null) {
            $yearFilterSql = ' AND a.tahun_anggaran = ?';
            $params[] = $academicYear;
        }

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
     * Buat ringkasan preview import untuk UI dan konfirmasi.
     *
     * @return array<string, mixed>
     */
    public function buildPreview(string $path, ?int $academicYear = null, ?int $institutionId = null): array
    {
        return $this->decryptor->withReadableDatabase($path, function (string $readablePath, bool $wasEncrypted) use ($academicYear, $institutionId): array {
            $metadata = $this->inspectMetadata($readablePath);
            $selectedYear = $academicYear;
            $mapped = $this->readMappedTransactions($readablePath, $selectedYear);

            $existingSourceIds = [];
            if ($institutionId !== null && DbSchema::hasTable('transactions')) {
                $existingSourceIds = Transaction::query()
                    ->where('institution_id', $institutionId)
                    ->whereNotNull('source_transaction_id')
                    ->pluck('source_transaction_id')
                    ->flip()
                    ->all();
            }

            $totalTransactions = count($mapped['mappable']);
            $withNota = 0;
            $withoutNota = 0;
            $totalNominal = 0.0;
            $duplicateCount = 0;
            $sampleRows = [];

            foreach ($mapped['mappable'] as $index => $item) {
                $isDuplicate = isset($existingSourceIds[$item['source_transaction_id']]);

                if ($item['has_nota']) {
                    $withNota++;
                } else {
                    $withoutNota++;
                }

                if ($isDuplicate) {
                    $duplicateCount++;
                }

                $totalNominal += $item['amount'];

                if ($index < 25) {
                    $sampleRows[] = [
                        'source_transaction_id' => $item['source_transaction_id'],
                        'source_note_id' => $item['source_note_id'],
                        'transaction_date' => $item['transaction_date'],
                        'receipt_number' => $item['receipt_number'],
                        'description' => $item['description'],
                        'amount' => $item['amount'],
                        'bku_code' => $item['bku_code'],
                        'bku_label' => $item['bku_label'],
                        'store_name' => $item['store']['name'] ?? null,
                        'has_nota' => $item['has_nota'],
                        'has_rapbs' => $item['has_rapbs'],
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
    private function loadRefKodeMap(PDO $pdo): array
    {
        if (! $this->tableExists($pdo, 'ref_kode')) {
            return [];
        }

        $rows = $pdo->query(
            'SELECT id_ref_kode, uraian_kode, bentuk_pendidikan_id, tahun, sumber_dana_id FROM ref_kode'
        )->fetchAll(PDO::FETCH_ASSOC);

        $map = [];
        foreach ($rows as $row) {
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
