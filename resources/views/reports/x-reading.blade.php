@extends('layouts.app')

@section('title', 'X-Reading')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">X-Reading</li>
    </ol>
@endsection

@section('content')
@php
    $breakdown = $reading['tender_breakdown'] ?? [];
    $digitalChannels = [
        'gcash' => 'GCash',
        'maya' => 'Maya',
        'qr_ph' => 'QR Ph',
        'card' => 'Card',
        'credit' => 'Credit',
    ];
@endphp
<div class="space-y-5">
    <x-ui.card title="X-Reading" subtitle="Tender totals for the selected terminal and date." class="d-print-none">
        <form method="GET" action="{{ route('x-reading.index') }}" class="grid gap-4 sm:grid-cols-3">
            <div class="space-y-1.5">
                <label for="terminal_id" class="block text-sm font-semibold text-stone-700">Terminal</label>
                <select id="terminal_id" name="terminal_id" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                    <option value="">Default terminal</option>
                    @foreach($terminals as $terminal)
                        <option value="{{ $terminal->id }}" @selected((string) $terminalId === (string) $terminal->id)>
                            {{ $terminal->terminal_code ?: 'Terminal ' . $terminal->id }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="space-y-1.5">
                <label for="date" class="block text-sm font-semibold text-stone-700">Date</label>
                <input id="date" type="date" name="date" value="{{ $date }}" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> View X-Reading</button>
                <a href="{{ route('z-reading.index', ['terminal_id' => $terminalId, 'date' => $date]) }}" class="btn btn-secondary">Z-Reading</a>
            </div>
            @if($errors->any())
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 sm:col-span-3">{{ $errors->first() }}</div>
            @endif
        </form>
    </x-ui.card>

    <div class="grid gap-4 lg:grid-cols-3">
        <x-ui.card title="Expected Cash">
            <div class="text-2xl font-bold tabular-nums text-stone-900">{{ format_currency((float) ($reading['expected_cash'] ?? 0)) }}</div>
            <p class="mt-1 text-xs text-stone-500">Cash tender only. E-wallet sales are excluded.</p>
        </x-ui.card>
        <x-ui.card title="Digital Tenders Breakdown">
            <dl class="space-y-2 text-sm">
                @foreach($digitalChannels as $key => $label)
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-stone-500">{{ $label }}</dt>
                        <dd class="font-semibold tabular-nums text-stone-900">{{ format_currency((float) ($breakdown[$key] ?? 0)) }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-ui.card>
        <x-ui.card title="E-Wallet Expected Total">
            <div class="text-2xl font-bold tabular-nums text-stone-900">{{ format_currency((float) ($reading['ewallet_expected_total'] ?? 0)) }}</div>
            <p class="mt-1 text-xs text-stone-500">GCash + Maya + QR Ph</p>
        </x-ui.card>
    </div>
</div>
@endsection
