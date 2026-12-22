@extends('layouts.app')

@section('title', 'Supplier Details')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('suppliers.index') }}">Suppliers</a></li>
        <li class="breadcrumb-item active">Details</li>
    </ol>
@endsection

@section('content')
<div class="space-y-5">
        <div class="flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5 print:hidden">
            <div>
                <h2 class="text-lg font-bold text-stone-900">{{ $supplier->supplier_name }}</h2>
                <p class="mt-0.5 text-xs text-stone-500">Supplier record</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('suppliers.index') }}" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Back to list</a>
                @can('edit_suppliers')
                <a href="{{ route('suppliers.edit', $supplier) }}" class="btn btn-primary"><i class="bi bi-pencil"></i> Edit</a>
                @endcan
            </div>
        </div>
        <x-ui.card title="Contact Information">
            <dl class="grid gap-4 sm:grid-cols-2">
                <div><dt class="admin-detail-label">Name</dt><dd class="admin-detail-value mt-1">{{ $supplier->supplier_name }}</dd></div>
                <div><dt class="admin-detail-label">Email</dt><dd class="admin-detail-value mt-1 break-all">{{ $supplier->supplier_email }}</dd></div>
                <div><dt class="admin-detail-label">Phone</dt><dd class="admin-detail-value mt-1">{{ $supplier->supplier_phone }}</dd></div>
                <div><dt class="admin-detail-label">City</dt><dd class="admin-detail-value mt-1">{{ $supplier->city }}</dd></div>
                <div><dt class="admin-detail-label">Country</dt><dd class="admin-detail-value mt-1">{{ $supplier->country }}</dd></div>
                <div class="sm:col-span-2"><dt class="admin-detail-label">Address</dt><dd class="admin-detail-value mt-1">{{ $supplier->address }}</dd></div>
            </dl>
        </x-ui.card>
    </div>
@endsection
