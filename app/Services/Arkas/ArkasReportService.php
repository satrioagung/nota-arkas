<?php

namespace App\Services\Arkas;

use App\Models\ArkasBudget;
use App\Models\ArkasLedgerEntry;
use App\Models\Institution;
use App\Services\InstitutionAssetService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Mpdf\Mpdf;
use ZipArchive;

class ArkasReportService
{
    /** @var array<string, array{label: string, short: string, orientation: string, description: string}> */
    public const DOCUMENT_TYPES = [
        'bku' => [
            'label' => 'Buku Kas Umum (BKU)',
            'short' => 'BKU',
            'orientation' => 'L',
            'description' => 'Buku kas umum gabungan (Bank & Tunai) sesuai cetakan resmi ARKAS.',
        ],
        'bku-bank' => [
            'label' => 'Buku Kas Pembantu Bank',
            'short' => 'BKU - BANK',
            'orientation' => 'L',
            'description' => 'Rincian mutasi penerimaan dan pengeluaran melalui rekening bank.',
        ],
        'bku-tunai' => [
            'label' => 'Buku Kas Pembantu Tunai',
            'short' => 'BKU - TUNAI',
            'orientation' => 'L',
            'description' => 'Rincian mutasi kas tunai, pergeseran uang dari bank, dan belanja tunai.',
        ],
        'bku-pajak' => [
            'label' => 'Buku Pembantu Pajak',
            'short' => 'BKU - PAJAK',
            'orientation' => 'L',
            'description' => 'Catatan pemungutan dan penyetoran pajak (PPN, PPh 21, PPh 23, PPh 4, SSPD).',
        ],
        'sptjm' => [
            'label' => 'Surat Pernyataan Tanggung Jawab Mutlak (SPTJM)',
            'short' => 'SPTJM',
            'orientation' => 'P',
            'description' => 'Pernyataan pertanggungjawaban mutlak Kepala Sekolah (Belanja Operasi & Modal).',
        ],
        'rpd-k7' => [
            'label' => 'Rekapitulasi Realisasi Penggunaan Dana (K7)',
            'short' => 'RPD K7',
            'orientation' => 'L',
            'description' => 'Matriks realisasi penggunaan dana per 8 Standar Nasional Pendidikan × Sub-Program.',
        ],
    ];

    /** @var array<int, string> */
    public const MONTH_NAMES = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /** @var array<string, string> */
    public const SNP_DEFAULTS = [
        '01' => 'Pengembangan Kompetensi Lulusan',
        '02' => 'Pengembangan Standar Isi',
        '03' => 'Pengembangan Standar Proses',
        '04' => 'Pengembangan Pendidik dan Tenaga Kependidikan',
        '05' => 'Pengembangan Sarana dan Prasarana Sekolah',
        '06' => 'Pengembangan Standar Pengelolaan',
        '07' => 'Pengembangan Standar Pembiayaan',
        '08' => 'Pengembangan dan Implementasi Sistem Penilaian',
    ];

    /** @var array<string, string> */
    public const SUB_PROGRAM_COLUMNS = [
        '01' => 'Penerimaan Peserta Didik Baru',
        '02' => 'Pengembangan Perpustakaan',
        '03' => 'Kegiatan Pembelajaran & Ekstrakurikuler',
        '04' => 'Kegiatan Asesmen & Evaluasi',
        '05' => 'Administrasi Kegiatan Sekolah',
        '06' => 'Pengembangan Profesi Guru & Tendik',
        '07' => 'Langganan Daya & Jasa',
        '08' => 'Pemeliharaan Sarana & Prasarana',
        '09' => 'Penyediaan Alat Multimedia / Kesehatan',
        '10' => 'Penyelenggaraan Kegiatan Uji Kompetensi',
        '11' => 'Penyelenggaraan Bursa Kerja / PKL / Lainnya',
        '12' => 'Pembayaran Honor',
    ];

    /** @var list<int> */
    private const OPENING_BANK_IDS = [8, 28];

    /** @var list<int> */
    private const OPENING_TUNAI_IDS = [9, 29];

    /** @var list<int> */
    private const TAX_IN_IDS = [10, 30];

    /** @var list<int> */
    private const TAX_OUT_IDS = [11, 31];

    /** @var list<int> */
    private const EXPENSE_ALL_IDS = [4, 15, 24, 35];

    /** @var list<int> */
    private const BANK_IN_IDS = [2, 5, 25, 6, 26, 8, 28];

    /** @var list<int> */
    private const BANK_OUT_IDS = [3, 23, 7, 27, 14, 34, 15, 35];

    /** @var list<int> */
    private const TUNAI_IN_IDS = [9, 29, 12, 32];

    /** @var list<int> */
    private const TUNAI_OUT_IDS = [4, 24, 13, 33];

    public function __construct(
        private readonly InstitutionAssetService $assetService,
    ) {}

