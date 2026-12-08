@php
    $m = $report['meta'];
    $s = $report['summary'];
    $fmt = static fn (float|int $val): string => number_format((float) $val, 0, ',', '.');
@endphp

<div class="sptjm-wrap">
    <div style="text-align: center; margin-bottom: 14px;">
        <div style="font-size: 12pt; font-weight: bold; text-decoration: underline; letter-spacing: 0.4px;">
            {{ $m['title'] }}
        </div>
        <div style="font-size: 9.5pt; margin-top: 2px;">
            {{ $m['period_label'] }} Tahun Anggaran {{ $m['tahun_anggaran'] }}
        </div>
    </div>

    <table class="meta-info" style="font-size: 9.2pt; margin-bottom: 10px;">
        <tr>
            <td width="28%">{{ $m['school_label'] ?? 'Nama Sekolah' }}</td>
            <td width="3%">:</td>
            <td width="69%" class="font-bold">{{ $m['school_name'] }}</td>
        </tr>
        <tr>
            <td>NPSN</td>
            <td>:</td>
            <td>{{ $m['npsn'] }}</td>
        </tr>
        <tr>
            <td>Desa/Kecamatan</td>
            <td>:</td>
            <td>{{ $m['desa_kecamatan'] }}</td>
        </tr>
        <tr>
            <td>Kabupaten / Kota</td>
            <td>:</td>
            <td>{{ $m['kabupaten'] }}</td>
        </tr>
        <tr>
            <td>Provinsi</td>
            <td>:</td>
            <td>{{ $m['provinsi'] }}</td>
        </tr>
        <tr>
            <td>Sumber Dana</td>
            <td>:</td>
            <td>{{ $m['sumber_dana'] }}</td>
        </tr>
    </table>

    <p style="margin: 8px 0 6px 0;">Saya yang bertanda tangan di bawah ini :</p>
    <table class="meta-info" style="font-size: 9.2pt; margin-bottom: 8px;">
        <tr>
            <td width="28%">Nama</td>
            <td width="3%">:</td>
            <td width="69%" class="font-bold">{{ $m['principal_name'] }}</td>
        </tr>
        <tr>
            <td>NIP</td>
            <td>:</td>
            <td>{{ $m['principal_nip'] }}</td>
        </tr>
        <tr>
            <td>Jabatan</td>
            <td>:</td>
            <td>{{ $m['leader_title'] ?? 'Kepala Sekolah' }} {{ $m['school_name'] }}</td>
        </tr>
    </table>

    <p style="margin: 8px 0; text-align: justify;">
        Menyatakan dengan sesungguhnya bahwa saya bertanggung jawab penuh atas kebenaran dan penggunaan
        Dana {{ $m['sumber_dana'] }} pada {{ $m['period_label'] }} Tahun Anggaran {{ $m['tahun_anggaran'] }}
        dengan rincian sebagai berikut :
    </p>

    <table class="sptjm-table">
        <thead>
            <tr>
                <th width="7%">No</th>
                <th width="63%">Uraian Realisasi ({{ $m['sumber_dana'] }})</th>
                <th width="30%">Jumlah (Rp)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="text-center font-bold">1.</td>
                <td class="font-bold">Saldo Awal</td>
                <td class="text-right font-bold nowrap">{{ $fmt($s['saldo_awal']) }}</td>
            </tr>
            <tr>
                <td class="text-center font-bold" rowspan="4">2.</td>
                <td class="font-bold">Penerimaan ({{ $m['sumber_dana'] }})</td>
                <td class="text-right font-bold nowrap">{{ $fmt($s['total_penerimaan']) }}</td>
            </tr>
            <tr>
                <td style="padding-left: 18px;">a. Penerimaan Tahap I</td>
                <td class="text-right nowrap">{{ $fmt($s['penerimaan_tahap_1']) }}</td>
            </tr>
            <tr>
                <td style="padding-left: 18px;">b. Penerimaan Tahap II</td>
                <td class="text-right nowrap">{{ $fmt($s['penerimaan_tahap_2']) }}</td>
            </tr>
            <tr>
                <td style="padding-left: 18px;">c. Penerimaan Lainnya / Bunga Bank</td>
                <td class="text-right nowrap">{{ $fmt($s['pajak_bunga_pengembalian'] >= 0 ? $s['penerimaan_lainnya'] : 0) }}</td>
            </tr>
            <tr>
                <td class="text-center font-bold" rowspan="{{ $s['pajak_bunga_pengembalian'] > 0 ? 4 : 3 }}">3.</td>
                <td class="font-bold">Pengeluaran ({{ $m['sumber_dana'] }})</td>
                <td class="text-right font-bold nowrap">{{ $fmt($s['total_pengeluaran']) }}</td>
            </tr>
            <tr>
                <td style="padding-left: 18px;">a. Jenis Belanja Operasi</td>
                <td class="text-right nowrap">{{ $fmt($s['belanja_operasi']) }}</td>
            </tr>
            <tr>
                <td style="padding-left: 18px;">b. Jenis Belanja Modal</td>
                <td class="text-right nowrap">{{ $fmt($s['belanja_modal']) }}</td>
            </tr>
            @if ($s['pajak_bunga_pengembalian'] > 0)
                <tr>
                    <td style="padding-left: 18px;">c. Pajak Bunga / Pengembalian Dana</td>
                    <td class="text-right nowrap">{{ $fmt($s['pajak_bunga_pengembalian']) }}</td>
                </tr>
            @endif
            <tr class="total-row">
                <td class="text-center font-bold" rowspan="3">4.</td>
                <td class="font-bold">Sisa Dana (Saldo Akhir)</td>
                <td class="text-right font-bold nowrap">{{ $fmt($s['total_sisa']) }}</td>
            </tr>
            <tr>
                <td style="padding-left: 18px;">a. Sisa Kas Tunai</td>
                <td class="text-right nowrap">{{ $fmt($s['sisa_tunai']) }}</td>
            </tr>
            <tr>
                <td style="padding-left: 18px;">b. Sisa Bank</td>
                <td class="text-right nowrap">{{ $fmt($s['sisa_bank']) }}</td>
            </tr>
        </tbody>
    </table>

    <p style="margin: 10px 0; text-align: justify;">
        Bukti-bukti atas belanja tersebut pada huruf 3 disimpan pada satuan pendidikan untuk kelengkapan
        administrasi dan keperluan pemeriksaan sesuai peraturan perundang-undangan. Apabila di kemudian hari
        terjadi kerugian negara akibat penggunaan dana tersebut di atas, saya bersedia bertanggung jawab secara hukum.
    </p>
    <p style="margin: 6px 0 14px 0; text-align: justify;">
        Demikian Surat Pernyataan Tanggung Jawab Mutlak ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.
    </p>

    <table class="ttd-block" style="margin-top: 14px;">
        <tr>
            <td width="55%"></td>
            <td width="45%">
                {{ $m['sign_city'] }}, {{ $m['sign_date_formatted'] }}<br>
                {{ $m['leader_title'] ?? 'Kepala Sekolah' }},
                <div class="ttd-visual">
                    @if (! empty($assets['stamp']))
                        <img src="{{ $assets['stamp'] }}" alt="Cap Sekolah" class="stamp-kepsek">
                    @endif
                    @if (! empty($assets['principal_signature']))
                        <img src="{{ $assets['principal_signature'] }}" alt="TTD Kepala Sekolah" class="sig-img">
                    @endif
                </div>
                <div class="ttd-name">{{ $m['principal_name'] }}</div>
                <div class="ttd-nip">NIP. {{ $m['principal_nip'] }}</div>
            </td>
        </tr>
    </table>
</div>
