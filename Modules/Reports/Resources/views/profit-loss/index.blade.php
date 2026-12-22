@extends('layouts.app')

@section('title', 'Profit / Loss Report')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Profit Loss Report</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <x-analytics.ask-bar report-type="profit_loss" class="mb-5" />
        <x-analytics.insights-card report-type="profit_loss" preset="30d" class="mb-5" />
        <livewire:reports.profit-loss-report/>
    </div>
@endsection
