<?php

namespace App\Services;

use App\Models\DocumentTemplate;
use App\Models\Institution;
use App\Models\Transaction;
use App\Support\Format;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\TemplateProcessor;
use Symfony\Component\Process\Process;
use Throwable;

class DocxTemplateService
{
    public function __construct(
        private readonly TransactionService $transactionService,
        private readonly InstitutionAssetService $assetService,
    ) {}

    /**
     * Kamus resmi variabel yang dikenali oleh mesin template .docx.
     *
     * @return array<string, array{label: string, group: string, example: string}>
     */
    public function variableDictionary(): array
    {
        return [
            'no_bkp' => ['label' => 'Nomor Bukti / BKP', 'group' => 'Transaksi / BKP', 'example' => 'BPU02'],
            'no_nota' => ['label' => 'Nomor Nota / Tanda Terima', 'group' => 'Transaksi / BKP', 'example' => 'BPU02'],
            'tanggal_transaksi' => ['label' => 'Tanggal Transaksi (dd/mm/yyyy)', 'group' => 'Transaksi / BKP', 'example' => '31/03/2026'],
            'tanggal_dokumen' => ['label' => 'Tanggal Dokumen (Indonesia)', 'group' => 'Transaksi / BKP', 'example' => '31 Maret 2026'],
            'bulan_pembayaran' => ['label' => 'Bulan & Tahun Pembayaran', 'group' => 'Transaksi / BKP', 'example' => 'Maret 2026'],
            'tahun_anggaran' => ['label' => 'Tahun Anggaran', 'group' => 'Transaksi / BKP', 'example' => '2026'],
            'sumber_dana' => ['label' => 'Sumber Dana', 'group' => 'Transaksi / BKP', 'example' => 'BOS Reguler'],
            'kode_rekening' => ['label' => 'Kode Rekening', 'group' => 'Transaksi / BKP', 'example' => '5.1.02.01.01.0024'],
            'nama_rekening' => ['label' => 'Nama Rekening Belanja', 'group' => 'Transaksi / BKP', 'example' => 'Alat Tulis Kantor'],
            'uraian_kegiatan' => ['label' => 'Nama Kegiatan RAPBS', 'group' => 'Transaksi / BKP', 'example' => 'Kegiatan Pembelajaran'],
            'uraian' => ['label' => 'Uraian Pembayaran', 'group' => 'Transaksi / BKP', 'example' => 'Pembelian ATK Kantor'],
            'jumlah_angka' => ['label' => 'Nominal Tanpa Prefix Rp', 'group' => 'Transaksi / BKP', 'example' => '1.141.200'],
            'jumlah_rupiah' => ['label' => 'Nominal Rupiah Lengkap', 'group' => 'Transaksi / BKP', 'example' => 'Rp 1.141.200'],
            'terbilang' => ['label' => 'Terbilang Rupiah', 'group' => 'Transaksi / BKP', 'example' => 'Satu juta seratus empat puluh satu ribu dua ratus rupiah'],
            'bkp_ack_text' => ['label' => 'Kalimat Penerimaan BKP (Barang/Uang)', 'group' => 'Transaksi / BKP', 'example' => 'Uang tersebut sudah diterima dengan cukup baik'],
            'ppn' => ['label' => 'Nilai Pajak PPn', 'group' => 'Transaksi / BKP', 'example' => '0'],
            'pph' => ['label' => 'Nilai Pajak PPh', 'group' => 'Transaksi / BKP', 'example' => '0'],
            'nama_lembaga' => ['label' => 'Nama Sekolah / Lembaga', 'group' => 'Lembaga & TTD', 'example' => 'SD Bintang Sembilan'],
            'npsn' => ['label' => 'NPSN Lembaga', 'group' => 'Lembaga & TTD', 'example' => '69985441'],
            'alamat_lembaga' => ['label' => 'Alamat Lembaga', 'group' => 'Lembaga & TTD', 'example' => 'Uman Agung'],
            'telp_lembaga' => ['label' => 'Telepon Lembaga', 'group' => 'Lembaga & TTD', 'example' => '08123456789'],
            'kota' => ['label' => 'Kota / Tempat TTD', 'group' => 'Lembaga & TTD', 'example' => 'Uman Agung'],
            'kepala_sekolah' => ['label' => 'Nama Kepala Sekolah', 'group' => 'Lembaga & TTD', 'example' => 'EKA AMIN PAMBUDI, S.Pd'],
            'nip_kepala_sekolah' => ['label' => 'NIP Kepala Sekolah', 'group' => 'Lembaga & TTD', 'example' => '19700101...'],
            'bendahara' => ['label' => 'Nama Bendahara', 'group' => 'Lembaga & TTD', 'example' => 'AGUNG SATRIO, S.Kom'],
            'nip_bendahara' => ['label' => 'NIP Bendahara', 'group' => 'Lembaga & TTD', 'example' => '19850101...'],
            'nama_penyedia' => ['label' => 'Nama Toko / Penerima', 'group' => 'Penyedia / Toko', 'example' => 'Fotocopy Cemerlang'],
            'pemilik_toko' => ['label' => 'Nama Pemilik / Pimpinan Toko', 'group' => 'Penyedia / Toko', 'example' => 'Wayan'],
            'alamat_penyedia' => ['label' => 'Alamat Penyedia', 'group' => 'Penyedia / Toko', 'example' => 'Pasar Mandala'],
            'hp_penyedia' => ['label' => 'HP / Telepon Penyedia', 'group' => 'Penyedia / Toko', 'example' => '082179716655'],
            'npwp_penyedia' => ['label' => 'NPWP Penyedia', 'group' => 'Penyedia / Toko', 'example' => '009'],
            'deskripsi_penyedia' => ['label' => 'Jenis Usaha / Jabatan', 'group' => 'Penyedia / Toko', 'example' => 'Percetakan & ATK'],
            'item_no' => ['label' => 'Nomor Urut Barang (Baris Berulang)', 'group' => 'Tabel Rincian Barang', 'example' => '1'],
            'item_nama' => ['label' => 'Nama Barang / Jasa (Baris Berulang)', 'group' => 'Tabel Rincian Barang', 'example' => 'Box File'],
            'item_qty' => ['label' => 'Qty Barang (Baris Berulang)', 'group' => 'Tabel Rincian Barang', 'example' => '10'],
            'item_satuan' => ['label' => 'Satuan Barang (Baris Berulang)', 'group' => 'Tabel Rincian Barang', 'example' => 'Pcs'],
            'item_harga' => ['label' => 'Harga Satuan (Baris Berulang)', 'group' => 'Tabel Rincian Barang', 'example' => 'Rp 35.000'],
            'item_subtotal' => ['label' => 'Subtotal Item (Baris Berulang)', 'group' => 'Tabel Rincian Barang', 'example' => 'Rp 350.000'],
            'logo' => ['label' => 'Gambar Logo Sekolah', 'group' => 'Gambar & TTD (PNG)', 'example' => '[Logo PNG]'],
            'stempel' => ['label' => 'Gambar Stempel Sekolah (PNG)', 'group' => 'Gambar & TTD (PNG)', 'example' => '[Stempel PNG]'],
            'ttd_kepsek' => ['label' => 'Tanda Tangan Kepsek (PNG)', 'group' => 'Gambar & TTD (PNG)', 'example' => '[TTD PNG]'],
            'ttd_bendahara' => ['label' => 'Tanda Tangan Bendahara (PNG)', 'group' => 'Gambar & TTD (PNG)', 'example' => '[TTD PNG]'],
            'stempel_toko' => ['label' => 'Stempel Toko (PNG)', 'group' => 'Gambar & TTD (PNG)', 'example' => '[Stempel Toko PNG]'],
        ];
    }

