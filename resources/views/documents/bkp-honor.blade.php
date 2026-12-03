<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>BKP &amp; Tanda Terima Honor {{ $effective['bkp']['receipt_number'] ?? '-' }}</title>
    <style>
        body { font-family: sans-serif; font-size: 11px; color: #111827; line-height: 1.45; }
        .page-break { page-break-before: always; }
        .header { text-align: center; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 14px; }
        .header h1 { margin: 0; font-size: 14px; text-transform: uppercase; }
        .header p { margin: 2px 0 0; font-size: 10px; color: #4b5563; }
        .title { text-align: center; font-size: 13px; font-weight: bold; text-transform: uppercase; margin: 12px 0; text-decoration: underline; }
        table.meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.meta td { padding: 4px 6px; vertical-align: top; }
        table.honor { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table.honor th, table.honor td { border: 1px solid #374151; padding: 7px 8px; }
        table.honor th { background: #f3f4f6; text-align: left; font-size: 10px; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .box-terbilang { border: 1px solid #374151; background: #f9fafb; padding: 8px 10px; margin: 10px 0; font-style: italic; }
        table.ttd { width: 100%; margin-top: 28px; border-collapse: collapse; }
        table.ttd td { text-align: center; vertical-align: top; padding: 4px 10px; }
        .ttd-space { height: 54px; }
    </style>
</head>
<body>
    {{-- HALAMAN 1: BUKTI KAS PENGELUARAN (BKP) --}}
    <div class="header">
        <h1>{{ $institution?->name ?? 'Lembaga Pendidikan' }}</h1>
        <p>
            {{ $institution?->npsn ? 'NPSN: '.$institution->npsn : '' }}
            {{ $institution?->address ? ' • '.$institution->address : '' }}
        </p>
    </div>

    <div class="title">Bukti Kas Pengeluaran (BKP)</div>

    <table class="meta">
        <tr>
            <td width="24%">Nomor Bukti</td>
            <td width="2%">:</td>
            <td width="74%"><strong>{{ $effective['bkp']['receipt_number'] ?: '-' }}</strong></td>
        </tr>
        <tr>
            <td>Tanggal Transaksi</td>
            <td>:</td>
            <td>{{ $tanggalDokumen }}</td>
        </tr>
        <tr>
            <td>Sumber Dana</td>
            <td>:</td>
            <td>{{ $effective['bkp']['sumber_dana'] ?: '-' }}</td>
        </tr>
        <tr>
            <td>Kode Rekening</td>
            <td>:</td>
            <td>{{ $effective['bkp']['kode_rekening'] ?: '-' }} {{ $effective['bkp']['nama_rekening'] ? '('.$effective['bkp']['nama_rekening'].')' : '' }}</td>
        </tr>
        <tr>
            <td>Dibayarkan Kepada</td>
            <td>:</td>
            <td><strong>{{ $effective['penyedia']['nama'] ?: '-' }}</strong></td>
        </tr>
        <tr>
            <td>Untuk Pembayaran</td>
            <td>:</td>
            <td>{{ $effective['bkp']['description'] }}</td>
        </tr>
        <tr>
            <td>Jumlah</td>
            <td>:</td>
            <td><strong>{{ \App\Support\Format::rupiah($effective['bkp']['amount']) }}</strong></td>
        </tr>
    </table>

    <div class="box-terbilang">
        Terbilang: <strong>{{ $terbilang }}</strong>
    </div>

    <table class="ttd">
        <tr>
            <td width="50%">
                Mengetahui,<br>Kepala Sekolah
                <div class="ttd-space"></div>
                <strong>{{ $institution?->principal_name ?: '.........................' }}</strong><br>
                {{ $institution?->principal_nip ? 'NIP. '.$institution->principal_nip : '' }}
            </td>
            <td width="50%">
                {{ $setting?->document_settings['city'] ? $setting->document_settings['city'].', ' : '' }}{{ $tanggalDokumen }}<br>
                Bendahara
                <div class="ttd-space"></div>
                <strong>{{ $institution?->treasurer_name ?: '.........................' }}</strong><br>
                {{ $institution?->treasurer_nip ? 'NIP. '.$institution->treasurer_nip : '' }}
            </td>
        </tr>
    </table>

    {{-- HALAMAN 2: TANDA TERIMA HONOR / GAJI --}}
    <div class="page-break"></div>

    <div class="header">
        <h1>{{ $institution?->name ?? 'Lembaga Pendidikan' }}</h1>
        <p>{{ $institution?->address ?: '' }}</p>
    </div>

    <div class="title">Tanda Terima Honor / Jasa</div>

    <table class="meta">
        <tr>
            <td width="24%">No. Tanda Terima</td>
            <td width="2%">:</td>
            <td width="74%"><strong>{{ $docNumber }}</strong></td>
        </tr>
        <tr>
            <td>Bulan Pembayaran</td>
            <td>:</td>
            <td>{{ $bulanPembayaran }}</td>
        </tr>
        <tr>
            <td>Keterangan</td>
            <td>:</td>
            <td>{{ $effective['bkp']['description'] }}</td>
        </tr>
    </table>

    <table class="honor">
        <thead>
            <tr>
                <th width="6%" class="text-center">No</th>
                <th width="28%">Nama Penerima</th>
                <th width="22%">Jabatan</th>
                <th width="20%" class="text-right">Jumlah Honor</th>
                <th width="24%">Tanda Tangan</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="text-center">1</td>
                <td>
                    <strong>{{ $effective['penyedia']['nama'] ?: '-' }}</strong>
                    @if (!empty($effective['penyedia']['nip_nuptk']))
                        <br><span style="font-size: 9px; color: #4b5563;">NIP/NUPTK: {{ $effective['penyedia']['nip_nuptk'] }}</span>
                    @endif
                </td>
                <td>{{ $effective['penyedia']['deskripsi'] ?: 'Guru / Staf' }}</td>
                <td class="text-right"><strong>{{ \App\Support\Format::rupiah($effective['bkp']['amount']) }}</strong></td>
                <td style="height: 44px;">1. .........................</td>
            </tr>
        </tbody>
    </table>

    <div class="box-terbilang">
        Terbilang: <strong>{{ $terbilang }}</strong>
    </div>

    <table class="ttd">
        <tr>
            <td width="34%">
                Mengetahui,<br>Kepala Sekolah
                <div class="ttd-space"></div>
                <strong>{{ $institution?->principal_name ?: '.........................' }}</strong><br>
                {{ $institution?->principal_nip ? 'NIP. '.$institution->principal_nip : '' }}
            </td>
            <td width="33%">
                Yang Menerima,
                <div class="ttd-space"></div>
                <strong>{{ $effective['penyedia']['nama'] ?: '.........................' }}</strong><br>
                {{ !empty($effective['penyedia']['nip_nuptk']) ? 'NIP/NUPTK. '.$effective['penyedia']['nip_nuptk'] : '' }}
            </td>
            <td width="33%">
                {{ $setting?->document_settings['city'] ? $setting->document_settings['city'].', ' : '' }}{{ $tanggalDokumen }}<br>
                Bendahara
                <div class="ttd-space"></div>
                <strong>{{ $institution?->treasurer_name ?: '.........................' }}</strong><br>
                {{ $institution?->treasurer_nip ? 'NIP. '.$institution->treasurer_nip : '' }}
            </td>
        </tr>
    </table>
</body>
</html>
