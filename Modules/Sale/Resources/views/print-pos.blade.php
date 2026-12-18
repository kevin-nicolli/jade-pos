@php use Carbon\Carbon; @endphp
@php use Milon\Barcode\Facades\DNS1DFacade; @endphp
    <!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title></title>
    <meta name="description" content="">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style rel="stylesheet" media="print">
        body {
            color: #000;
        }

        * {
            font-size: 12px;
            line-height: 18px;
            font-family: 'Ubuntu', sans-serif;
        }

        h2 {
            font-size: 16px;
        }

        td,
        th,
        tr,
        table {
            border-collapse: collapse;
        }

        tr {
            border-bottom: 1px dashed #ddd;
        }

        td, th {
            padding: 7px 0;
            width: 50%;
        }

        table {
            width: 100%;
        }

        tfoot tr th:first-child {
            text-align: left;
        }

        .centered {
            text-align: center;
            align-content: center;
        }

        small {
            font-size: 11px;
        }

        @media print {
            body {
                color: #000;
                padding: 0 40px 0 0;
                margin: 0 !important;
            }

            * {
                font-size: 12px;
                line-height: 20px;
            }

            td, th {
                padding: 5px 0;
            }

            .hidden-print {
                display: none !important;
            }

            tbody::after {
                content: '';
                display: block;
                page-break-after: always;
                page-break-inside: auto;
                page-break-before: avoid;
            }
        }
    </style>
</head>
<body>

<div style="max-width:380px;margin:0 auto">
    <div id="receipt-data">
        <div class="centered">
            <h2 style="margin-bottom: 5px">{{ settings()->company_name }}</h2>

            <p style="font-size: 11px;line-height: 15px;margin-top: 0">
                {{ settings()->company_email }}, {{ settings()->company_phone }}
                <br>{{ settings()->company_address }}
            </p>
        </div>
        <p>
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
                        {{ $saleDetail->product->product_name }}
                        ({{ rtrim(rtrim(number_format((float) $saleDetail->quantity, 3, '.', ''), '0'), '.') }} x {{ format_currency($saleDetail->price) }})
                    </td>

                    @php
                        $total_product_tax_amount += $saleDetail->product_tax_amount;
                        $total_product_discount_amount += $saleDetail->product_discount_amount;

                    @endphp
                    <td style="text-align:right;vertical-align:bottom">{{ format_currency($saleDetail->sub_total) }}</td>
                </tr>
            @endforeach
            <tr>
                <th colspan="2" style="text-align:left">Discount</th>
                <th style="text-align:right">{{ format_currency($total_product_discount_amount) }}</th>
            </tr>
            <tr>
                <th colspan="2" style="text-align:left">VAT ({{ config('cart.product_tax') }}%)</th>
                <th style="text-align:right">{{ format_currency($total_product_tax_amount) }}</th>
            </tr>

            @if($sale->tax_percentage)
                <tr>
                    <th colspan="2" style="text-align:left">Checkout VAT ({{ $sale->tax_percentage }}%)</th>
                    <th style="text-align:right">{{ format_currency($sale->tax_amount) }}</th>
                </tr>
            @endif
            @if($sale->discount_percentage)
                <tr>
                    <th colspan="2" style="text-align:left">Checkout Discount ({{ $sale->discount_percentage }}%)</th>
                    <th style="text-align:right">{{ format_currency($sale->discount_amount) }}</th>
                </tr>
            @endif
            @if($sale->shipping_amount)
                <tr>
                    <th colspan="2" style="text-align:left">Shipping</th>
                    <th style="text-align:right">{{ format_currency($sale->shipping_amount) }}</th>
                </tr>
            @endif
            <tr style="background-color:#ddd;">
                <th colspan="2" style="text-align:left;padding: 5px;">Grand Total</th>
                <th style="text-align:right;padding: 5px;">{{ format_currency($sale->total_amount) }}</th>
            </tr>
            </tbody>
        </table>
        <table>
            <tbody>
            <tr>
                <td colspan="2" style="text-align:left">Paid By: {{ $sale->payment_method }}</td>
                <td style="text-align:right">{{ format_currency($sale->paid_amount) }}</td>
            </tr>

            @if($sale->change_amount > 0)
                <tr>
                    <td colspan="2"><strong>Change</strong></td>
                    <td style="text-align:right">{{ format_currency($sale->change_amount) }}</td>
                </tr>
            @elseif($sale->due_amount > 0)
                <tr>
                    <td colspan="2"><strong>Due Amount</strong></td>
                    <td style="text-align:right">{{ format_currency($sale->due_amount) }}</td>
                </tr>
            @endif
            <tr style="border-bottom: 0;">
                <td class="centered" colspan="3">
                    <div style="margin-top: 10px;">
                        {!! DNS1DFacade::getBarcodeSVG($sale->reference, 'C128', 1, 25, 'black', false) !!}
                    </div>
                </td>
            </tr>
            </tbody>
        </table>
    </div>
</div>

</body>
@push('page_scripts')
    <script type="text/javascript">
        window.onload = function() {
            window.print();
        };
    </script>
@endpush
</html>
