<?php

namespace Modules\SalesReturn\Http\Controllers;

use App\Http\Requests\Concerns\NormalizesFormInput;
use App\Services\Payments\PaymentLedgerService;
use App\Support\Validation\ValidationOptions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\SalesReturn\DataTables\SaleReturnPaymentsDataTable;
use Modules\SalesReturn\Entities\SaleReturn;
use Modules\SalesReturn\Entities\SaleReturnPayment;

class SaleReturnPaymentsController extends Controller
{
    use NormalizesFormInput;

    public function index($sale_return_id, SaleReturnPaymentsDataTable $dataTable)
    {
        abort_if(Gate::denies('access_sale_return_payments'), 403);

        $sale_return = SaleReturn::findOrFail($sale_return_id);

        return $dataTable->render('salesreturn::payments.index', compact('sale_return'));
    }

    public function create($sale_return_id)
    {
        abort_if(Gate::denies('access_sale_return_payments'), 403);

        $sale_return = SaleReturn::findOrFail($sale_return_id);

        return view('salesreturn::payments.create', compact('sale_return'));
    }

    public function store(Request $request, PaymentLedgerService $ledger)
    {
        abort_if(Gate::denies('access_sale_return_payments'), 403);

        $request->merge(['amount' => $this->normalizeMoney($request->input('amount'))]);

        $validated = $request->validate([
            'date' => 'required|date',
            'reference' => 'required|string|max:255',
            'amount' => 'required|numeric|gt:0',
            'note' => 'nullable|string|max:1000',
            'sale_return_id' => ['required', 'integer', Rule::exists('sale_returns', 'id')->whereNull('deleted_at')],
            'payment_method' => ['required', 'string', Rule::in(ValidationOptions::PAYMENT_METHODS)],
        ]);

        $ledger->store(SaleReturn::class, (int) $validated['sale_return_id'], SaleReturnPayment::class, $validated, 'sale_return_id');

        toast('Sale Return Payment Created!', 'success');

        return redirect()->route('sale-returns.index');
    }

    public function edit($sale_return_id, SaleReturnPayment $saleReturnPayment)
    {
        abort_if(Gate::denies('access_sale_return_payments'), 403);

        $sale_return = SaleReturn::findOrFail($sale_return_id);

        return view('salesreturn::payments.edit', compact('saleReturnPayment', 'sale_return'));
    }

    public function update(Request $request, SaleReturnPayment $saleReturnPayment, PaymentLedgerService $ledger)
    {
        abort_if(Gate::denies('access_sale_return_payments'), 403);

        $request->merge(['amount' => $this->normalizeMoney($request->input('amount'))]);

        $validated = $request->validate([
            'date' => 'required|date',
            'reference' => 'required|string|max:255',
            'amount' => 'required|numeric|gt:0',
            'note' => 'nullable|string|max:1000',
            'sale_return_id' => ['required', 'integer', Rule::in([(int) $saleReturnPayment->sale_return_id])],
            'payment_method' => ['required', 'string', Rule::in(ValidationOptions::PAYMENT_METHODS)],
        ]);

        $ledger->update(SaleReturn::class, $saleReturnPayment, (int) $saleReturnPayment->sale_return_id, $validated, 'sale_return_id');

        toast('Sale Return Payment Updated!', 'info');

        return redirect()->route('sale-returns.index');
    }

    public function destroy(SaleReturnPayment $saleReturnPayment, PaymentLedgerService $ledger)
    {
        abort_if(Gate::denies('access_sale_return_payments'), 403);

        $ledger->destroy(SaleReturn::class, $saleReturnPayment, 'sale_return_id');

        toast('Sale Return Payment Deleted!', 'warning');

        return redirect()->route('sale-returns.index');
    }
}
