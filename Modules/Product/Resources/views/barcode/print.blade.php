<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Barcode Labels</title>
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 0; }
        body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 11px; color: #000; background: #fff; }
        .barcode-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .barcode-table td {
            width: 25%;
            padding: 8px 6px;
            border: 1px dashed #a8a29e;
            text-align: center;
            vertical-align: top;
            page-break-inside: avoid;
        }
        .barcode-name { margin: 0 0 5px; font-size: 11px; color: #000; overflow-wrap: break-word; }
        .barcode-price { margin: 5px 0 0; font-size: 11px; font-weight: bold; color: #000; font-variant-numeric: tabular-nums; font-feature-settings: "tnum"; }
        .barcode-svg img { max-width: 100%; height: auto; }
        @media print {
            @page { size: A4 portrait; margin: 12mm; }
            body { margin: 0 !important; padding: 0 !important; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
@php
    $rows = array_chunk($barcodes, 4);
    foreach ($rows as &$row) {
        while (count($row) < 4) {
            $row[] = null;
        }
    }
    unset($row);
@endphp
<table class="barcode-table">
    @foreach($rows as $row)
        <tr>
            @foreach($row as $barcode)
                <td>
                    @if($barcode !== null)
                        @php
                            $barcodeSvg = preg_replace('/^\s*<\?xml[^>]*\?>\s*|<!DOCTYPE[^>]*>\s*/i', '', (string) $barcode);
                        @endphp
                        <p class="barcode-name">{{ $name }}</p>
                        <div class="barcode-svg"><img src="data:image/svg+xml;base64,{{ base64_encode($barcodeSvg) }}" alt=""></div>
                        <p class="barcode-price">Price: {{ format_currency($price) }}</p>
                    @endif
                </td>
            @endforeach
        </tr>
    @endforeach
</table>
</body>
</html>