    /**
     * Pindai semua placeholder ${...} di dalam file .docx yang diunggah.
     *
     * @return array{
     *   all_variables: list<string>,
     *   system_variables: list<string>,
     *   custom_variables: list<array{key: string, label: string, type: string, required: bool}>,
     *   has_item_table: bool,
     *   image_variables: list<string>
     * }
     */
    public function inspectDocxFile(string $realDocxPath): array
    {
        if (! is_file($realDocxPath)) {
            throw new InvalidArgumentException('File template .docx tidak ditemukan.');
        }

        try {
            $processor = new TemplateProcessor($realDocxPath);
            $variables = array_values(array_unique($processor->getVariables()));
        } catch (Throwable $e) {
            throw new InvalidArgumentException('File bukan template Word (.docx) yang valid: '.$e->getMessage());
        }

        $dict = $this->variableDictionary();
        $imageKeys = ['logo', 'stempel', 'ttd_kepsek', 'ttd_bendahara', 'stempel_toko'];
        $itemKeys = ['item_no', 'item_nama', 'item_qty', 'item_satuan', 'item_harga', 'item_subtotal'];

        $systemVars = [];
        $customVars = [];
        $imageVars = [];
        $hasItemTable = false;

        foreach ($variables as $var) {
            $normalized = trim((string) $var);
            if ($normalized === '') {
                continue;
            }

            if (in_array($normalized, $itemKeys, true)) {
                $hasItemTable = true;
            }
            if (in_array($normalized, $imageKeys, true)) {
                $imageVars[] = $normalized;
            }

            if (isset($dict[$normalized])) {
                $systemVars[] = $normalized;
            } else {
                $customVars[] = [
                    'key' => $normalized,
                    'label' => Str::headline(str_replace(['_', '-'], ' ', $normalized)),
                    'type' => str_contains(strtolower($normalized), 'tgl') || str_contains(strtolower($normalized), 'tanggal') ? 'date' : 'text',
                    'required' => false,
                ];
            }
        }

        return [
            'all_variables' => $variables,
            'system_variables' => $systemVars,
            'custom_variables' => $customVars,
            'has_item_table' => $hasItemTable,
            'image_variables' => $imageVars,
        ];
    }

