@php use Carbon\Carbon; @endphp
@php use Milon\Barcode\Facades\DNS1DFacade; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Receipt {{ $sale->reference }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        @page { margin: 8mm 5mm; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 0; }
        body {
            color: #000;
            background: #fff;
            font-family: "DejaVu Sans", Arial, sans-serif;
            font-size: 11px;
            line-height: 1.35;
        }
        .receipt { width: 100%; max-width: 68mm; margin: 0 auto; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td, th { padding: 4px 0; vertical-align: top; }
        th { font-weight: bold; }
        tr { border-bottom: 1px dashed #b8b8b8; page-break-inside: avoid; }
        .num { text-align: right; font-variant-numeric: tabular-nums; font-feature-settings: "tnum"; white-space: nowrap; }
        .centered { text-align: center; }
        .muted { color: #444; font-size: 10px; line-height: 1.3; }
        .company { font-size: 15px; margin: 4px 0; }
        .logo { display: block; max-height: 58px; max-width: 150px; margin: 0 auto 5px; }
        .grand th { background: #eeeeee; padding: 5px 0; }
        .total-row th, .total-row td { font-weight: bold; }
        .barcode { margin-top: 8px; text-align: center; }
        .barcode svg { max-width: 100%; height: auto; }
        .footer { margin-top: 8px; text-align: center; font-size: 10px; }
        @media print {
            @page { size: 80mm 297mm; margin: 8mm 5mm; }
            html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; }
            .receipt { max-width: 100%; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
<div class="receipt" id="receipt-data">
    <div class="centered">
        @php $printLogo = brand_logo_file(); @endphp
        @if($printLogo)
            <img class="logo" src="{{ $printLogo }}" alt="{{ settings()->company_name }} logo">
        @endif
        <h2 class="company">{{ settings()->company_name }}</h2>
        <p class="muted" style="margin:0">
            {{ settings()->company_email }}, {{ settings()->company_phone }}
            <br>{{ settings()->company_address }}
        </p>
    </div>

    <p style="margin:8px 0 4px">
        Date: {{ Carbon::parse($sale->date)->format('d M, Y') }}<br>
        Reference: {{ $sale->reference }}<br>
        Name: {{ $sale->customer_name }}
    </p>

    <table class="table-data">
        <tbody>
        @php
            $total_product_tax_amount = 0;
            $total_product_discount_amount = 0;
        @endphp
        @foreach($sale->saleDetails as $saleDetail)
            <tr>
                <td colspan="2">
                    @if($saleDetail->is_misc)
                        {{ $saleDetail->product_name }} (Open Price / Misc)
                    @else
                        {{ $saleDetail->product?->product_name ?? $saleDetail->product_name }}
                        ({{ rtrim(rtrim(number_format((float) $saleDetail->quantity, 3, '.', ''), '0'), '.') }} x {{ format_currency($saleDetail->price) }})
                    @endif
                </td>
                @php
                    $total_product_tax_amount += $saleDetail->product_tax_amount;
                    $total_product_discount_amount += $saleDetail->product_discount_amount;
                @endphp
                <td class="num">{{ format_currency($saleDetail->sub_total) }}</td>
            </tr>
        @endforeach
        <tr>
            <th colspan="2">Discount</th>
            <th class="num">{{ format_currency($total_product_discount_amount) }}</th>
        </tr>
        <tr>
            <th colspan="2">VAT ({{ config('cart.product_tax') }}%)</th>
            <th class="num">{{ format_currency($total_product_tax_amount) }}</th>
        </tr>
        @if($sale->tax_percentage)
            <tr>
                <th colspan="2">Checkout VAT ({{ $sale->tax_percentage }}%)</th>
                <th class="num">{{ format_currency($sale->tax_amount) }}</th>
            </tr>
        @endif
        @if($sale->discount_percentage)
            <tr>
                <th colspan="2">Checkout Discount ({{ $sale->discount_percentage }}%)</th>
                <th class="num">{{ format_currency($sale->discount_amount) }}</th>
            </tr>
        @endif
        @if($sale->shipping_amount)
            <tr>
                <th colspan="2">Shipping</th>
                <th class="num">{{ format_currency($sale->shipping_amount) }}</th>
            </tr>
        @endif
        <tr class="grand total-row">
            <th colspan="2">Grand Total</th>
            <th class="num">{{ format_currency($sale->total_amount) }}</th>
        </tr>
        </tbody>
    </table>

    <table>
        <tbody>
        <tr>
            <td colspan="2">Paid By: {{ $sale->payment_method }}</td>
            <td class="num">{{ format_currency($sale->paid_amount) }}</td>
        </tr>
        @if($sale->change_amount > 0)
            <tr class="total-row">
                <td colspan="2">Change</td>
                <td class="num">{{ format_currency($sale->change_amount) }}</td>
            </tr>
        @elseif($sale->due_amount > 0)
            <tr class="total-row">
                <td colspan="2">Due Amount</td>
                <td class="num">{{ format_currency($sale->due_amount) }}</td>
            </tr>
        @endif
        <tr style="border-bottom: 0">
            <td class="centered barcode" colspan="3">
                {!! DNS1DFacade::getBarcodeSVG($sale->reference, 'C128', 1, 25, 'black', false) !!}
            </td>
        </tr>
        </tbody>
    </table>

    @if(settings()->footer_text)
        <p class="footer">{{ settings()->footer_text }}</p>
    @endif
</div>
<script>
    (function () {
        function fitThermalPage() {
            var receipt = document.getElementById('receipt-data');
            if (!receipt) {
                return;
            }

            var clone = receipt.cloneNode(true);
            clone.style.cssText = 'position:fixed;left:-10000px;top:0;width:70mm;max-width:none;margin:0;padding:0;visibility:hidden;';
            document.body.appendChild(clone);
            var heightPx = clone.getBoundingClientRect().height;
            clone.remove();

            var pageHeightMm = Math.max(60, Math.ceil((heightPx * 25.4 / 96) + 18));
            var style = document.getElementById('thermal-page-size');
            if (!style) {
                style = document.createElement('style');
                style.id = 'thermal-page-size';
                document.head.appendChild(style);
            }
            style.textContent = '@page { size: 80mm ' + pageHeightMm + 'mm; margin: 8mm 5mm; }';
        }

        window.addEventListener('beforeprint', fitThermalPage);
        window.addEventListener('load', function () {
            fitThermalPage();
            window.print();
        });
    })();
</script>
</body>
</html>
