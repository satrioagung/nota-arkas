@php
    $storeName = $effective['nota']['nama_toko'] ?: ($effective['penyedia']['nama'] ?: 'Toko / Penyedia');
    $storeAddress = $effective['nota']['alamat_toko'] ?: ($effective['penyedia']['address'] ?? '');
    $storePhone = $effective['nota']['no_telp'] ?: ($effective['penyedia']['hp'] ?? '');
    $storeOwner = $effective['penyedia']['owner'] ?: $storeName;
    $showStoreStamp = (bool) ($config['show_store_stamp'] ?? true);
    $storeStampImg = $assets['store_stamp'] ?? null;

    $rawDate = $effective['nota']['tanggal_nota'] ?? $transaction->transaction_date;
    $cityPrefix = ! empty($config['city']) ? $config['city'].', ' : '';
    $schoolName = $institution?->name ?? 'Sekolah';
    $fiscalYear = $effective['bkp']['academic_year'] ?: ($transaction->transaction_date?->year ?? date('Y'));
    $showSig = (bool) ($config['show_signatures'] ?? true);

    $items = $transaction->items;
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
                <div>Kepala {{ $schoolName }}</div>
                <div>Di Tempat</div>
            </td>
        </tr>
    </table>

    <div style="border-top: 2px solid #111827; margin-bottom: 12px;"></div>

    <div class="doc-title">SURAT PENAWARAN</div>

    <div style="margin-bottom: 10px; font-size: 9.5pt;">
        <div>Kepada Yth. {{ $institution?->resolvedLeaderTitle() ?? 'Kepala Sekolah' }}</div>
        <div><strong>{{ $schoolName }}</strong></div>
        <div>Dengan Hormat,</div>
    </div>

    <p style="margin: 0 0 8px 0; text-align: justify; text-indent: 28px; font-size: 9.5pt;">
        Dengan mengucapkan rasa syukur kehadirat Tuhan Yang Maha Esa karena senantiasa melimpahkan rahmat dan hidayah-Nya kepada kita semua sehingga masih dalam keadaan sehat walafiat dan mampu melaksanakan pengadaan barang dan jasa dengan penuh tanggung jawab.
    </p>

    @php
        $fundName = $effective['bkp']['sumber_dana'] ?: 'BOS';
    @endphp
    <p style="margin: 0 0 10px 0; text-align: justify; text-indent: 28px; font-size: 9.5pt;">
        Berkaitan dengan adanya program pengadaan barang dengan menggunakan Dana {{ $fundName }} tahun {{ $fiscalYear }}. Adapun rincian barang yang kami tawarkan sebagai berikut:
    </p>

    <table class="items" style="margin: 6px auto 12px auto;">
        <thead>
            <tr>
                <th width="8%" class="text-center">NO</th>
                <th width="56%">NAMA BARANG / URAIAN</th>
                <th width="16%" class="text-center">SATUAN</th>
                <th width="20%" class="text-right">HARGA</th>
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
                    </tr>
                @endforeach
            @else
                <tr>
                    <td class="text-center">1</td>
                    <td>{{ $effective['bkp']['description'] }}</td>
                    <td class="text-center">Paket</td>
                    <td class="text-right">{{ \App\Support\Format::rupiah($effective['bkp']['amount']) }}</td>
                </tr>
            @endif

            @for ($b = 0; $b < $blankRows; $b++)
                <tr>
                    <td class="text-center">{{ $renderedCount + $b + 1 }}</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                </tr>
            @endfor
        </tbody>
    </table>

    <p style="margin: 0 0 6px 0; font-size: 9.5pt;">
        Menyelaraskan dengan program pemerintah tersebut, maka kami mengajukan penawaran dalam rangka pengadaan barang di sekolah yang Bapak/Ibu pimpin. Untuk informasi lebih lanjut dapat menghubungi marketing kami :
    </p>

    <table style="margin: 4px auto 10px auto; width: 55%; border-collapse: collapse; font-size: 9.5pt;">
        <tr>
            <td width="30%" style="padding: 2px 0;">Nama</td>
            <td width="5%">:</td>
            <td><strong>{{ $storeOwner }}</strong></td>
        </tr>
        <tr>
            <td style="padding: 2px 0;">No Telp</td>
            <td>:</td>
            <td>{{ $storePhone ?: '-' }}</td>
        </tr>
    </table>

    <p style="margin: 0 0 12px 0; font-size: 9.5pt;">
        Demikian penawaran ini kami sampaikan, besar harapan kami dapat membantu Bapak/Ibu dalam menyalurkan Anggaran BOS khususnya dalam pengadaan di sekolah.
    </p>

    @if ($showSig)
        <table class="ttd" style="margin-top: 10px;">
            <tr>
                <td width="55%"></td>
                <td width="45%">
                    <div>{{ $cityPrefix }}{{ \App\Support\Format::tanggal($rawDate) }}</div>
                    <div>Hormat Kami,</div>
                    <div class="ttd-visual">
                        @if ($showStoreStamp && $storeStampImg)
                            <img src="{{ $storeStampImg }}" alt="Stempel Toko" class="stamp-img">
                        @endif
                    </div>
                    <div class="font-bold">{{ $storeOwner }}</div>
                </td>
            </tr>
        </table>
    @endif
</div>
