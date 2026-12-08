<?php

namespace App\Services;

use App\Models\DocumentGeneration;
use App\Models\DocumentTemplate;
use App\Models\Institution;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Models\TransactionAttachment;
use App\Models\TransactionDocumentAttachment;
use App\Support\Format;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;
use Mpdf\Mpdf;
use RuntimeException;
use ZipArchive;

class TransactionDocumentService
{
    public const BRANCH_NOTA = 'bkp_nota';

    public const BRANCH_HONOR = 'bkp_honor';

    public const VARIANT_PAKET = 'paket';

    public const VARIANT_BKP = 'bkp';

    public const VARIANT_NOTA = 'nota';

    public const VARIANT_BAST = 'bast';

    public const VARIANT_SURAT_PESANAN = 'surat_pesanan';

    public const VARIANT_SURAT_PENAWARAN = 'surat_penawaran';

    /** @var list<string> */
    public const NOTA_STYLES = ['sederhana', 'kop_toko', 'identitas_penyedia'];

    public function __construct(
        private readonly TransactionService $transactionService,
        private readonly TransactionStatusService $statusService,
        private readonly InstitutionService $institutionService,
        private readonly InstitutionAssetService $assetService,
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
     * Gabungkan konfigurasi bawaan, pengaturan lembaga, template (termasuk FR-13 template per penyedia), dan override sementara.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function resolveConfiguration(Transaction $transaction, array $overrides = []): array
    {
        $transaction->loadMissing(['institution.setting', 'penyedia.notaTemplate']);
        $setting = $transaction->institution?->setting;
        $defaults = $this->institutionService->defaultDocumentSettings();
        $saved = $setting?->document_settings ?? [];

        $config = array_replace_recursive($defaults, $saved);
        $config['paper_size'] = $setting?->paper_size ?: 'A4';
        $config['paper_orientation'] = $setting?->paper_orientation ?: 'portrait';

        // Ambil konfigurasi BKP (Belanja vs BKP Honor) dan Nota/Honor bawaan lembaga
        $isPerorangan = $transaction->penyedia?->isPerorangan() ?? false;
        $bkpType = $isPerorangan ? DocumentTemplate::TYPE_BKP_HONOR : DocumentTemplate::TYPE_BKP;

        if ($transaction->institution_id !== null) {
            $bkpTemplate = DocumentTemplate::query()
                ->where('institution_id', $transaction->institution_id)
                ->where('document_type', $bkpType)
                ->orderByDesc('is_default')
                ->first();

            if ($bkpTemplate !== null && is_array($bkpTemplate->configuration)) {
                $config = array_replace_recursive($config, $bkpTemplate->configuration);
                $config['bkp_template_id'] = $bkpTemplate->id;
            }
        }

        // FR-13: Ambil konfigurasi template Nota per penyedia (atau fallback ke template Nota default lembaga)
        $notaTemplate = null;
        if (! $isPerorangan) {
            $notaTemplate = $transaction->penyedia?->notaTemplate;
            if ($notaTemplate === null && $transaction->institution_id !== null) {
                $notaTemplate = DocumentTemplate::query()
                    ->where('institution_id', $transaction->institution_id)
                    ->where('document_type', DocumentTemplate::TYPE_NOTA)
                    ->where('is_default', true)
                    ->first();
            }
        } elseif ($transaction->institution_id !== null) {
            $notaTemplate = DocumentTemplate::query()
                ->where('institution_id', $transaction->institution_id)
                ->where('document_type', DocumentTemplate::TYPE_HONOR)
                ->where('is_default', true)
                ->first();
        }

        if ($notaTemplate !== null && is_array($notaTemplate->configuration)) {
            $config = array_replace_recursive($config, $notaTemplate->configuration);
            $config['nota_template_id'] = $notaTemplate->id;
            $config['nota_template_name'] = $notaTemplate->template_name;
        }

        $requestedVariant = (string) ($overrides['variant'] ?? '');
        if (in_array($requestedVariant, [self::VARIANT_BAST, self::VARIANT_SURAT_PESANAN, self::VARIANT_SURAT_PENAWARAN], true)
            && $transaction->institution_id !== null
        ) {
            $procTemplate = DocumentTemplate::query()
                ->where('institution_id', $transaction->institution_id)
                ->where('document_type', $requestedVariant)
                ->orderByDesc('is_default')
                ->first();

            if ($procTemplate !== null && is_array($procTemplate->configuration)) {
                $config = array_replace_recursive($config, $procTemplate->configuration);
            }
        }

        if (isset($overrides['paper_size'])) {
            $config['paper_size'] = $overrides['paper_size'];
        }
        if (isset($overrides['paper_orientation'])) {
            $config['paper_orientation'] = $overrides['paper_orientation'];
        }

        foreach ($overrides as $key => $value) {
            if ($value !== null && $key !== 'paper_size' && $key !== 'paper_orientation') {
                if (is_array($value) && isset($config[$key]) && is_array($config[$key])) {
                    $config[$key] = array_replace($config[$key], $value);
                } else {
                    $config[$key] = $value;
                }
            }
        }

        if (! in_array($config['nota_style'] ?? '', self::NOTA_STYLES, true)) {
            $config['nota_style'] = 'kop_toko';
        }

        return $config;
    }

    /**
     * Bangun data siap-cetak untuk BKP, Nota/Honor, dan Foto Dokumentasi.
     *
     * @param  array<string, mixed>  $options
     * @return array{data: array<string, mixed>, temp_files: list<string>}
     */
    public function prepareRenderPayload(
        Transaction $transaction,
        ?string $docNumberOverride = null,
        array $options = [],
        bool $forBrowserPreview = false,
    ): array {
        $transaction->loadMissing(['institution.setting', 'penyedia.notaTemplate', 'items', 'attachments', 'documentAttachments.template']);
        $effective = $this->transactionService->effectiveData($transaction);
        $branchInfo = $this->resolveBranch($transaction);
        $config = $this->resolveConfiguration($transaction, $options);

        $docNumber = trim((string) ($docNumberOverride ?? $branchInfo['default_doc_number']));
        if ($docNumber === '') {
            $docNumber = (string) ($transaction->receipt_number ?? '-');
        }

        $dateObj = $transaction->transaction_date
            ? Carbon::parse($transaction->transaction_date)->locale('id')
            : now()->locale('id');

        $setting = $transaction->institution?->setting;
        $assetResolver = fn (?string $path): ?string => $forBrowserPreview
            ? $this->assetService->toDataUri($path)
            : $this->assetService->resolveLocalImagePath($path);

        $storeStampPath = $transaction->penyedia?->stempel;
        $assets = [
            'logo' => $assetResolver($setting?->logo_path),
            'letterhead' => $assetResolver($setting?->letterhead_path),
            'stamp' => $assetResolver($setting?->stamp_path),
            'principal_signature' => $assetResolver($setting?->signature_path),
            'treasurer_signature' => $assetResolver($setting?->treasurer_signature_path),
            'store_stamp' => $storeStampPath && str_contains($storeStampPath, '/') ? $assetResolver($storeStampPath) : null,
        ];

        $tempFiles = [];
        $photos = [];
        $orderedAttachments = $transaction->attachments->sortBy([
            ['sort_order', 'asc'],
            ['id', 'asc'],
        ])->values();

        foreach ($orderedAttachments as $idx => $attachment) {
            $resolvedPhoto = $this->preparePhotoSource($attachment, $forBrowserPreview, $tempFiles);
            if ($resolvedPhoto === null) {
                continue;
            }

            $photos[] = [
                'id' => $attachment->id,
                'order' => $idx + 1,
                'src' => $resolvedPhoto,
                'description' => $attachment->description,
                'original_filename' => $attachment->original_filename,
            ];
        }

        $customAttachments = $transaction->documentAttachments
            ->filter(fn (TransactionDocumentAttachment $att) => $att->template !== null)
            ->values();

        $variant = $this->normalizeVariant($options['variant'] ?? self::VARIANT_PAKET);
        $extraVariants = array_values(array_intersect(
            [self::VARIANT_BAST, self::VARIANT_SURAT_PESANAN, self::VARIANT_SURAT_PENAWARAN],
            is_array($options['included_variants'] ?? null) ? $options['included_variants'] : []
        ));
        if (($branchInfo['branch'] ?? self::BRANCH_NOTA) === self::BRANCH_HONOR) {
            $extraVariants = [];
        }

        $sections = match ($variant) {
            self::VARIANT_BKP => ['bkp'],
            self::VARIANT_NOTA => ['nota'],
            self::VARIANT_BAST => ['bast'],
            self::VARIANT_SURAT_PESANAN => ['surat_pesanan'],
            self::VARIANT_SURAT_PENAWARAN => ['surat_penawaran'],
            default => array_values(array_filter(array_merge(
                ['bkp', 'nota'],
                $extraVariants,
                [
                    $photos !== [] ? 'photos' : null,
                    $customAttachments->isNotEmpty() ? 'custom' : null,
                ]
            ))),
        };

        return [
            'data' => [
                'transaction' => $transaction,
                'institution' => $transaction->institution,
                'setting' => $setting,
                'effective' => $effective,
                'branch' => $branchInfo,
                'config' => $config,
                'assets' => $assets,
                'photos' => $photos,
                'customAttachments' => $customAttachments,
                'sections' => $sections,
                'included_complementary' => $extraVariants,
                'variant' => $variant,
                'isBrowserPreview' => $forBrowserPreview,
                'docNumber' => $docNumber,
                'terbilang' => ucfirst(Format::terbilang($effective['bkp']['amount'])),
                'bulanPembayaran' => $dateObj->translatedFormat('F Y'),
                'tanggalDokumen' => $dateObj->translatedFormat('d F Y'),
            ],
            'temp_files' => $tempFiles,
        ];
    }

    /**
     * Kompatibilitas API lama: kembalikan view data standar.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function buildViewData(Transaction $transaction, ?string $docNumberOverride = null, array $options = []): array
    {
        return $this->prepareRenderPayload($transaction, $docNumberOverride, $options, true)['data'];
    }

    /**
     * Hasilkan pratinjau HTML lengkap sebelum proses generate PDF.
     *
     * @param  array<string, mixed>  $options
     */
    public function renderPreviewHtml(Transaction $transaction, ?string $docNumberOverride = null, array $options = []): string
    {
        $payload = $this->prepareRenderPayload($transaction, $docNumberOverride, $options, true);

        return view('documents.package', $payload['data'])->render();
    }

    /**
     * Render biner PDF menggunakan mPDF dengan dukungan margin, font, kertas A4/F4, orientasi halaman foto, dan resize foto efisien.
     *
     * @param  array<string, mixed>  $options
     * @return array{binary: string, page_count: int, photo_count: int, config: array<string, mixed>, branch: array<string, mixed>, doc_number: string}
     */
    public function renderPdfResult(Transaction $transaction, ?string $docNumberOverride = null, array $options = []): array
    {
        $payload = $this->prepareRenderPayload($transaction, $docNumberOverride, $options, false);
        $data = $payload['data'];
        $tempFiles = $payload['temp_files'];

        try {
            $config = $data['config'];
            $orientation = ($config['paper_orientation'] ?? 'portrait') === 'landscape' ? 'L' : 'P';
            $photoOrientation = ($config['photo_orientation'] ?? $config['paper_orientation'] ?? 'portrait') === 'landscape' ? 'L' : 'P';

            $mpdf = $this->createMpdf($config);

            $stylesHtml = view('documents.partials.styles', $data)->render();
            $mpdf->WriteHTML($stylesHtml);

            $sections = $data['sections'];
            $wrotePage = false;

            if (in_array('bkp', $sections, true)) {
                $mpdf->WriteHTML(view('documents.partials.bkp', $data)->render());
                $wrotePage = true;
            }

            if (in_array('nota', $sections, true)) {
                if ($wrotePage) {
                    $mpdf->AddPage($orientation);
                }
                $notaView = ($data['branch']['branch'] ?? self::BRANCH_NOTA) === self::BRANCH_HONOR
                    ? 'documents.partials.honor'
                    : 'documents.partials.nota';
                $mpdf->WriteHTML(view($notaView, $data)->render());
                $wrotePage = true;
            }

            if (in_array('bast', $sections, true)) {
                if ($wrotePage) {
                    $mpdf->AddPage($orientation);
                }
                $mpdf->WriteHTML(view('documents.partials.bast', $data)->render());
                $wrotePage = true;
            }

            if (in_array('surat_pesanan', $sections, true)) {
                if ($wrotePage) {
                    $mpdf->AddPage($orientation);
                }
                $mpdf->WriteHTML(view('documents.partials.surat-pesanan', $data)->render());
                $wrotePage = true;
            }

            if (in_array('surat_penawaran', $sections, true)) {
                if ($wrotePage) {
                    $mpdf->AddPage($orientation);
                }
                $mpdf->WriteHTML(view('documents.partials.surat-penawaran', $data)->render());
                $wrotePage = true;
            }

            if (in_array('photos', $sections, true) && $data['photos'] !== []) {
                if ($wrotePage) {
                    $mpdf->AddPageByArray(['orientation' => $photoOrientation]);
                }
                $mpdf->WriteHTML(view('documents.partials.photos', $data)->render());
                $wrotePage = true;
            }

            // FR-12: Sertakan halaman PDF lampiran dokumen kustom (BAST dll.) saat paket lengkap digenerate
            if (in_array('custom', $sections, true) && $data['customAttachments']->isNotEmpty()) {
                foreach ($data['customAttachments'] as $customAttachment) {
                    $customPath = $this->assetService->resolveLocalImagePath($customAttachment->file_path);
                    if ($customPath !== null) {
                        $this->appendPdfFileToMpdf($mpdf, $customPath);
                    }
                }
            }

            $pageCount = $mpdf->page;
            $pdfBinary = $mpdf->Output('', 'S');
            unset($mpdf);
            gc_collect_cycles();

            return [
                'binary' => $pdfBinary,
                'page_count' => $pageCount,
                'photo_count' => count($data['photos']),
                'attachment_count' => $data['customAttachments']->count(),
                'sections' => $data['sections'],
                'included_complementary' => $data['included_complementary'],
                'config' => $config,
                'branch' => $data['branch'],
                'doc_number' => $data['docNumber'],
            ];
        } finally {
            foreach ($tempFiles as $tmp) {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }
    }

    /**
     * Generate paket PDF resmi, simpan ke storage lokal, dan catat riwayat pada document_generations.
     *
     * @param  array<string, mixed>  $options
     */
    public function generatePdf(Transaction $transaction, ?string $docNumberOverride = null, array $options = []): DocumentGeneration
    {
        $trimmedOverride = $docNumberOverride !== null ? trim($docNumberOverride) : null;

        if ($trimmedOverride !== null && $trimmedOverride !== '') {
            $manual = $transaction->manual_data ?? [];
            $manual['nota']['no_nota'] = $trimmedOverride;
            $transaction->updateQuietly([
                'no_nota' => $trimmedOverride,
                'manual_data' => $manual,
            ]);
            $transaction->refresh();
        }

        $variant = $this->normalizeVariant($options['variant'] ?? self::VARIANT_PAKET);
        $options['variant'] = $variant;

        $rendered = $this->renderPdfResult($transaction, $trimmedOverride, $options);
        $branchInfo = $rendered['branch'];

        $relativePath = sprintf(
            'documents/%d/%d/%s-%s-%s.pdf',
            $transaction->institution_id,
            $transaction->id,
            $branchInfo['branch'],
            $variant,
            Str::uuid()->toString()
        );

        Storage::disk('local')->put($relativePath, $rendered['binary']);

        return DB::transaction(function () use ($transaction, $branchInfo, $variant, $rendered, $relativePath): DocumentGeneration {
            $generation = $transaction->documentGenerations()->create([
                'document_type' => $branchInfo['branch'],
                'package_variant' => $variant,
                'doc_number' => $rendered['doc_number'],
                'nota_style' => $rendered['config']['nota_style'] ?? 'kop_toko',
                'file_path' => $relativePath,
                'metadata' => [
                    'paper_size' => $rendered['config']['paper_size'] ?? 'A4',
                    'paper_orientation' => $rendered['config']['paper_orientation'] ?? 'portrait',
                    'font_family' => $rendered['config']['font_family'] ?? 'dejavusans',
                    'page_count' => $rendered['page_count'],
                    'photo_count' => $rendered['photo_count'],
                    'attachment_count' => $rendered['attachment_count'] ?? 0,
                    'included_sections' => $rendered['sections'] ?? ['bkp', 'nota'],
                    'included_complementary' => $rendered['included_complementary'] ?? [],
                    'nota_template_id' => $rendered['config']['nota_template_id'] ?? null,
                    'file_size' => strlen($rendered['binary']),
                ],
                'generated_at' => now(),
                'created_at' => now(),
            ]);

            $this->statusService->sync($transaction->fresh());

            return $generation;
        });
    }

    /**
     * Daftar varian dokumen utama & pelengkap yang benar-benar sudah digenerate untuk transaksi ini.
     *
     * @return list<string>
     */
    public function getAvailableGeneratedVariants(Transaction $transaction): array
    {
        $transaction->loadMissing('documentGenerations');

        if ($transaction->documentGenerations->isEmpty()) {
            return [];
        }

        $variants = [];
        foreach ($transaction->documentGenerations as $gen) {
            $pkgVariant = $gen->package_variant ?: self::VARIANT_PAKET;
            $meta = is_array($gen->metadata) ? $gen->metadata : [];

            if ($pkgVariant === self::VARIANT_PAKET) {
                $variants[self::VARIANT_BKP] = true;
                $variants[self::VARIANT_NOTA] = true;

                $extras = is_array($meta['included_complementary'] ?? null)
                    ? $meta['included_complementary']
                    : [];
                foreach ($extras as $extra) {
                    if (in_array($extra, [self::VARIANT_BAST, self::VARIANT_SURAT_PESANAN, self::VARIANT_SURAT_PENAWARAN], true)) {
                        $variants[$extra] = true;
                    }
                }

                $variants[self::VARIANT_PAKET] = true;
            } elseif (in_array($pkgVariant, [
                self::VARIANT_BKP,
                self::VARIANT_NOTA,
                self::VARIANT_BAST,
                self::VARIANT_SURAT_PESANAN,
                self::VARIANT_SURAT_PENAWARAN,
            ], true)) {
                $variants[$pkgVariant] = true;
            }
        }

        $order = [
            self::VARIANT_BKP,
            self::VARIANT_NOTA,
            self::VARIANT_BAST,
            self::VARIANT_SURAT_PESANAN,
            self::VARIANT_SURAT_PENAWARAN,
            self::VARIANT_PAKET,
        ];

        return array_values(array_filter($order, static fn (string $key): bool => isset($variants[$key])));
    }

    /**
     * Buat arsip ZIP berisi Paket PDF dan seluruh foto dokumentasi asli (berurutan).
     */
    public function createPackageZip(Transaction $transaction, ?DocumentGeneration $generation = null): string
    {
        $transaction->loadMissing(['institution.setting', 'penyedia.notaTemplate', 'items', 'attachments', 'documentAttachments.template']);

        $docNumber = $generation?->doc_number ?: ($transaction->no_nota ?: $transaction->receipt_number);
        $pdfOptions = ['variant' => self::VARIANT_PAKET];
        if ($generation?->nota_style) {
            $pdfOptions['nota_style'] = $generation->nota_style;
        }

        // Gunakan PDF paket tersimpan jika sudah berupa paket, atau render ulang paket lengkap
        $pdfBinary = null;
        if ($generation !== null && $generation->package_variant === self::VARIANT_PAKET) {
            $existingPath = $this->assetService->resolveLocalImagePath($generation->file_path);
            if ($existingPath !== null) {
                $pdfBinary = file_get_contents($existingPath) ?: null;
            }
        }

        if ($pdfBinary === null) {
            $pdfBinary = $this->renderPdfResult($transaction, $docNumber, $pdfOptions)['binary'];
        }

        $zipPath = storage_path('framework/cache/zip-'.Str::uuid()->toString().'.zip');
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip ZIP dokumen.');
        }

        try {
            $pdfFilename = $this->buildDownloadFilename($transaction, self::VARIANT_PAKET, 'pdf');
            $zip->addFromString($pdfFilename, $pdfBinary);

            $attachments = $transaction->attachments->sortBy([
                ['sort_order', 'asc'],
                ['id', 'asc'],
            ])->values();

            foreach ($attachments as $idx => $attachment) {
                $photoRealPath = $this->assetService->resolveLocalImagePath($attachment->file_path);
                if ($photoRealPath === null) {
                    continue;
                }

                $ext = pathinfo($attachment->original_filename ?: $photoRealPath, PATHINFO_EXTENSION) ?: 'jpg';
                $base = Str::slug(pathinfo($attachment->original_filename ?: 'foto', PATHINFO_FILENAME)) ?: 'foto';
                $entryName = sprintf('foto-dokumentasi/%02d-%s.%s', $idx + 1, $base, $ext);
                $zip->addFile($photoRealPath, $entryName);
            }
        } finally {
            $zip->close();
        }

        return $zipPath;
    }

    /**
     * Susun nama file download menggunakan nomor bukti dan identitas lembaga.
     */
    public function buildDownloadFilename(Transaction $transaction, string $variant = self::VARIANT_PAKET, string $extension = 'pdf'): string
    {
        $transaction->loadMissing('institution');
        $receipt = Str::slug((string) ($transaction->receipt_number ?: 'TX-'.$transaction->id), '-') ?: 'TX-'.$transaction->id;
        $institutionName = Str::slug((string) ($transaction->institution?->name ?: 'Lembaga'), '-') ?: 'Lembaga';

        $prefix = match ($variant) {
            self::VARIANT_BKP => 'BKP',
            self::VARIANT_NOTA => $transaction->penyedia?->isPerorangan() ? 'Tanda-Terima-Honor' : 'Nota',
            self::VARIANT_BAST => 'BAST',
            self::VARIANT_SURAT_PESANAN => 'Surat-Pesanan',
            self::VARIANT_SURAT_PENAWARAN => 'Surat-Penawaran',
            'zip' => 'Paket-Dokumen',
            default => $transaction->penyedia?->isPerorangan() ? 'BKP-Honor' : 'BKP-Nota',
        };

        return strtoupper($prefix).'-'.strtoupper($receipt).'-'.$institutionName.'.'.$extension;
    }

    /**
     * Buat payload contoh jika lembaga belum memiliki transaksi saat mempratinjau pengaturan.
     */
    public function buildSampleTransactionForPreview(Institution $institution): Transaction
    {
        $existing = Transaction::query()
            ->where('institution_id', $institution->id)
            ->with(['institution.setting', 'penyedia', 'items', 'attachments'])
            ->latest('id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $sample = new Transaction([
            'institution_id' => $institution->id,
            'receipt_number' => 'BPU01',
            'no_nota' => 'BPU01',
            'transaction_date' => now(),
            'description' => 'Pembelian Alat Tulis Kantor (Contoh Pratinjau)',
            'amount' => 250000,
            'manual_data' => [
                'bkp' => [
                    'kode_rekening' => '5.1.02.01.01.0024',
                    'nama_rekening' => 'Belanja Alat/Bahan untuk Kegiatan Kantor-Alat Tulis Kantor',
                    'sumber_dana' => 'BOS Reguler',
                ],
                'nota' => [
                    'no_nota' => 'BPU01',
                    'tanggal_nota' => now()->format('Y-m-d'),
                    'nama_toko' => 'Toko ATK Nusantara',
                    'alamat_toko' => 'Jl. Pendidikan No. 12',
                    'no_telp' => '081234567890',
                    'total' => 250000,
                ],
            ],
        ]);
        $sample->setRelation('institution', $institution->loadMissing('setting'));

        $toko = new Penyedia([
            'institution_id' => $institution->id,
            'tipe' => Penyedia::TIPE_TOKO,
            'nama' => 'Toko ATK Nusantara',
            'owner' => 'H. Ahmad',
            'hp' => '081234567890',
            'address' => 'Jl. Pendidikan No. 12',
            'npwp' => '01.234.567.8-901.000',
        ]);
        $sample->setRelation('penyedia', $toko);
        $sample->setRelation('items', collect());
        $sample->setRelation('attachments', collect());
        $sample->setRelation('documentAttachments', collect());

        return $sample;
    }

