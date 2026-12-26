<?php

namespace Modules\Sale\Http\Controllers;

use App\Http\Controllers\Concerns\RemembersReturnUrl;
use App\Http\Requests\Concerns\NormalizesFormInput;
use App\Services\Payments\PaymentLedgerService;
use App\Support\Inbox\InboxHandoff;
use App\Support\Validation\ValidationOptions;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Sale\DataTables\SalePaymentsDataTable;
use Modules\Sale\Entities\Sale;
use Modules\Sale\Entities\SalePayment;

class SalePaymentsController extends Controller
{
    use NormalizesFormInput, RemembersReturnUrl;

    private const RETURN_URL_KEY = 'sale_payments.return_url';

    public function index($sale_id, SalePaymentsDataTable $dataTable)
    {
        abort_if(Gate::denies('access_sale_payments'), 403);

        $sale = Sale::findOrFail($sale_id);

        return $dataTable->render('sale::payments.index', compact('sale'));
    }

    public function create($sale_id, Request $request)
    {
        abort_if(Gate::denies('access_sale_payments'), 403);

        $sale = Sale::findOrFail($sale_id);
        $this->rememberReturnUrl($request, self::RETURN_URL_KEY);

        $inboxId = InboxHandoff::fromRequest($request);

        return view('sale::payments.create', compact('sale', 'inboxId'));
    }

    public function store(Request $request, PaymentLedgerService $ledger)
    {
        abort_if(Gate::denies('access_sale_payments'), 403);

        $request->merge(['amount' => $this->normalizeMoney($request->input('amount'))]);

        $validated = $request->validate([
            'date' => 'required|date',
            'reference' => 'required|string|max:255',
            'amount' => 'required|numeric|gt:0',
            'note' => 'nullable|string|max:1000',
            'sale_id' => ['required', 'integer', Rule::exists('sales', 'id')->whereNull('deleted_at')],
            'payment_method' => ['required', 'string', Rule::in(ValidationOptions::PAYMENT_METHODS)],
        ]);

        $payment = $ledger->store(Sale::class, (int) $validated['sale_id'], SalePayment::class, $validated, 'sale_id');

        $inboxId = InboxHandoff::fromRequest($request);
        if ($inboxId) {
            $returnUrl = $request->session()->get(self::RETURN_URL_KEY);
            if (is_string($returnUrl) && $returnUrl !== '') {
                $request->session()->put(self::RETURN_URL_KEY, InboxHandoff::stripFromUrl($returnUrl));
            }
        }
        InboxHandoff::flashReviewed($inboxId, 'sale_payment', $payment->getKey());

        toast('Sale Payment Created!', 'success');

        return $this->redirectToReturnUrl($request, self::RETURN_URL_KEY, 'sales.index');
    }

    public function edit($sale_id, SalePayment $salePayment, Request $request)
    {
        abort_if(Gate::denies('access_sale_payments'), 403);

        $sale = Sale::findOrFail($sale_id);
        $this->rememberReturnUrl($request, self::RETURN_URL_KEY);

        return view('sale::payments.edit', compact('salePayment', 'sale'));
    }

    public function update(Request $request, SalePayment $salePayment, PaymentLedgerService $ledger)
    {
        abort_if(Gate::denies('access_sale_payments'), 403);

        $request->merge(['amount' => $this->normalizeMoney($request->input('amount'))]);

        $validated = $request->validate([
            'date' => 'required|date',
            'reference' => 'required|string|max:255',
            'amount' => 'required|numeric|gt:0',
            'note' => 'nullable|string|max:1000',
            'sale_id' => ['required', 'integer', Rule::in([(int) $salePayment->sale_id])],
            'payment_method' => ['required', 'string', Rule::in(ValidationOptions::PAYMENT_METHODS)],
        ]);

        $ledger->update(Sale::class, $salePayment, (int) $salePayment->sale_id, $validated, 'sale_id');

        toast('Sale Payment Updated!', 'info');

        return $this->redirectToReturnUrl($request, self::RETURN_URL_KEY, 'sales.index');
    }

    public function destroy(SalePayment $salePayment, PaymentLedgerService $ledger)
    {
        abort_if(Gate::denies('access_sale_payments'), 403);

        $ledger->destroy(Sale::class, $salePayment, 'sale_id');

        toast('Sale Payment Deleted!', 'warning');

        return redirect()->route('sales.index');
    }
}
