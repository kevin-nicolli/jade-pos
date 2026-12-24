<?php

namespace Modules\Purchase\Http\Controllers;

use App\Http\Controllers\Concerns\RemembersReturnUrl;
use App\Http\Requests\Concerns\NormalizesFormInput;
use App\Services\Payments\PaymentLedgerService;
use App\Support\Validation\ValidationOptions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Purchase\DataTables\PurchasePaymentsDataTable;
use Modules\Purchase\Entities\Purchase;
use Modules\Purchase\Entities\PurchasePayment;

class PurchasePaymentsController extends Controller
{
    use NormalizesFormInput, RemembersReturnUrl;

    private const RETURN_URL_KEY = 'purchase_payments.return_url';

    public function index($purchase_id, PurchasePaymentsDataTable $dataTable)
    {
        abort_if(Gate::denies('access_purchase_payments'), 403);

        $purchase = Purchase::findOrFail($purchase_id);

        return $dataTable->render('purchase::payments.index', compact('purchase'));
    }

    public function create($purchase_id, Request $request)
    {
        abort_if(Gate::denies('access_purchase_payments'), 403);

        $purchase = Purchase::findOrFail($purchase_id);
        $this->rememberReturnUrl($request, self::RETURN_URL_KEY);

        return view('purchase::payments.create', compact('purchase'));
    }

    public function store(Request $request, PaymentLedgerService $ledger)
    {
        abort_if(Gate::denies('access_purchase_payments'), 403);

        $request->merge(['amount' => $this->normalizeMoney($request->input('amount'))]);

        $validated = $request->validate([
            'date' => 'required|date',
            'reference' => 'required|string|max:255',
            'amount' => 'required|numeric|gt:0',
            'note' => 'nullable|string|max:1000',
            'purchase_id' => ['required', 'integer', Rule::exists('purchases', 'id')->whereNull('deleted_at')],
            'payment_method' => ['required', 'string', Rule::in(ValidationOptions::PAYMENT_METHODS)],
        ]);

        $ledger->store(Purchase::class, (int) $validated['purchase_id'], PurchasePayment::class, $validated, 'purchase_id');

        toast('Purchase Payment Created!', 'success');

        return $this->redirectToReturnUrl($request, self::RETURN_URL_KEY, 'purchases.index');
    }

    public function edit($purchase_id, PurchasePayment $purchasePayment, Request $request)
    {
        abort_if(Gate::denies('access_purchase_payments'), 403);

        $purchase = Purchase::findOrFail($purchase_id);
        $this->rememberReturnUrl($request, self::RETURN_URL_KEY);

        return view('purchase::payments.edit', compact('purchasePayment', 'purchase'));
    }

    public function update(Request $request, PurchasePayment $purchasePayment, PaymentLedgerService $ledger)
    {
        abort_if(Gate::denies('access_purchase_payments'), 403);

        $request->merge(['amount' => $this->normalizeMoney($request->input('amount'))]);

        $validated = $request->validate([
            'date' => 'required|date',
            'reference' => 'required|string|max:255',
            'amount' => 'required|numeric|gt:0',
            'note' => 'nullable|string|max:1000',
            'purchase_id' => ['required', 'integer', Rule::in([(int) $purchasePayment->purchase_id])],
            'payment_method' => ['required', 'string', Rule::in(ValidationOptions::PAYMENT_METHODS)],
        ]);

        $ledger->update(Purchase::class, $purchasePayment, (int) $purchasePayment->purchase_id, $validated, 'purchase_id');

        toast('Purchase Payment Updated!', 'info');

        return $this->redirectToReturnUrl($request, self::RETURN_URL_KEY, 'purchases.index');
    }

    public function destroy(PurchasePayment $purchasePayment, PaymentLedgerService $ledger)
    {
        abort_if(Gate::denies('access_purchase_payments'), 403);

        $ledger->destroy(Purchase::class, $purchasePayment, 'purchase_id');

        toast('Purchase Payment Deleted!', 'warning');

        return redirect()->route('purchases.index');
    }
}
