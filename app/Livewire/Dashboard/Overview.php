<?php

namespace App\Livewire\Dashboard;

use App\Models\DocumentGeneration;
use App\Models\ImportBatch;
use App\Models\Institution;
use App\Models\Penyedia;
use App\Models\Transaction;
use App\Models\TransactionAudit;
use App\Services\InstitutionContext;
use App\Services\TransactionStatusService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Dashboard')]
class Overview extends Component
{
    public ?int $selectedInstitutionId = null;

    public string $filterYear = '';

    public string $filterMonth = '';

    public function mount(InstitutionContext $context): void
    {
        $this->selectedInstitutionId = $context->id();
    }

    #[On('institution-switched')]
    #[On('institutions-updated')]
    public function syncInstitution(InstitutionContext $context): void
    {
        $this->selectedInstitutionId = $context->id();
    }

    public function updatedSelectedInstitutionId(InstitutionContext $context): void
    {
        $restrictedId = $context->restrictedInstitutionId();
        if ($restrictedId !== null) {
            $this->selectedInstitutionId = $restrictedId;

            return;
        }

        if ($this->selectedInstitutionId === null) {
            $context->clear();
            $this->filterYear = '';
            $this->filterMonth = '';
            $this->dispatch('institution-switched', institutionId: null);

            return;
        }

        $institution = Institution::query()->find($this->selectedInstitutionId);

        if ($institution !== null) {
            $context->setActive($institution);
            $this->filterYear = '';
            $this->filterMonth = '';
            $this->dispatch('institution-switched', institutionId: $institution->id);
        }
    }

    public function resetFilters(): void
    {
        $this->filterYear = '';
        $this->filterMonth = '';
    }

    private function applyTransactionFilters(Builder $query, ?int $institutionId): Builder
    {
        return $query
            ->where('institution_id', $institutionId)
            ->when($this->filterYear !== '', fn (Builder $q) => $q->where('academic_year', (int) $this->filterYear))
            ->when($this->filterMonth !== '', fn (Builder $q) => $q->whereMonth('transaction_date', (int) $this->filterMonth));
    }

