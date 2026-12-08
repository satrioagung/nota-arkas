@php
    $storeName = $effective['nota']['nama_toko'] ?: ($effective['penyedia']['nama'] ?: 'Toko / Penyedia');
    $storeAddress = $effective['nota']['alamat_toko'] ?: ($effective['penyedia']['address'] ?? '');
    $storePhone = $effective['nota']['no_telp'] ?: ($effective['penyedia']['hp'] ?? '');
    $storeOwner = $effective['penyedia']['owner'] ?: $storeName;
    $showStoreStamp = (bool) ($config['show_store_stamp'] ?? true);
    $storeStampImg = $assets['store_stamp'] ?? null;

    $rawDate = $effective['nota']['tanggal_nota'] ?? $transaction->transaction_date;
    $cityPrefix = ! empty($config['city']) ? $config['city'].', ' : '';
    $recipientName = $institution?->principal_name ?: ($institution?->resolvedLeaderTitle() ?? 'Kepala Sekolah');
    $leaderTitle = $institution?->resolvedLeaderTitle() ?? 'Kepala Sekolah';
    $schoolName = $institution?->name ?? 'Sekolah';
    $schoolAddress = $institution?->address ?: '-';
    $schoolPhone = $institution?->phone ?: '-';

    $showSig = (bool) ($config['show_signatures'] ?? true);
    $items = $transaction->items;
    $totalQty = $items->isNotEmpty() ? (float) $items->sum('quantity') : 1.0;
    $totalAmount = (float) ($effective['nota']['total'] ?? $effective['bkp']['amount']);
    $minRows = max(1, (int) ($config['min_rows'] ?? 5));
    $renderedCount = $items->isNotEmpty() ? $items->count() : 1;
    $blankRows = max(0, $minRows - $renderedCount);
@endphp

<div class="preview-sheet avoid-break">
    {{-- Kop Penyedia & Tujuan Kanan Atas --}}
    <table width="100%" style="border-collapse: collapse; margin-bottom: 6px;">
        <tr>
            <td width="58%" style="vertical-align: top;">
                <div style="font-size: 13pt; font-weight: bold; color: #111827;">{{ $storeName }}</div>
                @if ($storeAddress)
                    <div style="font-size: 9pt; color: #374151; margin-top: 2px;">{{ $storeAddress }}</div>
                @endif
                @if ($storePhone)
                    <div style="font-size: 9pt; font-weight: bold; color: #111827; margin-top: 2px;">No Hp {{ $storePhone }}</div>
                @endif
            </td>
            <td width="42%" style="vertical-align: top; font-size: 9.5pt;">
                <div>{{ $cityPrefix }}{{ \App\Support\Format::tanggal($rawDate) }}</div>
                <div style="margin-top: 2px;">Kepada Yth,</div>
                <div>{{ $leaderTitle }} {{ $schoolName }}</div>
                <div>Di Tempat</div>
            </td>
        </tr>
    </table>

    <div style="border-top: 2px solid #111827; margin-bottom: 12px;"></div>

    <div class="doc-title">BERITA ACARA SERAH TERIMA</div>

    <div style="margin-bottom: 10px; font-size: 9.5pt;">
        <div>Kepada Yth,</div>
        <div>{{ $leaderTitle }} {{ $schoolName }}</div>
        <div>Di Tempat</div>
    </div>

    <div style="margin-bottom: 4px; font-size: 9.5pt;">Yang bertanda tangan di bawah ini:</div>
    <table class="meta" style="margin-bottom: 8px;">
        <tr>
            <td width="22%">Nama</td>
            <td width="3%">:</td>
            <td width="75%"><strong>{{ $recipientName }}</strong></td>
        </tr>
        <tr>
            <td>Nama {{ ($institution?->isManualMode() ?? false) ? 'Lembaga' : 'Sekolah' }}</td>
            <td>:</td>
            <td><strong>{{ $schoolName }}</strong></td>
        </tr>
        <tr>
            <td>Jabatan</td>
            <td>:</td>
            <td>{{ $leaderTitle }}</td>
        </tr>
        <tr>
            <td>Alamat</td>
            <td>:</td>
            <td>{{ $schoolAddress }}</td>
        </tr>
        <tr>
            <td>Telp/HP</td>
            <td>:</td>
            <td>{{ $schoolPhone }}</td>
        </tr>
    </table>

    <div style="margin-bottom: 6px; font-size: 9.5pt;">
        Dengan ini telah menerima barang-barang yang telah dipesan sebagai berikut
    </div>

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

    <p style="margin: 6px 0 12px 0; font-size: 9.5pt;">
        Barang-barang tersebut telah diterima dengan kondisi baik dan sesuai dengan jumlah yang dipesan.<br>
        Demikian berita acara ini kami buat dengan sebenarnya, untuk dapat digunakan sebagaimana mestinya.
    </p>

    @if ($showSig)
        <table class="ttd" style="margin-top: 14px;">
            <tr>
                <td width="50%">
                    <div>&nbsp;</div>
                    <div>Pengirim,</div>
                    <div class="ttd-visual">
                        @if ($showStoreStamp && $storeStampImg)
                            <img src="{{ $storeStampImg }}" alt="Stempel Toko" class="stamp-img">
                        @endif
                    </div>
                    <div class="font-bold">( {{ $storeOwner }} )</div>
                </td>
                <td width="50%">
                    <div>{{ $cityPrefix }}{{ \App\Support\Format::tanggal($rawDate) }}</div>
                    <div>Penerima,</div>
                    <div class="ttd-visual">
                        @if (! empty($assets['signature']))
                            <img src="{{ $assets['signature'] }}" alt="TTD Penerima" class="sig-img">
                        @endif
                    </div>
                    <div class="font-bold">( {{ $recipientName }} )</div>
                </td>
            </tr>
        </table>
    @endif
</div>