    /**
     * Ambil opsi filter (tahun, sumber dana, status tutup BKU per bulan) untuk lembaga.
     *
     * @return array<string, mixed>
     */
    public function getFilterOptions(Institution $institution): array
    {
        $allBudgets = ArkasBudget::query()
            ->where('institution_id', $institution->id)
            ->withCount('ledgerEntries')
            ->orderByDesc('tahun_anggaran')
            ->orderByDesc('ledger_entries_count')
            ->orderByDesc('is_aktif')
            ->orderByDesc('is_revisi')
            ->get();

        $years = $allBudgets->pluck('tahun_anggaran')->unique()->values()->all();
        $sumberDanaByYear = [];
        $monthsStatusByYear = [];

        foreach ($years as $year) {
            $yearBudgets = $allBudgets->where('tahun_anggaran', $year);
            $activeBudgets = $this->pickActiveBudgetsPerSumberDana($yearBudgets);

            $sumberDanaByYear[$year] = $activeBudgets->map(fn (ArkasBudget $b): array => [
                'id' => $b->id_ref_sumber_dana,
                'kode' => $b->sumber_dana_kode,
                'nama' => $b->sumber_dana_name ?: 'BOS Reguler',
                'pagu' => (float) $b->pagu_jumlah,
            ])->values()->all();

            $entryMonths = ArkasLedgerEntry::query()
                ->where('institution_id', $institution->id)
                ->where('tahun_anggaran', $year)
                ->whereIn('arkas_budget_id', $activeBudgets->pluck('id')->all())
                ->selectRaw('bulan, COUNT(*) as cnt')
                ->groupBy('bulan')
                ->pluck('cnt', 'bulan')
                ->all();

            $primaryBudget = $activeBudgets->first();
            $aktivasi = $primaryBudget?->aktivasi_periods ?? [];
            $monthStates = [];

            for ($m = 1; $m <= 12; $m++) {
                $akt = $aktivasi[$m] ?? $aktivasi[(string) $m] ?? null;
                $isClosed = (bool) ($akt['is_closed'] ?? false);
                $count = (int) ($entryMonths[$m] ?? 0);
                $monthStates[$m] = [
                    'bulan' => $m,
                    'label' => self::MONTH_NAMES[$m],
                    'entry_count' => $count,
                    'is_closed' => $isClosed,
                    'status_label' => $isClosed ? 'Selesai' : ($count > 0 ? 'Draft' : 'Kosong'),
                ];
            }

            $monthsStatusByYear[$year] = $monthStates;
        }

        return [
            'has_data' => $allBudgets->isNotEmpty(),
            'years' => $years,
            'sumber_dana_by_year' => $sumberDanaByYear,
            'months_status_by_year' => $monthsStatusByYear,
        ];
    }

    /**
     * Bangun payload laporan terstruktur sesuai jenis laporan ARKAS.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function buildReport(Institution $institution, string $type, array $options = []): array
    {
        if (! isset(self::DOCUMENT_TYPES[$type])) {
            abort(404, 'Jenis laporan ARKAS tidak dikenali.');
        }

        $year = (int) ($options['tahun_anggaran'] ?? now()->year);
        $periodType = (string) ($options['period_type'] ?? 'bulanan');
        $periodValue = (int) ($options['period_value'] ?? 1);
        $sumberDanaId = isset($options['sumber_dana_id']) && $options['sumber_dana_id'] !== '' && $options['sumber_dana_id'] !== null
            ? (int) $options['sumber_dana_id']
            : null;

        $range = $this->resolvePeriodRange($periodType, $periodValue);
        $budgets = $this->resolveBudgets($institution, $year, $sumberDanaId);

        $entries = $budgets->isEmpty()
            ? collect()
            : $this->loadSortedEntries($institution, $budgets, $year, $range['start'], $range['end']);

        $isDraft = $this->resolveDraftState($budgets, $range['end'], (string) ($options['draft_mode'] ?? 'auto'));
        $meta = $this->buildHeaderMeta($institution, $budgets, $year, $range, $isDraft, $options);

        return match ($type) {
            'bku', 'bku-bank', 'bku-tunai' => $this->buildBkuVariant($type, $meta, $entries, $range),
            'bku-pajak' => $this->buildBkuPajak($meta, $entries, $range),
            'sptjm' => $this->buildSptjm($meta, $budgets, $entries, $year, $range),
            'rpd-k7' => $this->buildRpdK7($meta, $entries, $range),
        };
    }

    /**
     * Render HTML siap pakai untuk pratinjau layar maupun mPDF.
     *
     * @param  list<string>  $types
     * @param  array<string, mixed>  $options
     */
    public function renderHtml(Institution $institution, array $types, array $options = [], bool $forPdf = false): string
    {
        $assets = $this->resolveSignatureAssets($institution, $options, $forPdf);
        $paperSize = in_array($options['paper_size'] ?? 'A4', ['A4', 'F4'], true)
            ? (string) ($options['paper_size'] ?? 'A4')
            : 'A4';
        $reports = [];

        foreach ($types as $type) {
            if (isset(self::DOCUMENT_TYPES[$type])) {
                $reports[] = $this->buildReport($institution, $type, $options);
            }
        }

        return view('reports.arkas.document', [
            'institution' => $institution,
            'reports' => $reports,
            'assets' => $assets,
            'options' => $options,
            'paperSize' => $paperSize,
            'forPdf' => $forPdf,
        ])->render();
    }

