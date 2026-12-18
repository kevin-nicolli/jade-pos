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
@push('page_css')
        @livewireStyles
    @endpush
    <div class="space-y-5">
        <x-ui.card title="Add Products" subtitle="Search and select products to adjust stock.">
            <livewire:search-product/>
        </x-ui.card>
        <form action="{{ route('adjustments.update', $adjustment) }}" method="POST" class="space-y-5" data-guard-unsaved>
            @csrf
            @method('patch')
        <x-ui.card title="Adjustment Details" subtitle="Stock adjustments change product quantities immediately.">
            @php $isEdit = isset($adjustment); @endphp
            <div class="admin-form-grid">
                <x-ui.input label="Reference" name="reference" required readonly :value="$isEdit ? $adjustment->getAttributes()['reference'] : 'ADJ'" />
                <x-ui.input label="Date" name="date" type="date" required :value="$isEdit ? $adjustment->getAttributes()['date'] : now()->format('Y-m-d')" />
            </div>
            <x-ui.textarea label="Note (If Needed)" name="note" rows="4" :value="$isEdit ? $adjustment->note : null" placeholder="Reason for this stock adjustment" />
            <div class="pt-2">
                <h3 class="mb-2 text-sm font-bold text-stone-800">Products to Adjust</h3>
                <div class="admin-table-wrap p-2">
                    <livewire:adjustment.product-table :adjustedProducts="$adjustment->adjustedProducts->toArray()"/>
                </div>
            </div>
        </x-ui.card>
    <div class="admin-sticky-actions">
        <a href="{{ route('adjustments.index') }}" class="btn btn-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Adjustment</button>
    </div>
        </form>
    </div>
@endsection
