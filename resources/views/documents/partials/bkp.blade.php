@php
    $kopMode = $config['letterhead_mode'] ?? 'auto';
    $kopPos = $config['kop_position'] ?? 'center';
    $showStamp = (bool) ($config['show_stamp'] ?? false) && ! empty($assets['stamp']);
    $stampPos = $config['stamp_position'] ?? 'left';
    $sigPos = $config['signature_position'] ?? 'split';
    $showSig = (bool) ($config['show_signatures'] ?? true);
    $showNip = (bool) ($config['show_nip'] ?? true);
    $cityPrefix = ! empty($config['city']) ? $config['city'].', ' : '';

    $principalBlock = [
        'title' => "Mengetahui,\nKepala Sekolah",
        'name' => $institution?->principal_name ?: '.........................',
        'nip' => ($showNip && $institution?->principal_nip) ? 'NIP. '.$institution->principal_nip : '',
        'sig' => $assets['principal_signature'] ?? null,
        'role' => 'principal',
    ];
    $treasurerBlock = [
        'title' => $cityPrefix.$tanggalDokumen."\nBendahara",
        'name' => $institution?->treasurer_name ?: '.........................',
        'nip' => ($showNip && $institution?->treasurer_nip) ? 'NIP. '.$institution->treasurer_nip : '',
        'sig' => $assets['treasurer_signature'] ?? null,
        'role' => 'treasurer',
    ];

    if ($sigPos === 'swapped') {
        $leftBlock = $treasurerBlock;
        $rightBlock = $principalBlock;
    } elseif ($sigPos === 'right_only') {
        $leftBlock = null;
        $rightBlock = $treasurerBlock;
    } else {
        $leftBlock = $principalBlock;
        $rightBlock = $treasurerBlock;
    }
@endphp

<div class="preview-sheet avoid-break">
    {{-- KOP SEKOLAH --}}
    <div class="kop-box">
        @if ($kopMode === 'image' && ! empty($assets['letterhead']))
            <div class="kop-banner text-center">
                <img src="{{ $assets['letterhead'] }}" alt="Kop Sekolah">
            </div>
        @elseif ($kopPos === 'left' && ! empty($assets['logo']))
            <table class="kop-table">
                <tr>
                    <td width="16%" class="text-left">
                        <img src="{{ $assets['logo'] }}" alt="Logo" style="max-height: 68px; max-width: 68px;">
                    </td>
                    <td width="84%" class="text-left">
                        <div class="kop-title">{{ $institution?->name ?? 'Lembaga Pendidikan' }}</div>
                        @if (! empty($config['letterhead_text']))
                            <p class="kop-sub">{!! nl2br(e($config['letterhead_text'])) !!}</p>
                        @else
                            <p class="kop-sub">
                                {{ $institution?->npsn ? 'NPSN: '.$institution->npsn : '' }}
                                {{ $institution?->address ? ' • '.$institution->address : '' }}
                                {{ $institution?->phone ? ' • Telp: '.$institution->phone : '' }}
                            </p>
                        @endif
                    </td>
                </tr>
            </table>
        @else
            <table class="kop-table">
                <tr>
                    @if (! empty($assets['logo']))
                        <td width="14%" class="text-center">
                            <img src="{{ $assets['logo'] }}" alt="Logo" style="max-height: 64px; max-width: 64px;">
                        </td>
                    @endif
                    <td class="text-center">
                        <div class="kop-title">{{ $institution?->name ?? 'Lembaga Pendidikan' }}</div>
                        @if (! empty($config['letterhead_text']))
                            <p class="kop-sub">{!! nl2br(e($config['letterhead_text'])) !!}</p>
                        @else
                            <p class="kop-sub">
                                {{ $institution?->npsn ? 'NPSN: '.$institution->npsn : '' }}
                                {{ $institution?->address ? ' • '.$institution->address : '' }}
                                {{ $institution?->phone ? ' • Telp: '.$institution->phone : '' }}
                            </p>
                        @endif
                    </td>
                    @if (! empty($assets['logo']))
                        <td width="14%"></td>
                    @endif
                </tr>
            </table>
        @endif
    </div>

    <div class="doc-title">Bukti Kas Pengeluaran (BKP)</div>

    <table class="meta">
        <tr>
            <td width="25%">Nomor Bukti</td>
            <td width="2%">:</td>
            <td width="73%"><strong>{{ $effective['bkp']['receipt_number'] ?: '-' }}</strong></td>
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
        @if (! empty($effective['bkp']['uraian_kegiatan']))
            <tr>
                <td>Kegiatan / Program</td>
                <td>:</td>
                <td>{{ $effective['bkp']['uraian_kegiatan'] }}</td>
            </tr>
        @endif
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

    @if ($showSig)
        <table class="ttd">
            <tr>
                @if ($leftBlock !== null)
                    <td width="{{ $showStamp && $stampPos === 'center' ? '40%' : '50%' }}">
                        {!! nl2br(e($leftBlock['title'])) !!}
                        <div class="ttd-visual">
                            @if ($showStamp && $stampPos === 'left')
                                <img src="{{ $assets['stamp'] }}" alt="Stempel Sekolah" class="stamp-img">
                            @endif
                            @if (! empty($leftBlock['sig']))
                                <img src="{{ $leftBlock['sig'] }}" alt="Tanda Tangan" class="sig-img">
                            @endif
                        </div>
                        <strong>{{ $leftBlock['name'] }}</strong><br>
                        <span class="muted">{{ $leftBlock['nip'] }}</span>
                    </td>
                @else
                    <td width="50%">
                        @if ($showStamp && $stampPos === 'left')
                            <div class="ttd-visual">
                                <img src="{{ $assets['stamp'] }}" alt="Stempel Sekolah" class="stamp-img">
                            </div>
                        @endif
                    </td>
                @endif

                @if ($showStamp && $stampPos === 'center')
                    <td width="20%" style="vertical-align: middle;">
                        <div class="ttd-visual">
                            <img src="{{ $assets['stamp'] }}" alt="Stempel Sekolah" class="stamp-img">
                        </div>
                    </td>
                @endif

                <td width="{{ $showStamp && $stampPos === 'center' ? '40%' : '50%' }}">
                    {!! nl2br(e($rightBlock['title'])) !!}
                    <div class="ttd-visual">
                        @if ($showStamp && $stampPos === 'right')
                            <img src="{{ $assets['stamp'] }}" alt="Stempel Sekolah" class="stamp-img">
                        @endif
                        @if (! empty($rightBlock['sig']))
                            <img src="{{ $rightBlock['sig'] }}" alt="Tanda Tangan" class="sig-img">
                        @endif
                    </div>
                    <strong>{{ $rightBlock['name'] }}</strong><br>
                    <span class="muted">{{ $rightBlock['nip'] }}</span>
                </td>
            </tr>
        </table>
    @endif

    @if (! empty($config['footer_text']))
        <div class="doc-footer">{{ $config['footer_text'] }}</div>
    @endif
</div>
