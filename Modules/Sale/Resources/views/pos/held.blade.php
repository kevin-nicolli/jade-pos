@extends('layouts.app')

@section('title', 'Held POS Sales')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('app.pos.index') }}">POS</a></li>
        <li class="breadcrumb-item active">Held Sales</li>
    </ol>
@endsection

@section('content')
    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                @include('utils.alerts')
            </div>
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Held Sales</h5>
                        <a href="{{ route('app.pos.index') }}" class="btn btn-sm btn-primary">Back to POS</a>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Date</th>
                                    <th>Customer</th>
                                    <th>Items</th>
                                    <th>Total</th>
                                    <th>Action</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($sales as $sale)
                                    <tr>
                                        <td>{{ $sale->reference }}</td>
                                        <td>{{ $sale->date }}</td>
                                        <td>{{ $sale->customer_name }}</td>
                                        <td>{{ $sale->saleDetails->count() }}</td>
                                        <td>{{ format_currency($sale->total_amount) }}</td>
                                        <td class="d-flex gap-2">
                                            <form action="{{ route('app.pos.resume', $sale->id) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-success">Resume</button>
                                            </form>
                                            <form action="{{ route('app.pos.void', $sale->id) }}" method="POST">
                                                @csrf
                                                <input type="hidden" name="reason" value="Void from held list">
                                                <button type="submit" class="btn btn-sm btn-danger">Void</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center">No held sales.</td>
                                    </tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
