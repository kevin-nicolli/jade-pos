@extends('layouts.app')

@section('title', 'Edit Sale Return')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('sale-returns.index') }}">Sale Returns</a></li>
        <li class="breadcrumb-item active">Edit</li>
    </ol>
@endsection

@section('content')
    @php
        $customers = \Modules\People\Entities\Customer::orderBy('customer_name')->get();
        $customerOptions = $customers->map(fn ($customer) => [
            'value' => $customer->id,
            'label' => $customer->customer_name,
            'subtitle' => trim(($customer->customer_email ?? '') . ($customer->customer_phone ? ' · ' . $customer->customer_phone : '')),
        ])->all();
        $saleOptions = \Modules\Sale\Entities\Sale::where('status', '!=', 'Void')->orderByDesc('id')->limit(100)->get()
            ->mapWithKeys(fn ($sale) => [$sale->id => $sale->reference . ' · ' . $sale->customer_name . ' · ' . format_currency($sale->total_amount)])
            ->all();
    @endphp
    <form id="sale_return-form" action="{{ route('sale-returns.update', $sale_return) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <x-ui.card title="Sale Return Details" subtitle="Reference, customer and payment information.">
            <div class="admin-form-grid-3">
                <x-ui.input label="Reference" name="reference" required readonly :value="$sale_return->reference" />
                <x-ui.combobox label="Customer" name="customer_id" required placeholder="Select customer" search-placeholder="Search customers…" empty-text="No customers found" :options="$customerOptions" :selected="$sale_return->customer_id" />
                <x-ui.input label="Date" name="date" type="date" required :value="$sale_return->getAttributes()['date']" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.select label="Original Sale (optional)" name="sale_id" placeholder="No linked sale" :options="$saleOptions" :selected="old('sale_id', $sale_return->sale_id)" hint="Linked returns block voiding the sale and match returned lines to the original sale." />
                <x-ui.select label="Return Condition" name="return_condition" required hint="Only resellable items can return to sellable stock.">
                    <option value="resellable" @selected(old('return_condition', $sale_return->return_condition ?? 'resellable') === 'resellable')>Resellable</option>
                    <option value="damaged" @selected(old('return_condition', $sale_return->return_condition) === 'damaged')>Damaged</option>
                    <option value="spoiled" @selected(old('return_condition', $sale_return->return_condition) === 'spoiled')>Spoiled</option>
                </x-ui.select>
                <x-ui.select label="Restock Stock" name="restock" required hint="Choose No to keep returned items out of sellable stock.">
                    <option value="1" @selected((string) old('restock', ($sale_return->restock ?? true) ? '1' : '0') === '1')>Yes</option>
                    <option value="0" @selected((string) old('restock', ($sale_return->restock ?? true) ? '1' : '0') === '0')>No</option>
                </x-ui.select>
            </div>
            <div class="admin-form-grid-3">
                <x-ui.select label="Status" name="status" required hint="Resellable stock is restored when status is Completed and restock is Yes.">
                    <option value="Pending" @selected(old('status', $sale_return->status) === 'Pending')>Pending</option>
                    <option value="Shipped" @selected(old('status', $sale_return->status) === 'Shipped')>Shipped</option>
                    <option value="Completed" @selected(old('status', $sale_return->status) === 'Completed')>Completed</option>
                </x-ui.select>
                <x-ui.input label="Payment Method" name="payment_method" required readonly :value="old('payment_method', $sale_return->payment_method)" hint="Payment method is fixed after return creation." />
                <x-ui.currency-input label="Amount Received" name="paid_amount" id="paid_amount" required readonly :value="old('paid_amount', $sale_return->paid_amount)" hint="Amount received cannot exceed the return total ({{ format_currency($sale_return->total_amount) }})." />
            </div>
        </x-ui.card>
        <x-ui.card title="Order Items" subtitle="Search products, then update quantities or items in this return.">
            <div class="mb-4"><livewire:search-product /></div>
            <livewire:product-cart :cartInstance="'sale_return'" :data="$sale_return" />
        </x-ui.card>
        <x-ui.card title="Note">
            <x-ui.textarea label="Note (If Needed)" name="note" rows="3" :value="$sale_return->note" placeholder="Optional notes for this sale return" />
            <x-ui.audit-reason label="Reason for return change" hint="Stored in the audit history." />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('sale-returns.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Sale Return</button>
        </div>
    </form>
@endsection
