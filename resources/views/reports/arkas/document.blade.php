@php
    $isPreview = ! ($forPdf ?? false);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Buku Kas ARKAS</title>
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 8.5pt;
            color: #111827;
            line-height: 1.35;
            margin: 0;
            padding: 0;
        }
        @if ($isPreview)
        body {
            background: #e5e7eb;
            padding: 16px;
        }
        .arkas-page-card {
            position: relative;
            background: #ffffff;
            margin: 0 auto 22px auto;
            padding: 24px 28px 30px 28px;
            border: 1px solid #d1d5db;
            box-shadow: 0 6px 22px rgba(15, 23, 42, 0.08);
            box-sizing: border-box;
            overflow: hidden;
        }
        .arkas-page-card.orient-L {
            width: 1060px;
            max-width: 100%;
            min-height: 700px;
        }
        .arkas-page-card.orient-P {
            width: 760px;
            max-width: 100%;
            min-height: 980px;
        }
        .preview-draft-watermark {
            position: absolute;
            top: 46%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-32deg);
            font-size: 92px;
            font-weight: 700;
            letter-spacing: 6px;
            color: rgba(156, 163, 175, 0.22);
            pointer-events: none;
            user-select: none;
            z-index: 1;
        }
        .arkas-content {
            position: relative;
            z-index: 2;
        }
        .preview-footer {
            margin-top: 18px;
            padding-top: 6px;
            border-top: 1px solid #e5e7eb;
            display: flex;
            justify-content: space-between;
            font-size: 7.5pt;
            color: #4b5563;
        }
        @endif

        .report-title {
            text-align: center;
            font-size: 11.5pt;
            font-weight: bold;
            letter-spacing: 0.2px;
            margin: 0 0 2px 0;
            text-transform: uppercase;
        }
        .report-subtitle {
            text-align: center;
            font-size: 9.5pt;
            font-weight: bold;
            margin: 0 0 10px 0;
        }
        table.meta-info {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            font-size: 8.5pt;
        }
        table.meta-info td {
            padding: 1.5px 4px;
            vertical-align: top;
        }
        table.arkas-grid {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
            margin-bottom: 10px;
            font-size: 8pt;
        }
        table.arkas-grid thead {
            display: table-header-group;
        }
        table.arkas-grid th,
        table.arkas-grid td {
            border: 1px solid #1f2937;
            padding: 3.5px 5px;
            vertical-align: middle;
        }
        table.arkas-grid th {
            background-color: #f3f4f6;
            font-weight: bold;
            text-align: center;
        }
        table.arkas-grid tr.total-row td {
            background-color: #f9fafb;
            font-weight: bold;
        }
        table.k7-grid th,
        table.k7-grid td {
            font-size: 6.7pt;
            padding: 3px 3px;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .text-left { text-align: left; }
        .font-bold { font-weight: bold; }
        .nowrap { white-space: nowrap; }

        .closing-box {
            margin: 8px 0 12px 0;
            font-size: 8.3pt;
            line-height: 1.45;
            page-break-inside: avoid;
        }
        table.closing-breakdown {
            margin-top: 4px;
            border-collapse: collapse;
            font-size: 8.3pt;
        }
        table.closing-breakdown td {
            padding: 1px 6px 1px 0;
        }

        table.ttd-block {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
            page-break-inside: avoid;
            font-size: 8.5pt;
        }
        table.ttd-block td {
            text-align: center;
            vertical-align: top;
            padding: 2px 8px;
        }
        .ttd-visual {
            height: 68px;
            line-height: 68px;
            text-align: center;
            vertical-align: middle;
            margin: 2px 0;
            white-space: nowrap;
        }
        .ttd-visual img.stamp-kepsek {
            max-height: 62px;
            max-width: 82px;
            vertical-align: middle;
            margin-right: -22px;
        }
        .ttd-visual img.sig-img {
            max-height: 58px;
            max-width: 148px;
            vertical-align: middle;
        }
        .ttd-name {
            font-weight: bold;
            text-decoration: underline;
        }
        .ttd-nip {
            font-size: 8pt;
            color: #374151;
        }

        .sptjm-wrap {
            font-size: 9.5pt;
            line-height: 1.45;
            padding: 4px 10px;
        }
        table.sptjm-table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0 12px 0;
            font-size: 9pt;
        }
        table.sptjm-table th,
        table.sptjm-table td {
            border: 1px solid #1f2937;
            padding: 4px 7px;
            vertical-align: top;
        }
        table.sptjm-table th {
            background-color: #f3f4f6;
            text-align: center;
        }
    </style>
</head>
<body>
@foreach ($reports as $report)
    @if ($isPreview)
        <div class="arkas-page-card orient-{{ $report['meta']['orientation'] }}">
            @if ($report['meta']['show_watermark'])
                <div class="preview-draft-watermark">Draft</div>
            @endif
            <div class="arkas-content">
                @include($report['view'], ['report' => $report, 'assets' => $assets])
            </div>
            <div class="preview-footer">
                <span>{{ $report['meta']['footer_doc_label'] }} {{ $report['meta']['period_footer_label'] }} - NPSN : {{ $report['meta']['npsn'] }}, Nama Sekolah : {{ $report['meta']['school_name'] }}</span>
                <span>Halaman 1 ({{ $paperSize }} {{ $report['meta']['orientation'] === 'L' ? 'Landscape' : 'Portrait' }})</span>
            </div>
        </div>
    @else
        @include($report['view'], ['report' => $report, 'assets' => $assets])
    @endif
@endforeach
</body>
</html>
