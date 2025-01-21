@php use Carbon\Carbon; @endphp
@extends('layouts.app')

@section('title', 'Sales Details')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sales.index') }}">Sales</a></li>
        <li class="breadcrumb-item active">Details</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="row">
            <div class="col-lg-12">
                <div class="card">
                    <div class="card-header d-flex flex-wrap align-items-center">
                        <div>
                            Reference: <strong>{{ $sale->reference }}</strong>
                        </div>
                        <a target="_blank" class="btn btn-md btn-sm btn-secondary mfs-auto mfe-1 d-print-none"
                           href="{{ route('sales.pdf', $sale->id) }}">
                            <i class="bi bi-printer"></i> Print
                        </a>
                        <a target="_blank" class="btn btn-md btn-sm btn-info mfe-1 d-print-none"
                           href="{{ route('sales.pdf', $sale->id) }}">
                            <i class="bi bi-save"></i> Save
                        </a>
                    </div>
                    <div class="card-body">
                        <div class="row mb-4">
                            <div class="col-sm-4 mb-3 mb-md-0">
                                <h5 class="mb-2 border-bottom pb-2">Company Info:</h5>
                                <div><strong>{{ settings()->company_name }}</strong></div>
                                <div>{{ settings()->company_address }}</div>
                                <div>Email: {{ settings()->company_email }}</div>
                                <div>Phone: {{ settings()->company_phone }}</div>
                            </div>
                            <div class="col-sm-4 mb-3 mb-md-0">
                                <h5 class="mb-2 border-bottom pb-2">Customer Info:</h5>
                                <div><strong>{{ isset($customer) ? $customer->customer_name : '-' }}</strong></div>
                                <div>{{ isset($customer) ?  $customer->address : '-' }}</div>
                                <div>Email: {{ isset($customer) ? $customer->customer_email : '-' }}</div>
                                <div>Phone: {{ isset($customer) ? $customer->customer_phone : '-' }}</div>
                            </div>

                            <div class="col-sm-4 mb-3 mb-md-0">
                                <h5 class="mb-2 border-bottom pb-2">Invoice Info:</h5>
                                <div>Invoice: <strong>INV/{{ $sale->reference }}</strong></div>
                                <div>Date: {{ Carbon::parse($sale->date)->format('d M, Y') }}</div>
                                <div>
                                    Status: <strong>{{ $sale->status }}</strong>
                                </div>
                                <div>
                                    Payment Status: <strong>{{ $sale->payment_status }}</strong>
                                </div>
                            </div>

                        </div>

                        <div class="table-responsive-sm">
                            <table class="table table-striped">
                                <thead>
                                <tr>
                                    <th class="align-middle">Product</th>
                                    <th class="align-middle">Net Unit Price</th>
                                    <th class="align-middle">Quantity</th>
                                    <th class="align-middle">Discount</th>
                                    <th class="align-middle">VAT</th>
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
                                            <a
                                                href="{{ route('products.show', $item->product_id) }}" class="text-decoration-none text-dark">{{ $item->product_name }}</a>
                                           <br>
                                            <span class="badge badge-primary">
                                                {{ $item->product_code }}
                                            </span>
                                        </td>

                                        <td class="align-middle">
                                            @if($item->is_wholesale)
                                                <span
                                                    style="text-decoration: line-through;">{{ format_currency($item->unit_price) }}</span>
                                                <strong>{{ format_currency($item->price) }}</strong><br>
                                                <div class="badge badge-pill badge-success">Wholesale Price</div>
                                            @else
                                                {{ format_currency($item->price) }}
                                            @endif
                                        </td>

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
{{--                                            @if($item->product_tax_amount)--}}
{{--                                                <span--}}
{{--                                                    class="badge badge-pill badge-info">{{ ucfirst($item->product_tax_type) }}</span>--}}
{{--                                            @endif--}}
                                        </td>

                                        <td class="align-middle">
                                            @php
                                                $net_amount += $item->sub_total;
                                            @endphp
                                            {{ format_currency($item->sub_total) }}
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="row">
                            <div class="col-lg-4 col-sm-5 ml-md-auto">
                                <table class="table">
                                    <tbody>
                                    <tr>
                                        <td class="left"><strong>Discount</strong></td>
                                        <td class="right">{{ format_currency($total_product_discount_amount) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="left"><strong>VAT  ({{ config('cart.product_tax') }}%)</strong></td>
                                        <td class="right">{{ format_currency($total_product_tax_amount) }}</td>
                                    </tr>
                                    @if(settings()->enable_order_discount)
                                        <tr>
                                            <td class="left"><strong>Checkout Discount ({{ $sale->discount_percentage }}
                                                    %)</strong>
                                            </td>
                                            <td class="right">{{ format_currency($sale->discount_amount) }}</td>
                                        </tr>
                                    @endif
                                    @if(settings()->enable_order_tax)

                                        <tr>
                                            <td class="left"><strong>Checkout VAT ({{ $sale->tax_percentage }}
                                                    %)</strong>
                                            </td>
                                            <td class="right">{{ format_currency($sale->tax_amount) }}</td>
                                        </tr>
                                    @endif
                                    @if(settings()->enable_shipping)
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
                                        <td class="right @if($change<0) text-danger @endif">{{ format_currency($change) }}
                                        </td>
                                    </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

