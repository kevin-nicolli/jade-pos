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
<form action="{{ route('expense-categories.update', $expenseCategory) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <x-ui.card title="Category Details" subtitle="Group expenses for clearer reporting.">
            <x-ui.input label="Category Name" name="category_name" required :value="$expenseCategory->category_name" placeholder="e.g. Rent, Utilities" />
            <x-ui.textarea label="Description" name="category_description" rows="4" :value="$expenseCategory->category_description" placeholder="Optional notes" />
        </x-ui.card>
    <div class="admin-sticky-actions">
        <a href="{{ route('expense-categories.index') }}" class="btn btn-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Category</button>
    </div>
    </form>
@endsection
