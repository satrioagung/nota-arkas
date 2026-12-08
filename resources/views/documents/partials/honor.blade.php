@php
    $showStamp = (bool) ($config['show_stamp'] ?? false) && ! empty($assets['stamp']);
    $showNip = (bool) ($config['show_nip'] ?? true);
    $cityPrefix = ! empty($config['city']) ? $config['city'].', ' : '';
@endphp

<div class="preview-sheet avoid-break">
    <div class="kop-box text-center">
        <div class="kop-title">{{ $institution?->name ?? 'Lembaga Pendidikan' }}</div>
        @if ($institution?->address || $institution?->npsn)
            <p class="kop-sub">
                {{ $institution?->npsn ? 'NPSN: '.$institution->npsn : '' }}
                {{ $institution?->address ? ' • '.$institution->address : '' }}
            </p>
        @endif
    </div>

    <div class="doc-title">Tanda Terima Honor / Jasa</div>

    <table class="meta">
        <tr>
            <td width="25%">No. Tanda Terima</td>
            <td width="2%">:</td>
            <td width="73%"><strong>{{ $docNumber }}</strong></td>
        </tr>
        <tr>
            <td>Bulan Pembayaran</td>
            <td>:</td>
            <td>{{ $bulanPembayaran }}</td>
        </tr>
        <tr>
            <td>Tanggal Pembayaran</td>
            <td>:</td>
            <td>{{ $tanggalDokumen }}</td>
        </tr>
        <tr>
            <td>Keterangan</td>
            <td>:</td>
            <td>{{ $effective['bkp']['description'] }}</td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th width="6%" class="text-center">No</th>
                <th width="30%">Nama Penerima</th>
                <th width="22%">Jabatan / Peran</th>
                <th width="22%">NIP / NUPTK / Rek</th>
                <th width="20%" class="text-right">Jumlah Diterima</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="text-center">1</td>
                <td><strong>{{ $effective['penyedia']['nama'] ?: '-' }}</strong></td>
                <td>{{ $effective['penyedia']['deskripsi'] ?: 'Penerima Honor' }}</td>
                <td>
                    {{ $effective['penyedia']['nip_nuptk'] ?: '-' }}
                    {{ $effective['penyedia']['rekening_bank'] ? ' / '.$effective['penyedia']['rekening_bank'] : '' }}
                </td>
                <td class="text-right"><strong>{{ \App\Support\Format::rupiah($effective['bkp']['amount']) }}</strong></td>
            </tr>
        </tbody>
    </table>

    <div class="box-terbilang">
        Terbilang: <strong>{{ $terbilang }}</strong>
    </div>

    <table class="ttd">
        <tr>
            <td width="33%">
                Mengetahui,<br>{{ $institution?->resolvedLeaderTitle() ?? 'Kepala Sekolah' }}
                <div class="ttd-visual">
                    @if ($showStamp)
                        <img src="{{ $assets['stamp'] }}" alt="Stempel Sekolah" class="stamp-img">
                    @endif
                    @if (! empty($assets['principal_signature']))
                        <img src="{{ $assets['principal_signature'] }}" alt="TTD Kepsek" class="sig-img">
                    @endif
                </div>
                <strong>{{ $institution?->principal_name ?: '.........................' }}</strong><br>
                <span class="muted">{{ ($showNip && $institution?->principal_nip) ? 'NIP. '.$institution->principal_nip : '' }}</span>
            </td>
            <td width="33%">
                Dibayar oleh,<br>Bendahara
                <div class="ttd-visual">
                    @if (! empty($assets['treasurer_signature']))
                        <img src="{{ $assets['treasurer_signature'] }}" alt="TTD Bendahara" class="sig-img">
                    @endif
                </div>
                <strong>{{ $institution?->treasurer_name ?: '.........................' }}</strong><br>
                <span class="muted">{{ ($showNip && $institution?->treasurer_nip) ? 'NIP. '.$institution->treasurer_nip : '' }}</span>
            </td>
            <td width="34%">
                {{ $cityPrefix.$tanggalDokumen }}<br>Yang Menerima
                <div class="ttd-visual"></div>
                <strong>{{ $effective['penyedia']['nama'] ?: '.........................' }}</strong><br>
                <span class="muted">{{ $effective['penyedia']['nip_nuptk'] ? 'NIP/NUPTK. '.$effective['penyedia']['nip_nuptk'] : '' }}</span>
            </td>
        </tr>
    </table>
</div>
