<div class="preview-sheet">
    <div class="kop-box text-center">
        <div class="kop-title" style="font-size: 12pt;">Lampiran Foto Dokumentasi</div>
        <p class="kop-sub">
            No. Bukti: <strong>{{ $effective['bkp']['receipt_number'] ?: '-' }}</strong> •
            {{ $institution?->name ?? 'Lembaga' }} •
            {{ count($photos) }} Foto (Sesuai Urutan Upload)
        </p>
    </div>

    @foreach (array_chunk($photos, 2) as $rowChunk)
        <table class="photo-grid avoid-break">
            <tr>
                @foreach ($rowChunk as $photo)
                    <td width="50%" class="photo-card">
                        <img src="{{ $photo['src'] }}" alt="{{ $photo['description'] ?: $photo['original_filename'] }}">
                        <div class="photo-caption">
                            <strong>Foto #{{ $photo['order'] }}</strong>
                            @if (! empty($photo['description']))
                                — {{ $photo['description'] }}
                            @elseif (! empty($photo['original_filename']))
                                — {{ $photo['original_filename'] }}
                            @endif
                        </div>
                    </td>
                @endforeach
                @if (count($rowChunk) === 1)
                    <td width="50%"></td>
                @endif
            </tr>
        </table>
    @endforeach
</div>
