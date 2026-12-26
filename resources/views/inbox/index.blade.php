@extends('layouts.app')

@section('title', 'Shared Inbox')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Shared Inbox</li>
    </ol>
@endsection

@section('content')
    @include('inbox._app')
@endsection

@push('page_css')
    @vite('resources/css/inbox.css')
@endpush

@push('page_scripts')
    @vite('resources/js/pos/inbox.js')
@endpush
