<?php

namespace Modules\PurchasesReturn\Http\Controllers;

use App\Http\Requests\Concerns\NormalizesFormInput;
use App\Services\Payments\PaymentLedgerService;
use App\Support\Validation\ValidationOptions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\PurchasesReturn\DataTables\PurchaseReturnPaymentsDataTable;
use Modules\PurchasesReturn\Entities\PurchaseReturn;
use Modules\PurchasesReturn\Entities\PurchaseReturnPayment;

class PurchaseReturnPaymentsController extends Controller
{
    use NormalizesFormInput;

    public function index($purchase_return_id, PurchaseReturnPaymentsDataTable $dataTable)
    {
        abort_if(Gate::denies('access_purchase_return_payments'), 403);

        $purchase_return = PurchaseReturn::findOrFail($purchase_return_id);

        return $dataTable->render('purchasesreturn::payments.index', compact('purchase_return'));
    }

    public function create($purchase_return_id)
    {
        abort_if(Gate::denies('access_purchase_return_payments'), 403);

        $purchase_return = PurchaseReturn::findOrFail($purchase_return_id);

        return view('purchasesreturn::payments.create', compact('purchase_return'));
    }

    public function store(Request $request, PaymentLedgerService $ledger)
    {
        abort_if(Gate::denies('access_purchase_return_payments'), 403);

        $request->merge(['amount' => $this->normalizeMoney($request->input('amount'))]);

        $validated = $request->validate([
            'date' => 'required|date',
            'reference' => 'required|string|max:255',
            'amount' => 'required|numeric|gt:0',
            'note' => 'nullable|string|max:1000',
            'purchase_return_id' => ['required', 'integer', Rule::exists('purchase_returns', 'id')->whereNull('deleted_at')],
            'payment_method' => ['required', 'string', Rule::in(ValidationOptions::PAYMENT_METHODS)],
        ]);

        $ledger->store(PurchaseReturn::class, (int) $validated['purchase_return_id'], PurchaseReturnPayment::class, $validated, 'purchase_return_id');

        toast('Purchase Return Payment Created!', 'success');

        return redirect()->route('purchase-returns.index');
    }

    public function edit($purchase_return_id, PurchaseReturnPayment $purchaseReturnPayment)
    {
        abort_if(Gate::denies('access_purchase_return_payments'), 403);

        $purchase_return = PurchaseReturn::findOrFail($purchase_return_id);

        return view('purchasesreturn::payments.edit', compact('purchaseReturnPayment', 'purchase_return'));
    }

    public function update(Request $request, PurchaseReturnPayment $purchaseReturnPayment, PaymentLedgerService $ledger)
    {
        abort_if(Gate::denies('access_purchase_return_payments'), 403);

        $request->merge(['amount' => $this->normalizeMoney($request->input('amount'))]);

        $validated = $request->validate([
            'date' => 'required|date',
            'reference' => 'required|string|max:255',
            'amount' => 'required|numeric|gt:0',
            'note' => 'nullable|string|max:1000',
            'purchase_return_id' => ['required', 'integer', Rule::in([(int) $purchaseReturnPayment->purchase_return_id])],
            'payment_method' => ['required', 'string', Rule::in(ValidationOptions::PAYMENT_METHODS)],
        ]);

        $ledger->update(PurchaseReturn::class, $purchaseReturnPayment, (int) $purchaseReturnPayment->purchase_return_id, $validated, 'purchase_return_id');

        toast('Purchase Return Payment Updated!', 'info');

        return redirect()->route('purchase-returns.index');
    }

    public function destroy(PurchaseReturnPayment $purchaseReturnPayment, PaymentLedgerService $ledger)
    {
        abort_if(Gate::denies('access_purchase_return_payments'), 403);

        $ledger->destroy(PurchaseReturn::class, $purchaseReturnPayment, 'purchase_return_id');

        toast('Purchase Return Payment Deleted!', 'warning');

        return redirect()->route('purchase-returns.index');
    }
}
