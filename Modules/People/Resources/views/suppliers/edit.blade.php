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
<form action="{{ route('suppliers.update', $supplier) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <x-ui.card title="Contact Information" subtitle="Required fields are marked with *">
            <div class="admin-form-grid">
                <x-ui.input label="Supplier Name" name="supplier_name" required :value="isset($supplier) ? $supplier->supplier_name : null" placeholder="Full name" autocomplete="name" />
                <x-ui.input label="Email" name="supplier_email" type="email" required :value="isset($supplier) ? $supplier->supplier_email : null" placeholder="name@example.com" autocomplete="email" inputmode="email" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.input label="Phone" name="supplier_phone" type="tel" required :value="isset($supplier) ? $supplier->supplier_phone : null" placeholder="e.g. 0917 000 0000" autocomplete="tel" inputmode="tel" />
                <x-ui.input label="City" name="city" required :value="isset($supplier) ? $supplier->city : null" placeholder="City" autocomplete="address-level2" />
                <x-ui.input label="Country" name="country" required :value="isset($supplier) ? $supplier->country : null" placeholder="Country" autocomplete="country-name" />
            </div>
            <x-ui.textarea label="Address" name="address" rows="3" required :value="isset($supplier) ? $supplier->address : null" placeholder="Street, barangay, province" autocomplete="street-address" />
        </x-ui.card>
    <div class="admin-sticky-actions">
        <a href="{{ route('suppliers.index') }}" class="btn btn-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Supplier</button>
    </div>
    </form>
@endsection
