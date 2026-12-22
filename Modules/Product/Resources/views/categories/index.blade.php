@extends('layouts.app')

@section('title', 'Product Categories')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('products.index') }}">Products</a></li>
        <li class="breadcrumb-item active">Categories</li>
    </ol>
@endsection

@section('content')
    <x-ui.datatable :data-table="$dataTable" add-drawer-target="#categoryCreateDrawer" add-label="Add Category" />
    @include('product::includes.category-modal', ['includeEdit' => true])
@endsection
