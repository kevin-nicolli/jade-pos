@extends('layouts.app')

@section('title', 'Edit Adjustment')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('adjustments.index') }}">Stock Adjustments</a></li>
        <li class="breadcrumb-item active">Edit</li>
    </ol>
@endsection

@section('content')
    <x-ui.drawer id="adjustmentEditDrawer" title="Edit Stock Adjustment" subtitle="Update details and adjusted products." :open="true" :close-href="route('adjustments.show', $adjustment)" max-width="sm:max-w-2xl">
        <form id="adjustment-form" action="{{ route('adjustments.update', $adjustment) }}" method="POST" class="space-y-4" data-guard-unsaved>
            @csrf
            @method('patch')
            <x-ui.card title="Adjustment Details" subtitle="Stock adjustments change product quantities immediately when saved.">
                <div class="admin-form-grid">
                    <x-ui.input label="Reference" name="reference" required readonly :value="$adjustment->getAttributes()['reference']" />
                    <x-ui.input label="Date" name="date" type="date" required :value="$adjustment->getAttributes()['date']" />
                </div>
                <x-ui.textarea label="Note (If Needed)" name="note" rows="3" :value="$adjustment->note" placeholder="Reason for this stock adjustment" />
                <x-ui.audit-reason label="Reason for adjustment change" hint="Stored in the audit history." />
                <div class="mt-4 border-t border-stone-200 pt-4">
                    <h3 class="text-sm font-bold text-stone-800">Products to Adjust</h3>
                    <p class="mt-1 text-xs text-stone-500">Search by product name or code. The preview shows stock after saving. If validation fails, the product rows reset.</p>
                    <div class="mt-3"><livewire:search-product /></div>
                    <div class="admin-table-wrap adjustment-table-wrap mt-3 p-2">
                        <livewire:adjustment.product-table :adjustedProducts="$adjustment->adjustedProducts->toArray()" />
                    </div>
                </div>
            </x-ui.card>
            <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-4">
                <a href="{{ route('adjustments.show', $adjustment) }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Adjustment</button>
            </div>
        </form>
    </x-ui.drawer>
@endsection
