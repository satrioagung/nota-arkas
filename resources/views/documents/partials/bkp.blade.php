@php
    $kopMode = $config['letterhead_mode'] ?? 'auto';
    $showStamp = (bool) ($config['show_stamp'] ?? false) && ! empty($assets['stamp']);
    $stampPos = $config['stamp_position'] ?? 'left';
    $showSig = (bool) ($config['show_signatures'] ?? true);
    $showNip = (bool) ($config['show_nip'] ?? true);
    $cityPrefix = ! empty($config['city']) ? $config['city'].', ' : '';

    // Pajak dari snapshot ARKAS
    $snapPajak = $transaction->source_snapshot['pajak'] ?? [];
    $taxRows = $transaction->source_snapshot['kas_umum']['tax_rows'] ?? [];
    $ppnAmount = 0.0;
    $pphAmount = 0.0;

    foreach ($taxRows as $tr) {
        $label = strtoupper((string) ($tr['kode_bku'] ?? '').' '.($tr['uraian'] ?? ''));
        $val = (float) ($tr['saldo'] ?? 0);
        if (str_contains($label, 'PPN')) {
            $ppnAmount += $val;
        } elseif (str_contains($label, 'PPH')) {
            $pphAmount += $val;
        }
    }

    if ($ppnAmount <= 0 && ! empty($snapPajak['ppn'])) {
        $ppnAmount = (float) $snapPajak['ppn'];
    }
    if ($pphAmount <= 0) {
        $pphAmount = (float) (($snapPajak['pph_21'] ?? 0) + ($snapPajak['pph_22'] ?? 0) + ($snapPajak['pph_23'] ?? 0) + ($snapPajak['pph_4'] ?? 0));
    }

    $fiscalYear = $transaction->academic_year ?: ($transaction->transaction_date?->year ?? date('Y'));
    $recipientName = $effective['penyedia']['nama'] ?: ($effective['nota']['nama_toko'] ?: '........................................');
    $leaderTitle = $institution?->resolvedLeaderTitle() ?? 'Kepala Sekolah';
    $isHonorBranch = ($branch['branch'] ?? 'bkp_nota') === 'bkp_honor';
    $ackText = $config['receipt_ack_text']
        ?? ($isHonorBranch
            ? 'Uang tersebut sudah diterima dengan cukup baik'
            : 'Barang Tersebut Telah diterima dengan cukup baik');
@endphp

