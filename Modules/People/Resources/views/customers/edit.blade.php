@extends('layouts.app')

@section('title', 'Edit Customer')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('customers.index') }}">Customers</a></li>
        <li class="breadcrumb-item active">Edit</li>
    </ol>
@endsection

@section('content')
    @php
        $selectedType = old('customer_type', $customer->saleChannel()->value);
    @endphp
    <form id="customer-form" action="{{ route('customers.update', $customer) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <x-ui.card title="Contact Information" subtitle="Required fields are marked with *">
            <div class="admin-form-grid">
                <x-ui.select label="Customer Type" name="customer_type" data-customer-type>
                    <option value="b2c" @selected($selectedType === 'b2c')>B2C — Retail customer</option>
                    <option value="b2b" @selected($selectedType === 'b2b')>B2B — Wholesale / business customer</option>
                </x-ui.select>
                <x-ui.input label="Customer Name" name="customer_name" required :value="$customer->customer_name" placeholder="Full name" autocomplete="name" enterkeyhint="next" />
            </div>
            <div class="admin-form-grid-3" data-b2b-fields>
                <x-ui.input label="Business Name" name="business_name" :value="$customer->business_name" placeholder="Registered business name" autocomplete="organization" enterkeyhint="next" />
                <x-ui.input label="TIN" name="tin" :value="$customer->tin" placeholder="e.g. 123-456-789-000" enterkeyhint="next" />
                <x-ui.input label="Credit Terms (days)" name="credit_terms_days" type="number" min="0" max="3650" step="1" :value="$customer->credit_terms_days" placeholder="e.g. 30" inputmode="numeric" enterkeyhint="next" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.input label="Email" name="customer_email" type="email" required :value="$customer->customer_email" placeholder="name@example.com" autocomplete="email" inputmode="email" enterkeyhint="next" />
                <x-ui.input label="Phone" name="customer_phone" type="tel" required :value="$customer->customer_phone" placeholder="e.g. 0917 000 0000" autocomplete="tel" inputmode="tel" enterkeyhint="next" />
                <x-ui.input label="City" name="city" required :value="$customer->city" placeholder="City" autocomplete="address-level2" enterkeyhint="next" />
            </div>
            <div class="admin-form-grid">
                <x-ui.input label="Country" name="country" required :value="$customer->country" placeholder="Country" autocomplete="country-name" enterkeyhint="next" />
            </div>
            <x-ui.textarea label="Address" name="address" rows="3" required :value="$customer->address" placeholder="Street, barangay, province" autocomplete="street-address" />
        </x-ui.card>
        <div class="admin-sticky-actions">
            <a href="{{ route('customers.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Customer</button>
        </div>
    </form>
@endsection

@push('page_scripts')
    <script>
        function initCustomerTypeToggle() {
            var form = document.getElementById('customer-form');
            if (!form) return;
            var typeEl = form.querySelector('[name="customer_type"]');
            var fields = form.querySelectorAll('[data-b2b-fields]');
            var toggle = function () {
                var isB2B = typeEl && typeEl.value === 'b2b';
                fields.forEach(function (el) { el.classList.toggle('hidden', !isB2B); });
            };
            typeEl?.addEventListener('change', toggle);
            toggle();
        }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initCustomerTypeToggle);
        } else {
            initCustomerTypeToggle();
        }
    </script>
@endpush
