@php
    $kopMode = $config['letterhead_mode'] ?? 'auto';
    $showLetterhead = (bool) ($config['show_letterhead'] ?? true);
    $showSig = (bool) ($config['show_signatures'] ?? true);
    $showStamp = (bool) ($config['show_stamp'] ?? false) && ! empty($assets['stamp']);
    $showNip = (bool) ($config['show_nip'] ?? true);

    $storeName = $effective['nota']['nama_toko'] ?: ($effective['penyedia']['nama'] ?: 'Toko / Penyedia');
    $storeAddress = $effective['nota']['alamat_toko'] ?: ($effective['penyedia']['address'] ?? 'Di Tempat');

    $rawDate = $effective['nota']['tanggal_nota'] ?? $transaction->transaction_date;
    $cityPrefix = ! empty($config['city']) ? $config['city'].', ' : '';
    $schoolName = $institution?->name ?? 'Sekolah';
    $principalName = $institution?->principal_name ?: '........................................';
    $principalNip = $institution?->principal_nip ?: '-';

    $items = $transaction->items;
    $totalQty = $items->isNotEmpty() ? (float) $items->sum('quantity') : 1.0;
    $totalAmount = (float) ($effective['nota']['total'] ?? $effective['bkp']['amount']);
    $minRows = max(1, (int) ($config['min_rows'] ?? 5));
    $renderedCount = $items->isNotEmpty() ? $items->count() : 1;
    $blankRows = max(0, $minRows - $renderedCount);
@endphp

