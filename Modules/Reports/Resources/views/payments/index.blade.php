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
        <x-analytics.ask-bar report-type="payments" class="mb-5" />
        <x-analytics.insights-card report-type="payments" preset="30d" class="mb-5" />
        <livewire:reports.payments-report/>
    </div>
@endsection
