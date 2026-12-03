@php
    $notaStyle = $config['nota_style'] ?? 'kop_toko';
    $storeName = $effective['nota']['nama_toko'] ?: ($effective['penyedia']['nama'] ?: 'Toko / Penyedia');
    $storeAddress = $effective['nota']['alamat_toko'] ?: ($effective['penyedia']['address'] ?? '');
    $storePhone = $effective['nota']['no_telp'] ?: ($effective['penyedia']['hp'] ?? '');
    $storeNpwp = $effective['nota']['npwp'] ?: ($effective['penyedia']['npwp'] ?? '');
    $storeOwner = $effective['penyedia']['owner'] ?? null;
    $storeDesc = $effective['penyedia']['deskripsi'] ?? null;
    $storeKop = $effective['penyedia']['kop'] ?? null;
    $showStoreStamp = (bool) ($config['show_store_stamp'] ?? true);
    $storeStampImg = $assets['store_stamp'] ?? null;
    $storeStampText = (! $storeStampImg && ! empty($effective['penyedia']['stempel']) && ! str_contains((string) $effective['penyedia']['stempel'], '/'))
        ? $effective['penyedia']['stempel']
        : null;

    $rawDate = $effective['nota']['tanggal_nota'] ?? $transaction->transaction_date;
    $notaDateShort = $rawDate ? \Carbon\Carbon::parse($rawDate)->locale('id')->translatedFormat('d M Y') : '-';
@endphp

