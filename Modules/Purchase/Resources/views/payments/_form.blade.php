@php $isEdit = isset($purchasePayment) && $purchasePayment; @endphp
<form id="payment-form" action="{{ $isEdit ? route('purchase-payments.update', $purchasePayment) : route('purchase-payments.store') }}" method="POST" class="space-y-4" data-guard-unsaved>
    @csrf
    @if($isEdit) @method('patch') @endif
    <input type="hidden" value="{{ $purchase->id }}" name="purchase_id">
    <div class="admin-form-grid">
        <x-ui.input label="Reference" name="reference" required readonly :value="$isEdit ? $purchasePayment->reference : 'INV/'.$purchase->reference" />
        <x-ui.input label="Date" name="date" type="date" required :value="$isEdit ? $purchasePayment->getAttributes()['date'] : now()->format('Y-m-d')" />
    </div>
    <div class="admin-form-grid-3">
        <x-ui.input label="Due Amount" name="due_amount" required readonly :value="format_currency($purchase->due_amount)" />
        <x-ui.currency-input label="Amount" name="amount" id="amount" required :value="old('amount', $isEdit ? $purchasePayment->amount : '')">
            <button id="getTotalAmount" class="btn btn-secondary shrink-0" type="button" data-fill-amount="{{ $purchase->due_amount }}" data-fill-target="#amount" title="Fill full due amount" aria-label="Fill full due amount"><i class="bi bi-check-square"></i></button>
        </x-ui.currency-input>
        <x-ui.select label="Payment Method" name="payment_method" required>
            <option value="Cash" @selected(old('payment_method', $isEdit ? $purchasePayment->payment_method : 'Cash') === 'Cash')>Cash</option>
            <option value="Credit Card" @selected(old('payment_method', $isEdit ? $purchasePayment->payment_method : 'Cash') === 'Credit Card')>Credit Card</option>
            <option value="Bank Transfer" @selected(old('payment_method', $isEdit ? $purchasePayment->payment_method : 'Cash') === 'Bank Transfer')>Bank Transfer</option>
            <option value="Cheque" @selected(old('payment_method', $isEdit ? $purchasePayment->payment_method : 'Cash') === 'Cheque')>Cheque</option>
            <option value="Other" @selected(old('payment_method', $isEdit ? $purchasePayment->payment_method : 'Cash') === 'Other')>Other</option>
        </x-ui.select>
    </div>
    <x-ui.textarea label="Note" name="note" rows="3" :value="$isEdit ? $purchasePayment->note : null" placeholder="Optional payment reference or notes" maxlength="1000" />
    @if($isEdit)
        <x-ui.audit-reason label="Reason for payment change" hint="Stored in the audit history." />
    @endif
    <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-4">
        <a href="{{ route('purchases.show', $purchase) }}" class="btn btn-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> {{ $isEdit ? 'Update Payment' : 'Create Payment' }}</button>
    </div>
</form>
