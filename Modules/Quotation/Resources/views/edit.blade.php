@extends('layouts.app')

@section('title', 'Edit Quotation')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('quotations.index') }}">Quotations</a></li>
        <li class="breadcrumb-item active">Edit</li>
    </ol>
@endsection

@section('content')
<div class="mb-1"><x-ui.card title="Add Products" subtitle="Search products to update this order."><livewire:search-product/></x-ui.card></div>
    <form id="quotation-form" action="{{ route('quotations.update', $quotation) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <x-ui.card title="Quotation Details" subtitle="Reference, customer and payment information.">

<div class="admin-form-grid-3">
    <x-ui.input label="Reference" name="reference" required readonly bg-stone-100 :value="$quotation->reference" />
    <x-ui.select label="Customer" name="customer_id" required >
        
        @foreach(\Modules\People\Entities\Customer::all() as $party)
    <option value="{{ $party->id }}" @selected(old('customer_id', $quotation->customer_id) == $party->id)>{{ $party->customer_name }}</option>
@endforeach
    </x-ui.select>
    <x-ui.input label="Date" name="date" type="date" required :value="$quotation->getAttributes()['date']" />
</div>
<div class="admin-form-grid-3">
    <x-ui.select label="Status" name="status" required>
        <option value="Pending" @selected(old('status', $quotation->status) === 'Pending')>Pending</option>
<option value="Sent" @selected(old('status', $quotation->status) === 'Sent')>Sent</option>
    </x-ui.select>
    
</div>
        </x-ui.card>
        <x-ui.card title="Order Items" subtitle="Update quantities or remove items from this order.">
            <livewire:product-cart :cartInstance="'quotation'" :data="$quotation"/>
        </x-ui.card>
        <x-ui.card title="Note">
            <x-ui.textarea label="Note (If Needed)" name="note" rows="4" :value="$quotation->note" placeholder="Optional notes for this quotation" />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('quotations.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Quotation</button>
        </div>
    </form>
@endsection
