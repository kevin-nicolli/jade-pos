<?php

namespace Modules\People\Http\Controllers;

use Modules\People\DataTables\CustomersDataTable;
use App\Enums\SaleChannel;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\Customer;
use Modules\People\Http\Requests\StoreCustomerRequest;
use Modules\People\Http\Requests\UpdateCustomerRequest;

class CustomersController extends Controller
{


    public function index(CustomersDataTable $dataTable) {
        abort_if(Gate::denies('access_customers'), 403);

        return $dataTable->render('people::customers.index');
    }


    public function create() {
        abort_if(Gate::denies('create_customers'), 403);

        return view('people::customers.create');
    }


    public function store(StoreCustomerRequest $request) {
        abort_if(Gate::denies('create_customers'), 403);

        $validated = $request->validated();
        $validated['customer_type'] = $this->resolveChannel($validated['customer_type'] ?? null)->value;
        $validated['credit_terms_days'] = $validated['credit_terms_days'] ?? null;
        $validated['created_by'] = auth()->id();

        Customer::create($validated);

        toast('Customer Created!', 'success');

        if ($request->input('save_action') === 'add_another') {
            return redirect()->route('customers.create');
        }

        return redirect()->route('customers.index');
    }


    public function show(Customer $customer) {
        abort_if(Gate::denies('show_customers'), 403);

        return view('people::customers.show', compact('customer'));
    }


    public function edit(Customer $customer) {
        abort_if(Gate::denies('edit_customers'), 403);

        return view('people::customers.edit', compact('customer'));
    }


    public function update(UpdateCustomerRequest $request, Customer $customer) {
        abort_if(Gate::denies('edit_customers'), 403);

        $validated = $request->validated();
        $validated['customer_type'] = $this->resolveChannel($validated['customer_type'] ?? null)->value;
        $validated['credit_terms_days'] = $validated['credit_terms_days'] ?? null;
        $validated['updated_by'] = auth()->id();

        $customer->update($validated);

        toast('Customer Updated!', 'info');

        return redirect()->route('customers.index');
    }


    public function destroy(Customer $customer) {
        abort_if(Gate::denies('delete_customers'), 403);
        $customer->updated_by = auth()->id();
        $customer->save();
        $customer->delete();

        toast('Customer Deleted!', 'warning');

        return redirect()->route('customers.index');
    }

    private function resolveChannel(mixed $value): SaleChannel
    {
        return SaleChannel::normalize($value);
    }
}
