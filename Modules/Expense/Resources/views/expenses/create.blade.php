@extends('layouts.app')

@section('title', 'Create Expense')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('expenses.index') }}">Expenses</a></li>
        <li class="breadcrumb-item active">Add</li>
    </ol>
@endsection

@section('content')
    @php $categories = \Modules\Expense\Entities\ExpenseCategory::orderBy('category_name')->get(); @endphp
    <x-ui.drawer id="expenseCreateDrawer" title="Create Expense" subtitle="Record a business expense." :open="true" :close-href="route('expenses.index')" max-width="sm:max-w-lg">
        <form id="expense-form" action="{{ route('expenses.store') }}" method="POST" class="space-y-4" data-guard-unsaved data-expense-form>
            @csrf
            <input type="hidden" name="reference" value="{{ old('reference', 'EXP') }}">
            <div class="admin-form-grid">
                <div class="space-y-1.5">
                    <p class="text-sm font-semibold text-stone-700">Reference</p>
                    <p class="flex min-h-[48px] items-center rounded-xl border border-stone-200 bg-stone-50 px-3 text-sm text-stone-500">Generated automatically on save</p>
                </div>
                <div class="flex items-end gap-2">
                    <x-ui.input class="min-w-0 flex-1" label="Date" name="date" type="date" required :value="now()->format('Y-m-d')" />
                    <button type="button" class="btn btn-secondary shrink-0" data-set-today="#field-date" title="Use today's date">Today</button>
                </div>
            </div>
            <x-ui.combobox label="Category" name="category_id" required placeholder="Select category" search-placeholder="Search categories…" empty-text="No expense categories found"
                :options="$categories->map(fn ($category) => ['value' => $category->id, 'label' => $category->category_name])->all()" />
            <div class="space-y-1.5">
                <x-ui.currency-input label="Amount" name="amount" id="amount" required :value="old('amount')" hint="Enter the receipt total." />
                <p data-expense-amount-warning class="hidden rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800" role="status">Amount is zero or negative. Check this before saving.</p>
            </div>
            <x-ui.textarea label="Details" name="details" rows="3" :value="old('details')" placeholder="What was this expense for?" maxlength="1000" />
            <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-4">
                <a href="{{ route('expenses.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" name="save_action" value="add_another" class="btn btn-secondary">Save &amp; Add Another</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Create Expense</button>
            </div>
        </form>
    </x-ui.drawer>
@endsection
