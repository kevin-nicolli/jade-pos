@php
    use Carbon\Carbon;

    $invoiceNumber = trim((string) ($sale->invoice_number ?? ''));
    $hasInvoice = $invoiceNumber !== '';
    $isVoided = in_array(strtolower((string) $sale->status), ['voided', 'void'], true);
    $reprintCount = (int) $sale->reprint_count;
    $taxType = strtolower(trim((string) ($storeMeta['tax_type'] ?? 'vat')));
    $isVatRegistered = !in_array($taxType, ['non_vat', 'nonvat', 'non-vat'], true);
    $money = static fn ($value): string => number_format((float) $value, 2, '.', ',');
    $formatQty = static function ($value): string {
        $formatted = number_format((float) $value, 3, '.', '');
        $formatted = rtrim(rtrim($formatted, '0'), '.');

        return $formatted !== '' ? $formatted : '0';
    };
    $unitFor = static function ($item): string {
        $raw = strtolower(trim((string) ($item->unit_short_name ?: $item->product?->product_unit ?: 'pc')));
        $quantity = (float) $item->quantity;

        if (str_contains($raw, 'kg') || str_contains($raw, 'kilo') || in_array($raw, ['g', 'gram', 'grams', 'l', 'liter', 'litre', 'liters', 'litres'], true)) {
            return 'kg';
        }
        if (str_contains($raw, 'pack')) {
            return 'pack';
        }
        if (str_contains($raw, 'case')) {
            return 'case';
        }
        if (abs($quantity - round($quantity)) > 0.0001) {
            return 'kg';
        }

        return 'pc';
    };
    $taxTagFor = static function ($item): string {
        $product = $item->product;
        if ($product && $product->is_basic_necessity) {
            return 'BNPC';
        }

        $taxClass = strtolower(trim((string) ($product?->tax_class ?? 'vatable')));
        if ($taxClass === 'vat_exempt') {
            return 'VE';
        }
        if ($taxClass === 'zero_rated') {
            return 'Z';
        }

        return 'V';
    };

    $grossSales = (float) $sale->total_amount + (float) $sale->discount_amount;
    $discount = (float) $sale->discount_amount;
    $change = (float) $sale->change_amount;
    if ($change <= 0) {
        $change = max(0.0, (float) $sale->paid_amount - (float) $sale->total_amount);
    }
    $isScPwd = in_array(strtolower(trim((string) $sale->discount_type)), ['sc', 'pwd', 'sc_pwd', 'senior'], true)
        || trim((string) $sale->beneficiary_name) !== ''
        || trim((string) $sale->beneficiary_id_no) !== '';
    $showBirBreakdown = $isVatRegistered || $isScPwd;
    $cashier = $sale->user?->name ?? '-';
    $term = $storeMeta['terminal_code'] !== ''
        ? $storeMeta['terminal_code']
        : ($sale->terminal_id ? (string) $sale->terminal_id : '-');
    $clientRef = trim((string) ($sale->client_temp_ref ?? ''));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $hasInvoice ? 'Sales Invoice ' . $invoiceNumber : 'Pending Slip' }}</title>
    <style>
        @page { size: {{ $width === 80 ? '80mm' : '58mm' }} auto; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: #fff; color: #000; }
        body { font-family: "Courier New", Courier, monospace; }
        .toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            max-width: 100%;
            margin: 0 auto;
            padding: 10px;
            border-bottom: 1px solid #000;
            background: #fff;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            font-size: 13px;
            color: #000;
        }
        .toolbar a, .toolbar button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 36px;
            padding: 0 12px;
            border: 1px solid #000;
            border-radius: 4px;
            background: #fff;
            color: #000;
            font: inherit;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }
        .toolbar .active { background: #000; color: #fff; }
        .receipt-sheet {
            width: {{ $width === 80 ? '72mm' : '48mm' }};
            margin: 0 auto;
            padding: {{ $width === 80 ? '3mm' : '2mm' }};
            font-family: "Courier New", Courier, monospace;
            font-size: {{ $width === 80 ? '11px' : '10px' }};
            line-height: {{ $width === 80 ? '1.3' : '1.25' }};
            color: #000;
            background: #fff;
        }
        .center { text-align: center; }
        .store-name { font-size: 1.1em; font-weight: bold; text-transform: uppercase; }
        .doc-title { font-size: 1.05em; font-weight: bold; text-transform: uppercase; }
        .banner { margin: 1mm 0; text-align: center; font-weight: bold; }
        .rule { margin: 1.2mm 0; border-top: 1px dashed #000; }
        .row { display: flex; justify-content: space-between; align-items: flex-start; gap: 1.5mm; }
        .row > span:last-child { text-align: right; white-space: nowrap; }
        .item { margin-bottom: 1.2mm; page-break-inside: avoid; break-inside: avoid; }
        .item-name { overflow-wrap: anywhere; }
        .section-title { font-weight: bold; margin-bottom: 0.4mm; }
        .total { font-weight: bold; }
        .signature { margin-top: 2mm; }
        .footer { margin-top: 1mm; }
        .receipt-sheet .meta { margin: 0; }
        .receipt-sheet .meta .row > span:first-child { flex: 0 0 auto; }
        @media print {
            .no-print { display: none !important; }
            html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; color: #000 !important; }
            body, body * { color: #000 !important; background: #fff !important; box-shadow: none !important; text-shadow: none !important; }
            .receipt-sheet { margin: 0 auto; }
        }
    </style>
</head>
<body>
<div class="toolbar no-print">
    <a href="{{ route('sales.receipt', ['sale' => $sale, 'width' => 58]) }}" class="{{ $width === 58 ? 'active' : '' }}">58mm</a>
    <a href="{{ route('sales.receipt', ['sale' => $sale, 'width' => 80]) }}" class="{{ $width === 80 ? 'active' : '' }}">80mm</a>
    <button type="button" onclick="window.print()">Print</button>
    <a href="{{ route('sales.show', $sale) }}">Back</a>
</div>

<div class="receipt-sheet" id="receipt-sheet">
    @if($reprintCount > 0)
        <div class="banner">*** REPRINT / DUPLICATE COPY (#{{ $reprintCount }}) ***</div>
    @endif

    <div class="center">
        <div class="store-name">{{ $storeMeta['company_name'] }}</div>
        @if($storeMeta['branch_address'] !== '')
            <div>{{ $storeMeta['branch_address'] }}</div>
        @endif
        <div>TIN: {{ $storeMeta['tin'] !== '' ? $storeMeta['tin'] : '-' }} {{ $isVatRegistered ? 'VAT REG' : 'NON-VAT' }}</div>
        <div>MIN: {{ $storeMeta['min'] !== '' ? $storeMeta['min'] : '-' }}</div>
        <div>SN: {{ $storeMeta['serial_number'] !== '' ? $storeMeta['serial_number'] : '-' }}</div>
        <div>PTU/AC No.: {{ $storeMeta['ptu_ac_number'] !== '' ? $storeMeta['ptu_ac_number'] : '-' }}</div>
        <div>Issued: {{ $storeMeta['ptu_issued_at'] !== '' ? $storeMeta['ptu_issued_at'] : '-' }}</div>
    </div>

    <div class="rule"></div>

    <div class="center doc-title">{{ $hasInvoice ? 'SALES INVOICE' : 'PENDING SLIP - NOT AN INVOICE' }}</div>
    @if($isVoided)
        <div class="banner">*** VOIDED TRANSACTION ***</div>
    @endif

    <div class="rule"></div>

    <div class="meta">
        <div class="row"><span>SI #</span><span>{{ $hasInvoice ? $invoiceNumber : '-' }}</span></div>
        @if($sale->quotation_reference)
            <div class="row"><span>Quotation</span><span>{{ $sale->quotation_reference }}</span></div>
        @endif
        <div class="row"><span>Term</span><span>{{ $term }}</span></div>
        <div class="row"><span>Date</span><span>{{ Carbon::parse($sale->date)->format('Y-m-d H:i') }}</span></div>
        <div class="row"><span>Cashier</span><span>{{ $cashier }}</span></div>
        @if($clientRef !== '')
            <div class="row"><span>Ref</span><span>{{ \Illuminate\Support\Str::limit($clientRef, 24, '…') }}</span></div>
        @endif
    </div>

    <div class="rule"></div>

    <div class="items">
        @forelse($sale->saleDetails as $item)
            @php
                $itemName = $item->product_name ?: ($item->product?->product_name ?: $item->product_code);
                $itemUnitPrice = $item->unit_price ?? $item->price;
            @endphp
            <div class="item">
                <div class="item-name">{{ $itemName }}</div>
                <div class="row">
                    <span>{{ $formatQty($item->quantity) }} {{ $unitFor($item) }} @ {{ $money($itemUnitPrice) }}</span>
                    <span>{{ $taxTagFor($item) }} {{ $money($item->sub_total) }}</span>
                </div>
            </div>
        @empty
            <div class="center">No items</div>
        @endforelse
    </div>

    <div class="rule"></div>

    <div class="totals">
        <div class="row"><span>GROSS SALES</span><span>{{ $money($grossSales) }}</span></div>
        @if($discount > 0)
            <div class="row"><span>{{ $isScPwd ? 'LESS: SC/PWD DISCOUNT' : 'LESS: DISCOUNT' }}</span><span>{{ $money($discount) }}</span></div>
        @endif
        <div class="row total"><span>TOTAL DUE</span><span>{{ $money($sale->total_amount) }}</span></div>
        @if($sale->salePayments->isNotEmpty())
            @foreach($sale->salePayments as $payment)
                <div class="row"><span>TENDERED ({{ $payment->payment_method }})</span><span>{{ $money($payment->amount) }}</span></div>
            @endforeach
        @else
            <div class="row"><span>TENDERED ({{ $sale->payment_method }})</span><span>{{ $money($sale->paid_amount) }}</span></div>
        @endif
        <div class="row"><span>CHANGE</span><span>{{ $money($change) }}</span></div>
    </div>

    @if($showBirBreakdown)
        <div class="rule"></div>
        <div class="section-title">BIR VAT Breakdown</div>
        <div class="row"><span>VATable Sales</span><span>{{ $money($sale->vatable_sales) }}</span></div>
        <div class="row"><span>VAT-Exempt Sales</span><span>{{ $money($sale->vat_exempt_sales) }}</span></div>
        <div class="row"><span>Zero-Rated Sales</span><span>{{ $money($sale->zero_rated_sales) }}</span></div>
        <div class="row"><span>VAT Amount (12%)</span><span>{{ $money($sale->vat_amount) }}</span></div>
    @endif

    @if($isScPwd)
        <div class="rule"></div>
        <div class="section-title">SC/PWD Beneficiary</div>
        <div class="row"><span>Name:</span><span>{{ $sale->beneficiary_name ?: '-' }}</span></div>
        <div class="row"><span>OSCA/PWD ID:</span><span>{{ $sale->beneficiary_id_no ?: '-' }}</span></div>
        <div class="signature">Signature: ____________________</div>
    @endif

    <div class="rule"></div>

    <div class="center footer">
        <div>jade-pos</div>
        <div>Thank you for shopping!</div>
    </div>

    @if($reprintCount > 0)
        <div class="banner">*** REPRINT / DUPLICATE COPY (#{{ $reprintCount }}) ***</div>
    @endif
</div>
</body>
</html>