    /**
     * Render file PDF binary dengan mPDF sesuai orientasi dan watermark Draft ARKAS.
     * Catatan: SPTJM berorientasi Portrait sedangkan BKU/BKU Bank/BKU Tunai/BKU Pajak/RPD K7 berorientasi Landscape.
     *
     * @param  list<string>  $types
     * @param  array<string, mixed>  $options
     */
    public function renderPdfBinary(Institution $institution, array $types, array $options = []): string
    {
        $paperSize = in_array($options['paper_size'] ?? 'A4', ['A4', 'F4'], true)
            ? (string) ($options['paper_size'] ?? 'A4')
            : 'A4';
        $validTypes = array_values(array_filter($types, static fn (string $t): bool => isset(self::DOCUMENT_TYPES[$t])));
        if ($validTypes === []) {
            $validTypes = ['bku'];
        }

        $firstType = $validTypes[0];
        $firstOrientation = self::DOCUMENT_TYPES[$firstType]['orientation'];
        $assets = $this->resolveSignatureAssets($institution, $options, true);

        $mpdf = $this->createMpdf($paperSize, $firstOrientation);
        $mpdf->showWatermarkText = false;

        foreach ($validTypes as $index => $type) {
            $report = $this->buildReport($institution, $type, $options);
            $orientation = $report['meta']['orientation'];
            $format = $this->resolveMpdfPageSize($paperSize, $orientation);

            if ($index > 0) {
                $mpdf->AddPageByArray([
                    'orientation' => $orientation,
                    'sheet-size' => $format,
                    'margin-left' => 11,
                    'margin-right' => 11,
                    'margin-top' => 12,
                    'margin-bottom' => 16,
                    'margin-footer' => 6,
                ]);
            }

            if ($report['meta']['show_watermark']) {
                $mpdf->SetWatermarkText('Draft', 0.14);
                $mpdf->showWatermarkText = true;
            } else {
                $mpdf->showWatermarkText = false;
            }

            $footerLeft = sprintf(
                '%s %s - NPSN : %s, Nama Sekolah : %s',
                $report['meta']['footer_doc_label'],
                $report['meta']['period_footer_label'],
                $report['meta']['npsn'] ?: '-',
                $report['meta']['school_name']
            );
            $mpdf->SetFooter([
                'L' => ['content' => $footerLeft, 'font-size' => 7.5, 'color' => '#374151'],
                'C' => ['content' => ''],
                'R' => ['content' => 'Halaman {PAGENO} dari {nbpg}', 'font-size' => 7.5, 'color' => '#374151'],
                'line' => 0,
            ], 'O');

            $html = view('reports.arkas.document', [
                'institution' => $institution,
                'reports' => [$report],
                'assets' => $assets,
                'options' => $options,
                'paperSize' => $paperSize,
                'forPdf' => true,
            ])->render();

            $mpdf->WriteHTML($html);
        }

        return (string) $mpdf->Output('', 'S');
    }

