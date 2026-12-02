<?php

namespace App\Livewire\Dashboard;

use App\Models\DocumentGeneration;
use App\Models\Institution;
use App\Models\Transaction;
use App\Services\InstitutionContext;
use App\Support\Format;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Dashboard')]
class Overview extends Component
{
    public int $totalTransaksi = 0;

    public float $totalNominalTransaksi = 0;

    public int $totalLembaga = 0;

    public int $totalDokumen = 0;

    public ?string $activeInstitutionName = null;

    public function mount(InstitutionContext $context): void
    {
        $this->loadMetrics($context);
    }

    #[On('institution-switched')]
    #[On('institutions-updated')]
    public function loadMetrics(InstitutionContext $context): void
    {
        $activeInstitution = $context->active();

        $this->activeInstitutionName = $activeInstitution?->name;
        $this->totalLembaga = Institution::query()->count();

        if ($activeInstitution === null) {
            $this->totalTransaksi = 0;
            $this->totalNominalTransaksi = 0;
            $this->totalDokumen = 0;

            return;
        }

        $this->totalTransaksi = Transaction::query()
            ->forInstitution($activeInstitution)
            ->count();

        $this->totalNominalTransaksi = (float) Transaction::query()
            ->forInstitution($activeInstitution)
            ->sum('amount');

        $this->totalDokumen = DocumentGeneration::query()
            ->whereHas('transaction', fn ($q) => $q->forInstitution($activeInstitution))
            ->count();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getStatCardsProperty(): array
    {
        $scopeNote = $this->activeInstitutionName
            ? 'Lembaga aktif: '.$this->activeInstitutionName
            : 'Belum ada lembaga aktif';

        return [
            [
                'label' => 'Total Transaksi',
                'value' => number_format($this->totalTransaksi, 0, ',', '.'),
                'description' => $this->totalTransaksi > 0 ? $scopeNote : 'Belum ada transaksi terimpor',
                'icon' => 'receipt-text',
                'tone' => 'indigo',
            ],
            [
                'label' => 'Total Nominal Transaksi',
                'value' => Format::rupiah($this->totalNominalTransaksi),
                'description' => $scopeNote,
                'icon' => 'wallet',
                'tone' => 'emerald',
            ],
            [
                'label' => 'Total Lembaga',
                'value' => number_format($this->totalLembaga, 0, ',', '.'),
                'description' => 'Sekolah atau lembaga terdaftar',
                'icon' => 'building-2',
                'tone' => 'sky',
            ],
            [
                'label' => 'Total Dokumen',
                'value' => number_format($this->totalDokumen, 0, ',', '.'),
                'description' => 'Paket BKP, nota & dokumentasi PDF',
                'icon' => 'file-check-2',
                'tone' => 'amber',
            ],
        ];
    }

    public function render(): View
    {
        return view('livewire.dashboard.overview', [
            'statCards' => $this->statCards,
            'monthlyLabels' => ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],
            'monthlyTotals' => [],
            'recentActivities' => [],
        ])->layoutData([
            'title' => 'Dashboard',
            'subtitle' => $this->activeInstitutionName
                ? 'Ringkasan pengelolaan BKP dan nota untuk '.$this->activeInstitutionName.'.'
                : 'Ringkasan pengelolaan BKP, nota pembelian, dan dokumen ARKAS.',
            'breadcrumbs' => [
                ['label' => 'Dashboard'],
            ],
        ]);
    }
}
