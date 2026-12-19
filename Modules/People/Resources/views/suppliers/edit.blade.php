@extends('layouts.app')

@section('title', 'Edit Supplier')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('suppliers.index') }}">Suppliers</a></li>
        <li class="breadcrumb-item active">Edit</li>
    </ol>
@endsection

@section('content')
    <form id="supplier-form" action="{{ route('suppliers.update', $supplier) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <x-ui.card title="Contact Information" subtitle="Required fields are marked with *">
            <div class="admin-form-grid">
                <x-ui.input label="Supplier Name" name="supplier_name" required :value="$supplier->supplier_name" placeholder="Full name" autocomplete="name" enterkeyhint="next" />
                <x-ui.input label="Email" name="supplier_email" type="email" required :value="$supplier->supplier_email" placeholder="name@example.com" autocomplete="email" inputmode="email" enterkeyhint="next" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.input label="Phone" name="supplier_phone" type="tel" required :value="$supplier->supplier_phone" placeholder="e.g. 0917 000 0000" autocomplete="tel" inputmode="tel" enterkeyhint="next" />
                <x-ui.input label="City" name="city" required :value="$supplier->city" placeholder="City" autocomplete="address-level2" enterkeyhint="next" />
                <x-ui.input label="Country" name="country" required :value="$supplier->country" placeholder="Country" autocomplete="country-name" enterkeyhint="next" />
            </div>
            <x-ui.textarea label="Address" name="address" rows="3" required :value="$supplier->address" placeholder="Street, barangay, province" autocomplete="street-address" />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('suppliers.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Supplier</button>
        </div>
    </form>
@endsection