    /**
     * FR-10: Pratinjau HTML template dokumen (BKP, Nota, Honor, atau Kustom) di Template Manager.
     */
    public function renderTemplatePreviewHtml(DocumentTemplate $template, Institution $institution): string
    {
        $sampleTx = $this->buildSampleTransactionForPreview($institution);
        $tplConfig = is_array($template->configuration) ? $template->configuration : [];

        if ($template->document_type === DocumentTemplate::TYPE_CUSTOM) {
            $payload = $this->prepareRenderPayload($sampleTx, null, $tplConfig, true);
            $data = $payload['data'];
            $fieldData = [];
            foreach (($template->field_schema ?? []) as $field) {
                $key = $field['key'] ?? '';
                if ($key === '') {
                    continue;
                }
                $fieldData[$key] = match ($field['type'] ?? 'text') {
                    'date' => now()->format('Y-m-d'),
                    'number' => '1',
                    default => 'Contoh '.$field['label'],
                };
            }

            return view('documents.custom', [
                ...$data,
                'template' => $template,
                'tplConfig' => $tplConfig,
                'fieldData' => $fieldData,
            ])->render();
        }

        $variant = match ($template->document_type) {
            DocumentTemplate::TYPE_BKP, DocumentTemplate::TYPE_BKP_HONOR => self::VARIANT_BKP,
            DocumentTemplate::TYPE_NOTA, DocumentTemplate::TYPE_HONOR => self::VARIANT_NOTA,
            DocumentTemplate::TYPE_BAST => self::VARIANT_BAST,
            DocumentTemplate::TYPE_SURAT_PESANAN => self::VARIANT_SURAT_PESANAN,
            DocumentTemplate::TYPE_SURAT_PENAWARAN => self::VARIANT_SURAT_PENAWARAN,
            default => self::VARIANT_PAKET,
        };

        if (in_array($template->document_type, [DocumentTemplate::TYPE_HONOR, DocumentTemplate::TYPE_BKP_HONOR], true)) {
            $guru = new Penyedia([
                'institution_id' => $institution->id,
                'tipe' => Penyedia::TIPE_PERORANGAN,
                'nama' => 'Guru Contoh (Honor)',
                'deskripsi' => 'Guru Kelas',
                'nip_nuptk' => '198501012010012001',
            ]);
            $sampleTx->setRelation('penyedia', $guru);
        }

        return $this->renderPreviewHtml($sampleTx, null, array_merge($tplConfig, ['variant' => $variant]));
    }