    public function render(InstitutionContext $context): View
    {
        $active = $context->active();
        $restrictedId = $context->restrictedInstitutionId();
        $institutions = Institution::query()
            ->when($restrictedId !== null, fn (Builder $q) => $q->where('id', $restrictedId))
            ->orderBy('name')
            ->get(['id', 'name', 'npsn']);

        if ($active !== null && $this->selectedInstitutionId !== $active->id) {
            $this->selectedInstitutionId = $active->id;
        }

        $totalLembaga = $institutions->count();
        $monthNames = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        $availableYears = collect();
        $totalTransaksi = 0;
        $totalNominalTransaksi = 0.0;
        $totalMemilikiNota = 0;
        $totalBelumLengkap = 0;
        $totalDokumen = 0;
        $totalToko = 0;
        $totalPerorangan = 0;
        $totalPenyedia = 0;
        $totalKonflik = 0;
        $totalHilang = 0;

        $monthlyTxCounts = array_fill(0, 12, 0);
        $monthlySpendTotals = array_fill(0, 12, 0.0);
        $statusDistribution = [
            'labels' => ['Sudah Digenerate', 'Siap Generate', 'Belum Lengkap'],
            'series' => [0, 0, 0],
        ];
        $topStores = [
            'labels' => [],
            'series' => [],
            'counts' => [],
        ];

        $recentTransactions = collect();
        $recentActivities = collect();

        if ($active !== null) {
            $availableYears = Transaction::query()
                ->where('institution_id', $active->id)
                ->whereNotNull('academic_year')
                ->distinct()
                ->orderByDesc('academic_year')
                ->pluck('academic_year');

            $baseQuery = $this->applyTransactionFilters(Transaction::query(), $active->id);

            /** @var Collection<int, Transaction> $scopedTransactions */
            $scopedTransactions = (clone $baseQuery)
                ->with('penyedia:id,nama,tipe')
                ->get([
                    'id',
                    'institution_id',
                    'penyedia_id',
                    'source_note_id',
                    'transaction_date',
                    'receipt_number',
                    'no_nota',
                    'description',
                    'amount',
                    'status',
                    'sync_status',
                    'manual_data',
                    'academic_year',
                ]);

            $totalTransaksi = $scopedTransactions->count();
            $totalNominalTransaksi = (float) $scopedTransactions->sum('amount');

            $totalMemilikiNota = $scopedTransactions->filter(function (Transaction $tx): bool {
                $manual = $tx->manual_data ?? [];
                $manualStore = trim((string) ($manual['nota']['nama_toko'] ?? $manual['penyedia']['nama'] ?? ''));

                return $tx->source_note_id !== null
                    || $tx->penyedia_id !== null
                    || $manualStore !== '';
            })->count();

            $generatedCount = 0;
            $readyCount = 0;
            $incompleteCount = 0;

            foreach ($scopedTransactions as $tx) {
                if ($tx->status === TransactionStatusService::STATUS_GENERATED) {
                    $generatedCount++;
                } elseif ($tx->status === TransactionStatusService::STATUS_READY) {
                    $readyCount++;
                } else {
                    $incompleteCount++;
                }

                if ($tx->sync_status === 'conflict') {
                    $totalKonflik++;
                } elseif ($tx->sync_status === 'missing_in_source') {
                    $totalHilang++;
                }

                if ($tx->transaction_date !== null) {
                    $monthIndex = (int) $tx->transaction_date->month - 1;
                    if ($monthIndex >= 0 && $monthIndex < 12) {
                        $monthlyTxCounts[$monthIndex]++;
                        $monthlySpendTotals[$monthIndex] = round($monthlySpendTotals[$monthIndex] + (float) $tx->amount, 2);
                    }
                }
            }

            $totalBelumLengkap = $incompleteCount;
            $statusDistribution['series'] = [$generatedCount, $readyCount, $incompleteCount];

            $totalDokumen = DocumentGeneration::query()
                ->whereHas('transaction', fn (Builder $q) => $this->applyTransactionFilters($q, $active->id))
                ->count();

            $totalToko = Penyedia::query()
                ->where('institution_id', $active->id)
                ->where('tipe', Penyedia::TIPE_TOKO)
                ->count();

            $totalPerorangan = Penyedia::query()
                ->where('institution_id', $active->id)
                ->where('tipe', Penyedia::TIPE_PERORANGAN)
                ->count();

            $totalPenyedia = $totalToko + $totalPerorangan;

            $storeBuckets = [];
            foreach ($scopedTransactions as $tx) {
                if ($tx->penyedia === null || $tx->penyedia->tipe !== Penyedia::TIPE_TOKO) {
                    continue;
                }

                $sid = $tx->penyedia->id;
                if (! isset($storeBuckets[$sid])) {
                    $storeBuckets[$sid] = [
                        'name' => $tx->penyedia->nama,
                        'amount' => 0.0,
                        'count' => 0,
                    ];
                }
                $storeBuckets[$sid]['amount'] += (float) $tx->amount;
                $storeBuckets[$sid]['count']++;
            }

            uasort($storeBuckets, fn (array $a, array $b): int => $b['amount'] <=> $a['amount']);
            $top10 = array_slice(array_values($storeBuckets), 0, 10);

            foreach ($top10 as $row) {
                $topStores['labels'][] = $row['name'];
                $topStores['series'][] = round($row['amount'], 2);
                $topStores['counts'][] = $row['count'];
            }

            $recentTransactions = (clone $baseQuery)
                ->with('penyedia:id,nama,tipe')
                ->latest('transaction_date')
                ->latest('id')
                ->limit(6)
                ->get();

            $batches = ImportBatch::query()
                ->where('institution_id', $active->id)
                ->latest('imported_at')
                ->limit(4)
                ->get()
                ->map(fn (ImportBatch $batch): array => [
                    'type' => 'import',
                    'title' => 'Sinkronisasi / Impor '.$batch->original_filename,
                    'subtitle' => sprintf(
                        '%d baru, %d diperbarui, %d konflik',
                        $batch->imported_records,
                        $batch->updated_records,
                        $batch->conflict_records
                    ),
                    'timestamp' => $batch->imported_at ?? $batch->created_at,
                    'tone' => $batch->conflict_records > 0 ? 'amber' : 'emerald',
                ]);

            $audits = TransactionAudit::query()
                ->with('transaction:id,institution_id,receipt_number,description')
                ->whereHas('transaction', fn (Builder $q) => $q->where('institution_id', $active->id))
                ->latest('id')
                ->limit(5)
                ->get()
                ->map(fn (TransactionAudit $audit): array => [
                    'type' => 'audit',
                    'title' => ($audit->transaction?->receipt_number ?: 'Transaksi').' — '.match ($audit->action) {
                        'created' => 'Ditambahkan',
                        'manual_edit', 'updated' => 'Edit manual',
                        'sync_updated' => 'Diperbarui dari ARKAS',
                        'sync_conflict' => 'Konflik terdeteksi',
                        'sync_conflict_keep_manual' => 'Konflik: pertahankan manual',
                        'sync_conflict_use_arkas' => 'Konflik: pakai ARKAS',
                        'document_generated' => 'Dokumen digenerate',
                        default => ucfirst(str_replace('_', ' ', (string) $audit->action)),
                    },
                    'subtitle' => $audit->transaction?->description ?? '-',
                    'timestamp' => $audit->created_at,
                    'tone' => $audit->action === 'sync_conflict' ? 'amber' : 'indigo',
                ]);

            $recentActivities = $batches->concat($audits)
                ->sortByDesc(fn (array $item) => $item['timestamp']?->timestamp ?? 0)
                ->take(7)
                ->values();
        }

        $chartRenderKey = md5(json_encode([
            $active?->id,
            $this->filterYear,
            $this->filterMonth,
            $monthlyTxCounts,
            $monthlySpendTotals,
            $statusDistribution,
            $topStores,
        ]) ?: '');

        return view('livewire.dashboard.overview', [
            'activeInstitution' => $active,
            'institutions' => $institutions,
            'isInstitutionLocked' => $restrictedId !== null,
            'availableYears' => $availableYears,
            'monthNames' => $monthNames,
            'totalTransaksi' => $totalTransaksi,
            'totalNominalTransaksi' => $totalNominalTransaksi,
            'totalMemilikiNota' => $totalMemilikiNota,
            'totalBelumLengkap' => $totalBelumLengkap,
            'totalDokumen' => $totalDokumen,
            'totalToko' => $totalToko,
            'totalPerorangan' => $totalPerorangan,
            'totalPenyedia' => $totalPenyedia,
            'totalLembaga' => $totalLembaga,
            'totalKonflik' => $totalKonflik,
            'totalHilang' => $totalHilang,
            'monthlyLabels' => array_values($monthNames),
            'monthlyTxCounts' => $monthlyTxCounts,
            'monthlySpendTotals' => $monthlySpendTotals,
            'statusDistribution' => $statusDistribution,
            'topStores' => $topStores,
            'chartRenderKey' => $chartRenderKey,
            'recentTransactions' => $recentTransactions,
            'recentActivities' => $recentActivities,
        ])->layoutData([
            'title' => 'Dashboard',
            'subtitle' => $active
                ? "Ringkasan belanja BKP, kelengkapan nota, dokumen, dan sinkronisasi ARKAS untuk {$active->name}."
                : 'Ringkasan manajemen BKP & Nota lembaga pendidikan.',
            'breadcrumbs' => [
                ['label' => 'Dashboard'],
            ],
        ]);
    }
}