    /**
     * Validasi dan simpan file template .docx ke storage lokal lembaga.
     */
    public function storeImportedDocx(Institution $institution, UploadedFile $file): string
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if ($ext !== 'docx') {
            throw new InvalidArgumentException('Template Word harus berekstensi .docx.');
        }

        // Validasi struktur .docx terlebih dahulu
        $this->inspectDocxFile($file->getRealPath());

        $relativePath = sprintf(
            'institutions/%d/templates/%s-%s.docx',
            $institution->id,
            Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) ?: 'template'),
            Str::uuid()->toString()
        );

        Storage::disk('local')->put($relativePath, (string) file_get_contents($file->getRealPath()));

        return $relativePath;
    }

    /**
     * Hasilkan file starter template.docx lengkap dengan layout contoh dan panduan variabel.
     */
    public function buildStarterDocx(string $type = 'bkp'): string
    {
        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Arial');
        $phpWord->setDefaultFontSize(10);

        $section = $phpWord->addSection([
            'marginTop' => 700,
            'marginRight' => 700,
            'marginBottom' => 700,
            'marginLeft' => 700,
        ]);

        if ($type === 'nota') {
            $section->addText('${nama_penyedia}', ['bold' => true, 'size' => 13]);
            $section->addText('${alamat_penyedia} | HP: ${hp_penyedia}', ['italic' => true, 'size' => 9]);
            $section->addText('Kepada Yth: ${nama_lembaga} | Tanggal: ${tanggal_dokumen} | No BKU: ${no_nota}', ['size' => 9]);
            $section->addTextBreak(1);

            $table = $section->addTable(['borderSize' => 6, 'borderColor' => '111827', 'cellMargin' => 60]);
            $table->addRow();
            foreach (['No' => 700, 'Qty' => 900, 'Uraian Barang' => 4500, 'Harga Satuan' => 1700, 'Jumlah Total' => 1700] as $h => $w) {
                $table->addCell($w, ['bgColor' => '4F6228'])->addText($h, ['bold' => true, 'color' => 'FFFFFF']);
            }
            $table->addRow();
            $table->addCell(700)->addText('${item_no}');
            $table->addCell(900)->addText('${item_qty}');
            $table->addCell(4500)->addText('${item_nama}');
            $table->addCell(1700)->addText('${item_harga}');
            $table->addCell(1700)->addText('${item_subtotal}');
            $table->addRow();
            $table->addCell(7800, ['gridSpan' => 4])->addText('TOTAL', ['bold' => true], ['alignment' => Jc::CENTER]);
            $table->addCell(1700)->addText('${jumlah_rupiah}', ['bold' => true]);

            $section->addTextBreak(1);
            $section->addText('Tanda Terima: ${kepala_sekolah} (${ttd_kepsek})          Yang Menerima: ${pemilik_toko} (${stempel_toko})');
        } elseif ($type === 'custom') {
            $section->addText('${nama_lembaga}', ['bold' => true, 'size' => 13], ['alignment' => Jc::CENTER]);
            $section->addText('${alamat_lembaga}', ['size' => 9], ['alignment' => Jc::CENTER]);
            $section->addTextBreak(1);
            $section->addText('BERITA ACARA SERAH TERIMA BARANG / JASA', ['bold' => true, 'size' => 12, 'underline' => 'single'], ['alignment' => Jc::CENTER]);
            $section->addText('Nomor Dokumen: ${nomor_surat}', ['bold' => true], ['alignment' => Jc::CENTER]);
            $section->addTextBreak(1);
            $section->addText('Pada tanggal ${tanggal_dokumen}, telah diserahkan pekerjaan/barang dari ${nama_penyedia} kepada ${nama_lembaga}:');
            $section->addText('No. BKP : ${no_bkp}');
            $section->addText('Uraian : ${uraian}');
            $section->addText('Nilai : ${jumlah_rupiah} (${terbilang})');
            $section->addText('Catatan : ${catatan_tambahan}');
            $section->addTextBreak(2);
            $section->addText('Kepala Sekolah: ${kepala_sekolah} (${ttd_kepsek}) ${stempel}          Penyedia: ${nama_penyedia}');
        } elseif ($type === 'honor') {
            $section->addText('${nama_lembaga}', ['bold' => true, 'size' => 13], ['alignment' => Jc::CENTER]);
            $section->addText('${alamat_lembaga}', ['size' => 9], ['alignment' => Jc::CENTER]);
            $section->addTextBreak(1);
            $section->addText('TANDA TERIMA HONOR / JASA', ['bold' => true, 'size' => 12, 'underline' => 'single'], ['alignment' => Jc::CENTER]);
            $section->addTextBreak(1);
            $section->addText('No. Tanda Terima : ${no_nota}');
            $section->addText('Bulan Pembayaran : ${bulan_pembayaran}');
            $section->addText('Nama Penerima : ${nama_penyedia} (${deskripsi_penyedia})');
            $section->addText('Uraian : ${uraian}');
            $section->addText('Jumlah Diterima : ${jumlah_rupiah} (${terbilang})');
            $section->addTextBreak(2);
            $section->addText('Kepala Sekolah: ${kepala_sekolah} (${ttd_kepsek}) ${stempel}     Bendahara: ${bendahara} (${ttd_bendahara})     Penerima: ${nama_penyedia}');
        } elseif ($type === 'bast') {
            $section->addText('${nama_penyedia}', ['bold' => true, 'size' => 13]);
            $section->addText('${alamat_penyedia} | Telp: ${hp_penyedia}', ['size' => 9]);
            $section->addText('${kota}, ${tanggal_dokumen} | Kepada Yth. Kepala ${nama_lembaga}', ['size' => 9]);
            $section->addTextBreak(1);
            $section->addText('BERITA ACARA SERAH TERIMA', ['bold' => true, 'size' => 13, 'underline' => 'single'], ['alignment' => Jc::CENTER]);
            $section->addTextBreak(1);
            $section->addText('Yang bertanda tangan di bawah ini:');
            $section->addText('Nama          : ${kepala_sekolah}');
            $section->addText('Nama Sekolah  : ${nama_lembaga}');
            $section->addText('Jabatan       : Kepala Sekolah');
            $section->addText('Alamat        : ${alamat_lembaga}');
            $section->addText('Telp/HP       : ${telp_lembaga}');
            $section->addTextBreak(1);
            $section->addText('Dengan ini telah menerima barang-barang yang telah dipesan sebagai berikut:');

            $table = $section->addTable(['borderSize' => 6, 'borderColor' => '111827', 'cellMargin' => 60]);
            $table->addRow();
            foreach (['NO' => 700, 'NAMA BARANG / URAIAN' => 3600, 'SATUAN' => 1100, 'HARGA' => 1400, 'VOL' => 900, 'JUMLAH' => 1800] as $col => $w) {
                $table->addCell($w, ['bgColor' => 'F3F4F6'])->addText($col, ['bold' => true]);
            }
            $table->addRow();
            $table->addCell(700)->addText('${item_no}');
            $table->addCell(3600)->addText('${item_nama}');
            $table->addCell(1100)->addText('${item_satuan}');
            $table->addCell(1400)->addText('${item_harga}');
            $table->addCell(900)->addText('${item_qty}');
            $table->addCell(1800)->addText('${item_subtotal}');
            $table->addRow();
            $table->addCell(7700, ['gridSpan' => 5])->addText('TOTAL KESELURUHAN', ['bold' => true], ['alignment' => Jc::END]);
            $table->addCell(1800)->addText('${jumlah_rupiah}', ['bold' => true]);

            $section->addTextBreak(1);
            $section->addText('Barang-barang tersebut telah diterima dengan kondisi baik dan sesuai dengan jumlah yang dipesan.');
            $section->addText('Demikian berita acara ini kami buat dengan sebenarnya, untuk dapat digunakan sebagaimana mestinya.');
            $section->addTextBreak(1);
            $section->addText('Pengirim: ${pemilik_toko} (${stempel_toko})          Penerima: ${kepala_sekolah} (${ttd_kepsek})');
        } elseif ($type === 'surat_pesanan') {
            $section->addText('${nama_lembaga}', ['bold' => true, 'size' => 13], ['alignment' => Jc::CENTER]);
            $section->addText('${alamat_lembaga} | Telp: ${telp_lembaga}', ['size' => 9], ['alignment' => Jc::CENTER]);
            $section->addTextBreak(1);
            $section->addText('${kota}, ${tanggal_dokumen}', [], ['alignment' => Jc::END]);
            $section->addText('Nomor    : ${no_nota}');
            $section->addText('Lampiran : -');
            $section->addText('Perihal  : Pesanan ${uraian}');
            $section->addText('Kepada Yth. Pimpinan ${nama_penyedia} di ${alamat_penyedia}');
            $section->addTextBreak(1);
            $section->addText('Dengan Hormat, mohon dapat dikirim pesanan dari sekolah kami, dengan rincian sebagai berikut:');

            $table = $section->addTable(['borderSize' => 6, 'borderColor' => '111827', 'cellMargin' => 60]);
            $table->addRow();
            foreach (['NO' => 700, 'NAMA BARANG / URAIAN' => 3600, 'SATUAN' => 1100, 'HARGA' => 1400, 'VOL' => 900, 'JUMLAH' => 1800] as $col => $w) {
                $table->addCell($w, ['bgColor' => 'F3F4F6'])->addText($col, ['bold' => true]);
            }
            $table->addRow();
            $table->addCell(700)->addText('${item_no}');
            $table->addCell(3600)->addText('${item_nama}');
            $table->addCell(1100)->addText('${item_satuan}');
            $table->addCell(1400)->addText('${item_harga}');
            $table->addCell(900)->addText('${item_qty}');
            $table->addCell(1800)->addText('${item_subtotal}');
            $table->addRow();
            $table->addCell(7700, ['gridSpan' => 5])->addText('TOTAL KESELURUHAN', ['bold' => true], ['alignment' => Jc::END]);
            $table->addCell(1800)->addText('${jumlah_rupiah}', ['bold' => true]);

            $section->addTextBreak(1);
            $section->addText('Nama Pemesan : ${kepala_sekolah}');
            $section->addText('Sekolah      : ${nama_lembaga}');
            $section->addText('Alamat       : ${alamat_lembaga}');
            $section->addText('Telp / HP    : ${telp_lembaga}');
            $section->addTextBreak(1);
            $section->addText('Demikian surat pesanan kami sampaikan dan terima kasih.');
            $section->addText('Kepala Sekolah ${nama_lembaga}: ${kepala_sekolah} (${ttd_kepsek}) ${stempel} | NIP. ${nip_kepala_sekolah}', [], ['alignment' => Jc::END]);
        } elseif ($type === 'surat_penawaran') {
            $section->addText('${nama_penyedia}', ['bold' => true, 'size' => 13]);
            $section->addText('${alamat_penyedia} | No Hp: ${hp_penyedia}', ['size' => 9]);
            $section->addText('${kota}, ${tanggal_dokumen} | Kepada Yth. Kepala ${nama_lembaga}', ['size' => 9]);
            $section->addTextBreak(1);
            $section->addText('SURAT PENAWARAN', ['bold' => true, 'size' => 13, 'underline' => 'single'], ['alignment' => Jc::CENTER]);
            $section->addTextBreak(1);
            $section->addText('Kepada Yth. Kepala Sekolah ${nama_lembaga}, Dengan Hormat,');
            $section->addText('Berkaitan dengan pengadaan barang menggunakan Dana BOS tahun ${tahun_anggaran}, bersama ini kami tawarkan rincian barang sebagai berikut:');

            $table = $section->addTable(['borderSize' => 6, 'borderColor' => '111827', 'cellMargin' => 60]);
            $table->addRow();
            foreach (['NO' => 800, 'NAMA BARANG / URAIAN' => 5100, 'SATUAN' => 1500, 'HARGA' => 2100] as $col => $w) {
                $table->addCell($w, ['bgColor' => 'F3F4F6'])->addText($col, ['bold' => true]);
            }
            $table->addRow();
            $table->addCell(800)->addText('${item_no}');
            $table->addCell(5100)->addText('${item_nama}');
            $table->addCell(1500)->addText('${item_satuan}');
            $table->addCell(2100)->addText('${item_harga}');

            $section->addTextBreak(1);
            $section->addText('Untuk informasi lebih lanjut dapat menghubungi marketing kami: ${pemilik_toko} (${hp_penyedia}).');
            $section->addText('Demikian penawaran ini kami sampaikan, besar harapan kami dapat membantu pengadaan di sekolah Bapak/Ibu.');
            $section->addTextBreak(1);
            $section->addText('Hormat Kami: ${pemilik_toko} (${stempel_toko})', [], ['alignment' => Jc::END]);
        } else {
            // Starter BKP (Belanja atau BKP Honor sesuai $type)
            $ackText = $type === 'bkp_honor'
                ? "Uang tersebut sudah diterima\ndengan cukup baik"
                : "Barang Tersebut Telah diterima\ndengan cukup baik";

            $topTable = $section->addTable(['cellMargin' => 40]);
            $topTable->addRow();
            $topTable->addCell(6500)->addText('');
            $topTable->addCell(3000, ['borderSize' => 6, 'borderColor' => '111827'])->addText('No BKP : ${no_bkp}', ['bold' => true]);

            $section->addText('BUKTI KAS PENGELUARAN', ['bold' => true, 'size' => 13, 'underline' => 'single'], ['alignment' => Jc::CENTER]);
            $section->addTextBreak(1);

            $meta = $section->addTable(['cellMargin' => 40]);
            foreach ([
                ['Terima dari Bendahara', ': ${nama_lembaga}'],
                ['Uang Sejumlah', ': ${terbilang}'],
                ['Untuk Pembayaran', ': ${uraian}'],
                ['TERBILANG Rp', ': ${jumlah_angka},-'],
            ] as [$k, $v]) {
                $meta->addRow();
                $meta->addCell(2600)->addText($k, ['bold' => $k === 'TERBILANG Rp']);
                $meta->addCell(6900, ['borderBottomSize' => 4, 'borderBottomColor' => '111827'])->addText($v);
            }

            $section->addTextBreak(1);
            $section->addText('${kota}, ${tanggal_dokumen}', [], ['alignment' => Jc::END]);

            $ttd = $section->addTable(['cellMargin' => 60]);
            $ttd->addRow();
            $ttd->addCell(3200)->addText("Mengetahui dan Menyetujui :\nKepala Sekolah\n\n\${ttd_kepsek} \${stempel}\n\n\${kepala_sekolah}\nNIP. \${nip_kepala_sekolah}", [], ['alignment' => Jc::CENTER]);
            $ttd->addCell(3200)->addText("Lunas dibayar :\nBendahara,\n\n\${ttd_bendahara}\n\n\${bendahara}\nNIP. \${nip_bendahara}", [], ['alignment' => Jc::CENTER]);
            $ttd->addCell(3100)->addText("\nYang Menerima,\n\n\n\n\${nama_penyedia}", [], ['alignment' => Jc::CENTER]);

            $section->addTextBreak(1);
            $footer = $section->addTable(['borderSize' => 6, 'borderColor' => '111827', 'cellMargin' => 60]);
            $footer->addRow();
            $footer->addCell(3200)->addText($ackText, [], ['alignment' => Jc::CENTER]);
            $footer->addCell(3000)->addText("Telah dipungut :\nPPn = Rp \${ppn}\nPPh = Rp \${pph}");
            $footer->addCell(3300)->addText("Telah dibukukan :\nBK. Tgl : \${tanggal_dokumen}\nBKP Pasal : \${kode_rekening}\nTahun Anggaran : \${tahun_anggaran}");
        }

        // Halaman / bagian kamus variabel untuk panduan edit di Word
        $section->addTextBreak(2);
        $section->addText('--- PANDUAN VARIABEL YANG BISA DIPAKAI (Hapus bagian ini sebelum import jika tidak diperlukan) ---', ['bold' => true, 'size' => 8, 'color' => '64748B']);
        foreach ($this->variableDictionary() as $varKey => $metaInfo) {
            $section->addText('${'.$varKey.'} — '.$metaInfo['label'].' (Contoh: '.$metaInfo['example'].')', ['size' => 8, 'color' => '475569']);
        }

        $outPath = storage_path('framework/cache/starter-'.$type.'-'.Str::uuid()->toString().'.docx');
        $phpWord->save($outPath, 'Word2007');

        return $outPath;
    }

    /**
     * Isi template .docx dengan data transaksi + lembaga + gambar TTD/stempel + custom field.
     *
     * @param  array<string, mixed>  $customData
     */
    public function fillDocxTemplate(
        DocumentTemplate $template,
        Transaction $transaction,
        array $customData = [],
        ?string $docNumberOverride = null,
    ): string {
        $realTemplatePath = $this->assetService->resolveLocalImagePath($template->docx_path);
        if ($realTemplatePath === null) {
            throw new InvalidArgumentException('File template .docx tidak ditemukan di storage lokal.');
        }

        $transaction->loadMissing(['institution.setting', 'penyedia', 'items']);
        $institution = $transaction->institution;
        $setting = $institution?->setting;
        $docSettings = $setting?->document_settings ?? [];
        $effective = $this->transactionService->effectiveData($transaction);

        $dateObj = $transaction->transaction_date
            ? Carbon::parse($transaction->transaction_date)->locale('id')
            : now()->locale('id');

        $docNumber = trim((string) ($docNumberOverride ?: ($effective['nota']['no_nota'] ?: ($transaction->receipt_number ?? '-'))));

        // Hitung PPn/PPh
        $snapPajak = $transaction->source_snapshot['pajak'] ?? [];
        $taxRows = $transaction->source_snapshot['kas_umum']['tax_rows'] ?? [];
        $ppn = 0.0;
        $pph = 0.0;
        foreach ($taxRows as $tr) {
            $lbl = strtoupper((string) ($tr['kode_bku'] ?? '').' '.($tr['uraian'] ?? ''));
            $val = (float) ($tr['saldo'] ?? 0);
            if (str_contains($lbl, 'PPN')) {
                $ppn += $val;
            } elseif (str_contains($lbl, 'PPH')) {
                $pph += $val;
            }
        }
        if ($ppn <= 0 && ! empty($snapPajak['ppn'])) {
            $ppn = (float) $snapPajak['ppn'];
        }
        if ($pph <= 0) {
            $pph = (float) (($snapPajak['pph_21'] ?? 0) + ($snapPajak['pph_22'] ?? 0) + ($snapPajak['pph_23'] ?? 0) + ($snapPajak['pph_4'] ?? 0));
        }

        $values = [
            'no_bkp' => (string) ($effective['bkp']['receipt_number'] ?: '-'),
            'no_nota' => $docNumber,
            'tanggal_transaksi' => Format::tanggal($transaction->transaction_date),
            'tanggal_dokumen' => $dateObj->translatedFormat('d F Y'),
            'bulan_pembayaran' => $dateObj->translatedFormat('F Y'),
            'tahun_anggaran' => (string) ($transaction->academic_year ?: ($transaction->transaction_date?->year ?? date('Y'))),
            'sumber_dana' => (string) ($effective['bkp']['sumber_dana'] ?: '-'),
            'kode_rekening' => (string) ($effective['bkp']['kode_rekening'] ?: '-'),
            'nama_rekening' => (string) ($effective['bkp']['nama_rekening'] ?: '-'),
            'uraian_kegiatan' => (string) ($effective['bkp']['uraian_kegiatan'] ?: '-'),
            'uraian' => (string) ($effective['bkp']['description'] ?: '-'),
            'jumlah_angka' => Format::rupiah($effective['bkp']['amount'], false),
            'jumlah_rupiah' => Format::rupiah($effective['bkp']['amount']),
            'terbilang' => ucfirst(Format::terbilang($effective['bkp']['amount'])),
            'bkp_ack_text' => ($transaction->penyedia?->isPerorangan() ?? false)
                ? 'Uang tersebut sudah diterima dengan cukup baik'
                : 'Barang Tersebut Telah diterima dengan cukup baik',
            'ppn' => $ppn > 0 ? Format::rupiah($ppn, false) : '0',
            'pph' => $pph > 0 ? Format::rupiah($pph, false) : '0',
            'nama_lembaga' => (string) ($institution?->name ?? '-'),
            'npsn' => (string) ($institution?->npsn ?? '-'),
            'alamat_lembaga' => (string) ($institution?->address ?? '-'),
            'telp_lembaga' => (string) ($institution?->phone ?? '-'),
            'kota' => (string) ($docSettings['city'] ?? ''),
            'kepala_sekolah' => (string) ($institution?->principal_name ?? '-'),
            'nip_kepala_sekolah' => (string) ($institution?->principal_nip ?? '-'),
            'bendahara' => (string) ($institution?->treasurer_name ?? '-'),
            'nip_bendahara' => (string) ($institution?->treasurer_nip ?? '-'),
            'nama_penyedia' => (string) ($effective['penyedia']['nama'] ?: ($effective['nota']['nama_toko'] ?: '-')),
            'pemilik_toko' => (string) ($effective['penyedia']['owner'] ?? '-'),
            'alamat_penyedia' => (string) ($effective['penyedia']['address'] ?: ($effective['nota']['alamat_toko'] ?? '-')),
            'hp_penyedia' => (string) ($effective['penyedia']['hp'] ?: ($effective['nota']['no_telp'] ?? '-')),
            'npwp_penyedia' => (string) ($effective['penyedia']['npwp'] ?: ($effective['nota']['npwp'] ?? '-')),
            'deskripsi_penyedia' => (string) ($effective['penyedia']['deskripsi'] ?? '-'),
        ];

        foreach ($customData as $key => $val) {
            $values[(string) $key] = is_scalar($val) ? (string) $val : '';
        }

        $processor = new TemplateProcessor($realTemplatePath);
        $templateVars = $processor->getVariables();

        // Gambar PNG/Logo/TTD/Stempel bila ada placeholder-nya di Word
        $imagePaths = [
            'logo' => $this->assetService->resolveLocalImagePath($setting?->logo_path),
            'stempel' => $this->assetService->resolveLocalImagePath($setting?->stamp_path),
            'ttd_kepsek' => $this->assetService->resolveLocalImagePath($setting?->signature_path),
            'ttd_bendahara' => $this->assetService->resolveLocalImagePath($setting?->treasurer_signature_path),
            'stempel_toko' => $this->assetService->resolveLocalImagePath($transaction->penyedia?->stempel),
        ];

        foreach ($imagePaths as $imgKey => $imgRealPath) {
            if (! in_array($imgKey, $templateVars, true)) {
                continue;
            }
            if ($imgRealPath !== null) {
                $processor->setImageValue($imgKey, [
                    'path' => $imgRealPath,
                    'width' => $imgKey === 'logo' ? 55 : 95,
                    'height' => $imgKey === 'logo' ? 55 : 55,
                    'ratio' => true,
                ]);
            } else {
                $processor->setValue($imgKey, '');
            }
        }

        // Baris tabel rincian barang berulang bila ada di Word
        $cloneAnchor = null;
        foreach (['item_nama', 'item_no', 'item_qty'] as $candidate) {
            if (in_array($candidate, $templateVars, true)) {
                $cloneAnchor = $candidate;
                break;
            }
        }

        if ($cloneAnchor !== null) {
            $items = $transaction->items->isNotEmpty()
                ? $transaction->items->values()->all()
                : [(object) [
                    'item_name' => $effective['bkp']['description'],
                    'quantity' => 1,
                    'unit' => 'Paket',
                    'unit_price' => $effective['bkp']['amount'],
                    'subtotal' => $effective['bkp']['amount'],
                ]];

            $processor->cloneRow($cloneAnchor, count($items));
            foreach ($items as $idx => $item) {
                $rowNum = $idx + 1;
                $processor->setValue("item_no#{$rowNum}", (string) $rowNum);
                $processor->setValue("item_nama#{$rowNum}", (string) $item->item_name);
                $processor->setValue("item_qty#{$rowNum}", rtrim(rtrim(number_format((float) $item->quantity, 3, ',', '.'), '0'), ','));
                $processor->setValue("item_satuan#{$rowNum}", (string) ($item->unit ?: '-'));
                $processor->setValue("item_harga#{$rowNum}", Format::rupiah($item->unit_price));
                $processor->setValue("item_subtotal#{$rowNum}", Format::rupiah($item->subtotal));
            }
        }

        foreach ($templateVars as $varName) {
            if (array_key_exists($varName, $imagePaths) || str_starts_with($varName, 'item_')) {
                continue;
            }

            $processor->setValue($varName, $values[$varName] ?? '');
        }

        $outPath = storage_path('framework/cache/filled-'.Str::uuid()->toString().'.docx');
        $processor->saveAs($outPath);

        return $outPath;
    }

    /**
     * Deteksi binary LibreOffice (`soffice`) untuk konversi .docx -> .pdf.
     */
    public function resolveSofficeBinary(): ?string
    {
        foreach ([
            'soffice',
            'libreoffice',
            '/Applications/LibreOffice.app/Contents/MacOS/soffice',
            '/opt/homebrew/bin/soffice',
            '/usr/local/bin/soffice',
            '/usr/bin/soffice',
        ] as $candidate) {
            if (str_starts_with($candidate, '/')) {
                if (is_file($candidate) && is_executable($candidate)) {
                    return $candidate;
                }

                continue;
            }

            $proc = new Process(['which', $candidate]);
            $proc->run();
            if ($proc->isSuccessful()) {
                $resolved = trim($proc->getOutput());
                if ($resolved !== '' && is_file($resolved)) {
                    return $resolved;
                }
            }
        }

        return null;
    }

    /**
     * Konversi .docx menjadi PDF memakai LibreOffice headless bila terpasang.
     */
    public function convertDocxToPdfIfAvailable(string $docxPath): ?string
    {
        $binary = $this->resolveSofficeBinary();
        if ($binary === null || ! is_file($docxPath)) {
            return null;
        }

        $outDir = storage_path('framework/cache');
        $process = new Process([
            $binary,
            '--headless',
            '--convert-to',
            'pdf',
            '--outdir',
            $outDir,
            $docxPath,
        ]);
        $process->setTimeout(60);
        $process->run();

        if (! $process->isSuccessful()) {
            return null;
        }

        $pdfPath = $outDir.DIRECTORY_SEPARATOR.pathinfo($docxPath, PATHINFO_FILENAME).'.pdf';

        return is_file($pdfPath) ? $pdfPath : null;
    }
}