<div class="preview-sheet avoid-break">
    @if ($notaStyle === 'sederhana')
        {{-- GAYA 1: NOTA SEDERHANA --}}
        <div class="nota-header-simple">
            <div style="font-size: 13pt; font-weight: bold;">NOTA PEMBELIAN</div>
            <div class="muted">{{ $storeName }}{{ $storeAddress ? ' — '.$storeAddress : '' }}</div>
        </div>

        <table class="meta">
            <tr>
                <td width="20%">No. Nota</td>
                <td width="2%">:</td>
                <td width="34%"><strong>{{ $docNumber }}</strong></td>
                <td width="18%">Tanggal Nota</td>
                <td width="2%">:</td>
                <td width="24%">{{ \App\Support\Format::tanggal($rawDate) }}</td>
            </tr>
            <tr>
                <td>Kepada Yth.</td>
                <td>:</td>
                <td colspan="4"><strong>{{ $institution?->name ?? '-' }}</strong></td>
            </tr>
        </table>

        <table class="items">
            <thead>
                <tr>
                    <th width="6%" class="text-center">No</th>
                    <th width="42%">Nama Barang / Jasa</th>
                    <th width="11%" class="text-right">Jumlah</th>
                    <th width="11%">Satuan</th>
                    <th width="15%" class="text-right">Harga Satuan</th>
                    <th width="15%" class="text-right">Subtotal</th>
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
                <td width="50%">
                    Tanda Terima<br>
                    <div class="ttd-visual">
                        @if (! empty($assets['treasurer_signature']))
                            <img src="{{ $assets['treasurer_signature'] }}" alt="TTD" class="sig-img">
                        @endif
                    </div>
                    <strong>{{ $institution?->treasurer_name ?: '.........................' }}</strong>
                </td>
                <td width="50%">
                    Hormat Kami,<br>{{ $storeName }}
                    <div class="ttd-visual">
                        @if ($showStoreStamp && $storeStampImg)
                            <img src="{{ $storeStampImg }}" alt="Stempel Toko" class="stamp-img">
                        @endif
                    </div>
                    <strong>{{ $storeOwner ?: '.........................' }}</strong>
                </td>
            </tr>
        </table>
    @elseif ($notaStyle === 'identitas_penyedia')
        {{-- GAYA 3: NOTA DENGAN IDENTITAS PENYEDIA LENGKAP --}}
        <div class="nota-header-kop">
            <div style="font-size: 13pt; font-weight: bold; text-transform: uppercase;">{{ $storeName }}</div>
            @if ($storeKop)
                <div class="muted" style="margin-top: 2px;">{!! nl2br(e($storeKop)) !!}</div>
            @endif
        </div>
        <div class="nota-identity-box">
            <table width="100%" style="border-collapse: collapse; font-size: 9pt;">
                <tr>
                    <td width="22%">Pemilik / Usaha</td>
                    <td width="2%">:</td>
                    <td width="28%">{{ $storeOwner ?: '-' }} {{ $storeDesc ? '('.$storeDesc.')' : '' }}</td>
                    <td width="18%">No. Telepon</td>
                    <td width="2%">:</td>
                    <td width="28%">{{ $storePhone ?: '-' }}</td>
                </tr>
                <tr>
                    <td>Alamat Penyedia</td>
                    <td>:</td>
                    <td>{{ $storeAddress ?: '-' }}</td>
                    <td>NPWP</td>
                    <td>:</td>
                    <td>{{ $storeNpwp ?: '-' }}</td>
                </tr>
            </table>
        </div>

        <table class="meta">
            <tr>
                <td width="20%">No. Nota</td>
                <td width="2%">:</td>
                <td width="34%"><strong>{{ $docNumber }}</strong></td>
                <td width="18%">Tanggal Nota</td>
                <td width="2%">:</td>
                <td width="24%">{{ \App\Support\Format::tanggal($rawDate) }}</td>
            </tr>
            <tr>
                <td>Kepada Yth.</td>
                <td>:</td>
                <td colspan="4"><strong>{{ $institution?->name ?? '-' }}</strong>{{ $institution?->address ? ' — '.$institution->address : '' }}</td>
            </tr>
        </table>

        <table class="items">
            <thead>
                <tr>
                    <th width="6%" class="text-center">No</th>
                    <th width="42%">Nama Barang / Jasa</th>
                    <th width="11%" class="text-right">Jumlah</th>
                    <th width="11%">Satuan</th>
                    <th width="15%" class="text-right">Harga Satuan</th>
                    <th width="15%" class="text-right">Subtotal</th>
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

        <div class="box-terbilang">
            Terbilang: <strong>{{ ucfirst(\App\Support\Format::terbilang($effective['nota']['total'])) }}</strong>
        </div>

        <table class="ttd">
            <tr>
                <td width="50%">
                    Penerima Barang,<br>Bendahara
                    <div class="ttd-visual">
                        @if (! empty($assets['treasurer_signature']))
                            <img src="{{ $assets['treasurer_signature'] }}" alt="TTD Bendahara" class="sig-img">
                        @endif
                    </div>
                    <strong>{{ $institution?->treasurer_name ?: '.........................' }}</strong>
                </td>
                <td width="50%">
                    Hormat Kami,<br>{{ $storeName }}
                    <div class="ttd-visual">
                        @if ($showStoreStamp && $storeStampImg)
                            <img src="{{ $storeStampImg }}" alt="Stempel Toko" class="stamp-img">
                        @elseif ($showStoreStamp && $storeStampText)
                            <div style="display: inline-block; border: 1.5px solid #475569; padding: 3px 8px; font-size: 8pt; font-weight: bold; color: #334155;">
                                {{ $storeStampText }}
                            </div>
                        @endif
                    </div>
                    <strong>{{ $storeOwner ?: '.........................' }}</strong>
                </td>
            </tr>
        </table>
    @else
        {{-- GAYA DEFAULT (kop_toko): SESUAI TEMPLATE RESMI CEMERLANG PRINTING PDF --}}
        <div class="nota-outer-frame">
            <table width="100%" style="border-collapse: collapse;">
                <tr>
                    <td width="54%" style="vertical-align: top;">
                        <div class="nota-kop-boxed">
                            <div style="font-size: 13pt; font-weight: bold; text-transform: uppercase;">
                                {{ $storeName }}
                            </div>
                            @if (! empty($storeKop))
                                <div style="font-size: 9pt; font-style: italic; margin-top: 2px;">
                                    {!! nl2br(e($storeKop)) !!}
                                </div>
                            @elseif ($storeDesc || $storeAddress)
                                <div style="font-size: 9pt; font-style: italic; margin-top: 2px;">
                                    {{ trim(($storeDesc ? $storeDesc.' ' : '').$storeAddress) }}
                                </div>
                            @endif
                            @if ($storePhone)
                                <div style="font-size: 9pt; margin-top: 2px;">
                                    HP : {{ $storePhone }}
                                </div>
                            @endif
                        </div>
                    </td>
                    <td width="46%" style="vertical-align: top; padding-left: 12px;">
                        <div style="font-size: 9.5pt; line-height: 1.45;">
                            {{ $notaDateShort }}<br>
                            Kepada Yth,<br>
                            <strong>{{ $institution?->name ?? '-' }}</strong>
                        </div>
                        <div class="nota-bku-box">
                            No BKU &nbsp;&nbsp; : &nbsp;&nbsp; {{ $docNumber }}
                        </div>
                    </td>
                </tr>
            </table>

            @php
                $displayItems = $transaction->items->isNotEmpty()
                    ? $transaction->items->values()->all()
                    : [(object) [
                        'item_name' => $effective['bkp']['description'],
                        'quantity' => 1,
                        'unit' => 'Paket',
                        'unit_price' => $effective['bkp']['amount'],
                        'subtotal' => $effective['bkp']['amount'],
                    ]];
                $totalRows = max(10, count($displayItems));
            @endphp

            <table class="nota-official">
                <thead>
                    <tr>
                        <th width="7%" class="text-center">NO</th>
                        <th width="10%" class="text-center">QTY</th>
                        <th width="45%" class="text-left">Uraian</th>
                        <th width="19%" class="text-right">Harga Satuan</th>
                        <th width="19%" class="text-right">Jumlah Total</th>
                    </tr>
                </thead>
                <tbody>
                    @for ($r = 0; $r < $totalRows; $r++)
                        @php
                            $rowItem = $displayItems[$r] ?? null;
                        @endphp
                        <tr @class(['nota-row-alt' => $r % 2 === 1])>
                            <td class="text-center">{{ $r + 1 }}</td>
                            <td class="text-center">
                                @if ($rowItem)
                                    {{ rtrim(rtrim(number_format((float) $rowItem->quantity, 3, ',', '.'), '0'), ',') }}
                                @endif
                            </td>
                            <td>{{ $rowItem ? $rowItem->item_name : '' }}</td>
                            <td class="text-right">
                                @if ($rowItem)
                                    Rp{{ number_format((float) $rowItem->unit_price, 0, ',', '.') }}
                                @endif
                            </td>
                            <td class="text-right">
                                @if ($rowItem)
                                    Rp{{ number_format((float) $rowItem->subtotal, 0, ',', '.') }}
                                @endif
                            </td>
                        </tr>
                    @endfor
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4" class="text-center font-bold" style="border: 1px solid #111827;">TOTAL</td>
                        <td class="text-right font-bold" style="border: 1px solid #111827;">
                            Rp{{ number_format((float) $effective['nota']['total'], 0, ',', '.') }}
                        </td>
                    </tr>
                </tfoot>
            </table>

            <table class="ttd" style="margin-top: 24px;">
                <tr>
                    <td width="50%">
                        Tanda Terima
                        <div class="ttd-visual">
                            @if (! empty($assets['principal_signature']))
                                <img src="{{ $assets['principal_signature'] }}" alt="TTD" class="sig-img">
                            @elseif (! empty($assets['treasurer_signature']))
                                <img src="{{ $assets['treasurer_signature'] }}" alt="TTD" class="sig-img">
                            @endif
                        </div>
                        <strong>{{ $institution?->principal_name ?: ($institution?->treasurer_name ?: '.........................') }}</strong>
                    </td>
                    <td width="50%">
                        Yang Menerima
                        <div class="ttd-visual">
                            @if ($showStoreStamp && $storeStampImg)
                                <img src="{{ $storeStampImg }}" alt="Stempel Toko" class="stamp-img">
                            @elseif ($showStoreStamp && $storeStampText)
                                <div style="display: inline-block; border: 1.5px solid #475569; padding: 3px 8px; font-size: 8pt; font-weight: bold; color: #334155;">
                                    {{ $storeStampText }}
                                </div>
                            @endif
                        </div>
                        <strong>{{ $storeOwner ?: $storeName }}</strong>
                    </td>
                </tr>
            </table>
        </div>
    @endif
</div>
