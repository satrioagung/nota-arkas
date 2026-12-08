@php
    $m = $report['meta'];
    $rows = $report['rows'];
    $totals = $report['totals'];
    $closing = $report['closing'];
    $fmt = static fn (float|int $val): string => number_format((float) $val, 0, ',', '.');
@endphp

<div class="report-title">{{ $m['title'] }}</div>
<div class="report-subtitle">{{ $m['subtitle'] }}</div>

<table class="meta-info">
    <tr>
        <td width="16%">NPSN</td>
        <td width="2%">:</td>
        <td width="44%">{{ $m['npsn'] }}</td>
        <td width="15%"></td>
        <td width="2%"></td>
        <td width="21%"></td>
    </tr>
    <tr>
        <td>{{ $m['school_label'] ?? 'Nama Sekolah' }}</td>
        <td>:</td>
        <td>{{ $m['school_name'] }}</td>
        <td></td>
        <td></td>
        <td></td>
    </tr>
    <tr>
        <td>Desa/Kecamatan</td>
        <td>:</td>
        <td>{{ $m['desa_kecamatan'] }}</td>
        <td></td>
        <td></td>
        <td></td>
    </tr>
    <tr>
        <td>Kabupaten / Kota</td>
        <td>:</td>
        <td>{{ $m['kabupaten'] }}</td>
        <td></td>
        <td></td>
        <td></td>
    </tr>
    <tr>
        <td>Provinsi</td>
        <td>:</td>
        <td>{{ $m['provinsi'] }}</td>
        <td></td>
        <td></td>
        <td></td>
    </tr>
    <tr>
        <td>Sumber Dana</td>
        <td>:</td>
        <td>{{ $m['sumber_dana'] }}</td>
        <td></td>
        <td></td>
        <td></td>
    </tr>
</table>

<table class="arkas-grid">
    <thead>
        <tr>
            <th width="8%">TANGGAL</th>
            <th width="9%">KODE KEGIATAN</th>
            <th width="12%">KODE REKENING</th>
            <th width="8%">NO. BUKTI</th>
            <th width="33%">URAIAN</th>
            <th width="10%">PENERIMAAN</th>
            <th width="10%">PENGELUARAN</th>
            <th width="10%">SALDO</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
            <tr>
                <td class="text-center nowrap">{{ $row['tanggal'] }}</td>
                <td class="text-center nowrap">{{ $row['kode_kegiatan'] }}</td>
                <td class="text-center nowrap">{{ $row['kode_rekening'] }}</td>
                <td class="text-center nowrap">{{ $row['no_bukti'] }}</td>
                <td class="text-left">{{ $row['uraian'] }}</td>
                <td class="text-right nowrap">{{ $fmt($row['penerimaan']) }}</td>
                <td class="text-right nowrap">{{ $fmt($row['pengeluaran']) }}</td>
                <td class="text-right nowrap">{{ $fmt($row['saldo']) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="8" class="text-center" style="padding: 14px; color: #6b7280;">
                    Belum ada transaksi pada periode {{ $m['period_label'] }} Tahun {{ $m['tahun_anggaran'] }}.
                </td>
            </tr>
        @endforelse
        <tr class="total-row">
            <td colspan="5" class="text-center">Jumlah</td>
            <td class="text-right nowrap">{{ $fmt($totals['penerimaan']) }}</td>
            <td class="text-right nowrap">{{ $fmt($totals['pengeluaran']) }}</td>
            <td class="text-right nowrap">{{ $fmt($totals['saldo']) }}</td>
        </tr>
    </tbody>
</table>

<div class="closing-box">
    @if ($report['type'] === 'bku-bank')
        <div>
            Pada akhir {{ $m['period_label'] }} Tahun {{ $m['tahun_anggaran'] }},
            Buku Kas Pembantu Bank ditutup dengan posisi sebagai berikut :
        </div>
        <table class="closing-breakdown">
            <tr>
                <td>Saldo Bank</td>
                <td>:</td>
                <td class="font-bold">Rp. {{ $fmt($closing['total']) }}</td>
            </tr>
        </table>
    @elseif ($report['type'] === 'bku-tunai')
        <div>
            Pada akhir {{ $m['period_label'] }} Tahun {{ $m['tahun_anggaran'] }},
            Buku Kas Pembantu Tunai ditutup dengan posisi sebagai berikut :
        </div>
        <table class="closing-breakdown">
            <tr>
                <td>Saldo Buku Kas Pembantu Tunai</td>
                <td>:</td>
                <td class="font-bold">Rp. {{ $fmt($closing['total']) }}</td>
            </tr>
        </table>
    @else
        <div>
            Pada hari ini, tanggal {{ $m['end_month_date_formatted'] }}, Buku Kas Umum ditutup dengan keadaan/posisi buku sebagai berikut :
        </div>
        <table class="closing-breakdown">
            <tr>
                <td>Saldo Buku Kas Umum</td>
                <td>:</td>
                <td class="font-bold">Rp. {{ $fmt($closing['total']) }}</td>
            </tr>
            <tr>
                <td colspan="3">Terdiri dari :</td>
            </tr>
            <tr>
                <td style="padding-left: 14px;">- Saldo Bank</td>
                <td>:</td>
                <td>Rp. {{ $fmt($closing['bank']) }}</td>
            </tr>
            <tr>
                <td style="padding-left: 14px;">- Saldo Kas Tunai</td>
                <td>:</td>
                <td>Rp. {{ $fmt($closing['tunai']) }}</td>
            </tr>
            @if (abs($closing['tax_unremitted']) > 0)
                <tr>
                    <td style="padding-left: 14px;">- Saldo Pajak Belum Disetor</td>
                    <td>:</td>
                    <td>Rp. {{ $fmt($closing['tax_unremitted']) }}</td>
                </tr>
            @endif
        </table>
    @endif
</div>

<table class="ttd-block">
    <tr>
        <td width="45%">
            Menyetujui,<br>
            {{ $m['leader_title'] ?? 'Kepala Sekolah' }}
            <div class="ttd-visual">
                {{-- Sesuai ketentuan: Cap Sekolah HANYA di kolom Kepala Sekolah --}}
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
                {{-- Bendahara HANYA TTD tanpa Cap Sekolah --}}
                @if (! empty($assets['treasurer_signature']))
                    <img src="{{ $assets['treasurer_signature'] }}" alt="TTD Bendahara" class="sig-img">
                @endif
            </div>
            <div class="ttd-name">{{ $m['treasurer_name'] }}</div>
            <div class="ttd-nip">NIP. {{ $m['treasurer_nip'] }}</div>
        </td>
    </tr>
</table>
