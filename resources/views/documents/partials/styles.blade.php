@php
    $fontMap = [
        'dejavusans' => 'DejaVu Sans, sans-serif',
        'dejavuserif' => 'DejaVu Serif, serif',
        'dejavusansmono' => 'DejaVu Sans Mono, monospace',
    ];
    $fontCss = $fontMap[$config['font_family'] ?? 'dejavusans'] ?? 'DejaVu Sans, sans-serif';
    $fontSize = max(8, min(14, (int) ($config['font_size'] ?? 10)));
    $spacingKey = $config['element_spacing'] ?? 'normal';
    $gapSm = $spacingKey === 'compact' ? '6px' : ($spacingKey === 'spacious' ? '14px' : '10px');
    $gapMd = $spacingKey === 'compact' ? '10px' : ($spacingKey === 'spacious' ? '22px' : '15px');
    $gapTtd = $spacingKey === 'compact' ? '18px' : ($spacingKey === 'spacious' ? '34px' : '24px');
    $cellPad = $spacingKey === 'compact' ? '4px 6px' : ($spacingKey === 'spacious' ? '7px 9px' : '5px 7px');
@endphp

<style>
    body {
        font-family: {{ $fontCss }};
        font-size: {{ $fontSize }}pt;
        color: #111827;
        line-height: 1.45;
        margin: 0;
        padding: {{ !empty($isBrowserPreview) ? '18px' : '0' }};
        background: {{ !empty($isBrowserPreview) ? '#f1f5f9' : '#ffffff' }};
    }

    @if (!empty($isBrowserPreview))
    .preview-sheet {
        background: #ffffff;
        max-width: 780px;
        margin: 0 auto 20px auto;
        padding: 24px 28px;
        border: 1px solid #cbd5e1;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
    }
    @endif

    .page-break { page-break-before: always; }
    .avoid-break { page-break-inside: avoid; }

    .kop-box {
        border-bottom: 2.5px solid #111827;
        padding-bottom: {{ $gapSm }};
        margin-bottom: {{ $gapMd }};
    }
    .kop-banner img { width: 100%; max-height: 110px; object-fit: contain; }
    .kop-table { width: 100%; border-collapse: collapse; }
    .kop-table td { vertical-align: middle; }
    .kop-title { margin: 0; font-size: {{ $fontSize + 4 }}pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; }
    .kop-sub { margin: 3px 0 0 0; font-size: {{ max(8, $fontSize - 1) }}pt; color: #374151; }

    .doc-title {
        text-align: center;
        font-size: {{ $fontSize + 3 }}pt;
        font-weight: bold;
        text-transform: uppercase;
        text-decoration: underline;
        margin: {{ $gapSm }} 0 {{ $gapMd }} 0;
    }

    table.meta { width: 100%; border-collapse: collapse; margin-bottom: {{ $gapMd }}; }
    table.meta td { padding: {{ $cellPad }}; vertical-align: top; }

    table.items { width: 100%; border-collapse: collapse; margin-top: {{ $gapSm }}; margin-bottom: {{ $gapMd }}; }
    table.items th, table.items td { border: 1px solid #374151; padding: {{ $cellPad }}; vertical-align: top; }
    table.items th { background-color: #f3f4f6; font-weight: bold; font-size: {{ max(8, $fontSize - 0.5) }}pt; }

    .text-right { text-align: right; }
    .text-center { text-align: center; }
    .text-left { text-align: left; }
    .font-bold { font-weight: bold; }
    .muted { color: #4b5563; font-size: {{ max(8, $fontSize - 1) }}pt; }

    .box-terbilang {
        border: 1px solid #374151;
        background-color: #f9fafb;
        padding: 8px 11px;
        margin: {{ $gapSm }} 0 {{ $gapMd }} 0;
        font-style: italic;
    }

    table.ttd { width: 100%; margin-top: {{ $gapTtd }}; border-collapse: collapse; page-break-inside: avoid; }
    table.ttd td { text-align: center; vertical-align: top; padding: 4px 10px; }
    .ttd-visual { height: 64px; position: relative; text-align: center; vertical-align: middle; }
    .ttd-visual img.sig-img { max-height: 58px; max-width: 150px; }
    .ttd-visual img.stamp-img { max-height: 62px; max-width: 90px; }

    .nota-header-simple { border-bottom: 1px dashed #6b7280; padding-bottom: {{ $gapSm }}; margin-bottom: {{ $gapMd }}; }
    .nota-header-kop { border-bottom: 2px solid #111827; padding-bottom: {{ $gapSm }}; margin-bottom: {{ $gapMd }}; }
    .nota-identity-box { border: 1px solid #d1d5db; background: #f9fafb; padding: 8px 10px; margin-bottom: {{ $gapMd }}; }

    .photo-grid { width: 100%; border-collapse: separate; border-spacing: 8px; }
    .photo-card { border: 1px solid #d1d5db; padding: 8px; background: #ffffff; vertical-align: top; text-align: center; }
    .photo-card img { max-width: 100%; max-height: 290px; }
    .photo-caption { margin-top: 6px; font-size: {{ max(8, $fontSize - 1) }}pt; color: #374151; }

    .doc-footer {
        margin-top: {{ $gapMd }};
        padding-top: 6px;
        border-top: 1px solid #e5e7eb;
        font-size: {{ max(7, $fontSize - 2) }}pt;
        color: #6b7280;
        text-align: center;
    }

    /* Layout resmi BKP (3 TTD + kotak PPN/PPh/dibukukan) */
    .bkp-no-box {
        border: 1.2px solid #111827;
        padding: 3px 8px;
        font-size: {{ $fontSize }}pt;
        font-weight: bold;
        display: inline-block;
        min-width: 175px;
        text-align: left;
    }
    .bkp-heading {
        text-align: center;
        font-size: {{ $fontSize + 4 }}pt;
        font-weight: bold;
        text-transform: uppercase;
        text-decoration: underline;
        margin: 10px 0 14px 0;
    }
    table.bkp-meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    table.bkp-meta td { padding: 4px 4px; vertical-align: top; }
    .bkp-line { border-bottom: 1px solid #111827; padding-bottom: 3px; }
    .bkp-footer-box {
        width: 100%;
        border: 1.5px solid #111827;
        border-collapse: collapse;
        margin-top: 16px;
        font-size: {{ max(8, $fontSize - 0.5) }}pt;
        page-break-inside: avoid;
    }
    .bkp-footer-box td {
        padding: 7px 9px;
        vertical-align: top;
        border-right: 1px solid #111827;
    }
    .bkp-footer-box td:last-child { border-right: none; }

    /* Layout default Nota Pembelian (frame, kop kotak, header hijau zaitun, 10 baris) */
    .nota-outer-frame {
        border: 1.5px solid #111827;
        padding: 14px;
    }
    .nota-kop-boxed {
        border: 1.5px solid #111827;
        padding: 6px 8px;
        text-align: center;
    }
    .nota-bku-box {
        border: 1.5px solid #111827;
        padding: 3px 6px;
        margin-top: 5px;
        font-weight: bold;
        font-size: {{ max(8, $fontSize - 0.5) }}pt;
    }
    table.nota-official {
        width: 100%;
        border-collapse: collapse;
        margin-top: 12px;
        border: 1.2px solid #111827;
    }
    table.nota-official th {
        background-color: #4f6228;
        color: #ffffff;
        border: 1px solid #111827;
        padding: 5px 6px;
        font-size: {{ max(8, $fontSize - 0.5) }}pt;
        font-weight: bold;
    }
    table.nota-official td {
        border: 1px solid #111827;
        padding: 4px 6px;
        height: 20px;
        vertical-align: middle;
        font-size: {{ max(8, $fontSize - 0.5) }}pt;
    }
    table.nota-official tr.nota-row-alt td {
        background-color: #e5e7eb;
    }
</style>