<div class="preview-sheet avoid-break">
    {{-- Kop Sekolah --}}
    @if ($showLetterhead)
        @if ($kopMode === 'image' && ! empty($assets['letterhead']))
            <div class="kop-box">
                <div class="kop-banner text-center">
                    <img src="{{ $assets['letterhead'] }}" alt="Kop Sekolah">
                </div>
            </div>
        @else
            <div class="kop-box">
                <table class="kop-table">
                    <tr>
                        @if (! empty($assets['logo']))
                            <td width="14%" class="text-center">
                                <img src="{{ $assets['logo'] }}" alt="Logo Sekolah" style="max-height: 56px; max-width: 56px;">
                            </td>
                        @endif
                        <td class="text-center">
                            <div class="kop-title">{{ $schoolName }}</div>
                            @if (! empty($config['letterhead_text']))
                                <p class="kop-sub">{!! nl2br(e($config['letterhead_text'])) !!}</p>
                            @elseif ($institution?->address || $institution?->npsn)
                                <p class="kop-sub">
                                    {{ $institution?->npsn ? 'NPSN: '.$institution->npsn : '' }}
                                    {{ $institution?->address ? ' • '.$institution->address : '' }}
                                </p>
                            @endif
                        </td>
                        @if (! empty($assets['logo']))
                            <td width="14%"></td>
                        @endif
                    </tr>
                </table>
            </div>
        @endif
    @endif

    <div class="text-right" style="margin-bottom: 10px; font-size: 9.5pt;">
        {{ $cityPrefix }}{{ \App\Support\Format::tanggal($rawDate) }}
    </div>

    {{-- Header Nomor Surat & Tujuan --}}
    <table width="100%" style="border-collapse: collapse; margin-bottom: 12px; font-size: 9.5pt;">
        <tr>
            <td width="55%" style="vertical-align: top;">
                <table style="border-collapse: collapse; width: 100%;">
                    <tr>
                        <td width="24%" style="padding: 2px 0;">Nomor</td>
                        <td width="4%">:</td>
                        <td>{{ $docNumber ?: '...... / ...... / ......' }}</td>
                    </tr>
                    <tr>
                        <td style="padding: 2px 0;">Lampiran</td>
                        <td>:</td>
                        <td>-</td>
                    </tr>
                    <tr>
                        <td style="padding: 2px 0;">Perihal</td>
                        <td>:</td>
                        <td><strong>Pesanan Barang / {{ $effective['bkp']['description'] }}</strong></td>
                    </tr>
                </table>
            </td>
            <td width="45%" style="vertical-align: top;">
                <div>Kepada Yth,</div>
                <div>Pimpinan <strong>{{ $storeName }}</strong></div>
                <div>Di</div>
                <div>{{ $storeAddress }}</div>
            </td>
        </tr>
    </table>

    <p style="margin: 0 0 8px 0; font-size: 9.5pt;">
        Dengan Hormat,<br>
        Mohon dapat dikirim pesanan dari sekolah kami, dengan rincian sebagai berikut:
    </p>

    <table class="items">
        <thead>
            <tr>
                <th width="6%" class="text-center">NO</th>
                <th width="40%">NAMA BARANG / URAIAN</th>
                <th width="12%" class="text-center">SATUAN</th>
                <th width="16%" class="text-right">HARGA</th>
                <th width="9%" class="text-center">VOL</th>
                <th width="17%" class="text-right">JUMLAH</th>
            </tr>
        </thead>
        <tbody>
            @if ($items->isNotEmpty())
                @foreach ($items as $idx => $item)
                    <tr>
                        <td class="text-center">{{ $idx + 1 }}</td>
                        <td>{{ $item->item_name }}</td>
                        <td class="text-center">{{ $item->unit ?: '-' }}</td>
                        <td class="text-right">{{ \App\Support\Format::rupiah($item->unit_price) }}</td>
                        <td class="text-center">{{ rtrim(rtrim(number_format((float) $item->quantity, 3, ',', '.'), '0'), ',') }}</td>
                        <td class="text-right">{{ \App\Support\Format::rupiah($item->subtotal) }}</td>
                    </tr>
                @endforeach
            @else
                <tr>
                    <td class="text-center">1</td>
                    <td>{{ $effective['bkp']['description'] }}</td>
                    <td class="text-center">Paket</td>
                    <td class="text-right">{{ \App\Support\Format::rupiah($totalAmount) }}</td>
                    <td class="text-center">1</td>
                    <td class="text-right">{{ \App\Support\Format::rupiah($totalAmount) }}</td>
                </tr>
            @endif

            @for ($b = 0; $b < $blankRows; $b++)
                <tr>
                    <td class="text-center">{{ $renderedCount + $b + 1 }}</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                </tr>
            @endfor
        </tbody>
        <tfoot>
            <tr>
                <th colspan="4" class="text-center">TOTAL KESELURUHAN</th>
                <th class="text-center">{{ rtrim(rtrim(number_format($totalQty, 3, ',', '.'), '0'), ',') }}</th>
                <th class="text-right">{{ \App\Support\Format::rupiah($totalAmount) }}</th>
            </tr>
        </tfoot>
    </table>

    <table class="meta" style="margin: 8px 0 10px 60px; width: 85%;">
        <tr>
            <td width="24%">Nama Pemesan</td>
            <td width="3%">:</td>
            <td>{{ $principalName }}</td>
        </tr>
        <tr>
            <td>Sekolah</td>
            <td>:</td>
            <td><strong>{{ $schoolName }}</strong></td>
        </tr>
        <tr>
            <td>Alamat Sekolah</td>
            <td>:</td>
            <td>{{ $institution?->address ?: '-' }}</td>
        </tr>
        <tr>
            <td>Telp / HP</td>
            <td>:</td>
            <td>{{ $institution?->phone ?: '-' }}</td>
        </tr>
    </table>

    <p style="margin: 6px 0 12px 0; font-size: 9.5pt;">
        Demikian surat pesanan kami sampaikan dan terima kasih.
    </p>

    @if ($showSig)
        <table class="ttd" style="margin-top: 10px;">
            <tr>
                <td width="55%"></td>
                <td width="45%">
                    <div>{{ $institution?->resolvedLeaderTitle() ?? 'Kepala Sekolah' }}</div>
                    <div><strong>{{ $schoolName }}</strong></div>
                    <div class="ttd-visual">
                        @if ($showStamp)
                            <img src="{{ $assets['stamp'] }}" alt="Stempel" class="stamp-img">
                        @endif
                        @if (! empty($assets['signature']))
                            <img src="{{ $assets['signature'] }}" alt="TTD Kepsek" class="sig-img">
                        @endif
                    </div>
                    <div class="font-bold">( {{ $principalName }} )</div>
                    @if ($showNip)
                        <div>NIP. {{ $principalNip }}</div>
                    @endif
                </td>
            </tr>
        </table>
    @endif
</div>
