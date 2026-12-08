<?php

namespace App\Livewire\Public;

use App\Models\ArkasBudget;
use App\Models\Institution;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Services\Arkas\ArkasReportService;
use App\Services\TransactionDocumentService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class TransparencyPortal extends Component
{
    use WithPagination;

    public string $slug = '';

    #[Url(as: 'tab')]
    public string $activeTab = 'ringkasan';

    #[Url(as: 'tahun')]
    public string $filterYear = '';

    #[Url(as: 'bulan')]
    public string $filterMonth = '';

    public string $search = '';

    public ?int $detailTransactionId = null;

    public string $detailDocTab = 'bkp';

    public function mount(string $slug): void
    {
        $this->slug = $slug;
        $this->resolveInstitution();

        if (! in_array($this->activeTab, ['ringkasan', 'bku', 'bank', 'tunai', 'pajak'], true)) {
            $this->activeTab = 'ringkasan';
        }
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['ringkasan', 'bku', 'bank', 'tunai', 'pajak'], true)) {
            $this->activeTab = $tab;
        }
    }

    public function updatedFilterYear(): void
    {
        $this->resetPage();
    }

    public function updatedFilterMonth(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->filterYear = '';
        $this->filterMonth = '';
        $this->search = '';
        $this->resetPage();
    }

    public function openTransactionDetail(int $transactionId): void
    {
        $institution = $this->resolveInstitution();

        $tx = Transaction::query()
            ->where('institution_id', $institution->id)
            ->findOrFail($transactionId);

        $this->detailTransactionId = $tx->id;
        $this->detailDocTab = 'bkp';
    }

    public function closeTransactionDetail(): void
    {
        $this->detailTransactionId = null;
        $this->detailDocTab = 'bkp';
    }

    public function setDetailDocTab(string $docTab): void
    {
        $this->detailDocTab = $docTab;
    }

    private function resolveInstitution(): Institution
    {
        return Institution::query()
            ->with('setting')
            ->where('public_slug', $this->slug)
            ->where('is_public_enabled', true)
            ->firstOrFail();
    }

    private function applyTxFilters(Builder $query, int $institutionId): Builder
    {
        return $query
            ->where('institution_id', $institutionId)
            ->when($this->filterYear !== '', fn (Builder $q) => $q->where('academic_year', (int) $this->filterYear))
            ->when($this->filterMonth !== '', fn (Builder $q) => $q->whereMonth('transaction_date', (int) $this->filterMonth));
    }

    public function render(ArkasReportService $reportService, TransactionDocumentService $documentService): View
    {
        $institution = $this->resolveInstitution();

        $txYears = Transaction::query()
            ->where('institution_id', $institution->id)
            ->whereNotNull('academic_year')
            ->distinct()
            ->pluck('academic_year')
            ->map(fn ($y) => (int) $y)
            ->all();

        $budgetYears = ArkasBudget::query()
            ->where('institution_id', $institution->id)
            ->distinct()
            ->pluck('tahun_anggaran')
            ->map(fn ($y) => (int) $y)
            ->all();

        $availableYears = collect(array_merge($txYears, $budgetYears))
            ->unique()
            ->sortDesc()
            ->values();

        $monthLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $monthlyTxCounts = array_fill(0, 12, 0);
        $monthlySpendTotals = array_fill(0, 12, 0.0);

        $filteredTxForStats = $this->applyTxFilters(Transaction::query(), $institution->id)
            ->get(['id', 'transaction_date', 'amount']);

        $totalTransaksi = $filteredTxForStats->count();
        $totalNominalBelanja = (float) $filteredTxForStats->sum('amount');

        foreach ($filteredTxForStats as $txRow) {
            if ($txRow->transaction_date === null) {
                continue;
            }
            $mIdx = (int) $txRow->transaction_date->format('n') - 1;
            if ($mIdx >= 0 && $mIdx < 12) {
                $monthlyTxCounts[$mIdx]++;
                $monthlySpendTotals[$mIdx] += (float) $txRow->amount;
            }
        }

        // Sumber Dana & Pagu Anggaran (ambil revisi aktif terbaru per sumber dana + tahun)
        $targetBudgetYear = $this->filterYear !== ''
            ? (int) $this->filterYear
            : ($availableYears->first() ?? (int) now()->year);

        $rawBudgets = ArkasBudget::query()
            ->where('institution_id', $institution->id)
            ->when($this->filterYear !== '', fn (Builder $q) => $q->where('tahun_anggaran', (int) $this->filterYear))
            ->withCount('ledgerEntries')
            ->orderByDesc('tahun_anggaran')
            ->get();

        $budgets = $rawBudgets
            ->groupBy(fn (ArkasBudget $b): string => $b->tahun_anggaran.'|'.($b->id_ref_sumber_dana ?? '0'))
            ->map(function ($group): ArkasBudget {
                return $group->sort(function (ArkasBudget $a, ArkasBudget $b): int {
                    $aHas = ((int) ($a->ledger_entries_count ?? 0)) > 0 ? 1 : 0;
                    $bHas = ((int) ($b->ledger_entries_count ?? 0)) > 0 ? 1 : 0;
                    if ($aHas !== $bHas) {
                        return $bHas <=> $aHas;
                    }
                    if ($a->is_aktif !== $b->is_aktif) {
                        return ($b->is_aktif ? 1 : 0) <=> ($a->is_aktif ? 1 : 0);
                    }

                    return $b->is_revisi <=> $a->is_revisi;
                })->first();
            })
            ->values();

        $primaryBudget = $budgets->first();

        // Tab 2: Daftar Transaksi BKU ber-pagination lengkap (tanpa kolom status)
        $bkuTransactions = $this->applyTxFilters(
            Transaction::query()->with(['penyedia', 'attachments', 'documentAttachments']),
            $institution->id
        )
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $term = '%'.trim($this->search).'%';
                $query->where(function (Builder $sub) use ($term): void {
                    $sub->where('receipt_number', 'like', $term)
                        ->orWhere('description', 'like', $term)
                        ->orWhereHas('penyedia', fn (Builder $p) => $p->where('nama', 'like', $term));
                });
            })
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(15);

        // Detail Modal payload jika dipilih
        $detailTransaction = null;
        $detailDocOptions = [];
        $detailPreviewUrl = null;
        $detailDownloadUrl = null;

        if ($this->detailTransactionId !== null) {
            $detailTransaction = Transaction::query()
                ->with(['penyedia', 'items', 'attachments', 'documentAttachments.template', 'documentGenerations'])
                ->where('institution_id', $institution->id)
                ->find($this->detailTransactionId);

            if ($detailTransaction !== null) {
                $isHonor = $detailTransaction->penyedia?->tipe === Penyedia::TIPE_PERORANGAN;
                $generatedVariants = $documentService->getAvailableGeneratedVariants($detailTransaction);

                $variantMeta = [
                    TransactionDocumentService::VARIANT_BKP => [
                        'label' => $isHonor ? 'BKP Honor' : 'BKP (Bukti Kas Pengeluaran)',
                        'icon' => 'file-text',
                    ],
                    TransactionDocumentService::VARIANT_NOTA => [
                        'label' => $isHonor ? 'Daftar Penerimaan Honor' : 'Nota / Kwitansi',
                        'icon' => 'receipt',
                    ],
                    TransactionDocumentService::VARIANT_BAST => [
                        'label' => 'BAST',
                        'icon' => 'file-check',
                    ],
                    TransactionDocumentService::VARIANT_SURAT_PESANAN => [
                        'label' => 'Surat Pesanan',
                        'icon' => 'file-signature',
                    ],
                    TransactionDocumentService::VARIANT_SURAT_PENAWARAN => [
                        'label' => 'Surat Penawaran',
                        'icon' => 'file-spreadsheet',
                    ],
                    TransactionDocumentService::VARIANT_PAKET => [
                        'label' => 'Paket Lengkap PDF',
                        'icon' => 'files',
                    ],
                ];

                $detailDocOptions = [];
                foreach ($generatedVariants as $variantKey) {
                    if (isset($variantMeta[$variantKey])) {
                        $detailDocOptions[] = [
                            'key' => $variantKey,
                            'label' => $variantMeta[$variantKey]['label'],
                            'icon' => $variantMeta[$variantKey]['icon'],
                            'kind' => 'pdf',
                        ];
                    }
                }

                foreach ($detailTransaction->documentAttachments as $customAtt) {
                    $detailDocOptions[] = [
                        'key' => 'custom:'.$customAtt->id,
                        'label' => $customAtt->title ?: ($customAtt->template?->template_name ?? 'Dokumen Tambahan'),
                        'icon' => 'paperclip',
                        'kind' => 'custom',
                        'attachment_id' => $customAtt->id,
                    ];
                }

                if ($detailTransaction->attachments->isNotEmpty()) {
                    $detailDocOptions[] = [
                        'key' => 'foto',
                        'label' => 'Foto Dokumentasi ('.$detailTransaction->attachments->count().')',
                        'icon' => 'image',
                        'kind' => 'foto',
                    ];
                }

                $validKeys = array_column($detailDocOptions, 'key');
                if ($validKeys === []) {
                    $this->detailDocTab = '';
                } elseif (! in_array($this->detailDocTab, $validKeys, true)) {
                    $this->detailDocTab = $validKeys[0];
                }

                if (str_starts_with($this->detailDocTab, 'custom:')) {
                    $attId = (int) substr($this->detailDocTab, 7);
                    $customAtt = $detailTransaction->documentAttachments->firstWhere('id', $attId);
                    if ($customAtt !== null) {
                        $detailPreviewUrl = route('publikasi.transaction.custom-attachment', [
                            'slug' => $institution->public_slug,
                            'transaction' => $detailTransaction->id,
                            'attachment' => $customAtt->id,
                        ]);
                        $detailDownloadUrl = $detailPreviewUrl.'?download=1';
                    }
                } elseif ($this->detailDocTab !== '' && $this->detailDocTab !== 'foto') {
                    $detailPreviewUrl = route('publikasi.transaction.document', [
                        'slug' => $institution->public_slug,
                        'transaction' => $detailTransaction->id,
                        'variant' => $this->detailDocTab,
                    ]);
                    $detailDownloadUrl = $detailPreviewUrl.'?download=1';
                }
            }
        }

        // Tab 3, 4, 5: Buku Bank, Buku Tunai, Buku Pajak (tampilan web ringkas)
        $ledgerOptions = [
            'tahun_anggaran' => $targetBudgetYear,
            'period_type' => $this->filterMonth !== '' ? 'bulanan' : 'tahunan',
            'period_value' => $this->filterMonth !== '' ? (int) $this->filterMonth : 1,
        ];

        $bukuBankReport = $this->activeTab === 'bank'
            ? $reportService->buildReport($institution, 'bku-bank', $ledgerOptions)
            : null;
        $bukuTunaiReport = $this->activeTab === 'tunai'
            ? $reportService->buildReport($institution, 'bku-tunai', $ledgerOptions)
            : null;
        $bukuPajakReport = $this->activeTab === 'pajak'
            ? $reportService->buildReport($institution, 'bku-pajak', $ledgerOptions)
            : null;

        return view('livewire.public.transparency-portal', [
            'institution' => $institution,
            'primaryBudget' => $primaryBudget,
            'budgets' => $budgets,
            'availableYears' => $availableYears,
            'monthNames' => ArkasReportService::MONTH_NAMES,
            'monthlyLabels' => $monthLabels,
            'monthlyTxCounts' => $monthlyTxCounts,
            'monthlySpendTotals' => $monthlySpendTotals,
            'totalTransaksi' => $totalTransaksi,
            'totalNominalBelanja' => $totalNominalBelanja,
            'chartRenderKey' => md5(json_encode([$this->filterYear, $this->filterMonth, $totalTransaksi, $totalNominalBelanja]) ?: ''),
            'bkuTransactions' => $bkuTransactions,
            'detailTransaction' => $detailTransaction,
            'detailDocOptions' => $detailDocOptions,
            'detailPreviewUrl' => $detailPreviewUrl,
            'detailDownloadUrl' => $detailDownloadUrl,
            'targetBudgetYear' => $targetBudgetYear,
            'bukuBankReport' => $bukuBankReport,
            'bukuTunaiReport' => $bukuTunaiReport,
            'bukuPajakReport' => $bukuPajakReport,
        ])->layout('components.layouts.public', [
            'title' => $institution->name,
            'institution' => $institution,
        ]);
    }
}
