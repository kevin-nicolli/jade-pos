@extends('layouts.app')

@section('title', 'Products')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Products</li>
    </ol>
@endsection

@section('content')
    <x-ui.datatable :data-table="$dataTable" add-route="{{ route('products.create') }}" add-label="Add Product" />
    @include('product::includes.quick-product-drawer')
@endsection
