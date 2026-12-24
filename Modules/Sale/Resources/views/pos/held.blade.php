@extends('layouts.app')

@section('title', 'Held POS Sales')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('app.pos.index') }}">POS</a></li>
        <li class="breadcrumb-item active">Held Sales</li>
    </ol>
@endsection

@section('content')
    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-bold tracking-tight text-stone-900">Held Sales (server)</h1>
                <p class="mt-0.5 text-sm text-stone-500">Resume a sale held on the server, or void it. Carts parked on a device stay in the POS.</p>
            </div>
            <a href="{{ route('app.pos.index') }}" class="btn btn-secondary"><x-ui.icon name="cart" class="h-4 w-4" /> Back to POS</a>
        </div>

        <x-ui.card title="Held Sales (server)" subtitle="Sales saved on the server as On Hold.">
            @if($sales->isEmpty())
                <x-ui.empty-state title="No held sales" description="Put a sale on hold to see it here. Carts parked on a device stay in the POS." icon="inbox">
                    <a href="{{ route('app.pos.index') }}" class="btn btn-primary">Open POS</a>
                </x-ui.empty-state>
            @else
                <div class="admin-table-wrap hidden md:block">
                    <table class="admin-static-table">
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>Date</th>
                                <th>Customer</th>
                                <th class="text-right">Items</th>
                                <th class="text-right">Total</th>
                                <th class="text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($sales as $sale)
                                <tr>
                                    <td class="font-semibold text-stone-900">{{ $sale->reference }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $sale->date }}</td>
                                    <td>{{ $sale->customer_name }}</td>
                                    <td class="text-right tabular-nums">{{ $sale->saleDetails->count() }}</td>
                                    <td class="text-right font-semibold tabular-nums">{{ format_currency($sale->total_amount) }}</td>
                                    <td>
                                        <div class="flex justify-end gap-2">
                                            <form action="{{ route('app.pos.resume', $sale->id) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-primary min-h-[48px]">Resume</button>
                                            </form>
                                            @can('delete_sales')
                                                <form action="{{ route('app.pos.void', $sale->id) }}" method="POST">
                                                    @csrf
                                                    <input type="hidden" name="reason" value="Void from held list">
                                                    <button type="submit" class="btn btn-sm btn-danger min-h-[48px]" data-confirm="Void this held sale? This cannot be undone." data-confirm-reason="Explain why this held sale is being voided">Void</button>
                                                </form>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="space-y-3 md:hidden">
                    @foreach($sales as $sale)
                        <div class="rounded-2xl border border-stone-200 bg-stone-50 p-4">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="text-sm font-bold text-stone-900">{{ $sale->reference }}</div>
                                    <div class="mt-0.5 text-xs text-stone-500">{{ $sale->customer_name }} · <span class="tabular-nums">{{ $sale->date }}</span></div>
                                </div>
                                <x-ui.badge variant="amber">On Hold</x-ui.badge>
                            </div>
                            <dl class="mt-3 grid grid-cols-2 gap-3 rounded-xl bg-white p-3 text-sm">
                                <div>
                                    <dt class="text-[11px] font-semibold uppercase tracking-wide text-stone-400">Items</dt>
                                    <dd class="mt-0.5 font-semibold tabular-nums">{{ $sale->saleDetails->count() }}</dd>
                                </div>
                                <div class="text-right">
                                    <dt class="text-[11px] font-semibold uppercase tracking-wide text-stone-400">Total</dt>
                                    <dd class="mt-0.5 font-bold tabular-nums">{{ format_currency($sale->total_amount) }}</dd>
                                </div>
                            </dl>
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <form action="{{ route('app.pos.resume', $sale->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn btn-primary min-h-[48px] w-full">Resume</button>
                                </form>
                                @can('delete_sales')
                                    <form action="{{ route('app.pos.void', $sale->id) }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="reason" value="Void from held list">
                                        <button type="submit" class="btn btn-danger min-h-[48px] w-full" data-confirm="Void this held sale? This cannot be undone." data-confirm-reason="Explain why this held sale is being voided">Void</button>
                                    </form>
                                @endcan
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.card>
    </div>
@endsection
