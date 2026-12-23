@extends('layouts.app')

@section('title', 'Customers')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Customers</li>
    </ol>
@endsection

@section('content')
    @php
        $activeChannel = strtolower((string) request()->query('customer_type', request()->query('channel', 'all')));
        $channels = ['all' => 'All', 'b2c' => 'B2C', 'b2b' => 'B2B'];
    @endphp
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex rounded-xl border border-stone-200 bg-white p-1 shadow-sm" role="group" aria-label="Filter customers by channel">
            @foreach($channels as $key => $label)
                <a href="{{ route('customers.index', $key === 'all' ? [] : ['customer_type' => $key]) }}"
                   class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $activeChannel === $key ? 'bg-emerald-600 text-white shadow-sm' : 'text-stone-600 hover:bg-stone-100' }}"
                   @if($activeChannel === $key) aria-current="true" @endif>
                    {{ $label }}
                </a>
            @endforeach
        </div>
        @can('access_customers')
            <a href="{{ route('utang.index') }}" class="btn btn-secondary"><i class="bi bi-cash-coin"></i> Customer Utang</a>
        @endcan
    </div>
    <x-ui.datatable :data-table="$dataTable" add-route="{{ route('customers.create') }}" add-label="Add Customer" />
@endsection
