@extends('layouts.app')

@section('title', 'Home')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item active">Home</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="row mb-4 border-light bg-white p-lg-5">
            <h4 class="text-justify text">{{$greeting}}, {{ auth()->user()->name }}</h4>
        </div>
    </div>
@endsection
