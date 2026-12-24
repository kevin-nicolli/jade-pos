@extends('layouts.app')

@section('title', 'Z-Reading')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Z-Reading</li>
    </ol>
@endsection

@section('content')
@php
    $expectedCash = (float) ($reading['expected_cash'] ?? 0);
    $expectedEwallet = (float) ($reading['ewallet_expected_total'] ?? 0);
    $currencySymbol = settings()->currency->symbol ?? '₱';
@endphp
@if(session('success'))
    <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ session('success') }}</div>
@endif
<div class="space-y-5">
    <x-ui.card title="Close Z-Reading" subtitle="Count the cash drawer and enter the merchant app e-wallet total." class="d-print-none">
        <form id="z-reading-form" method="POST" action="{{ route('z-reading.close') }}" class="space-y-4"
              data-expected-cash="{{ $expectedCash }}"
              data-expected-ewallet="{{ $expectedEwallet }}"
              data-currency-symbol="{{ $currencySymbol }}">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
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
                    <label for="reading_date" class="block text-sm font-semibold text-stone-700">Reading Date</label>
                    <input id="reading_date" type="date" name="reading_date" value="{{ $date }}" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                </div>
                <div class="space-y-1.5">
                    <label for="actual_cash" class="block text-sm font-semibold text-stone-700">Actual Cash</label>
                    <input id="actual_cash" type="number" step="0.01" min="0" name="actual_cash" value="{{ old('actual_cash', number_format((float) ($reading['expected_cash'] ?? 0), 2, '.', '')) }}" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                </div>
                <div class="space-y-1.5">
                    <label for="actual_ewallet" class="block text-sm font-semibold text-stone-700">Actual E-Wallet Total (Merchant App)</label>
                    <input id="actual_ewallet" type="number" step="0.01" min="0" name="actual_ewallet" value="{{ old('actual_ewallet', number_format((float) ($reading['ewallet_expected_total'] ?? 0), 2, '.', '')) }}" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="btn btn-primary w-full"><i class="bi bi-lock"></i> Close Z-Reading</button>
                </div>
            </div>
            @if($errors->any())
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $errors->first() }}</div>
            @endif
        </form>
    </x-ui.card>

    <div class="grid gap-4 sm:grid-cols-3">
        <x-ui.card title="Expected Cash">
            <div class="text-2xl font-bold tabular-nums text-stone-900">{{ format_currency((float) ($reading['expected_cash'] ?? 0)) }}</div>
        </x-ui.card>
        <x-ui.card title="Expected E-Wallet">
            <div class="text-2xl font-bold tabular-nums text-stone-900">{{ format_currency((float) ($reading['ewallet_expected_total'] ?? 0)) }}</div>
            <p class="mt-1 text-xs text-stone-500">GCash + Maya + QR Ph</p>
        </x-ui.card>
        <x-ui.card title="Digital Tenders Breakdown">
            <dl class="space-y-2 text-sm">
                @foreach(['gcash' => 'GCash', 'maya' => 'Maya', 'qr_ph' => 'QR Ph', 'card' => 'Card', 'credit' => 'Credit'] as $key => $label)
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-stone-500">{{ $label }}</dt>
                        <dd class="font-semibold tabular-nums text-stone-900">{{ format_currency((float) ($reading['tender_breakdown'][$key] ?? 0)) }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-ui.card>
    </div>

    <x-ui.card title="Historical Z-Readings" subtitle="Finalized Z-readings stay append-only. Shows the selected terminal only.">
        @if($zReadings->isEmpty())
            <x-ui.empty-state title="No Z-readings yet" description="Closed Z-readings for this terminal will appear here." />
        @else
            <div class="admin-table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Z</th>
                        <th>Terminal</th>
                        <th>Date</th>
                        <th class="text-right">Expected Cash</th>
                        <th class="text-right">Actual Cash</th>
                        <th class="text-right">Cash Variance</th>
                        <th class="text-right">E-Wallet Expected</th>
                        <th class="text-right">E-Wallet Actual</th>
                        <th class="text-right">E-Wallet Variance</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($zReadings as $zReading)
                        <tr>
                            <td class="font-semibold text-stone-900">#{{ $zReading->z_counter }}</td>
                            <td>{{ $zReading->terminal?->terminal_code ?: ($zReading->terminal_id ?: 'Default terminal') }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $zReading->reading_date?->format('d M, Y') }}</td>
                            <td class="text-right tabular-nums">{{ format_currency((float) $zReading->expected_cash) }}</td>
                            <td class="text-right tabular-nums">{{ format_currency((float) $zReading->actual_cash) }}</td>
                            <td class="text-right tabular-nums">{{ format_currency((float) $zReading->cash_variance) }}</td>
                            <td class="text-right tabular-nums">{{ format_currency((float) $zReading->ewallet_expected_total) }}</td>
                            <td class="text-right tabular-nums">{{ format_currency((float) $zReading->ewallet_actual_total) }}</td>
                            <td class="text-right font-semibold tabular-nums">{{ format_currency((float) $zReading->ewallet_variance) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>
</div>
@endsection

@push('page_scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var form = document.getElementById('z-reading-form');
            if (!form) return;
            var cashInput = form.querySelector('input[name="actual_cash"]');
            var ewalletInput = form.querySelector('input[name="actual_ewallet"]');
            var expectedCashCents = Math.round(parseFloat(form.dataset.expectedCash || '0') * 100);
            var expectedEwalletCents = Math.round(parseFloat(form.dataset.expectedEwallet || '0') * 100);
            var symbol = form.dataset.currencySymbol || '₱';
            var cents = function (input) {
                return Math.round((parseFloat(input && input.value) || 0) * 100);
            };
            var label = function (value) {
                var sign = value > 0 ? '+' : (value < 0 ? '-' : '');
                return sign + symbol + (Math.abs(value) / 100).toFixed(2);
            };
            var sync = function () {
                var cashVariance = cents(cashInput) - expectedCashCents;
                var ewalletVariance = cents(ewalletInput) - expectedEwalletCents;
                if (cashVariance === 0 && ewalletVariance === 0) {
                    delete form.dataset.confirm;
                    return;
                }
                form.dataset.confirm = 'Cash variance: ' + label(cashVariance)
                    + '. E-wallet variance: ' + label(ewalletVariance)
                    + '. Close this Z-Reading anyway?';
            };
            form.addEventListener('input', sync);
            form.addEventListener('change', sync);
            sync();
        });
    </script>
@endpush
