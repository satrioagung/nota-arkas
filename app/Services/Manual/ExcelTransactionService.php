<?php

namespace App\Services\Manual;

use App\Models\ImportBatch;
use App\Models\Institution;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Services\ManualLedgerService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use SimpleXMLElement;
use Throwable;
use ZipArchive;

class ExcelTransactionService
{
    /** @var list<string> */
    public const EXPECTED_HEADERS = [
        'tanggal',
        'no_bukti',
        'uraian_transaksi',
        'nama_penyedia',
        'tipe_penyedia',
        'metode_bayar',
        'jenis_belanja',
        'sumber_dana',
        'nama_item',
        'qty',
        'satuan',
        'harga_satuan',
    ];

    public function __construct(
        private readonly ManualLedgerService $manualLedgerService,
    ) {}

    /**
     * Bangun file template .xlsx murni (2 sheet: Transaksi & Panduan) tanpa library eksternal tambahan.
     */
    public function generateTemplateBinary(): string
    {
        $tmpDir = storage_path('app/private/arkas-tmp');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0750, true);
        }

        $tmpFile = $tmpDir.DIRECTORY_SEPARATOR.'template-'.uniqid().'.xlsx';
        $zip = new ZipArchive;
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat file template Excel.');
        }

        $rowsSheet1 = [
            self::EXPECTED_HEADERS,
            ['2026-03-10', 'BPU01', 'Pembelian Material Rehabilitasi', 'TB. Sinar Bangunan', 'toko', 'tunai', 'modal', 'Bantuan DAK Fisik', 'Semen Portland 50kg', 20, 'Zak', 75000],
            ['2026-03-10', 'BPU01', 'Pembelian Material Rehabilitasi', 'TB. Sinar Bangunan', 'toko', 'tunai', 'modal', 'Bantuan DAK Fisik', 'Pasir Beton', 2, 'Rit', 650000],
            ['2026-03-12', 'BPU02', 'Honorarium Tukang Bangunan', 'Budi Santoso', 'perorangan', 'tunai', 'operasi', 'Bantuan DAK Fisik', 'Upah Tukang Harian (5 Hari)', 5, 'Hari', 150000],
        ];

        $rowsSheet2 = [
            ['Kolom', 'Wajib', 'Keterangan Pengisian'],
            ['tanggal', 'Ya', 'Format tanggal transaksi YYYY-MM-DD (mis. 2026-03-10) atau format tanggal Excel standar.'],
            ['no_bukti', 'Ya', 'Nomor bukti / kwitansi (mis. BPU01). Baris dengan tanggal + no_bukti sama akan digabung menjadi 1 transaksi multi-item.'],
            ['uraian_transaksi', 'Ya', 'Judul / uraian utama transaksi yang tampil pada BKU & BKP.'],
            ['nama_penyedia', 'Opsional', 'Nama Toko atau Perorangan penerima pembayaran (otomatis masuk Master Penyedia jika belum ada).'],
            ['tipe_penyedia', 'Opsional', 'Isi "toko" (default) atau "perorangan" (untuk honor/tukang agar memakai template BKP Honor).'],
            ['metode_bayar', 'Opsional', 'Isi "tunai" (default, BPU) atau "non_tunai" (transfer bank, BNU).'],
            ['jenis_belanja', 'Opsional', 'Isi "operasi" (default, 5.1) atau "modal" (aset/konstruksi/peralatan, 5.2) untuk klasifikasi SPTJM.'],
            ['sumber_dana', 'Opsional', 'Nama sumber dana/program (mis. Bantuan DAK Fisik / Dana Revitalisasi).'],
            ['nama_item', 'Opsional', 'Nama rincian barang/jasa. Jika kosong, akan memakai uraian_transaksi.'],
            ['qty', 'Opsional', 'Jumlah/volume item (default 1).'],
            ['satuan', 'Opsional', 'Satuan item (mis. Zak, Rim, Unit, Hari).'],
            ['harga_satuan', 'Ya', 'Harga satuan rupiah (angka tanpa Rp atau titik pemisah ribuan).'],
        ];

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->buildSheetXml($rowsSheet1));
        $zip->addFromString('xl/worksheets/sheet2.xml', $this->buildSheetXml($rowsSheet2));
        $zip->close();

        $binary = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);

        return $binary;
    }

    /**
     * Baca dan kelompokkan file .xlsx menjadi daftar transaksi siap pratinjau/impor.
     *
     * @return array<string, mixed>
     */
    public function parseUploadedXlsx(string $filePath, Institution $institution): array
    {
        if (! is_file($filePath)) {
            throw new DomainException('File Excel tidak ditemukan.');
        }

        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            throw new DomainException('File bukan arsip Excel (.xlsx) yang valid.');
        }

        try {
            $sharedStrings = $this->readSharedStrings($zip);
            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($sheetXml === false) {
                throw new DomainException('Worksheet pertama (sheet1.xml) tidak ditemukan pada file Excel.');
            }

            $rawRows = $this->extractRowsFromSheetXml($sheetXml, $sharedStrings);
        } finally {
            $zip->close();
        }

        if (count($rawRows) < 2) {
            throw new DomainException('File Excel tidak memiliki baris data transaksi.');
        }

        $headerRow = array_map(
            static fn ($val): string => strtolower(trim((string) $val)),
            $rawRows[0]
        );

        $colMap = [];
        foreach (self::EXPECTED_HEADERS as $expectedCol) {
            $idx = array_search($expectedCol, $headerRow, true);
            if ($idx !== false) {
                $colMap[$expectedCol] = $idx;
            }
        }

        if (! isset($colMap['tanggal'], $colMap['uraian_transaksi'], $colMap['harga_satuan'])) {
            throw new DomainException('Header kolom template Excel tidak sesuai. Pastikan menggunakan template resmi (minimal memiliki kolom tanggal, uraian_transaksi, harga_satuan).');
        }

        $existingKeys = Transaction::query()
            ->where('institution_id', $institution->id)
            ->get(['receipt_number', 'transaction_date', 'amount'])
            ->mapWithKeys(fn (Transaction $tx): array => [
                $this->buildDuplicateKey(
                    (string) ($tx->receipt_number ?? ''),
                    $tx->transaction_date?->format('Y-m-d') ?? '',
                    (float) $tx->amount
                ) => true,
            ])
            ->all();

        $grouped = [];
        $errors = [];

        for ($r = 1; $r < count($rawRows); $r++) {
            $row = $rawRows[$r];
            $joined = trim(implode('', array_map('strval', $row)));
            if ($joined === '') {
                continue;
            }

            $cell = fn (string $key, string $default = ''): string => isset($colMap[$key], $row[$colMap[$key]])
                ? trim((string) $row[$colMap[$key]])
                : $default;

            $rawDate = $cell('tanggal');
            $parsedDate = $this->parseExcelDate($rawDate);
            $uraian = $cell('uraian_transaksi');

            if ($parsedDate === null) {
                $errors[] = 'Baris '.($r + 1).': format tanggal "'.$rawDate.'" tidak valid.';

                continue;
            }
            if ($uraian === '') {
                $errors[] = 'Baris '.($r + 1).': kolom uraian_transaksi wajib diisi.';

                continue;
            }

            $noBukti = $cell('no_bukti');
            $penyediaName = $cell('nama_penyedia');
            $tipeRaw = strtolower($cell('tipe_penyedia', 'toko'));
            $tipePenyedia = str_contains($tipeRaw, 'perorangan') ? Penyedia::TIPE_PERORANGAN : Penyedia::TIPE_TOKO;

            $bayarRaw = strtolower($cell('metode_bayar', 'tunai'));
            $paymentMethod = str_contains($bayarRaw, 'non') || str_contains($bayarRaw, 'bank') || str_contains($bayarRaw, 'transfer')
                ? 'non_tunai'
                : 'tunai';

            $belanjaRaw = strtolower($cell('jenis_belanja', 'operasi'));
            $belanjaType = str_contains($belanjaRaw, 'modal') ? 'modal' : 'operasi';

            $sumberDana = $cell('sumber_dana', 'Dana Bantuan / Lainnya');
            $itemName = $cell('nama_item') ?: $uraian;
            $qty = max(0.001, $this->parseNumeric($cell('qty', '1'), 1.0));
            $satuan = $cell('satuan', 'Unit') ?: 'Unit';
            $hargaSatuan = max(0.0, $this->parseNumeric($cell('harga_satuan', '0'), 0.0));
            $subtotal = round($qty * $hargaSatuan, 2);

            if ($subtotal <= 0) {
                $errors[] = 'Baris '.($r + 1).': nominal harga_satuan × qty harus lebih dari 0.';

                continue;
            }

            $groupKey = $noBukti !== ''
                ? $parsedDate.'|'.strtoupper($noBukti)
                : $parsedDate.'|ROW:'.$r;

            if (! isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'transaction_date' => $parsedDate,
                    'academic_year' => (int) substr($parsedDate, 0, 4),
                    'receipt_number' => $noBukti,
                    'description' => $uraian,
                    'penyedia_name' => $penyediaName,
                    'tipe_penyedia' => $tipePenyedia,
                    'payment_method' => $paymentMethod,
                    'belanja_type' => $belanjaType,
                    'sumber_dana' => $sumberDana,
                    'amount' => 0.0,
                    'items' => [],
                    'is_duplicate' => false,
                ];
            }

            $grouped[$groupKey]['amount'] += $subtotal;
            $grouped[$groupKey]['items'][] = [
                'item_name' => $itemName,
                'quantity' => $qty,
                'unit' => $satuan,
                'unit_price' => $hargaSatuan,
                'subtotal' => $subtotal,
            ];
        }

        $duplicateCount = 0;
        $totalAmount = 0.0;
        $groupsList = [];

        foreach ($grouped as $group) {
            $dupKey = $this->buildDuplicateKey(
                (string) $group['receipt_number'],
                $group['transaction_date'],
                (float) $group['amount']
            );
            $isDup = $group['receipt_number'] !== '' && isset($existingKeys[$dupKey]);
            $group['is_duplicate'] = $isDup;
            if ($isDup) {
                $duplicateCount++;
            }
            $totalAmount += (float) $group['amount'];
            $groupsList[] = $group;
        }

        return [
            'groups' => $groupsList,
            'errors' => $errors,
            'total_rows' => count($rawRows) - 1,
            'valid_groups_count' => count($groupsList),
            'duplicate_count' => $duplicateCount,
            'new_count' => count($groupsList) - $duplicateCount,
            'total_amount' => $totalAmount,
            'sample_rows' => array_slice($groupsList, 0, 20),
        ];
    }

    /**
     * Impor hasil parsing Excel ke database lembaga mode Non-ARKAS.
     *
     * @param  list<array<string, mixed>>  $groups
     */
    public function importParsedGroups(Institution $institution, array $groups, string $originalFilename, string $sourceHash = ''): ImportBatch
    {
        if (! $institution->isManualMode()) {
            throw new DomainException('Impor Excel transaksi hanya tersedia untuk lembaga mode Non-ARKAS.');
        }

        return DB::transaction(function () use ($institution, $groups, $originalFilename, $sourceHash): ImportBatch {
            $batch = ImportBatch::query()->create([
                'institution_id' => $institution->id,
                'original_filename' => basename($originalFilename),
                'source_hash' => $sourceHash ?: hash('sha256', $originalFilename.microtime(true)),
                'academic_year' => ! empty($groups[0]['academic_year']) ? (int) $groups[0]['academic_year'] : (int) now()->year,
                'total_records' => count($groups),
                'imported_records' => 0,
                'skipped_records' => 0,
                'status' => 'processing',
                'imported_at' => null,
            ]);

            $penyediaCache = Penyedia::query()
                ->where('institution_id', $institution->id)
                ->get()
                ->keyBy(fn (Penyedia $p): string => mb_strtolower(trim($p->nama)))
                ->all();

            $importedCount = 0;
            $skippedCount = 0;

            foreach ($groups as $group) {
                if (! empty($group['is_duplicate'])) {
                    $skippedCount++;

                    continue;
                }

                $penyediaId = null;
                $pName = trim((string) ($group['penyedia_name'] ?? ''));
                if ($pName !== '') {
                    $pKey = mb_strtolower($pName);
                    if (! isset($penyediaCache[$pKey])) {
                        $penyediaCache[$pKey] = Penyedia::query()->create([
                            'institution_id' => $institution->id,
                            'tipe' => $group['tipe_penyedia'] ?? Penyedia::TIPE_TOKO,
                            'nama' => $pName,
                        ]);
                    }
                    $penyediaId = $penyediaCache[$pKey]->id;
                }

                $this->manualLedgerService->createManualTransaction($institution, [
                    'import_batch_id' => $batch->id,
                    'transaction_date' => $group['transaction_date'],
                    'academic_year' => $group['academic_year'],
                    'receipt_number' => $group['receipt_number'],
                    'description' => $group['description'],
                    'payment_method' => $group['payment_method'] ?? 'tunai',
                    'belanja_type' => $group['belanja_type'] ?? 'operasi',
                    'sumber_dana' => $group['sumber_dana'] ?? null,
                    'penyedia_id' => $penyediaId,
                    'items' => $group['items'] ?? [],
                ]);

                $importedCount++;
            }

            $batch->update([
                'imported_records' => $importedCount,
                'skipped_records' => $skippedCount,
                'status' => 'completed',
                'imported_at' => now(),
            ]);

            return $batch->fresh();
        });
    }

    /**
     * @return list<string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }

        $sxml = @simplexml_load_string($xml);
        if (! $sxml instanceof SimpleXMLElement) {
            return [];
        }

        $strings = [];
        foreach ($sxml->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
            } elseif (isset($si->r)) {
                $combined = '';
                foreach ($si->r as $run) {
                    $combined .= (string) ($run->t ?? '');
                }
                $strings[] = $combined;
            } else {
                $strings[] = '';
            }
        }

        return $strings;
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return list<list<string>>
     */
    private function extractRowsFromSheetXml(string $sheetXml, array $sharedStrings): array
    {
        $sxml = @simplexml_load_string($sheetXml);
        if (! $sxml instanceof SimpleXMLElement || ! isset($sxml->sheetData)) {
            return [];
        }

        $rows = [];
        foreach ($sxml->sheetData->row as $rowNode) {
            $rowValues = [];
            $fallbackIdx = 0;

            foreach ($rowNode->c as $cellNode) {
                $ref = (string) ($cellNode['r'] ?? '');
                $colIdx = $ref !== '' ? $this->columnLettersToIndex($ref) : $fallbackIdx;
                $fallbackIdx = $colIdx + 1;

                $type = (string) ($cellNode['t'] ?? '');
                $val = '';

                if ($type === 's') {
                    $idx = (int) ($cellNode->v ?? 0);
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = (string) ($cellNode->is->t ?? '');
                } else {
                    $val = (string) ($cellNode->v ?? '');
                }

                while (count($rowValues) <= $colIdx) {
                    $rowValues[] = '';
                }
                $rowValues[$colIdx] = $val;
            }

            $rows[] = $rowValues;
        }

        return $rows;
    }

    private function columnLettersToIndex(string $cellRef): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($cellRef)) ?: 'A';
        $idx = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $idx = ($idx * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $idx - 1);
    }

    private function parseExcelDate(string $raw): ?string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        // Excel serial date number (1900 epoch)
        if (is_numeric($trimmed)) {
            $serial = (float) $trimmed;
            if ($serial > 20000 && $serial < 80000) {
                $unix = ((int) floor($serial) - 25569) * 86400;

                return gmdate('Y-m-d', $unix);
            }
        }

        try {
            if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $trimmed, $m) === 1) {
                return Carbon::createFromDate((int) $m[3], (int) $m[2], (int) $m[1])->format('Y-m-d');
            }

            return Carbon::parse($trimmed)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    private function parseNumeric(string $raw, float $default): float
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return $default;
        }

        $clean = preg_replace('/[^0-9.,-]/', '', $trimmed) ?? '';
        if ($clean === '') {
            return $default;
        }

        if (str_contains($clean, ',') && ! str_contains($clean, '.')) {
            $clean = str_replace(',', '.', $clean);
        } elseif (substr_count($clean, '.') > 1) {
            $clean = str_replace('.', '', $clean);
        }

        return is_numeric($clean) ? (float) $clean : $default;
    }

    private function buildDuplicateKey(string $receiptNumber, string $date, float $amount): string
    {
        return sprintf('%s|%s|%.2f', strtoupper(trim($receiptNumber)), $date, $amount);
    }

    /**
     * @param  list<list<string|int|float>>  $rows
     */
    private function buildSheetXml(array $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetData>';

        foreach ($rows as $rIdx => $row) {
            $rowNum = $rIdx + 1;
            $styleAttr = $rIdx === 0 ? ' s="1"' : '';
            $xml .= '<row r="'.$rowNum.'">';

            foreach ($row as $cIdx => $value) {
                $colLetter = $this->indexToColumnLetters($cIdx);
                $ref = $colLetter.$rowNum;
                if (is_int($value) || is_float($value)) {
                    $xml .= '<c r="'.$ref.'"'.$styleAttr.'><v>'.$value.'</v></c>';
                } else {
                    $escaped = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $xml .= '<c r="'.$ref.'" t="inlineStr"'.$styleAttr.'><is><t>'.$escaped.'</t></is></c>';
                }
            }

            $xml .= '</row>';
        }

        $xml .= '</sheetData></worksheet>';

        return $xml;
    }

    private function indexToColumnLetters(int $index): string
    {
        $letters = '';
        $num = $index + 1;
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letters = chr(65 + $mod).$letters;
            $num = intdiv($num - 1, 26);
        }

        return $letters;
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'
            .'<sheet name="Transaksi" sheetId="1" r:id="rId1"/>'
            .'<sheet name="Panduan" sheetId="2" r:id="rId2"/>'
            .'</sheets>'
            .'</workbook>';
    }

    private function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF4338CA"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }
}
