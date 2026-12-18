@extends('layouts.app')

@section('title', 'Create Quotation')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('quotations.index') }}">Quotations</a></li>
        <li class="breadcrumb-item active">Add</li>
    </ol>
@endsection

@section('content')
<form id="quotation-form" action="{{ route('quotations.store') }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        
        <x-ui.card title="Quotation Details" subtitle="Reference, customer and payment information.">

<div class="admin-form-grid-3">
    <x-ui.input label="Reference" name="reference" required readonly  :value="'QT'" />
    <x-ui.select label="Customer" name="customer_id" required >
        <option value="0">Select Customer</option>
        @foreach(\Modules\People\Entities\Customer::all() as $party)
    <option value="{{ $party->id }}" @selected(old('customer_id', 0) == $party->id)>{{ $party->customer_name }}</option>
@endforeach
    </x-ui.select>
    <x-ui.input label="Date" name="date" type="date" required :value="now()->format('Y-m-d')" />
</div>
<div class="admin-form-grid-3">
    <x-ui.select label="Status" name="status" required>
        <option value="Pending" @selected(old('status', 'Pending') === 'Pending')>Pending</option>
<option value="Sent" @selected(old('status', 'Pending') === 'Sent')>Sent</option>
    </x-ui.select>
    
</div>
        </x-ui.card>
        <x-ui.card title="Products" subtitle="Search and add products to this order.">
            <livewire:product-cart :cartInstance="'quotation'"/>
        </x-ui.card>
        <x-ui.card title="Note">
            <x-ui.textarea label="Note (If Needed)" name="note" rows="4" :value="null" placeholder="Optional notes for this quotation" />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('quotations.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Create Quotation</button>
        </div>
    </form>
@endsection