    /**
     * FR-12: Generate PDF lampiran kustom untuk suatu transaksi dari DocumentTemplate tipe custom.
     *
     * @param  array<string, mixed>  $fieldData
     */
    public function generateCustomAttachmentPdf(
        Transaction $transaction,
        DocumentTemplate $template,
        array $fieldData,
        ?string $title = null,
    ): TransactionDocumentAttachment {
        $payload = $this->prepareRenderPayload($transaction, null, [], false);
        $data = $payload['data'];
        $tplConfig = is_array($template->configuration) ? $template->configuration : [];

        try {
            $binary = null;
            if ($template->isDocx()) {
                $docxService = app(DocxTemplateService::class);
                $filledDocx = $docxService->fillDocxTemplate($template, $transaction, $fieldData);
                $convertedPdf = $docxService->convertDocxToPdfIfAvailable($filledDocx);
                if ($convertedPdf !== null && is_file($convertedPdf)) {
                    $binary = file_get_contents($convertedPdf) ?: null;
                    @unlink($convertedPdf);
                }
                if (is_file($filledDocx)) {
                    @unlink($filledDocx);
                }
            }

            if ($binary === null) {
                $config = array_replace_recursive($data['config'], $tplConfig);
                $mpdf = $this->createMpdf($config);

                $html = view('documents.custom', [
                    ...$data,
                    'config' => $config,
                    'template' => $template,
                    'tplConfig' => $tplConfig,
                    'fieldData' => $fieldData,
                ])->render();

                $mpdf->WriteHTML($html);
                $binary = $mpdf->Output('', 'S');
                unset($mpdf);
                gc_collect_cycles();
            }

            $relativePath = sprintf(
                'documents/%d/%d/attachments/%s-%s.pdf',
                $transaction->institution_id,
                $transaction->id,
                Str::slug($template->template_name ?: 'lampiran'),
                Str::uuid()->toString()
            );

            Storage::disk('local')->put($relativePath, $binary);

            return $transaction->documentAttachments()->create([
                'template_id' => $template->id,
                'title' => $title ?: $template->template_name,
                'field_data' => $fieldData,
                'file_path' => $relativePath,
            ]);
        } finally {
            foreach ($payload['temp_files'] as $tmp) {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }
    }

    /**
     * Impor seluruh halaman file PDF eksternal (lampiran kustom / batch) ke instance mPDF yang aktif.
     */
    public function appendPdfFileToMpdf(Mpdf $mpdf, string $pdfRealPath): void
    {
        if (! is_file($pdfRealPath)) {
            return;
        }

        $pageCount = $mpdf->SetSourceFile($pdfRealPath);
        for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
            $templateId = $mpdf->ImportPage($pageNo);
            $size = $mpdf->GetTemplateSize($templateId);
            $pageOrientation = ($size['width'] ?? 210) > ($size['height'] ?? 297) ? 'L' : 'P';
            $mpdf->AddPageByArray([
                'orientation' => $pageOrientation,
                'sheet-size' => [$size['width'], $size['height']],
            ]);
            $mpdf->UseTemplate($templateId);
        }
    }

