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
@endphp

<div class="preview-sheet avoid-break">
    {{-- HEADER NOTA BERDASARKAN STYLE --}}
    @if ($notaStyle === 'sederhana')
        <div class="nota-header-simple">
            <div style="font-size: 13pt; font-weight: bold;">NOTA PEMBELIAN</div>
            <div class="muted">{{ $storeName }}{{ $storeAddress ? ' — '.$storeAddress : '' }}</div>
        </div>
    @elseif ($notaStyle === 'identitas_penyedia')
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
    @else
        {{-- Style Default: kop_toko --}}
        <div class="nota-header-kop">
            @if (! empty($storeKop))
                <div style="font-size: 12pt; font-weight: bold;">{!! nl2br(e($storeKop)) !!}</div>
                @if ($storeAddress || $storePhone || $storeNpwp)
                    <div class="muted" style="margin-top: 2px;">
                        {{ $storeAddress }}
                        {{ $storePhone ? ' • Telp: '.$storePhone : '' }}
                        {{ $storeNpwp ? ' • NPWP: '.$storeNpwp : '' }}
                    </div>
                @endif
            @else
                <strong style="font-size: 13pt;">{{ $storeName }}</strong><br>
                <span class="muted">
                    {{ $storeAddress }}
                    {{ $storePhone ? ' • Telp: '.$storePhone : '' }}
                    {{ $storeNpwp ? ' • NPWP: '.$storeNpwp : '' }}
                </span>
            @endif
        </div>
    @endif

    <table class="meta">
        <tr>
            <td width="20%">No. Nota</td>
            <td width="2%">:</td>
            <td width="34%"><strong>{{ $docNumber }}</strong></td>
            <td width="18%">Tanggal Nota</td>
            <td width="2%">:</td>
            <td width="24%">{{ \App\Support\Format::tanggal($effective['nota']['tanggal_nota'] ?? $transaction->transaction_date) }}</td>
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
</div>
