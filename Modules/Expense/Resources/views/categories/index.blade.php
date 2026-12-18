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
    <x-ui.datatable :data-table="$dataTable" add-modal-target="#expenseCategoryCreateModal" add-label="Add Category" />

    <div class="modal" id="expenseCategoryCreateModal" tabindex="-1" role="dialog" aria-labelledby="expenseCategoryCreateModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="expenseCategoryCreateModalLabel">Create Expense Category</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <form action="{{ route('expense-categories.store') }}" method="POST" data-admin-form>
                    @csrf
                    <div class="modal-body">
                        <x-ui.input label="Category Name" name="category_name" required :value="old('category_name')" placeholder="e.g. Rent, Utilities" />
                        <x-ui.textarea label="Description" name="category_description" rows="3" :value="old('category_description')" placeholder="Optional notes" />
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                        <x-ui.button type="submit" icon="check">Create Category</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
