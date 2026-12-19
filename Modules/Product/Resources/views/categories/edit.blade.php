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
    <x-ui.drawer id="productCategoryEditPageDrawer" title="Edit Category" subtitle="Rename this category." :open="true" :close-href="route('product-categories.index')" max-width="sm:max-w-md">
        <form action="{{ route('product-categories.update', $category->id) }}" method="POST" class="space-y-4" data-guard-unsaved>
            @csrf
            @method('patch')
            <x-ui.input id="category-edit-code" label="Category Code" name="category_code" required :value="$category->category_code" placeholder="e.g. CA_01" autocomplete="off" enterkeyhint="next" />
            <x-ui.input id="category-edit-name" label="Category Name" name="category_name" required :value="$category->category_name" placeholder="e.g. Beverages" autocomplete="off" enterkeyhint="done" />
            <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-4">
                <a href="{{ route('product-categories.index') }}" class="btn btn-secondary">Cancel</a>
                <x-ui.button type="submit" icon="check">Update Category</x-ui.button>
            </div>
        </form>
    </x-ui.drawer>
@endsection
