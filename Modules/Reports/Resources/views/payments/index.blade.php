@extends('layouts.app')

@section('title', 'Payments Report')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Payments Report</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        @can('access_customers')
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
                <span>Open credit in this report only counts unpaid sales inside the selected report dates.</span>
                <a href="{{ route('utang.index') }}" class="btn btn-secondary btn-sm"><i class="bi bi-cash-coin"></i> Open all-time Customer Utang</a>
            </div>
        @endcan
        <x-analytics.ask-bar report-type="payments" class="mb-5" />
        <x-analytics.insights-card report-type="payments" preset="30d" class="mb-5" />
        <livewire:reports.payments-report/>
    </div>
@endsection
