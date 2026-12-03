<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>BKP &amp; Nota {{ $effective['bkp']['receipt_number'] ?? '-' }}</title>
    <style>
        body { font-family: sans-serif; font-size: 11px; color: #111827; line-height: 1.45; }
        .page-break { page-break-before: always; }
        .header { text-align: center; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 14px; }
        .header h1 { margin: 0; font-size: 14px; text-transform: uppercase; }
        .header p { margin: 2px 0 0; font-size: 10px; color: #4b5563; }
        .title { text-align: center; font-size: 13px; font-weight: bold; text-transform: uppercase; margin: 12px 0; text-decoration: underline; }
        table.meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.meta td { padding: 4px 6px; vertical-align: top; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.items th, table.items td { border: 1px solid #374151; padding: 6px 8px; }
        table.items th { background: #f3f4f6; text-align: left; font-size: 10px; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .box-terbilang { border: 1px solid #374151; background: #f9fafb; padding: 8px 10px; margin: 10px 0; font-style: italic; }
        table.ttd { width: 100%; margin-top: 28px; border-collapse: collapse; }
        table.ttd td { width: 50%; text-align: center; vertical-align: top; padding: 4px 12px; }
        .ttd-space { height: 54px; }
        .kop-toko { border-bottom: 1.5px solid #111827; padding-bottom: 6px; margin-bottom: 10px; }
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
            <td><strong>{{ $effective['penyedia']['nama'] ?: ($effective['nota']['nama_toko'] ?: '-') }}</strong></td>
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
            <td>
                Mengetahui,<br>Kepala Sekolah
                <div class="ttd-space"></div>
                <strong>{{ $institution?->principal_name ?: '.........................' }}</strong><br>
                {{ $institution?->principal_nip ? 'NIP. '.$institution->principal_nip : '' }}
            </td>
            <td>
                {{ $setting?->document_settings['city'] ? $setting->document_settings['city'].', ' : '' }}{{ $tanggalDokumen }}<br>
                Bendahara
                <div class="ttd-space"></div>
                <strong>{{ $institution?->treasurer_name ?: '.........................' }}</strong><br>
                {{ $institution?->treasurer_nip ? 'NIP. '.$institution->treasurer_nip : '' }}
            </td>
        </tr>
    </table>

    {{-- HALAMAN 2: NOTA PEMBELIAN --}}
    <div class="page-break"></div>

    <div class="kop-toko">
        @if (!empty($effective['penyedia']['kop']))
            <div style="font-size: 12px; font-weight: bold;">{!! nl2br(e($effective['penyedia']['kop'])) !!}</div>
        @else
            <strong style="font-size: 13px;">{{ $effective['nota']['nama_toko'] ?: ($effective['penyedia']['nama'] ?: 'Toko / Penyedia') }}</strong><br>
            <span style="font-size: 10px; color: #4b5563;">
                {{ $effective['nota']['alamat_toko'] ?: ($effective['penyedia']['address'] ?? '') }}
                {{ ($effective['nota']['no_telp'] ?? $effective['penyedia']['hp']) ? ' • Telp: '.($effective['nota']['no_telp'] ?? $effective['penyedia']['hp']) : '' }}
                {{ ($effective['nota']['npwp'] ?? $effective['penyedia']['npwp']) ? ' • NPWP: '.($effective['nota']['npwp'] ?? $effective['penyedia']['npwp']) : '' }}
            </span>
        @endif
    </div>

    <table class="meta">
        <tr>
            <td width="20%">No. Nota</td>
            <td width="2%">:</td>
            <td width="33%"><strong>{{ $docNumber }}</strong></td>
            <td width="18%">Tanggal Nota</td>
            <td width="2%">:</td>
            <td width="25%">{{ \App\Support\Format::tanggal($effective['nota']['tanggal_nota']) }}</td>
        </tr>
        <tr>
            <td>Kepada Yth.</td>
            <td>:</td>
            <td colspan="4">{{ $institution?->name ?? '-' }}</td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th width="6%" class="text-center">No</th>
                <th width="42%">Nama Barang / Jasa</th>
                <th width="12%" class="text-right">Volume</th>
                <th width="12%">Satuan</th>
                <th width="14%" class="text-right">Harga Satuan</th>
                <th width="14%" class="text-right">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($transaction->items as $idx => $item)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>{{ $item->item_name }}</td>
                    <td class="text-right">{{ rtrim(rtrim(number_format((float) $item->quantity, 3, ',', '.'), '0'), ',') }}</td>
                    <td>{{ $item->unit ?: '-' }}</td>
                    <td class="text-right">{{ \App\Support\Format::rupiah($item->unit_price) }}</td>
                    <td class="text-right">{{ \App\Support\Format::rupiah($item->subtotal) }}</td>
                </tr>
            @empty
                <tr>
                    <td class="text-center">1</td>
                    <td>{{ $effective['bkp']['description'] }}</td>
                    <td class="text-right">1</td>
                    <td>Paket</td>
                    <td class="text-right">{{ \App\Support\Format::rupiah($effective['bkp']['amount']) }}</td>
                    <td class="text-right">{{ \App\Support\Format::rupiah($effective['bkp']['amount']) }}</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <th colspan="5" class="text-right">Total Nota</th>
                <th class="text-right">{{ \App\Support\Format::rupiah($effective['nota']['total']) }}</th>
            </tr>
        </tfoot>
    </table>

    <table class="ttd">
        <tr>
            <td>
                Penerima Barang,<br>Bendahara
                <div class="ttd-space"></div>
                <strong>{{ $institution?->treasurer_name ?: '.........................' }}</strong>
            </td>
            <td>
                Hormat Kami,<br>{{ $effective['nota']['nama_toko'] ?: ($effective['penyedia']['nama'] ?: 'Toko') }}
                <div class="ttd-space"></div>
                <strong>{{ $effective['penyedia']['owner'] ?: '.........................' }}</strong>
            </td>
        </tr>
    </table>
</body>
</html>