    /**
     * Render paket seluruh laporan ke file ZIP berisi PDF individual per jenis laporan.
     *
     * @param  list<string>  $types
     * @param  array<string, mixed>  $options
     */
    public function renderZipFile(Institution $institution, array $types, array $options = []): string
    {
        $validTypes = array_values(array_filter($types, static fn (string $t): bool => isset(self::DOCUMENT_TYPES[$t])));
        if ($validTypes === []) {
            $validTypes = array_keys(self::DOCUMENT_TYPES);
        }

        $tmpDir = storage_path('app/private/arkas-tmp');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0750, true);
        }

        $zipPath = $tmpDir.DIRECTORY_SEPARATOR.'buku-kas-'.uniqid().'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat arsip ZIP laporan ARKAS.');
        }

        foreach ($validTypes as $type) {
            $pdf = $this->renderPdfBinary($institution, [$type], $options);
            $filename = $this->buildSuggestedFilename($institution, $type, $options, 'pdf');
            $zip->addFromString($filename, $pdf);
        }

        $zip->close();

        return $zipPath;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function buildSuggestedFilename(Institution $institution, string $type, array $options, string $extension = 'pdf'): string
    {
        $year = (int) ($options['tahun_anggaran'] ?? now()->year);
        $range = $this->resolvePeriodRange(
            (string) ($options['period_type'] ?? 'bulanan'),
            (int) ($options['period_value'] ?? 1)
        );
        $npsn = preg_replace('/[^A-Za-z0-9_-]+/', '', (string) ($institution->npsn ?: 'sekolah')) ?: 'sekolah';
        $docSlug = $type === 'all' ? 'paket-buku-kas-arkas' : $type;
        $periodSlug = strtolower(str_replace(' ', '-', $range['slug']));

        return sprintf('%s-%s-%d-%s.%s', $docSlug, $npsn, $year, $periodSlug, $extension);
    }

    /**
     * @return array{type: string, start: int, end: int, label: string, upper_label: string, footer_label: string, slug: string}
     */
    public function resolvePeriodRange(string $periodType, int $periodValue): array
    {
        if ($periodType === 'tahunan') {
            return [
                'type' => 'tahunan',
                'start' => 1,
                'end' => 12,
                'label' => 'Bulan Januari s/d Desember',
                'upper_label' => 'PERIODE JANUARI S/D DESEMBER',
                'footer_label' => 'Tahun',
                'slug' => 'tahunan',
            ];
        }

        if ($periodType === 'semester' || $periodType === 'tahap') {
            $part = $periodValue === 2 ? 2 : 1;
            $start = $part === 1 ? 1 : 7;
            $end = $part === 1 ? 6 : 12;
            $prefix = $periodType === 'tahap' ? 'Tahap' : 'Semester';
            $roman = $part === 1 ? 'I' : 'II';
            $spanText = $part === 1 ? 'Januari - Juni' : 'Juli - Desember';

            return [
                'type' => $periodType,
                'start' => $start,
                'end' => $end,
                'label' => "{$prefix} {$roman} ({$spanText})",
                'upper_label' => strtoupper("{$prefix} {$roman} ({$spanText})"),
                'footer_label' => "{$prefix} {$roman}",
                'slug' => strtolower("{$prefix}-{$part}"),
            ];
        }

        $month = max(1, min(12, $periodValue));
        $monthName = self::MONTH_NAMES[$month];

        return [
            'type' => 'bulanan',
            'start' => $month,
            'end' => $month,
            'label' => "Bulan {$monthName}",
            'upper_label' => 'BULAN '.mb_strtoupper($monthName),
            'footer_label' => $monthName,
            'slug' => strtolower($monthName),
        ];
    }

    /**
     * @param  Collection<int, ArkasBudget>  $budgets
     * @return Collection<int, ArkasBudget>
     */
    private function pickActiveBudgetsPerSumberDana(Collection $budgets): Collection
    {
        return $budgets
            ->groupBy(fn (ArkasBudget $b): string => (string) ($b->id_ref_sumber_dana ?? '0'))
            ->map(function (Collection $group): ArkasBudget {
                return $group->sort(function (ArkasBudget $a, ArkasBudget $b): int {
                    $aHas = ((int) ($a->ledger_entries_count ?? 0)) > 0 ? 1 : 0;
                    $bHas = ((int) ($b->ledger_entries_count ?? 0)) > 0 ? 1 : 0;
                    if ($aHas !== $bHas) {
                        return $bHas <=> $aHas;
                    }
                    if ($a->is_aktif !== $b->is_aktif) {
                        return ($b->is_aktif ? 1 : 0) <=> ($a->is_aktif ? 1 : 0);
                    }
                    if ($a->is_revisi !== $b->is_revisi) {
                        return $b->is_revisi <=> $a->is_revisi;
                    }

                    return $b->id <=> $a->id;
                })->first();
            })
            ->values();
    }

    /**
     * @return Collection<int, ArkasBudget>
     */
    private function resolveBudgets(Institution $institution, int $year, ?int $sumberDanaId): Collection
    {
        $raw = ArkasBudget::query()
            ->where('institution_id', $institution->id)
            ->where('tahun_anggaran', $year)
            ->when($sumberDanaId !== null, fn ($q) => $q->where('id_ref_sumber_dana', $sumberDanaId))
            ->withCount('ledgerEntries')
            ->get();

        return $this->pickActiveBudgetsPerSumberDana($raw);
    }

    /**
     * @param  Collection<int, ArkasBudget>  $budgets
     * @return Collection<int, ArkasLedgerEntry>
     */
    private function loadSortedEntries(
        Institution $institution,
        Collection $budgets,
        int $year,
        int $startMonth,
        int $endMonth
    ): Collection {
        $entries = ArkasLedgerEntry::query()
            ->where('institution_id', $institution->id)
            ->whereIn('arkas_budget_id', $budgets->pluck('id')->all())
            ->where('tahun_anggaran', $year)
            ->whereBetween('bulan', [$startMonth, $endMonth])
            ->get();

        return $entries->sort(function (ArkasLedgerEntry $a, ArkasLedgerEntry $b): int {
            $da = $a->tanggal_transaksi?->format('Y-m-d') ?? '9999-12-31';
            $db = $b->tanggal_transaksi?->format('Y-m-d') ?? '9999-12-31';
            if ($da !== $db) {
                return $da <=> $db;
            }

            $pa = $this->getAccountingPriority((int) $a->id_ref_bku);
            $pb = $this->getAccountingPriority((int) $b->id_ref_bku);
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }

            $ca = (string) ($a->source_create_date ?? '');
            $cb = (string) ($b->source_create_date ?? '');
            if ($ca !== $cb) {
                return $ca <=> $cb;
            }

            $na = (string) ($a->no_bukti ?? '');
            $nb = (string) ($b->no_bukti ?? '');
            if ($na !== $nb) {
                return $na <=> $nb;
            }

            return $a->id <=> $b->id;
        })->values();
    }

    private function getAccountingPriority(int $refBkuId): int
    {
        return match ($refBkuId) {
            8, 28, 9, 29 => 1,
            2 => 2,
            12, 32, 5, 25 => 3,
            3, 23, 13, 33 => 4,
            4, 24, 15, 35, 14, 34 => 5,
            10, 30 => 6,
            11, 31 => 7,
            6, 26 => 8,
            7, 27 => 9,
            default => 5,
        };
    }

    /**
     * @param  Collection<int, ArkasBudget>  $budgets
     */
    private function resolveDraftState(Collection $budgets, int $endMonth, string $draftMode): bool
    {
        if ($draftMode === 'always') {
            return true;
        }
        if ($draftMode === 'never') {
            return false;
        }

        if ($budgets->isEmpty()) {
            return false;
        }

        $primary = $budgets->first();
        $aktivasi = $primary?->aktivasi_periods ?? [];
        $periodInfo = $aktivasi[$endMonth] ?? $aktivasi[(string) $endMonth] ?? null;

        if ($periodInfo === null) {
            return false;
        }

        return ! (bool) ($periodInfo['is_closed'] ?? false);
    }

    /**
     * @param  Collection<int, ArkasBudget>  $budgets
     * @param  array<string, mixed>  $range
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function buildHeaderMeta(
        Institution $institution,
        Collection $budgets,
        int $year,
        array $range,
        bool $isDraft,
        array $options
    ): array {
        /** @var ArkasBudget|null $primary */
        $primary = $budgets->first();

        $desa = $primary?->wilayah_desa;
        $kecamatan = $primary?->wilayah_kecamatan;
        $desaKecamatan = collect([$desa, $kecamatan])->filter()->implode(', ');
        if ($desaKecamatan === '') {
            $desaKecamatan = $institution->address ?: '-';
        }

        $kabupaten = $primary?->wilayah_kabupaten ?: '-';
        $provinsi = $primary?->wilayah_provinsi ?: '-';

        $sumberDanaNames = $budgets
            ->pluck('sumber_dana_name')
            ->filter()
            ->unique()
            ->values();

        $sumberDanaLabel = $sumberDanaNames->isNotEmpty()
            ? $sumberDanaNames->implode(', ')
            : 'BOS Reguler';

        $endDate = Carbon::create($year, $range['end'], 1)->endOfMonth();
        $signDate = ! empty($options['tanggal_cetak'])
            ? Carbon::parse((string) $options['tanggal_cetak'])
            : $endDate;

        $signCity = $kecamatan ?: ($kabupaten !== '-' ? $kabupaten : 'Indonesia');

        $principalName = $primary?->principal_name ?: $institution->principal_name ?: '.........................';
        $principalNip = $primary?->principal_nip ?: $institution->principal_nip ?: '-';
        $treasurerName = $primary?->treasurer_name ?: $institution->treasurer_name ?: '.........................';
        $treasurerNip = $primary?->treasurer_nip ?: $institution->treasurer_nip ?: '-';

        $isManual = $institution->isManualMode();
        $leaderTitle = $institution->resolvedLeaderTitle();

        return [
            'tahun_anggaran' => $year,
            'is_manual' => $isManual,
            'leader_title' => $leaderTitle,
            'school_label' => $isManual ? 'Nama Lembaga' : 'Nama Sekolah',
            'npsn' => $institution->npsn ?: '-',
            'school_name' => $institution->name,
            'desa_kecamatan' => $desaKecamatan,
            'kabupaten' => $kabupaten,
            'provinsi' => $provinsi,
            'sumber_dana' => $sumberDanaLabel,
            'period_label' => $range['label'],
            'period_upper_label' => $range['upper_label'],
            'period_footer_label' => "{$range['footer_label']} {$year}",
            'sign_city' => $signCity,
            'sign_date_formatted' => $this->formatIndonesianDate($signDate),
            'end_month_date_formatted' => $this->formatIndonesianDate($endDate),
            'principal_name' => $principalName,
            'principal_nip' => $principalNip,
            'treasurer_name' => $treasurerName,
            'treasurer_nip' => $treasurerNip,
            'show_watermark' => $isDraft,
            'show_ttd_kepsek' => (bool) ($options['show_ttd_kepsek'] ?? true),
            'show_ttd_bendahara' => (bool) ($options['show_ttd_bendahara'] ?? true),
            'show_cap_kepsek' => (bool) ($options['show_cap_kepsek'] ?? true),
        ];
    }

    /**
     * Bangun BKU Umum, BKU Bank, atau BKU Tunai sesuai kode ARKAS.
     *
     * @param  array<string, mixed>  $meta
     * @param  Collection<int, ArkasLedgerEntry>  $entries
     * @param  array<string, mixed>  $range
     * @return array<string, mixed>
     */
    private function buildBkuVariant(string $type, array $meta, Collection $entries, array $range): array
    {
        $meta['orientation'] = 'L';
        $meta['footer_doc_label'] = self::DOCUMENT_TYPES[$type]['short'];
        $meta['title'] = match ($type) {
            'bku-bank' => 'BUKU KAS PEMBANTU BANK',
            'bku-tunai' => 'BUKU KAS PEMBANTU TUNAI',
            default => 'BUKU KAS UMUM',
        };
        $meta['subtitle'] = "{$meta['period_upper_label']} TAHUN : {$meta['tahun_anggaran']}";

        $allowedIds = match ($type) {
            'bku-bank' => array_merge(self::BANK_IN_IDS, self::BANK_OUT_IDS),
            'bku-tunai' => array_merge(self::TUNAI_IN_IDS, self::TUNAI_OUT_IDS),
            default => array_merge(
                self::BANK_IN_IDS,
                self::BANK_OUT_IDS,
                self::TUNAI_IN_IDS,
                self::TUNAI_OUT_IDS,
                self::TAX_IN_IDS,
                self::TAX_OUT_IDS
            ),
        };

        $openingIds = array_merge(self::OPENING_BANK_IDS, self::OPENING_TUNAI_IDS);
        $inflowIds = array_merge([2, 5, 25, 6, 26], $openingIds, self::TAX_IN_IDS, [12, 32]);

        $filtered = $entries->filter(function (ArkasLedgerEntry $entry) use ($allowedIds, $openingIds, $range): bool {
            $idRef = (int) $entry->id_ref_bku;
            if (! in_array($idRef, $allowedIds, true)) {
                return false;
            }
            if (in_array($idRef, $openingIds, true) && (int) $entry->bulan !== $range['start']) {
                return false;
            }

            return true;
        })->values();

        $rows = [];
        $runningSaldo = 0.0;
        $totalPenerimaan = 0.0;
        $totalPengeluaran = 0.0;

        $closingBank = 0.0;
        $closingTunai = 0.0;
        $closingTax = 0.0;

        foreach ($filtered as $entry) {
            $idRef = (int) $entry->id_ref_bku;
            $amount = (float) $entry->saldo;
            $isInflow = in_array($idRef, $inflowIds, true);

            $penerimaan = $isInflow ? $amount : 0.0;
            $pengeluaran = $isInflow ? 0.0 : $amount;

            $runningSaldo += ($penerimaan - $pengeluaran);
            $totalPenerimaan += $penerimaan;
            $totalPengeluaran += $pengeluaran;

            if (in_array($idRef, self::BANK_IN_IDS, true)) {
                $closingBank += $amount;
            } elseif (in_array($idRef, self::BANK_OUT_IDS, true)) {
                $closingBank -= $amount;
            } elseif (in_array($idRef, self::TUNAI_IN_IDS, true)) {
                $closingTunai += $amount;
            } elseif (in_array($idRef, self::TUNAI_OUT_IDS, true)) {
                $closingTunai -= $amount;
            } elseif (in_array($idRef, self::TAX_IN_IDS, true)) {
                $closingTax += $amount;
            } elseif (in_array($idRef, self::TAX_OUT_IDS, true)) {
                $closingTax -= $amount;
            }

            $rows[] = [
                'tanggal' => $entry->tanggal_transaksi?->format('d-m-Y') ?? '-',
                'kode_kegiatan' => $entry->kode_kegiatan ?: '-',
                'kode_rekening' => $entry->kode_rekening ?: '-',
                'no_bukti' => $entry->no_bukti ?: '-',
                'uraian' => $entry->uraian ?: '-',
                'penerimaan' => $penerimaan,
                'pengeluaran' => $pengeluaran,
                'saldo' => $runningSaldo,
            ];
        }

        return [
            'type' => $type,
            'view' => 'reports.arkas.bku-ledger',
            'meta' => $meta,
            'rows' => $rows,
            'totals' => [
                'penerimaan' => $totalPenerimaan,
                'pengeluaran' => $totalPengeluaran,
                'saldo' => $runningSaldo,
            ],
            'closing' => [
                'bank' => $closingBank,
                'tunai' => $closingTunai,
                'tax_unremitted' => $closingTax,
                'total' => $runningSaldo,
            ],
        ];
    }

    /**
     * Bangun Buku Pembantu Pajak (9 kolom PPN/PPh21/PPh23/PPh4/SSPD + Pengeluaran + Saldo).
     *
     * @param  array<string, mixed>  $meta
     * @param  Collection<int, ArkasLedgerEntry>  $entries
     * @param  array<string, mixed>  $range
     * @return array<string, mixed>
     */
    private function buildBkuPajak(array $meta, Collection $entries, array $range): array
    {
        $meta['orientation'] = 'L';
        $meta['footer_doc_label'] = 'BKU - PAJAK';
        $meta['title'] = 'BUKU PEMBANTU PAJAK';
        $meta['subtitle'] = "{$meta['period_upper_label']} TAHUN : {$meta['tahun_anggaran']}";

        $filtered = $entries
            ->filter(fn (ArkasLedgerEntry $e): bool => in_array((int) $e->id_ref_bku, array_merge(self::TAX_IN_IDS, self::TAX_OUT_IDS), true))
            ->values();

        $hasPph22 = $filtered->contains(fn (ArkasLedgerEntry $e): bool => (float) $e->is_pph_22 > 0);
        $rows = [];
        $runningSaldo = 0.0;
        $totals = [
            'ppn' => 0.0,
            'pph_21' => 0.0,
            'pph_22' => 0.0,
            'pph_23' => 0.0,
            'pph_4' => 0.0,
            'sspd' => 0.0,
            'pengeluaran' => 0.0,
            'saldo' => 0.0,
        ];

        foreach ($filtered as $entry) {
            $isTerima = in_array((int) $entry->id_ref_bku, self::TAX_IN_IDS, true);
            $amount = (float) $entry->saldo;

            $ppn = ($isTerima && (float) $entry->is_ppn > 0) ? $amount : 0.0;
            $pph21 = ($isTerima && (float) $entry->is_pph_21 > 0) ? $amount : 0.0;
            $pph22 = ($isTerima && (float) $entry->is_pph_22 > 0) ? $amount : 0.0;
            $pph23 = ($isTerima && (float) $entry->is_pph_23 > 0) ? $amount : 0.0;
            $pph4 = ($isTerima && (float) $entry->is_pph_4 > 0) ? $amount : 0.0;
            $sspd = ($isTerima && (float) $entry->is_sspd > 0) ? $amount : 0.0;

            if ($isTerima && $ppn + $pph21 + $pph22 + $pph23 + $pph4 + $sspd === 0.0) {
                $sspd = $amount;
            }

            $debitTotal = $isTerima ? $amount : 0.0;
            $pengeluaran = $isTerima ? 0.0 : $amount;
            $runningSaldo += ($debitTotal - $pengeluaran);

            $totals['ppn'] += $ppn;
            $totals['pph_21'] += $pph21;
            $totals['pph_22'] += $pph22;
            $totals['pph_23'] += $pph23;
            $totals['pph_4'] += $pph4;
            $totals['sspd'] += $sspd;
            $totals['pengeluaran'] += $pengeluaran;

            $rows[] = [
                'tanggal' => $entry->tanggal_transaksi?->format('d-m-Y') ?? '-',
                'no_kode' => $entry->no_bukti ?: ($entry->kode_bku ?: '-'),
                'uraian' => $entry->uraian ?: '-',
                'ppn' => $ppn,
                'pph_21' => $pph21,
                'pph_22' => $pph22,
                'pph_23' => $pph23,
                'pph_4' => $pph4,
                'sspd' => $sspd,
                'pengeluaran' => $pengeluaran,
                'saldo' => $runningSaldo,
            ];
        }

        $totals['saldo'] = $runningSaldo;

        return [
            'type' => 'bku-pajak',
            'view' => 'reports.arkas.bku-pajak',
            'meta' => $meta,
            'has_pph_22' => $hasPph22,
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Bangun Surat Pernyataan Tanggung Jawab Mutlak (SPTJM).
     *
     * @param  array<string, mixed>  $meta
     * @param  Collection<int, ArkasBudget>  $budgets
     * @param  Collection<int, ArkasLedgerEntry>  $entries
     * @param  array<string, mixed>  $range
     * @return array<string, mixed>
     */
    private function buildSptjm(array $meta, Collection $budgets, Collection $entries, int $year, array $range): array
    {
        $meta['orientation'] = 'P';
        $meta['footer_doc_label'] = 'SPTJM';
        $meta['title'] = 'SURAT PERNYATAAN TANGGUNG JAWAB MUTLAK';

        $openingBank = 0.0;
        $openingTunai = 0.0;
        $receiptTahap1 = 0.0;
        $receiptTahap2 = 0.0;
        $receiptOther = 0.0;
        $belanjaOperasi = 0.0;
        $belanjaModal = 0.0;
        $pajakBunga = 0.0;
        $pengembalian = 0.0;

        $bankIn = 0.0;
        $bankOut = 0.0;
        $tunaiIn = 0.0;
        $tunaiOut = 0.0;

        foreach ($entries as $entry) {
            $idRef = (int) $entry->id_ref_bku;
            $bulan = (int) $entry->bulan;
            $amount = (float) $entry->saldo;

            if (in_array($idRef, self::OPENING_BANK_IDS, true) && $bulan === $range['start']) {
                $openingBank += $amount;
                $bankIn += $amount;

                continue;
            }
            if (in_array($idRef, self::OPENING_TUNAI_IDS, true) && $bulan === $range['start']) {
                $openingTunai += $amount;
                $tunaiIn += $amount;

                continue;
            }

            if ($idRef === 2) {
                $uraianLower = mb_strtolower((string) $entry->uraian);
                if (str_contains($uraianLower, 'tahap 2') || $bulan >= 7) {
                    $receiptTahap2 += $amount;
                } else {
                    $receiptTahap1 += $amount;
                }
                $bankIn += $amount;
            } elseif (in_array($idRef, [5, 25, 6, 26], true)) {
                if (in_array($idRef, [6, 26], true)) {
                    $receiptOther += $amount;
                }
                $bankIn += $amount;
            } elseif (in_array($idRef, [3, 23], true)) {
                $bankOut += $amount;
            } elseif (in_array($idRef, [12, 32], true)) {
                $tunaiIn += $amount;
            } elseif (in_array($idRef, [13, 33], true)) {
                $tunaiOut += $amount;
            } elseif (in_array($idRef, [7, 27], true)) {
                $pajakBunga += $amount;
                $bankOut += $amount;
            } elseif (in_array($idRef, [14, 34], true)) {
                $pengembalian += $amount;
                $bankOut += $amount;
            } elseif (in_array($idRef, self::EXPENSE_ALL_IDS, true)) {
                $kodeRek = (string) ($entry->kode_rekening ?? '');
                if (str_starts_with($kodeRek, '5.2.')) {
                    $belanjaModal += $amount;
                } else {
                    $belanjaOperasi += $amount;
                }

                if (in_array($idRef, [15, 35], true)) {
                    $bankOut += $amount;
                } else {
                    $tunaiOut += $amount;
                }
            }
        }

        $saldoAwal = $openingBank + $openingTunai;
        $totalPenerimaan = $receiptTahap1 + $receiptTahap2 + $receiptOther;
        $totalPengeluaran = $belanjaOperasi + $belanjaModal + $pajakBunga + $pengembalian;
        $sisaBank = max(0.0, $bankIn - $bankOut);
        $sisaTunai = max(0.0, $tunaiIn - $tunaiOut);
        $totalSisa = $sisaBank + $sisaTunai;

        /** @var ArkasBudget|null $primaryBudget */
        $primaryBudget = $budgets->first();
        $paguTotal = (float) $budgets->sum('pagu_jumlah');

        return [
            'type' => 'sptjm',
            'view' => 'reports.arkas.sptjm',
            'meta' => $meta,
            'summary' => [
                'tahun' => $year,
                'pagu_total' => $paguTotal,
                'kode_sumber_dana' => $primaryBudget?->sumber_dana_kode ?: '3.01',
                'saldo_awal' => $saldoAwal,
                'penerimaan_tahap_1' => $receiptTahap1,
                'penerimaan_tahap_2' => $receiptTahap2,
                'penerimaan_lainnya' => $receiptOther,
                'total_penerimaan' => $totalPenerimaan,
                'belanja_operasi' => $belanjaOperasi,
                'belanja_modal' => $belanjaModal,
                'pajak_bunga_pengembalian' => $pajakBunga + $pengembalian,
                'total_pengeluaran' => $totalPengeluaran,
                'sisa_tunai' => $sisaTunai,
                'sisa_bank' => $sisaBank,
                'total_sisa' => $totalSisa,
            ],
        ];
    }

    /**
     * Bangun Rekapitulasi Realisasi Penggunaan Dana BOSP (K7: 8 SNP × 12 Sub-Program).
     *
     * @param  array<string, mixed>  $meta
     * @param  Collection<int, ArkasLedgerEntry>  $entries
     * @param  array<string, mixed>  $range
     * @return array<string, mixed>
     */
    private function buildRpdK7(array $meta, Collection $entries, array $range): array
    {
        $sumberDana = trim((string) ($meta['sumber_dana'] ?? 'BOSP'));
        $fundUpper = str_contains(mb_strtoupper($sumberDana), 'BOS') ? 'DANA BOSP' : mb_strtoupper($sumberDana);
        $meta['orientation'] = 'L';
        $meta['footer_doc_label'] = 'RPD K7';
        $meta['title'] = 'REKAPITULASI REALISASI PENGGUNAAN '.$fundUpper;
        $meta['subtitle'] = "{$meta['period_upper_label']} TAHUN : {$meta['tahun_anggaran']}";

        $snpLabels = self::SNP_DEFAULTS;
        $subColumns = array_keys(self::SUB_PROGRAM_COLUMNS);
        $matrix = [];

        foreach ($snpLabels as $snpCode => $snpName) {
            $matrix[$snpCode] = array_fill_keys($subColumns, 0.0);
        }

        $colTotals = array_fill_keys($subColumns, 0.0);
        $rowTotals = array_fill_keys(array_keys($snpLabels), 0.0);

        $openingSaldo = 0.0;
        $penerimaanPeriode = 0.0;
        $pengembalianPajakBunga = 0.0;
        $grandTotalUsage = 0.0;

        foreach ($entries as $entry) {
            $idRef = (int) $entry->id_ref_bku;
            $bulan = (int) $entry->bulan;
            $amount = (float) $entry->saldo;

            if (in_array($idRef, array_merge(self::OPENING_BANK_IDS, self::OPENING_TUNAI_IDS), true) && $bulan === $range['start']) {
                $openingSaldo += $amount;

                continue;
            }
            if (in_array($idRef, [2, 6, 26], true)) {
                $penerimaanPeriode += $amount;

                continue;
            }
            if (in_array($idRef, [7, 27, 14, 34], true)) {
                $pengembalianPajakBunga += $amount;

                continue;
            }

            if (! in_array($idRef, self::EXPENSE_ALL_IDS, true)) {
                continue;
            }

            $snpKode = $entry->snp_kode ?: '06';
            if (! isset($matrix[$snpKode])) {
                $snpKode = '06';
            }
            if ($entry->snp_nama) {
                $snpLabels[$snpKode] = $entry->snp_nama;
            }

            $subKode = $entry->sub_program_kode ?: '05';
            if (! isset($matrix[$snpKode][$subKode])) {
                $subKode = '05';
            }

            $matrix[$snpKode][$subKode] += $amount;
            $rowTotals[$snpKode] += $amount;
            $colTotals[$subKode] += $amount;
            $grandTotalUsage += $amount;
        }

        $saldoAkhir = $openingSaldo + $penerimaanPeriode - $pengembalianPajakBunga - $grandTotalUsage;

        return [
            'type' => 'rpd-k7',
            'view' => 'reports.arkas.rpd-k7',
            'meta' => $meta,
            'snp_labels' => $snpLabels,
            'sub_columns' => self::SUB_PROGRAM_COLUMNS,
            'matrix' => $matrix,
            'row_totals' => $rowTotals,
            'col_totals' => $colTotals,
            'grand_total' => $grandTotalUsage,
            'balance_summary' => [
                'saldo_awal' => $openingSaldo,
                'total_penerimaan' => $penerimaanPeriode,
                'total_penggunaan' => $grandTotalUsage,
                'saldo_akhir' => $saldoAkhir,
            ],
        ];
    }

    /**
     * Resolve TTD Kepsek, TTD Bendahara, dan Cap Sekolah (KHUSUS Kepsek saja sesuai aturan pengguna).
     *
     * @param  array<string, mixed>  $options
     * @return array<string, string|null>
     */
    private function resolveSignatureAssets(Institution $institution, array $options, bool $forPdf): array
    {
        $setting = $institution->setting;

        $resolver = function (?string $path) use ($forPdf): ?string {
            if ($path === null || trim($path) === '') {
                return null;
            }

            return $forPdf
                ? $this->assetService->resolveLocalImagePath($path)
                : $this->assetService->toDataUri($path);
        };

        return [
            'principal_signature' => (bool) ($options['show_ttd_kepsek'] ?? true) ? $resolver($setting?->signature_path) : null,
            'treasurer_signature' => (bool) ($options['show_ttd_bendahara'] ?? true) ? $resolver($setting?->treasurer_signature_path) : null,
            'stamp' => (bool) ($options['show_cap_kepsek'] ?? true) ? $resolver($setting?->stamp_path) : null,
        ];
    }

    private function createMpdf(string $paperSize, string $orientation): Mpdf
    {
        $tempDir = storage_path('app/private/mpdf-tmp');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0750, true);
        }

        return new Mpdf([
            'mode' => 'utf-8',
            'format' => $this->resolveMpdfPageSize($paperSize, $orientation),
            'orientation' => $orientation,
            'tempDir' => $tempDir,
            'margin_left' => 11,
            'margin_right' => 11,
            'margin_top' => 12,
            'margin_bottom' => 16,
            'margin_footer' => 6,
            'default_font_size' => 8.5,
            'default_font' => 'arial',
        ]);
    }

    /**
     * @return string|array{0: int, 1: int}
     */
    private function resolveMpdfPageSize(string $paperSize, string $orientation): string|array
    {
        if ($paperSize === 'F4') {
            return $orientation === 'L' ? [215, 330] : [215, 330];
        }

        return 'A4';
    }

    private function formatIndonesianDate(Carbon $date): string
    {
        $month = self::MONTH_NAMES[(int) $date->format('n')] ?? $date->format('F');

        return sprintf('%02d %s %s', (int) $date->format('j'), $month, $date->format('Y'));
    }
}
