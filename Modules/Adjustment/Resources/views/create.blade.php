@extends('layouts.app')

@section('title', 'Create Adjustment')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('adjustments.index') }}">Stock Adjustments</a></li>
        <li class="breadcrumb-item active">Add</li>
    </ol>
@endsection

@section('content')
    <x-ui.drawer id="adjustmentCreateDrawer" title="Add Stock Adjustment" subtitle="Adjust stock for one or more products." :open="true" :close-href="route('adjustments.index')" max-width="sm:max-w-2xl">
        <form action="{{ route('adjustments.store') }}" method="POST" class="space-y-4" data-guard-unsaved>
            @csrf
            <x-ui.card title="Adjustment Details" subtitle="Stock adjustments change product quantities immediately.">
                <div class="admin-form-grid">
                    <x-ui.input label="Reference" name="reference" required readonly :value="'ADJ'" hint="Generated when the adjustment is saved." />
                    <x-ui.input label="Date" name="date" type="date" required :value="now()->format('Y-m-d')" />
                </div>
                <x-ui.textarea label="Note (If Needed)" name="note" rows="3" :value="old('note')" placeholder="Reason for this stock adjustment" />
                <div class="mt-4 border-t border-stone-200 pt-4">
                    <h3 class="text-sm font-bold text-stone-800">Products to Adjust</h3>
                    <p class="mt-1 text-xs text-stone-500">Search by product name or code. If validation fails, the product rows reset and must be added again.</p>
                    <div class="mt-3"><livewire:search-product /></div>
                    <div class="admin-table-wrap adjustment-table-wrap mt-3 p-2">
                        <livewire:adjustment.product-table />
                    </div>
                </div>
            </x-ui.card>
            <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-4">
                <a href="{{ route('adjustments.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Create Adjustment</button>
            </div>
        </form>
    </x-ui.drawer>
@endsection
