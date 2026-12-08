@php
    $kopMode = $config['letterhead_mode'] ?? 'auto';
    $kopPos = $config['kop_position'] ?? 'center';
    $showStamp = (bool) ($tplConfig['show_stamp'] ?? $config['show_stamp'] ?? false) && ! empty($assets['stamp']);
    $showSig = (bool) ($tplConfig['show_signatures'] ?? $config['show_signatures'] ?? true);
    $showNip = (bool) ($config['show_nip'] ?? true);
    $sigMode = $tplConfig['signature_mode'] ?? 'institution_and_penyedia';
    $cityPrefix = ! empty($config['city']) ? $config['city'].', ' : '';
    $schema = is_array($template->field_schema) ? $template->field_schema : [];
@endphp

<div class="preview-sheet avoid-break">
    @if (! empty($tplConfig['show_letterhead'] ?? true))
        <div class="kop-box">
            @if ($kopMode === 'image' && ! empty($assets['letterhead']))
                <div class="kop-banner text-center">
                    <img src="{{ $assets['letterhead'] }}" alt="Kop Sekolah">
                </div>
            @elseif ($kopPos === 'left' && ! empty($assets['logo']))
                <table class="kop-table">
                    <tr>
                        <td width="16%" class="text-left">
                            <img src="{{ $assets['logo'] }}" alt="Logo" style="max-height: 64px; max-width: 64px;">
                        </td>
                        <td width="84%" class="text-left">
                            <div class="kop-title">{{ $institution?->name ?? 'Lembaga Pendidikan' }}</div>
                            <p class="kop-sub">
                                {{ $institution?->npsn ? 'NPSN: '.$institution->npsn : '' }}
                                {{ $institution?->address ? ' • '.$institution->address : '' }}
                            </p>
                        </td>
                    </tr>
                </table>
            @else
                <div class="text-center">
                    @if (! empty($assets['logo']))
                        <img src="{{ $assets['logo'] }}" alt="Logo" style="max-height: 54px; margin-bottom: 4px;">
                    @endif
                    <div class="kop-title">{{ $institution?->name ?? 'Lembaga Pendidikan' }}</div>
                    <p class="kop-sub">
                        {{ $institution?->npsn ? 'NPSN: '.$institution->npsn : '' }}
                        {{ $institution?->address ? ' • '.$institution->address : '' }}
                    </p>
                </div>
            @endif
        </div>
    @endif

    <div class="doc-title">{{ $tplConfig['header_title'] ?? $template->template_name }}</div>

    @if (! empty($tplConfig['intro_text']))
        <p style="margin-bottom: 12px;">{!! nl2br(e($tplConfig['intro_text'])) !!}</p>
    @endif

    <table class="meta">
        <tr>
            <td width="28%">Nomor Bukti Transaksi</td>
            <td width="2%">:</td>
            <td width="70%"><strong>{{ $transaction->receipt_number ?: '-' }}</strong> ({{ $tanggalDokumen }})</td>
        </tr>
        <tr>
            <td>Uraian Belanja</td>
            <td>:</td>
            <td>{{ $effective['bkp']['description'] ?? $transaction->description }}</td>
        </tr>
        <tr>
            <td>Nilai Transaksi</td>
            <td>:</td>
            <td><strong>{{ \App\Support\Format::rupiah($effective['bkp']['amount'] ?? $transaction->amount) }}</strong> ({{ $terbilang }})</td>
        </tr>
        @if (! empty($effective['penyedia']['nama']))
            <tr>
                <td>Penyedia / Pihak Terkait</td>
                <td>:</td>
                <td>{{ $effective['penyedia']['nama'] }}</td>
            </tr>
        @endif
    </table>

    @if ($schema !== [])
        <table class="items">
            <thead>
                <tr>
                    <th width="34%">Keterangan / Parameter</th>
                    <th width="66%">Isian Dokumen</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($schema as $field)
                    @php
                        $key = $field['key'] ?? '';
                        $val = $fieldData[$key] ?? '';
                        $type = $field['type'] ?? 'text';
                        $display = match ($type) {
                            'date' => $val !== '' ? \App\Support\Format::tanggal($val) : '-',
                            'number' => is_numeric($val) ? number_format((float) $val, 0, ',', '.') : ($val !== '' ? $val : '-'),
                            default => $val !== '' ? $val : '-',
                        };
                    @endphp
                    <tr>
                        <td class="font-bold">{{ $field['label'] ?? $key }}</td>
                        <td>{!! nl2br(e((string) $display)) !!}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (! empty($tplConfig['closing_text']))
        <p style="margin-top: 10px;">{!! nl2br(e($tplConfig['closing_text'])) !!}</p>
    @endif

    @if ($showSig)
        <table class="ttd">
            <tr>
                @if ($sigMode === 'institution_and_penyedia' && ! empty($effective['penyedia']['nama']))
                    <td width="50%">
                        Pihak Kedua / Penyedia,<br>{{ $effective['penyedia']['nama'] }}
                        <div class="ttd-visual">
                            @if (! empty($assets['store_stamp']))
                                <img src="{{ $assets['store_stamp'] }}" alt="Stempel Penyedia" class="stamp-img">
                            @endif
                        </div>
                        <strong>{{ $effective['penyedia']['owner'] ?: $effective['penyedia']['nama'] }}</strong>
                    </td>
                    <td width="50%">
                        {{ $cityPrefix.$tanggalDokumen }}<br>Pihak Pertama / {{ $institution?->resolvedLeaderTitle() ?? 'Kepala Sekolah' }}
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
                @else
                    <td width="50%">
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
                    <td width="50%">
                        {{ $cityPrefix.$tanggalDokumen }}<br>Bendahara
                        <div class="ttd-visual">
                            @if (! empty($assets['treasurer_signature']))
                                <img src="{{ $assets['treasurer_signature'] }}" alt="TTD Bendahara" class="sig-img">
                            @endif
                        </div>
                        <strong>{{ $institution?->treasurer_name ?: '.........................' }}</strong><br>
                        <span class="muted">{{ ($showNip && $institution?->treasurer_nip) ? 'NIP. '.$institution->treasurer_nip : '' }}</span>
                    </td>
                @endif
            </tr>
        </table>
    @endif
</div>
