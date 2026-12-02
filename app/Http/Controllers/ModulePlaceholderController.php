<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class ModulePlaceholderController extends Controller
{
    public function show(string $module): View
    {
        $modules = [
            'lembaga' => [
                'title' => 'Lembaga',
                'subtitle' => 'Pengelolaan profil sekolah/lembaga dan penanggung jawab dokumen.',
                'icon' => 'building-2',
                'description' => 'Modul manajemen multi-lembaga akan tersedia pada tahap berikutnya.',
            ],
            'arkas' => [
                'title' => 'Data ARKAS',
                'subtitle' => 'Pratinjau dan sinkronisasi data dari file database SQLite ARKAS.',
                'icon' => 'database',
                'description' => 'Modul pembacaan dan impor data dari arkas.db akan tersedia pada tahap berikutnya.',
            ],
            'transaksi' => [
                'title' => 'Transaksi',
                'subtitle' => 'Pengelolaan Bukti Kas Pengeluaran (BKP), rincian nota, dan foto dokumentasi.',
                'icon' => 'receipt-text',
                'description' => 'Modul transaksi BKP dan nota pembelian akan tersedia pada tahap berikutnya.',
            ],
            'master-data' => [
                'title' => 'Master Data',
                'subtitle' => 'Referensi kode rekening, kegiatan, penyedia/toko, dan penanda tangan.',
                'icon' => 'folder-kanban',
                'description' => 'Modul master data referensi akan tersedia pada tahap berikutnya.',
            ],
            'dokumen' => [
                'title' => 'Dokumen',
                'subtitle' => 'Pembuatan dan pengunduhan paket PDF BKP, nota, dan lampiran foto.',
                'icon' => 'file-text',
                'description' => 'Modul generator dokumen PDF mPDF akan tersedia pada tahap berikutnya.',
            ],
            'pengaturan' => [
                'title' => 'Pengaturan',
                'subtitle' => 'Konfigurasi format dokumen, penomoran, dan preferensi aplikasi lokal.',
                'icon' => 'settings',
                'description' => 'Modul pengaturan aplikasi akan tersedia pada tahap berikutnya.',
            ],
        ];

        abort_unless(isset($modules[$module]), 404);

        $meta = $modules[$module];

        return view('pages.module-placeholder', [
            'meta' => $meta,
        ]);
    }
}
