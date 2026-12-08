<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Dokumen {{ $effective['bkp']['receipt_number'] ?? '-' }}</title>
    @include('documents.partials.styles')
</head>
<body>
    @if (in_array('bkp', $sections ?? ['bkp'], true))
        @include('documents.partials.bkp')
    @endif

    @if (in_array('nota', $sections ?? [], true))
        @if (in_array('bkp', $sections ?? [], true))
            <div class="page-break"></div>
        @endif
        @if (($branch['branch'] ?? 'bkp_nota') === 'bkp_honor')
            @include('documents.partials.honor')
        @else
            @include('documents.partials.nota')
        @endif
    @endif

    @if (in_array('bast', $sections ?? [], true))
        @if (in_array('bkp', $sections ?? [], true) || in_array('nota', $sections ?? [], true))
            <div class="page-break"></div>
        @endif
        @include('documents.partials.bast')
    @endif

    @if (in_array('surat_pesanan', $sections ?? [], true))
        @if (in_array('bkp', $sections ?? [], true) || in_array('nota', $sections ?? [], true) || in_array('bast', $sections ?? [], true))
            <div class="page-break"></div>
        @endif
        @include('documents.partials.surat-pesanan')
    @endif

    @if (in_array('surat_penawaran', $sections ?? [], true))
        @if (in_array('bkp', $sections ?? [], true) || in_array('nota', $sections ?? [], true) || in_array('bast', $sections ?? [], true) || in_array('surat_pesanan', $sections ?? [], true))
            <div class="page-break"></div>
        @endif
        @include('documents.partials.surat-penawaran')
    @endif

    @if (in_array('photos', $sections ?? [], true) && ! empty($photos))
        <div class="page-break"></div>
        @include('documents.partials.photos')
    @endif

    @if (in_array('custom', $sections ?? [], true) && ! empty($customAttachments))
        @foreach ($customAttachments as $customAttachment)
            @if ($customAttachment->template)
                <div class="page-break"></div>
                @include('documents.partials.custom', [
                    'template' => $customAttachment->template,
                    'tplConfig' => is_array($customAttachment->template->configuration) ? $customAttachment->template->configuration : [],
                    'fieldData' => is_array($customAttachment->field_data) ? $customAttachment->field_data : [],
                ])
            @endif
        @endforeach
    @endif
</body>
</html>
