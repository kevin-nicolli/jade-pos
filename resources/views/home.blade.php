@extends('layouts.app')

@section('title', 'Home')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item active">Home</li>
    </ol>
@endsection

@push('page_css')
    <style>
        .btn a {
            text-decoration: none;
        }

        .btn-custom {
            font-size: 1.5rem;
            padding: 1rem 2rem;
            border-radius: 10px;
            margin: 0.5rem;
            transition: background-color 0.3s ease;
            color: #fff;
            /*width: 220px;*/
            text-align: center; /* Center text horizontally */
            line-height: 2; /* Vertically center text */
            width: 100% !important; /* Dynamic width based on content */
            min-width: 350px; /* Minimum width for consistency */
            height: 150px;
        }

        .btn-custom i {
            font-size: 35px;
        }

        .btn-custom:hover {
            transform: scale(1.05);
            color: #fff;
        }

        .btn-sales {
            background-color: #FF5733;
        }

        .btn-products {
            background-color: #078fa6;
        }

        .btn-stock-adjustments {
            background-color: rgba(222, 0, 79, 0.62);
        }

        .btn-quotations {
            background-color: #F39C12;
        }

        .btn-purchases {
            background-color: #27AE60;
        }

        .btn-purchase-returns {
            background-color: #9B59B6;
        }

        .btn-sale-returns {
            background-color: #E74C3C;
        }

        .btn-expenses {
            background-color: #3498DB;
        }

        .btn-reports {
            background-color: #34495E;
        }

        .btn-user-management {
            background-color: #2980B9;
        }

        .btn-settings {
            background-color: #D35400;
        }
    </style>
@endpush

@section('content')
    <div class="container-fluid">
        <div class="row mb-1 border-light bg-white p-lg-5">
            <div class="row">
                <div class="col-lg-12">
                    <h4 class="text-justify text">
                        {{--                        <i class="bi bi-sun"></i>--}}
                        {{$greeting}}, <strong class="text-info">{{ auth()->user()->name }}</strong>
                    </h4>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4 col-lg-4">
                    <a href="/sales" class="btn btn-custom btn-sales">
                        <i class="bi bi-receipt"></i><br>
                        Sales
                    </a>
                </div>
                <div class="col-md-4 col-lg-4">

                    <a href="/products" class="btn btn-md btn-custom btn-products">
                        <i class="bi bi-journal-bookmark"></i><br>
                        Products
                    </a>
                </div>
                <div class="col-md-4 col-lg-4">

                    <a href="/adjustments" class="btn btn-md btn-custom btn-stock-adjustments">
                        <i class="bi bi-clipboard-check"></i><br>
                        Stock Adjustments
                    </a>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4 col-lg-4">

                    <a href="/quotations" class="btn btn-md btn-custom btn-quotations">
                        <i class="bi bi-cart-check"></i><br>
                        Quotations
                    </a>
                </div>
                <div class="col-md-4 col-lg-4">

                    <a href="/purchases" class="btn btn-md btn-custom btn-purchases">
                        <i class="bi bi-bag"></i><br>
                        Purchases
                    </a>
                </div>
                <div class="col-md-4 col-lg-4">

                    <a href="/purchase-returns" class="btn btn-md btn-custom btn-purchase-returns">
                        <i class="bi bi-arrow-return-right"></i><br>
                        Purchase Returns
                    </a>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4 col-lg-4">

                    <a href="/sale-returns" class="btn btn-md btn-custom btn-sale-returns">
                        <i class="bi bi-arrow-return-right"></i><br>
                        Sale Returns
                    </a>
                </div>
                <div class="col-md-4 col-lg-4">

                    <a href="/expenses" class="btn btn-md btn-custom btn-expenses">
                        <i class="bi bi-wallet2"></i><br>
                        Expenses
                    </a>
                </div>
                <div class="col-md-4 col-lg-4">

                    <a href="/settings" class="btn btn-md btn-custom btn-settings">
                        <i class="bi bi-sliders"></i><br>
                        Settings
                    </a>
                </div>
            </div>
        </div>
    </div>
@endsection
