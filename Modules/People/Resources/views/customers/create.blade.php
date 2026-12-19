@extends('layouts.app')

@section('title', 'Create Customer')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('customers.index') }}">Customers</a></li>
        <li class="breadcrumb-item active">Add</li>
    </ol>
@endsection

@section('content')
    <form id="customer-form" action="{{ route('customers.store') }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        <x-ui.card title="Contact Information" subtitle="Required fields are marked with *">
            <div class="admin-form-grid">
                <x-ui.input label="Customer Name" name="customer_name" required placeholder="Full name" autocomplete="name" enterkeyhint="next" />
                <x-ui.input label="Email" name="customer_email" type="email" required placeholder="name@example.com" autocomplete="email" inputmode="email" enterkeyhint="next" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.input label="Phone" name="customer_phone" type="tel" required placeholder="e.g. 0917 000 0000" autocomplete="tel" inputmode="tel" enterkeyhint="next" />
                <x-ui.input label="City" name="city" required placeholder="City" autocomplete="address-level2" enterkeyhint="next" />
                <x-ui.input label="Country" name="country" required :value="old('country', 'Philippines')" placeholder="Country" autocomplete="country-name" enterkeyhint="next" />
            </div>
            <x-ui.textarea label="Address" name="address" rows="3" required placeholder="Street, barangay, province" autocomplete="street-address" />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('customers.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" name="save_action" value="add_another" class="btn btn-secondary">Save &amp; Add Another</button>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Create Customer</button>
        </div>
    </form>
@endsection
