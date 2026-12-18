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
<form id="expense-form" action="{{ route('expenses.update', $expense) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <x-ui.card title="Expense Details" subtitle="Record a business expense.">
            @php $isEdit = isset($expense); @endphp
            <div class="admin-form-grid">
                <x-ui.input label="Reference" name="reference" required readonly :value="$isEdit ? $expense->reference : 'EXP'" />
                <x-ui.input label="Date" name="date" type="date" required :value="$isEdit ? $expense->getAttributes()['date'] : now()->format('Y-m-d')" />
            </div>
            <div class="admin-form-grid">
                <x-ui.select label="Category" name="category_id" required placeholder="Select Category" :selected="$isEdit ? $expense->category_id : null">
                    @foreach(\Modules\Expense\Entities\ExpenseCategory::all() as $expenseCategoryOption)
                        <option value="{{ $expenseCategoryOption->id }}" @selected(old('category_id', $isEdit ? $expense->category_id : null) == $expenseCategoryOption->id)>{{ $expenseCategoryOption->category_name }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.input label="Amount" name="amount" id="amount" required inputmode="decimal" :value="$isEdit ? $expense->amount : old('amount')" placeholder="0.00" />
            </div>
            <x-ui.textarea label="Details" name="details" rows="4" :value="$isEdit ? $expense->details : null" placeholder="What was this expense for?" />
        </x-ui.card>
    <div class="admin-sticky-actions">
        <a href="{{ route('expenses.index') }}" class="btn btn-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Expense</button>
    </div>
    </form>
@endsection

@push('page_scripts')
    <script src="{{ asset('js/jquery-mask-money.js') }}"></script>
    <script>
        $(document).ready(function () {
            $('#amount').maskMoney({
                prefix: '{{ settings()->currency->symbol }}',
                thousands: '{{ settings()->currency->thousand_separator }}',
                decimal: '{{ settings()->currency->decimal_separator }}',
            });
            @if(isset($expense))
            $('#amount').maskMoney('mask');
            @endif
            $('#expense-form').on('submit', function () {
                var amount = $('#amount').maskMoney('unmasked')[0];
                $('#amount').val(amount);
            });
        });
    </script>
@endpush
