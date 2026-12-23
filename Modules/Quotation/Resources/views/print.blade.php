<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Quotation Details</title>
    <style>
@page { size: A4 portrait; margin: 24px; }
* { box-sizing: border-box; }
body { margin: 0; padding: 20px; font-family: "DejaVu Sans", Arial, sans-serif; font-size: 11px; line-height: 1.45; color: #1c1917; }
table { width: 100%; border-collapse: collapse; }
thead { display: table-header-group; }
tr { page-break-inside: avoid; break-inside: avoid; }
.doc-header { text-align: center; margin-bottom: 18px; }
.doc-header img { max-height: 70px; max-width: 180px; margin-bottom: 8px; }
.doc-brand { margin-bottom: 6px; font-size: 16px; font-weight: bold; }
.doc-reference { margin: 8px 0 0; font-size: 16px; font-weight: bold; }
.info-table { margin-bottom: 18px; page-break-inside: avoid; break-inside: avoid; }
.info-table td { width: 33.33%; vertical-align: top; padding: 0 10px 0 0; }
.info-title { margin: 0 0 6px; padding-bottom: 4px; border-bottom: 1px solid #d6d3d1; font-size: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.04em; color: #57534e; }
.items-table th { padding: 6px 6px; border: 1px solid #d6d3d1; background: #f5f5f4; text-align: left; font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.03em; color: #44403c; }
.items-table td { padding: 6px 6px; border: 1px solid #e7e5e4; vertical-align: top; }
.num { text-align: right; font-variant-numeric: tabular-nums; font-feature-settings: "tnum"; white-space: nowrap; }
.badge { display: inline-block; padding: 1px 5px; border-radius: 3px; background: #ecfdf5; color: #047857; font-size: 8px; font-weight: bold; }
.totals { width: 46%; margin: 12px 0 0 54%; page-break-inside: avoid; break-inside: avoid; }
.totals td { padding: 5px 6px; border-bottom: 1px solid #e7e5e4; }
.totals .grand td { border-top: 2px solid #1c1917; border-bottom: 0; font-size: 13px; font-weight: bold; }
.totals .muted td { background: #f5f5f4; }
.doc-footer { margin-top: 16px; text-align: center; font-size: 10px; font-style: italic; color: #78716c; page-break-inside: avoid; break-inside: avoid; page-break-before: avoid; break-before: avoid; }
@media print { body { padding: 0; } .no-print { display: none !important; } }
</style>
</head>
<body>
    <div class="doc-header">
        @php $printLogo = brand_logo_file(); @endphp
        @if($printLogo)
            <img src="{{ $printLogo }}" alt="{{ settings()->company_name }} logo">
        @else
            <div class="doc-brand">{{ settings()->company_name }}</div>
        @endif
        <p class="doc-reference"><span>Reference:</span> <strong>{{ $quotation->reference }}</strong></p>
    </div>
    <table class="info-table">
        <tr>
            <td>
                <h4 class="info-title">Company Info</h4>
                <div><strong>{{ settings()->company_name }}</strong></div>
                <div>{{ settings()->company_address }}</div>
                <div>Email: {{ settings()->company_email }}</div>
                <div>Phone: {{ settings()->company_phone }}</div>
            </td>
            <td>
                <h4 class="info-title">Customer Info</h4>
                <div><strong>{{ $customer->customer_name ?? '-' }}</strong></div>
                @if($quotation->isB2B())
                    <div>Business Name: <strong>{{ $customer->business_name ?? '-' }}</strong></div>
                    <div>TIN: <strong>{{ $customer->tin ?? '-' }}</strong></div>
                @endif
                <div>{{ $customer->address ?? '-' }}</div>
                <div>Email: {{ $customer->customer_email ?? '-' }}</div>
                <div>Phone: {{ $customer->customer_phone ?? '-' }}</div>
            </td>
            <td>
                <h4 class="info-title">Invoice Info</h4>
                <div>Invoice: <strong>INV/{{ $quotation->reference }}</strong></div>
                <div>Channel: <strong>{{ $quotation->saleChannel()->label() }}</strong></div>
                <div>Date: {{ \Carbon\Carbon::parse($quotation->date)->format('d M, Y') }}</div>
                <div>Status: <strong>{{ $quotation->status }}</strong></div>
                <div>Payment Status: <strong>{{ $quotation->payment_status }}</strong></div>
            </td>
        </tr>
    </table>
    <table class="items-table">
        <thead>
            <tr>
                <th>Product</th>
                <th class="num">Net Unit Price</th>
                <th class="num">Quantity</th>
                <th class="num">Discount</th>
                <th class="num">Tax</th>
                <th class="num">Sub Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($quotation->quotationDetails as $item)
                <tr>
                    <td>{{ $item->product_name }}<br><span class="badge">{{ $item->product_code }}</span></td>
                    <td class="num">{{ format_currency($item->unit_price) }}</td>
                    <td class="num">{{ $item->quantity }}</td>
                    <td class="num">{{ format_currency($item->product_discount_amount) }}</td>
                    <td class="num">{{ format_currency($item->product_tax_amount) }}</td>
                    <td class="num">{{ format_currency($item->sub_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <table class="totals">
        <tr><td><strong>Discount ({{ $quotation->discount_percentage }}%)</strong></td><td class="num">{{ format_currency($quotation->discount_amount) }}</td></tr>
        <tr><td><strong>Tax ({{ $quotation->tax_percentage }}%)</strong></td><td class="num">{{ format_currency($quotation->tax_amount) }}</td></tr>
        <tr><td><strong>Shipping</strong></td><td class="num">{{ format_currency($quotation->shipping_amount) }}</td></tr>
        <tr class="grand"><td>Grand Total</td><td class="num">{{ format_currency($quotation->total_amount) }}</td></tr>
    </table>
    <p class="doc-footer">{{ settings()->company_name }} &copy; {{ date('Y') }}.@if(settings()->footer_text) {{ settings()->footer_text }}@endif</p></body>
</html>
