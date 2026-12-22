@extends('layouts.app')

@section('title', 'Sales Report')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Sales Report</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <x-analytics.ask-bar report-type="sales" class="mb-5" />
        <x-analytics.insights-card report-type="sales" preset="30d" class="mb-5" />
        <livewire:reports.sales-report :customers="\Modules\People\Entities\Customer::query()->select('id', 'customer_name')->orderBy('customer_name')->get()"/>
    </div>
@endsection
