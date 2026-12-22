@extends('layouts.app')

@section('title', 'Edit Expense')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('expenses.index') }}">Expenses</a></li>
        <li class="breadcrumb-item active">Edit</li>
    </ol>
@endsection

@section('content')
    @php $categories = \Modules\Expense\Entities\ExpenseCategory::orderBy('category_name')->get(); @endphp
    <x-ui.drawer id="expenseEditDrawer" title="Edit Expense" subtitle="Update this expense record." :open="true" :close-href="route('expenses.index')" max-width="sm:max-w-lg">
        <form id="expense-form" action="{{ route('expenses.update', $expense) }}" method="POST" class="space-y-4" data-guard-unsaved data-expense-form>
            @csrf
            @method('patch')
            <div class="admin-form-grid">
                <x-ui.input label="Reference" name="reference" required readonly :value="$expense->reference" />
                <div class="flex items-end gap-2">
                    <x-ui.input class="min-w-0 flex-1" label="Date" name="date" type="date" required :value="$expense->getAttributes()['date']" />
                    <button type="button" class="btn btn-secondary shrink-0" data-set-today="#field-date" title="Use today's date">Today</button>
                </div>
            </div>
            <x-ui.combobox label="Category" name="category_id" required placeholder="Select category" search-placeholder="Search categories…" empty-text="No expense categories found"
                :options="$categories->map(fn ($category) => ['value' => $category->id, 'label' => $category->category_name])->all()" :selected="$expense->category_id" />
            <div class="space-y-1.5">
                <x-ui.currency-input label="Amount" name="amount" id="amount" required :value="$expense->amount" hint="Enter the receipt total." />
                <p data-expense-amount-warning class="hidden rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800" role="status">Amount is zero or negative. Check this before saving.</p>
            </div>
            <x-ui.textarea label="Details" name="details" rows="3" :value="$expense->details" placeholder="What was this expense for?" maxlength="1000" />
            <x-ui.audit-reason label="Reason for expense change" hint="Stored in the audit history." />
            <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-4">
                <a href="{{ route('expenses.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Expense</button>
            </div>
        </form>
    </x-ui.drawer>
@endsection

@push('page_scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var form = document.querySelector('[data-expense-form]');
            if (!form) return;
            var amount = form.querySelector('input[name="amount"]');
            var warning = form.querySelector('[data-expense-amount-warning]');
            var sync = function () {
                var value = window.jadeGetCurrencyNumber ? window.jadeGetCurrencyNumber(amount) : null;
                if (warning) warning.classList.toggle('hidden', value === null || value > 0);
            };
            amount?.addEventListener('input', sync);
            amount?.addEventListener('change', sync);
            sync();
        });
    </script>
@endpush
