@extends('layouts.app')

@section('title', 'Customer Details')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('customers.index') }}">Customers</a></li>
        <li class="breadcrumb-item active">Details</li>
    </ol>
@endsection

@section('content')
<div class="space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5 print:hidden">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-lg font-bold text-stone-900">{{ $customer->customer_name }}</h2>
                    <x-ui.badge :variant="$customer->saleChannel()->tone()">{{ $customer->saleChannel()->label() }}</x-ui.badge>
                </div>
                <p class="mt-0.5 text-xs text-stone-500">Customer record</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('customers.index') }}" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Back to list</a>
                <a href="{{ route('utang.show', $customer) }}" class="btn btn-secondary"><i class="bi bi-cash-coin"></i> Utang</a>
                @can('edit_customers')
                <a href="{{ route('customers.edit', $customer) }}" class="btn btn-primary"><i class="bi bi-pencil"></i> Edit</a>
                @endcan
            </div>
        </div>
        <x-ui.card title="Contact Information">
            <dl class="grid gap-4 sm:grid-cols-2">
                <div><dt class="admin-detail-label">Name</dt><dd class="admin-detail-value mt-1">{{ $customer->customer_name }}</dd></div>
                @if($customer->isB2B())
                    <div><dt class="admin-detail-label">Business Name</dt><dd class="admin-detail-value mt-1">{{ $customer->business_name ?: '—' }}</dd></div>
                    <div><dt class="admin-detail-label">TIN</dt><dd class="admin-detail-value mt-1">{{ $customer->tin ?: '—' }}</dd></div>
                    <div><dt class="admin-detail-label">Credit Terms</dt><dd class="admin-detail-value mt-1">{{ $customer->credit_terms_days !== null ? $customer->credit_terms_days . ' days' : '—' }}</dd></div>
                @endif
                <div><dt class="admin-detail-label">Email</dt><dd class="admin-detail-value mt-1 break-all">{{ $customer->customer_email }}</dd></div>
                <div><dt class="admin-detail-label">Phone</dt><dd class="admin-detail-value mt-1">{{ $customer->customer_phone }}</dd></div>
                <div><dt class="admin-detail-label">City</dt><dd class="admin-detail-value mt-1">{{ $customer->city }}</dd></div>
                <div><dt class="admin-detail-label">Country</dt><dd class="admin-detail-value mt-1">{{ $customer->country }}</dd></div>
                <div class="sm:col-span-2"><dt class="admin-detail-label">Address</dt><dd class="admin-detail-value mt-1">{{ $customer->address }}</dd></div>
            </dl>
        </x-ui.card>
    </div>
@endsection
