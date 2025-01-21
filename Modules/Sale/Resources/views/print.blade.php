<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, user-scalable=no, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Sale Details</title>
    <link rel="stylesheet" href="{{ public_path('b3/bootstrap.min.css') }}">
</head>
<body>
<div class="container-fluid">
    <div class="row">
        <div class="col-xs-12">
            <div style="text-align: center;margin-bottom: 25px;">
                <img width="180" src="{{ public_path('images/logo.png') }}" alt="Logo">
                <h4 style="margin-bottom: 20px;">
                    <span>Reference::</span> <strong>{{ $sale->reference }}</strong>
                </h4>
            </div>
            <div class="card">
                <div class="card-body">
                    <div class="row mb-4">
                        <div class="col-xs-4 mb-3 mb-md-0">
                            <h4 class="mb-2" style="border-bottom: 1px solid #dddddd;padding-bottom: 10px;">Company
                                Info:</h4>
                            <div><strong>{{ settings()->company_name }}</strong></div>
                            <div>{{ settings()->company_address }}</div>
                            <div>Email: {{ settings()->company_email }}</div>
                            <div>Phone: {{ settings()->company_phone }}</div>
                        </div>

                        <div class="col-xs-4 mb-3 mb-md-0">
                            <h4 class="mb-2" style="border-bottom: 1px solid #dddddd;padding-bottom: 10px;">Customer
                                Info:</h4>
                            <div><strong>{{ $customer->customer_name?? '-' }}</strong></div>
                            <div>{{ $customer->address?? '-' }}</div>
                            <div>Email: {{ $customer->customer_email?? '-' }}</div>
                            <div>Phone: {{ $customer->customer_phone?? '-' }}</div>
                        </div>

                        <div class="col-xs-4 mb-3 mb-md-0">
                            <h4 class="mb-2" style="border-bottom: 1px solid #dddddd;padding-bottom: 10px;">Invoice
                                Info:</h4>
                            <div>Invoice: <strong>INV/{{ $sale->reference }}</strong></div>
                            <div>Date: {{ \Carbon\Carbon::parse($sale->date)->format('d M, Y') }}</div>
                            <div>
                                Status: <strong>{{ $sale->status }}</strong>
                            </div>
                            <div>
                                Payment Status: <strong>{{ $sale->payment_status }}</strong>
                            </div>
                        </div>

                    </div>

                    <div class="table-responsive-sm" style="margin-top: 30px;">
                        <table class="table table-striped">
                            <thead>
                            <tr>
                                <th class="align-middle">Product</th>
                                <th class="align-middle">Net Unit Price</th>
                                <th class="align-middle">Quantity</th>
                                <th class="align-middle">Discount</th>
                                <th class="align-middle">Tax</th>
                                <th class="align-middle">Sub Total</th>
                            </tr>
                            </thead>
                            <tbody>

                            @php
                                $total_product_tax_amount = 0;
                                $total_product_discount_amount = 0;
                                $net_amount = 0;
                            @endphp
                            @foreach($sale->saleDetails as $item)
                                <tr>
                                    <td class="align-middle">
                                        {{ $item->product_name }} <br>
                                        <span class="badge badge-success">
                                                {{ $item->product_code }}
                                            </span>
                                    </td>

                                    <td class="align-middle">{{ format_currency($item->unit_price) }}</td>

                                    <td class="align-middle">
                                        {{ $item->quantity }}
                                    </td>

                                    <td class="align-middle">
                                        @php
                                            $total_product_discount_amount += $item->product_discount_amount;
                                        @endphp
                                        {{ format_currency($item->product_discount_amount) }}
                                    </td>

                                    <td class="align-middle">

                                        @php
                                            $total_product_tax_amount += $item->product_tax_amount;
                                        @endphp
                                        {{ format_currency($item->product_tax_amount) }}
                                        @if($item->product_tax_amount)
                                            <span
                                                class="badge badge-pill badge-info">{{ ucfirst($item->product_tax_type) }}</span>
                                        @endif
                                    </td>

                                    <td class="align-middle">
                                        {{ format_currency($item->sub_total) }}
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="row">
                        <div class="col-xs-5 col-xs-offset-7">
                            <table class="table">
                                <tbody>
                                <tr>
                                    <td class="left"><strong>Discount</strong></td>
                                    <td class="right">{{ format_currency($total_product_discount_amount) }}</td>
                                </tr>
                                <tr>
                                    <td class="left"><strong>VAT ({{ config('cart.product_tax') }}%)</strong></td>
                                    <td class="right">{{ format_currency($total_product_tax_amount) }}</td>
                                </tr>
                                @if(settings()->enable_order_discount && $sale->discount_amount)
                                    <tr>
                                        <td class="left"><strong>Checkout Discount ({{ $sale->discount_percentage }}
                                                %)</strong>
                                        </td>
                                        <td class="right">{{ format_currency($sale->discount_amount) }}</td>
                                    </tr>
                                @endif
                                @if(settings()->enable_order_tax && $sale->tax_amount)

                                    <tr>
                                        <td class="left"><strong>Checkout VAT ({{ $sale->tax_percentage }}%)</strong>
                                        </td>
                                        <td class="right">{{ format_currency($sale->tax_amount) }}</td>
                                    </tr>
                                @endif
                                @if(settings()->enable_shipping && $sale->shipping_amount)
                                    <tr>
                                        <td class="left"><strong>Shipping</strong></td>
                                        <td class="right">{{ format_currency($sale->shipping_amount) }}</td>
                                    </tr>
                                @endif

                                <tr class="bg-gray-600">
                                    <td class="left font-xl"><strong>Grand Total</strong></td>
                                    <td class="right font-xl">
                                        <strong>{{ format_currency($sale->total_amount) }}</strong>
                                    </td>
                                </tr>
                                <tr style="background-color:#ddd;">
                                    <td class="left">
                                        <strong>Paid By:</strong> <span>{{ $sale->payment_method }}</span>
                                    </td>
                                    <td class="right">
                                        {{ format_currency($sale->paid_amount) }}
                                    </td>
                                </tr>
                                <tr style="background-color:#ddd;">
                                    <?php
                                    $change = $sale->paid_amount - $sale->total_amount;
                                    ?>
                                    <td class="left">
                                        <strong>
                                            @if($change>=0)
                                                Change
                                            @else
                                                Due Amount
                                            @endif
                                        </strong>
                                    </td>
                                    <td class="right">{{ format_currency($change) }}
                                    </td>
                                </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="row" style="margin-top: 25px;">
                        <div class="col-xs-12">
                            <p style="font-style: italic;text-align: center">
                                {{ settings()->company_name }} &copy; {{ date('Y') }}.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
