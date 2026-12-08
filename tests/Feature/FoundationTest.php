<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\Overview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\ImageManager;
use Livewire\Livewire;
use Mpdf\Mpdf;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_locale_timezone_and_database_are_configured(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('id', config('app.locale'));
        $this->assertSame('BKP & Nota Manager', config('app.name'));
    }

    public function test_dashboard_and_all_sidebar_routes_return_ok(): void
    {
        $this->actingAs(User::factory()->create());

        $routes = [
            'dashboard' => 'Dashboard',
            'lembaga.index' => 'Lembaga',
            'master-data.index' => 'Penyedia',
            'transaksi.index' => 'Transaksi',
            'buku-kas.index' => 'Buku Kas',
            'dokumen.index' => 'Dokumen',
            'pengaturan.index' => 'Pengaturan',
            'backup.index' => 'Backup & Restore',
        ];

        $expectedOrder = array_values($routes);

        foreach ($routes as $routeName => $expectedHeading) {
            $response = $this->get(route($routeName));

            $response->assertOk()
                ->assertSee($expectedHeading)
                ->assertSee('Penyedia')
                ->assertSee('toggleDesktopSidebar')
                ->assertSeeInOrder($expectedOrder);
        }

        // Route Data ARKAS diarahkan terpadu ke tab Data ARKAS pada halaman Lembaga
        $this->get(route('arkas.index'))
            ->assertRedirect(route('lembaga.index', ['tab' => 'arkas']));

        $this->get(route('lembaga.index', ['tab' => 'arkas']))
            ->assertOk()
            ->assertSee('Data &amp; Sinkronisasi ARKAS', false)
            ->assertSee('Riwayat Impor &amp; Sinkronisasi ARKAS', false);
    }

    public function test_dashboard_livewire_component_renders_empty_state_without_dummy_data(): void
    {
        Livewire::test(Overview::class)
            ->assertStatus(200)
            ->assertSee('Total Transaksi')
            ->assertSee('Total Nominal Transaksi')
            ->assertSee('Rp 0')
            ->assertSee('Total Lembaga')
            ->assertSee('Total Dokumen')
            ->assertSee('Grafik Transaksi Bulanan')
            ->assertSee('Aktivitas Terbaru')
            ->assertSee('Belum ada data transaksi');
    }

    public function test_reusable_ui_components_render_without_errors(): void
    {
        $html = Blade::render(<<<'BLADE'
            <div>
                <x-ui.button variant="primary" icon="plus">Tambah</x-ui.button>
                <x-ui.input name="nama" label="Nama" placeholder="Isi nama" />
                <x-ui.select name="status" label="Status" :options="['aktif' => 'Aktif']" placeholder="Pilih" />
                <x-ui.badge variant="success" dot>Selesai</x-ui.badge>
                <x-ui.stat-card label="Total" value="0" icon="receipt-text" />
                <x-ui.empty-state title="Kosong" description="Belum ada data" />
                <x-ui.modal name="contoh" title="Modal Contoh">Konten</x-ui.modal>
                <x-ui.dropdown>
                    <x-slot:trigger><button type="button">Menu</button></x-slot:trigger>
                    <x-ui.dropdown-item>Aksi</x-ui.dropdown-item>
                </x-ui.dropdown>
                <x-ui.table>
                    <x-slot:head>
                        <x-ui.table.th>Kolom</x-ui.table.th>
                    </x-slot:head>
                    <x-ui.table.row>
                        <x-ui.table.td>Nilai</x-ui.table.td>
                    </x-ui.table.row>
                </x-ui.table>
                <x-ui.pagination />
                <x-ui.toast />
            </div>
        BLADE);

        $this->assertStringContainsString('Tambah', $html);
        $this->assertStringContainsString('Modal Contoh', $html);
        $this->assertStringContainsString('Menampilkan 0 data', $html);
    }

    public function test_mpdf_and_intervention_image_dependencies_are_usable(): void
    {
        $mpdf = new Mpdf(['tempDir' => storage_path('framework/cache')]);
        $this->assertInstanceOf(Mpdf::class, $mpdf);

        $manager = new ImageManager(new GdDriver);
        $this->assertInstanceOf(ImageManager::class, $manager);
    }
}
