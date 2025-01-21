@extends('layouts.app')

@section('title', 'Home')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item active">Home</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        @can('show_total_stats')
            <div class="row">
                <div class="col-md-6 col-lg-3">
                    <div class="card border-0">
                        <div class="card-body p-0 d-flex align-items-center shadow-sm">
                            <div class="bg-gradient-primary p-4 mfe-3 rounded-left">
                                <i class="bi bi-bar-chart font-2xl"></i>
                            </div>
                            <div>
                                <div class="text-value text-primary">{{ format_currency($revenue) }}</div>
                                <div class="text-muted text-uppercase font-weight-bold small">Revenue <small
                                        class="{{$revenue>$prev_revenue? 'text-success' : 'text-danger'}} small text-right">
                                        +{{ format_currency($revenue-$prev_revenue)}}</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 col-lg-3">
                    <div class="card border-0">
                        <div class="card-body p-0 d-flex align-items-center shadow-sm">
                            <div class="bg-gradient-warning p-4 mfe-3 rounded-left">
                                <i class="bi bi-arrow-return-left font-2xl"></i>
                            </div>
                            <div>
                                <div class="text-value text-warning">{{ format_currency($sale_returns) }}</div>
                                <div class="text-muted text-uppercase font-weight-bold small">Sales Return</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 col-lg-3">
                    <div class="card border-0">
                        <div class="card-body p-0 d-flex align-items-center shadow-sm">
                            <div class="bg-gradient-info p-4 mfe-3 rounded-left">
                                <i class="bi bi-arrow-return-right font-2xl"></i>
                            </div>
                            <div>
                                <div class="text-value text-success">{{ format_currency($purchase_returns) }}</div>
                                <div class="text-muted text-uppercase font-weight-bold small">Purchases Return</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 col-lg-3">
                    <div class="card border-0">
                        <div class="card-body p-0 d-flex align-items-center shadow-sm">
                            <div class="bg-gradient-success p-4 mfe-3 rounded-left">
                                <i class="bi bi-trophy font-2xl"></i>
                            </div>
                            <div>
                                <div class="text-value text-info">{{ format_currency($profit) }}</div>
                                <div class="text-muted text-uppercase font-weight-bold small">Profit <small
                                        class="{{ $profit>$prev_profit? 'text-success' : 'text-danger' }} small text-right">
                                        +{{ format_currency($profit-$prev_profit)}}</small></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endcan
        <div class="row mb-4">
            @can('show_month_overview')
                <div class="col-lg-4">
                    <div class="card border-0 shadow-sm mh-100" style="height: 100%;">
                        <div class="card-header text-xxl-center text-xxl-center font-lg font-weight-bold">
                            Overview of {{ now()->format('F Y') }}
                        </div>
                        <div class="card-body d-flex justify-content-center">
                            <div class="chart-container" style="position: relative; height:auto; width:280px">
                                <canvas id="currentMonthChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            @endcan
            @can('show_weekly_sales_purchases')
                <div class="col-lg-8">
                    @can('show_weekly_sales_purchases')
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header text-xxl-center text-xxl-center font-lg font-weight-bold">
                                Overview of Last 7 Days
                            </div>
                            <div class="card-body">
                                <canvas id="salesPurchasesChart"></canvas>
                            </div>
                        </div>
                    @endcan

                </div>
            @endcan
        </div>

        @can('show_monthly_cashflow')
            <div class="row mb-4">
                <div class="col-lg-12">
                    <div class="card border-0 shadow-sm" style="height: 100%;">
                        <div class="card-header text-xxl-center text-xxl-center font-lg font-weight-bold">
                            Monthly Cash Flow (Payment Sent & Received)
                        </div>
                        <div class="card-body">
                            <canvas id="paymentChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        @endcan

        @php
            $categories = [];
        @endphp
        <div class="row mb-4">
            @can('show_top_categories')
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm mh-400" style="height: 100%;">
                        <div class="card-header text-xxl-center text-xxl-center font-lg font-weight-bold">
                            Top product categories of {{ now()->format('F Y') }}
                        </div>

                        <div class="card-body d-flex justify-content-center">
                            <div class="col-lg-12">
                                <div class="chart-container">
                                    <canvas id="currentMonthCategoriesChart"></canvas>
                                </div>
                                <div class="overflow-auto" style="max-height: 140px;">
                                    <table>
                                        <thead>
                                        <tr class="border-bottom">
                                            <th>Category Name</th>
                                            <th>Sales</th>
                                            <th>Profit</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @php
                                            $i = 0;
                                        @endphp

                                        @foreach ($top_categories as $category)
                                            @php
                                                $categories[$category->category_name] = $category->profit / 100;
                                                $i += 1;
                                            @endphp
                                            <tr>
                                                <td>{{ $i . '. ' . $category->category_name }}</td>
                                                <td>{{ format_currency($category->total_sales / 100) }}</td>
                                                <td>{{ format_currency($category->profit / 100) }}</td>
                                            </tr>
                                        @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endcan

            @php
                $products = [];
            @endphp
            @can('show_top_products')
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm mh-400" style="height: 100%;">
                        <div class="card-header text-xxl-center text-xxl-center font-lg font-weight-bold">
                            Top products of {{ now()->format('F Y') }}
                        </div>
                        <div class="card-body d-flex justify-content-center">
                            <div class="col-lg-12">

                                {{--                            <div class="chart-container">--}}
                                {{--                                <canvas id="currentMonthProductsChart"></canvas>--}}
                                {{--                            </div>--}}
                                <div>

                                    <table class="table-striped table-hover table-responsive">
                                        <thead>
                                        <tr class="text-center">
                                            <th>Product Name</th>
                                            <th>Sales</th>
                                            <th>Profit</th>
                                            <th>Quantity Sold</th>
                                        </tr>
                                        </thead>
                                        <tbody>

                                        @php
                                            $i = 0;
                                        @endphp
                                        @foreach ($top_products as $product)
                                            @php
                                                $products[$product->product_name] = $product->profit / 100;
                                                $i += 1;
                                            @endphp
                                            <tr class="">
                                                <td style="padding: 5px;"><strong>{{ $i }}. </strong><a
                                                        href="{{ route('products.show', $product->id) }}" class="text-decoration-none text-dark">{{ $product->product_name }}</a>
                                                </td>
                                                <td style="padding: 5px;">{{ format_currency($product->total_sales / 100) }}</td>
                                                <td style="padding: 5px;">{{ format_currency($product->profit / 100) }}</td>
                                                <td style="padding: 5px;">{{ $product->total_quantity . ' ' . $product->product_unit }}</td>
                                            </tr>
                                        @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endcan
        </div>

        @endsection

        @section('third_party_scripts')
            <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js"
                    crossorigin="anonymous" referrerpolicy="no-referrer"></script>
        @endsection

        @push('page_scripts')
            <script>
                let categories = JSON.parse('{!!json_encode($categories)!!}');
                let products = JSON.parse('{!!json_encode($products)!!}');
            </script>
    @vite('resources/js/chart-config.js')
    @endpush
