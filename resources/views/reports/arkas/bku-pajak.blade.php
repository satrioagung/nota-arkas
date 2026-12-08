@php
    $m = $report['meta'];
    $rows = $report['rows'];
    $totals = $report['totals'];
    $hasPph22 = (bool) ($report['has_pph_22'] ?? false);
    $debitColspan = $hasPph22 ? 6 : 5;
    $fmt = static fn (float|int $val): string => number_format((float) $val, 0, ',', '.');
@endphp

<div class="report-title">{{ $m['title'] }}</div>
<div class="report-subtitle">{{ $m['subtitle'] }}</div>

<table class="meta-info">
    <tr>
        <td width="16%">NPSN</td>
        <td width="2%">:</td>
        <td width="82%">{{ $m['npsn'] }}</td>
    </tr>
    <tr>
        <td>{{ $m['school_label'] ?? 'Nama Sekolah' }}</td>
        <td>:</td>
        <td>{{ $m['school_name'] }}</td>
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

<table class="arkas-grid">
    <thead>
        <tr>
            <th rowspan="2" width="8%">TANGGAL</th>
            <th rowspan="2" width="9%">NO. KODE</th>
            <th rowspan="2" width="23%">URAIAN</th>
            <th colspan="{{ $debitColspan }}">PENERIMAAN / DEBIT</th>
            <th rowspan="2" width="11%">PENGELUARAN / KREDIT</th>
            <th rowspan="2" width="11%">SALDO</th>
        </tr>
        <tr>
            <th>PPN</th>
            <th>PPh 21</th>
            @if ($hasPph22)
                <th>PPh 22</th>
            @endif
            <th>PPh 23</th>
            <th>PPh 4</th>
            <th>SSPD</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
            <tr>
                <td class="text-center nowrap">{{ $row['tanggal'] }}</td>
                <td class="text-center nowrap">{{ $row['no_kode'] }}</td>
                <td class="text-left">{{ $row['uraian'] }}</td>
                <td class="text-right nowrap">{{ $fmt($row['ppn']) }}</td>
                <td class="text-right nowrap">{{ $fmt($row['pph_21']) }}</td>
                @if ($hasPph22)
                    <td class="text-right nowrap">{{ $fmt($row['pph_22']) }}</td>
                @endif
                <td class="text-right nowrap">{{ $fmt($row['pph_23']) }}</td>
                <td class="text-right nowrap">{{ $fmt($row['pph_4']) }}</td>
                <td class="text-right nowrap">{{ $fmt($row['sspd']) }}</td>
                <td class="text-right nowrap">{{ $fmt($row['pengeluaran']) }}</td>
                <td class="text-right nowrap">{{ $fmt($row['saldo']) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ 5 + $debitColspan }}" class="text-center" style="padding: 14px; color: #6b7280;">
                    Tidak ada transaksi pungutan/setoran pajak pada periode {{ $m['period_label'] }} Tahun {{ $m['tahun_anggaran'] }}.
                </td>
            </tr>
        @endforelse
        <tr class="total-row">
            <td colspan="3" class="text-center">Jumlah</td>
            <td class="text-right nowrap">{{ $fmt($totals['ppn']) }}</td>
            <td class="text-right nowrap">{{ $fmt($totals['pph_21']) }}</td>
            @if ($hasPph22)
                <td class="text-right nowrap">{{ $fmt($totals['pph_22']) }}</td>
            @endif
            <td class="text-right nowrap">{{ $fmt($totals['pph_23']) }}</td>
            <td class="text-right nowrap">{{ $fmt($totals['pph_4']) }}</td>
            <td class="text-right nowrap">{{ $fmt($totals['sspd']) }}</td>
            <td class="text-right nowrap">{{ $fmt($totals['pengeluaran']) }}</td>
            <td class="text-right nowrap">{{ $fmt($totals['saldo']) }}</td>
        </tr>
    </tbody>
</table>

<table class="ttd-block">
    <tr>
        <td width="45%">
            Menyetujui,<br>
            {{ $m['leader_title'] ?? 'Kepala Sekolah' }}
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
        <td width="10%"></td>
        <td width="45%">
            {{ $m['sign_city'] }}, {{ $m['sign_date_formatted'] }}<br>
            Bendahara,
            <div class="ttd-visual">
                @if (! empty($assets['treasurer_signature']))
                    <img src="{{ $assets['treasurer_signature'] }}" alt="TTD Bendahara" class="sig-img">
                @endif
            </div>
            <div class="ttd-name">{{ $m['treasurer_name'] }}</div>
            <div class="ttd-nip">NIP. {{ $m['treasurer_nip'] }}</div>
        </td>
    </tr>
</table>
