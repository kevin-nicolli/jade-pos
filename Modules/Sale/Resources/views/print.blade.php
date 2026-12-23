<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Sale Details</title>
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
    @php
        $discountTypeKey = strtolower(trim((string) $sale->discount_type));
        $isScPwd = in_array($discountTypeKey, ['sc', 'pwd', 'sc_pwd', 'senior'], true)
            || trim((string) $sale->beneficiary_name) !== ''
            || trim((string) $sale->beneficiary_id_no) !== '';
        $showBirBreakdown = $isScPwd
            || (float) $sale->vatable_sales > 0
            || (float) $sale->vat_exempt_sales > 0
            || (float) $sale->zero_rated_sales > 0
            || (float) $sale->vat_amount > 0;
        $grossSales = (float) $sale->total_amount + ($isScPwd ? (float) $sale->discount_amount : 0.0);
    @endphp
    <div class="doc-header">
        @php $printLogo = brand_logo_file(); @endphp
        @if($printLogo)
            <img src="{{ $printLogo }}" alt="{{ settings()->company_name }} logo">
        @else
            <div class="doc-brand">{{ settings()->company_name }}</div>
        @endif
        <p class="doc-reference"><span>Reference:</span> <strong>{{ $sale->reference }}</strong></p>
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
                @if($sale->isB2B())
                    <div>Business Name: <strong>{{ $customer->business_name ?? '-' }}</strong></div>
                    <div>TIN: <strong>{{ $customer->tin ?? '-' }}</strong></div>
                @endif
                <div>{{ $customer->address ?? '-' }}</div>
                <div>Email: {{ $customer->customer_email ?? '-' }}</div>
                <div>Phone: {{ $customer->customer_phone ?? '-' }}</div>
            </td>
            <td>
                <h4 class="info-title">Invoice Info</h4>
                <div>Invoice: <strong>INV/{{ $sale->reference }}</strong></div>
                @if($sale->quotation_reference)
                    <div>Quotation: <strong>{{ $sale->quotation_reference }}</strong></div>
                @endif
                <div>Channel: <strong>{{ $sale->saleChannel()->label() }}</strong></div>
                <div>Date: {{ \Carbon\Carbon::parse($sale->date)->format('d M, Y') }}</div>
                <div>Status: <strong>{{ $sale->status }}</strong></div>
                <div>Payment Status: <strong>{{ $sale->payment_status }}</strong></div>
            </td>
        </tr>
    </table>
    @php
        $total_product_tax_amount = 0;
        $total_product_discount_amount = 0;
    @endphp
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
            @foreach($sale->saleDetails as $item)
                <tr>
                    <td>{{ $item->product_name }}<br><span class="badge">{{ $item->is_misc ? 'Open Price / Misc' : $item->product_code }}</span></td>
                    <td class="num">{{ format_currency($item->unit_price) }}</td>
                    <td class="num">{{ $item->quantity }}</td>
                    <td class="num">
                        @php $total_product_discount_amount += $item->product_discount_amount; @endphp
                        {{ format_currency($item->product_discount_amount) }}
                    </td>
                    <td class="num">
                        @php $total_product_tax_amount += $item->product_tax_amount; @endphp
                        {{ format_currency($item->product_tax_amount) }}
                        @if($item->product_tax_amount)<span class="badge">{{ ucfirst($item->product_tax_type) }}</span>@endif
                    </td>
                    <td class="num">{{ format_currency($item->sub_total) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <table class="totals">
        <tr><td><strong>Discount</strong></td><td class="num">{{ format_currency($total_product_discount_amount) }}</td></tr>
        <tr><td><strong>VAT ({{ config('cart.product_tax') }}%)</strong></td><td class="num">{{ format_currency($total_product_tax_amount) }}</td></tr>
        @if($isScPwd)
            <tr><td><strong>Gross Sales</strong></td><td class="num">{{ format_currency($grossSales) }}</td></tr>
            <tr><td><strong>SC/PWD Discount</strong></td><td class="num">{{ format_currency($sale->discount_amount) }}</td></tr>
        @endif
        @if(!$isScPwd && settings()->enable_order_discount && $sale->discount_amount)
            <tr><td><strong>Checkout Discount ({{ $sale->discount_percentage }}%)</strong></td><td class="num">{{ format_currency($sale->discount_amount) }}</td></tr>
        @endif
        @if(!$isScPwd && settings()->enable_order_tax && $sale->tax_amount)
            <tr><td><strong>Checkout VAT ({{ $sale->tax_percentage }}%)</strong></td><td class="num">{{ format_currency($sale->tax_amount) }}</td></tr>
        @endif
        @if(settings()->enable_shipping && $sale->shipping_amount)
            <tr><td><strong>Shipping</strong></td><td class="num">{{ format_currency($sale->shipping_amount) }}</td></tr>
        @endif
        <tr class="grand"><td>Grand Total</td><td class="num">{{ format_currency($sale->total_amount) }}</td></tr>
        <tr class="muted"><td><strong>Paid By:</strong> {{ $sale->payment_method }}</td><td class="num">{{ format_currency($sale->paid_amount) }}</td></tr>
        @php $change = $sale->paid_amount - $sale->total_amount; @endphp
        <tr class="muted"><td><strong>@if($change >= 0) Change @else Due Amount @endif</strong></td><td class="num">{{ format_currency($change) }}</td></tr>
    </table>
    @if($showBirBreakdown)
        <table class="totals" style="margin-top: 0;">
            <tr><td colspan="2"><strong>BIR VAT Breakdown</strong></td></tr>
            <tr><td>VATable Sales</td><td class="num">{{ format_currency($sale->vatable_sales) }}</td></tr>
            <tr><td>VAT-Exempt Sales</td><td class="num">{{ format_currency($sale->vat_exempt_sales) }}</td></tr>
            <tr><td>Zero-Rated Sales</td><td class="num">{{ format_currency($sale->zero_rated_sales) }}</td></tr>
            <tr><td>VAT Amount (12%)</td><td class="num">{{ format_currency($sale->vat_amount) }}</td></tr>
        </table>
    @endif
    @if($isScPwd)
        <div class="beneficiary" style="width: 46%; margin: 12px 0 0 54%; page-break-inside: avoid; break-inside: avoid;">
            <div class="info-title">SC/PWD Beneficiary</div>
            <div>Name: <strong>{{ $sale->beneficiary_name ?: '-' }}</strong></div>
            <div>OSCA/PWD ID: <strong>{{ $sale->beneficiary_id_no ?: '-' }}</strong></div>
            <div style="margin-top: 12px;">Signature: ____________________</div>
        </div>
    @endif
    <p class="doc-footer">{{ settings()->company_name }} &copy; {{ date('Y') }}.@if(settings()->footer_text) {{ settings()->footer_text }}@endif</p></body>
</html>