    /**
     * Hapus dokumen lampiran kustom beserta file PDF fisiknya.
     */
    public function deleteCustomAttachment(Transaction $transaction, TransactionDocumentAttachment $attachment): void
    {
        if ($attachment->transaction_id !== $transaction->id) {
            throw new RuntimeException('Lampiran tidak dimiliki oleh transaksi ini.');
        }

        $this->assetService->deleteLocalFile($attachment->file_path);
        $attachment->delete();
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function createMpdf(array $config): Mpdf
    {
        $paperSize = strtoupper((string) ($config['paper_size'] ?? 'A4'));
        $orientation = ($config['paper_orientation'] ?? 'portrait') === 'landscape' ? 'L' : 'P';
        $format = $paperSize === 'F4' ? [215, 330] : $paperSize;
        $margins = $config['margins'] ?? [];

        return new Mpdf([
            'mode' => 'utf-8',
            'format' => $format,
            'orientation' => $orientation,
            'tempDir' => storage_path('framework/cache'),
            'margin_top' => max(5, (int) ($margins['top'] ?? 15)),
            'margin_right' => max(5, (int) ($margins['right'] ?? 15)),
            'margin_bottom' => max(5, (int) ($margins['bottom'] ?? 15)),
            'margin_left' => max(5, (int) ($margins['left'] ?? 15)),
            'default_font' => $config['font_family'] ?? 'dejavusans',
        ]);
    }

    private function normalizeVariant(string $variant): string
    {
        return in_array($variant, [
            self::VARIANT_PAKET,
            self::VARIANT_BKP,
            self::VARIANT_NOTA,
            self::VARIANT_BAST,
            self::VARIANT_SURAT_PESANAN,
            self::VARIANT_SURAT_PENAWARAN,
        ], true)
            ? $variant
            : self::VARIANT_PAKET;
    }

    /**
     * @param  list<string>  $tempFiles
     */
    private function preparePhotoSource(TransactionAttachment $attachment, bool $forBrowserPreview, array &$tempFiles): ?string
    {
        $real = $this->assetService->resolveLocalImagePath($attachment->file_path);
        if ($real === null) {
            return null;
        }

        if ($forBrowserPreview) {
            return $this->assetService->toDataUri($attachment->file_path);
        }

        // Optimasi ukuran gambar untuk PDF agar ukuran PDF tetap efisien
        $manager = new ImageManager(new GdDriver);
        $image = $manager->decodePath($real);
        $width = $image->width();
        $height = $image->height();

        if ($width > 1200 || $height > 1200 || filesize($real) > 450_000) {
            $image->scaleDown(width: 1200, height: 1200);
            $tmpPath = storage_path('framework/cache/pdf-img-'.Str::uuid()->toString().'.jpg');
            file_put_contents($tmpPath, (string) $image->encode(new JpegEncoder(quality: 80, strip: true)));
            $tempFiles[] = $tmpPath;

            return $tmpPath;
        }

        return $real;
    }
}