<div class="preview-sheet avoid-break">
    {{-- Opsional Kop Gambar / Logo di atas jika user mengaktifkan banner kop khusus --}}
    @if ($kopMode === 'image' && ! empty($assets['letterhead']))
        <div class="kop-box">
            <div class="kop-banner text-center">
                <img src="{{ $assets['letterhead'] }}" alt="Kop Sekolah">
            </div>
        </div>
    @elseif (! empty($assets['logo']) && ($config['show_letterhead'] ?? false))
        <div class="kop-box">
            <table class="kop-table">
                <tr>
                    <td width="14%" class="text-center">
                        <img src="{{ $assets['logo'] }}" alt="Logo" style="max-height: 54px; max-width: 54px;">
                    </td>
                    <td class="text-center">
                        <div class="kop-title">{{ $institution?->name ?? 'Lembaga Pendidikan' }}</div>
                        @if (! empty($config['letterhead_text']))
                            <p class="kop-sub">{!! nl2br(e($config['letterhead_text'])) !!}</p>
                        @elseif ($institution?->address || $institution?->npsn)
                            <p class="kop-sub">
                                {{ $institution?->npsn ? 'NPSN: '.$institution->npsn : '' }}
                                {{ $institution?->address ? ' • '.$institution->address : '' }}
                            </p>
                        @endif
                    </td>
                    <td width="14%"></td>
                </tr>
            </table>
        </div>
    @endif

    {{-- Kotak No BKP kanan atas --}}
    <table width="100%" style="border-collapse: collapse;">
        <tr>
            <td width="64%"></td>
            <td width="36%" class="text-right">
                <div class="bkp-no-box">
                    No BKP : {{ $effective['bkp']['receipt_number'] ?: '' }}
                </div>
            </td>
        </tr>
    </table>

    <div class="bkp-heading">BUKTI KAS PENGELUARAN</div>

    {{-- Data BKP --}}
    <table class="bkp-meta">
        <tr>
            <td width="26%">Terima dari Bendahara</td>
            <td width="2%">:</td>
            <td width="72%"><strong>{{ $institution?->name ?? 'Lembaga Pendidikan' }}</strong></td>
        </tr>
        <tr>
            <td>Uang Sejumlah</td>
            <td>:</td>
            <td class="bkp-line">{{ $terbilang }}</td>
        </tr>
        <tr>
            <td style="padding-top: 8px;">Untuk Pembayaran</td>
            <td style="padding-top: 8px;">:</td>
            <td class="bkp-line" style="padding-top: 8px;">{{ $effective['bkp']['description'] }}</td>
        </tr>
        @if (! empty($effective['bkp']['kode_rekening']) || ! empty($effective['bkp']['sumber_dana']))
            <tr>
                <td></td>
                <td></td>
                <td class="bkp-line muted">
                    {{ $effective['bkp']['sumber_dana'] ? $effective['bkp']['sumber_dana'].' • ' : '' }}
                    {{ $effective['bkp']['kode_rekening'] ? 'Rek. '.$effective['bkp']['kode_rekening'] : '' }}
                </td>
            </tr>
        @endif
        <tr>
            <td style="padding-top: 10px;"><strong><em>TERBILANG &nbsp;&nbsp;&nbsp; Rp</em></strong></td>
            <td style="padding-top: 10px;">:</td>
            <td class="bkp-line" style="padding-top: 10px;">
                <strong>{{ \App\Support\Format::rupiah($effective['bkp']['amount'], false) }},-</strong>
            </td>
        </tr>
    </table>

    {{-- Tanggal kanan atas TTD --}}
    <div class="text-right" style="margin-top: 10px; margin-bottom: 4px;">
        {{ $cityPrefix }}{{ $tanggalDokumen }}
    </div>

    {{-- 3 Kolom Tanda Tangan: Kepala Sekolah | Bendahara | Yang Menerima --}}
    @if ($showSig)
        <table class="ttd" style="margin-top: 4px;">
            <tr>
                <td width="34%">
                    Mengetahui dan Menyetujui :<br>
                    {{ $leaderTitle }}
                    <div class="ttd-visual">
                        @if ($showStamp && $stampPos === 'left')
                            <img src="{{ $assets['stamp'] }}" alt="Stempel Sekolah" class="stamp-img">
                        @endif
                        @if (! empty($assets['principal_signature']))
                            <img src="{{ $assets['principal_signature'] }}" alt="TTD Kepala Sekolah" class="sig-img">
                        @endif
                    </div>
                    <strong style="text-decoration: underline;">{{ $institution?->principal_name ?: '.........................' }}</strong><br>
                    <span class="muted">
                        @if ($showNip)
                            NIP. {{ $institution?->principal_nip ?: '' }}
                        @endif
                    </span>
                </td>

                <td width="33%">
                    Lunas dibayar :<br>
                    Bendahara,
                    <div class="ttd-visual">
                        @if ($showStamp && $stampPos === 'center')
                            <img src="{{ $assets['stamp'] }}" alt="Stempel Sekolah" class="stamp-img">
                        @endif
                        @if (! empty($assets['treasurer_signature']))
                            <img src="{{ $assets['treasurer_signature'] }}" alt="TTD Bendahara" class="sig-img">
                        @endif
                    </div>
                    <strong style="text-decoration: underline;">{{ $institution?->treasurer_name ?: '.........................' }}</strong><br>
                    <span class="muted">
                        @if ($showNip)
                            NIP. {{ $institution?->treasurer_nip ?: '' }}
                        @endif
                    </span>
                </td>

                <td width="33%">
                    &nbsp;<br>
                    Yang Menerima,
                    <div class="ttd-visual">
                        @if ($showStamp && $stampPos === 'right')
                            <img src="{{ $assets['stamp'] }}" alt="Stempel" class="stamp-img">
                        @endif
                    </div>
                    <strong>{{ $recipientName }}</strong><br>
                    <span class="muted">&nbsp;</span>
                </td>
            </tr>
        </table>
    @endif

    {{-- Kotak Footer 3 Kolom: Penerimaan Barang | Pajak PPn/PPh | Pembukuan --}}
    <table class="bkp-footer-box">
        <tr>
            <td width="35%" class="text-center" style="vertical-align: middle;">
                @if ($isHonorBranch && str_contains(strtolower($ackText), 'uang tersebut'))
                    Uang tersebut sudah diterima<br>
                    dengan cukup baik
                @elseif (str_contains(strtolower($ackText), 'dengan cukup baik'))
                    {{ trim(str_ireplace('dengan cukup baik', '', $ackText)) }}<br>
                    dengan cukup baik
                @else
                    {!! nl2br(e($ackText)) !!}
                @endif
            </td>
            <td width="30%">
                Telah dipungut :<br>
                PPn = Rp {{ $ppnAmount > 0 ? \App\Support\Format::rupiah($ppnAmount, false) : '………………' }}<br>
                PPh = Rp {{ $pphAmount > 0 ? \App\Support\Format::rupiah($pphAmount, false) : '………………' }}<br>
                &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;= Rp ………………
            </td>
            <td width="35%">
                Telah dibukukan :<br>
                BK. Tgl : {{ $tanggalDokumen }}<br>
                BKP Pasal : {{ $effective['bkp']['kode_rekening'] ?: '………………….' }}<br>
                Tahun Anggaran : {{ $fiscalYear }}
            </td>
        </tr>
    </table>

    @if (! empty($config['footer_text']))
        <div class="doc-footer">{{ $config['footer_text'] }}</div>
    @endif
</div>
