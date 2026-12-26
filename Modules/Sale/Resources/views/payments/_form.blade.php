@php
    $isEdit = isset($salePayment) && $salePayment;
    $inboxId = $isEdit ? null : ($inboxId ?? null);
    $selectedMethod = old('payment_method', $isEdit ? $salePayment->payment_method : 'Cash');
@endphp
<form id="payment-form" action="{{ $isEdit ? route('sale-payments.update', $salePayment) : route('sale-payments.store') }}" method="POST" class="space-y-4" data-guard-unsaved @if(!$isEdit) data-inbox-form="sale_payment" @endif>
    @csrf
    @if($isEdit) @method('patch') @endif
    @if($inboxId)
        <input type="hidden" name="inbox_id" value="{{ $inboxId }}">
        <x-inbox-draft-banner :inbox-id="$inboxId" note="Check the amount against the remaining balance before saving." />
    @endif
    <input type="hidden" value="{{ $sale->id }}" name="sale_id">
    <div class="admin-form-grid">
        <x-ui.input label="Reference" name="reference" required readonly :value="$isEdit ? $salePayment->reference : old('reference', 'INV/'.$sale->reference)" />
        <x-ui.input label="Date" name="date" type="date" required :value="$isEdit ? $salePayment->getAttributes()['date'] : old('date', now()->format('Y-m-d'))" />
    </div>
    <div class="admin-form-grid-3">
        <x-ui.input label="Due Amount" name="due_amount" required readonly :value="format_currency($sale->due_amount)" />
        <x-ui.currency-input label="Amount" name="amount" id="amount" required :value="old('amount', $isEdit ? $salePayment->amount : $sale->due_amount)">
            <button id="getTotalAmount" class="btn btn-secondary shrink-0" type="button" data-fill-amount="{{ $sale->due_amount }}" data-fill-target="#amount" title="Fill full due amount" aria-label="Fill full due amount"><i class="bi bi-check-square"></i></button>
        </x-ui.currency-input>
        <x-ui.select label="Payment Method" name="payment_method" required>
            <option value="Cash" @selected($selectedMethod === 'Cash')>Cash</option>
            <option value="GCash" @selected($selectedMethod === 'GCash')>GCash</option>
            <option value="Maya" @selected($selectedMethod === 'Maya')>Maya</option>
            <option value="Store Credit" @selected($selectedMethod === 'Store Credit')>Store Credit</option>
            <option value="Other" @selected($selectedMethod === 'Other')>Other</option>
        </x-ui.select>
    </div>
    <x-ui.textarea label="Note" name="note" rows="3" :value="$isEdit ? old('note', $salePayment->note) : old('note')" placeholder="Optional payment reference or notes" maxlength="1000" />
    @if($isEdit)
        <x-ui.audit-reason label="Reason for payment change" hint="Stored in the audit history." />
    @endif
    <div class="admin-sticky-actions">
        <a href="{{ route('sales.show', $sale) }}" class="btn btn-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> {{ $isEdit ? 'Update Payment' : 'Create Payment' }}</button>
    </div>
</form>
