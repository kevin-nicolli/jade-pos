@extends('layouts.app')

@section('title', 'Edit Product Category')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('products.index') }}">Products</a></li>
        <li class="breadcrumb-item"><a href="{{ route('product-categories.index') }}">Categories</a></li>
        <li class="breadcrumb-item active">Edit</li>
    </ol>
@endsection

@section('content')
<form action="{{ route('product-categories.update', $category->id) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <x-ui.card title="Category Details" subtitle="Categories group products in lists, reports and POS.">
            <x-ui.input label="Category Code" name="category_code" required :value="$category->category_code" placeholder="e.g. CA_01" />
            <x-ui.input label="Category Name" name="category_name" required :value="$category->category_name" placeholder="e.g. Beverages" />
        </x-ui.card>
    <div class="admin-sticky-actions">
        <a href="{{ route('product-categories.index') }}" class="btn btn-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Category</button>
    </div>
    </form>
@endsection
