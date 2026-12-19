@extends('layouts.app')

@section('title', 'Expense Categories')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('expenses.index') }}">Expenses</a></li>
        <li class="breadcrumb-item active">Categories</li>
    </ol>
@endsection

@section('content')
    @php
        $createOpen = old('_expense_category_form') === 'create';
        $editOpen = old('_expense_category_form') === 'edit';
        $editId = old('category_id');
    @endphp
    <x-ui.datatable :data-table="$dataTable" add-drawer-target="#expenseCategoryCreateDrawer" add-label="Add Category" />

    <x-ui.drawer id="expenseCategoryCreateDrawer" title="Create Expense Category" subtitle="Group expenses for clearer reporting." :open="$createOpen" max-width="sm:max-w-md">
        <form action="{{ route('expense-categories.store') }}" method="POST" class="space-y-4" data-admin-form>
            @csrf
            <input type="hidden" name="_expense_category_form" value="create">
            <x-ui.input id="expense-category-create-name" label="Category Name" name="category_name" required placeholder="e.g. Rent, Utilities" autocomplete="off" enterkeyhint="done" />
            <x-ui.textarea id="expense-category-create-description" label="Description" name="category_description" rows="2" placeholder="Optional notes (up to 1000 characters)" maxlength="1000" />
            <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-4">
                <button type="button" class="btn btn-secondary" data-drawer-close>Cancel</button>
                <x-ui.button type="submit" icon="check">Create Category</x-ui.button>
            </div>
        </form>
    </x-ui.drawer>

    <x-ui.drawer id="expenseCategoryEditDrawer" title="Edit Expense Category" subtitle="Rename or update this category." :open="$editOpen" max-width="sm:max-w-md">
        <form action="{{ $editId ? route('expense-categories.update', $editId) : '#' }}" method="POST" class="space-y-4" data-admin-form>
            @csrf
            @method('patch')
            <input type="hidden" name="_expense_category_form" value="edit">
            <input type="hidden" name="category_id" value="{{ $editId }}">
            <x-ui.input id="expense-category-edit-name" label="Category Name" name="category_name" required :value="old('category_name')" placeholder="e.g. Rent, Utilities" autocomplete="off" enterkeyhint="done" />
            <x-ui.textarea id="expense-category-edit-description" label="Description" name="category_description" rows="2" :value="old('category_description')" placeholder="Optional notes (up to 1000 characters)" maxlength="1000" />
            <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-4">
                <button type="button" class="btn btn-secondary" data-drawer-close>Cancel</button>
                <x-ui.button type="submit" icon="check">Update Category</x-ui.button>
            </div>
        </form>
    </x-ui.drawer>
@endsection
