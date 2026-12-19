@extends('layouts.app')

@section('title', 'Edit Expense Category')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('expenses.index') }}">Expenses</a></li>
        <li class="breadcrumb-item"><a href="{{ route('expense-categories.index') }}">Categories</a></li>
        <li class="breadcrumb-item active">Edit</li>
    </ol>
@endsection

@section('content')
    <x-ui.drawer id="expenseCategoryEditPageDrawer" title="Edit Expense Category" subtitle="Rename or update this category." :open="true" :close-href="route('expense-categories.index')" max-width="sm:max-w-md">
        <form action="{{ route('expense-categories.update', $expenseCategory) }}" method="POST" class="space-y-4" data-guard-unsaved>
            @csrf
            @method('patch')
            <x-ui.input id="expense-category-edit-name" label="Category Name" name="category_name" required :value="$expenseCategory->category_name" placeholder="e.g. Rent, Utilities" autocomplete="off" enterkeyhint="done" />
            <x-ui.textarea id="expense-category-edit-description" label="Description" name="category_description" rows="2" :value="$expenseCategory->category_description" placeholder="Optional notes (up to 1000 characters)" maxlength="1000" />
            <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-4">
                <a href="{{ route('expense-categories.index') }}" class="btn btn-secondary">Cancel</a>
                <x-ui.button type="submit" icon="check">Update Category</x-ui.button>
            </div>
        </form>
    </x-ui.drawer>
@endsection
