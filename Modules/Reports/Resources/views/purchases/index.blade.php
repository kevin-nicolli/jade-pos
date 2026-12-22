@extends('layouts.app')

@section('title', 'Purchases Report')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Purchases Report</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <x-analytics.ask-bar report-type="purchases" class="mb-5" />
        <x-analytics.insights-card report-type="purchases" preset="30d" class="mb-5" />
        <livewire:reports.purchases-report :suppliers="\Modules\People\Entities\Supplier::query()->select('id', 'supplier_name')->orderBy('supplier_name')->get()"/>
    </div>
@endsection
