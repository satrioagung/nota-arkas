@php
    $m = $report['meta'];
    $snpLabels = $report['snp_labels'];
    $subColumns = $report['sub_columns'];
    $matrix = $report['matrix'];
    $rowTotals = $report['row_totals'];
    $colTotals = $report['col_totals'];
    $grandTotal = $report['grand_total'];
    $summary = $report['balance_summary'];
    $fmt = static fn (float|int $val): string => number_format((float) $val, 0, ',', '.');
@endphp

<div class="report-title">{{ $m['title'] }}</div>
<div class="report-subtitle">{{ $m['subtitle'] }}</div>

<table class="meta-info">
    <tr>
        <td width="16%">{{ $m['school_label'] ?? 'Nama Sekolah' }}</td>
        <td width="2%">:</td>
        <td width="38%">{{ $m['school_name'] }}</td>
        <td width="16%">NPSN</td>
        <td width="2%">:</td>
        <td width="26%">{{ $m['npsn'] }}</td>
    </tr>
    <tr>
        <td>Desa/Kecamatan</td>
        <td>:</td>
        <td>{{ $m['desa_kecamatan'] }}</td>
        <td>Kabupaten / Kota</td>
        <td>:</td>
        <td>{{ $m['kabupaten'] }}</td>
    </tr>
    <tr>
        <td>Provinsi</td>
        <td>:</td>
        <td>{{ $m['provinsi'] }}</td>
        <td>Sumber Dana</td>
        <td>:</td>
        <td>{{ $m['sumber_dana'] }}</td>
    </tr>
</table>

<table class="arkas-grid k7-grid">
    <thead>
        <tr>
            <th rowspan="2" width="3%">NO</th>
            <th rowspan="2" width="18%">PROGRAM KEGIATAN / STANDAR</th>
            <th colspan="{{ count($subColumns) }}">SUB PROGRAM PENGGUNAAN ({{ $m['sumber_dana'] }})</th>
            <th rowspan="2" width="8%">JUMLAH</th>
        </tr>
        <tr>
            @foreach ($subColumns as $subCode => $subName)
                <th title="{{ $subName }}" style="vertical-align: top;">
                    <div>{{ $subCode }}</div>
                    <div style="font-weight: normal; font-size: 5.7pt; line-height: 1.15;">{{ \Illuminate\Support\Str::limit($subName, 22) }}</div>
                </th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($snpLabels as $snpCode => $snpName)
            <tr>
                <td class="text-center">{{ $snpCode }}</td>
                <td class="text-left">{{ $snpName }}</td>
                @foreach ($subColumns as $subCode => $subName)
                    @php $val = (float) ($matrix[$snpCode][$subCode] ?? 0); @endphp
                    <td class="text-right nowrap">{{ $val > 0 ? $fmt($val) : '0' }}</td>
                @endforeach
                <td class="text-right font-bold nowrap">{{ $fmt($rowTotals[$snpCode] ?? 0) }}</td>
            </tr>
        @endforeach
        <tr class="total-row">
            <td colspan="2" class="text-center">Jumlah Total</td>
            @foreach ($subColumns as $subCode => $subName)
                <td class="text-right nowrap">{{ $fmt($colTotals[$subCode] ?? 0) }}</td>
            @endforeach
            <td class="text-right nowrap">{{ $fmt($grandTotal) }}</td>
        </tr>
    </tbody>
</table>

<table class="closing-breakdown" style="margin-bottom: 8px;">
    <tr>
        <td width="270">Saldo periode sebelumnya</td>
        <td width="10">:</td>
        <td class="text-right font-bold" width="120">Rp. {{ $fmt($summary['saldo_awal']) }}</td>
    </tr>
    <tr>
        <td>Total penerimaan ({{ $m['sumber_dana'] }}) periode ini</td>
        <td>:</td>
        <td class="text-right font-bold">Rp. {{ $fmt($summary['total_penerimaan']) }}</td>
    </tr>
    <tr>
        <td>Total penggunaan ({{ $m['sumber_dana'] }}) periode ini</td>
        <td>:</td>
        <td class="text-right font-bold">Rp. {{ $fmt($summary['total_penggunaan']) }}</td>
    </tr>
    <tr>
        <td>Akhir saldo periode ini</td>
        <td>:</td>
        <td class="text-right font-bold">Rp. {{ $fmt($summary['saldo_akhir']) }}</td>
    </tr>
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
