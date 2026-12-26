<?php

namespace Modules\People\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use App\Support\Inbox\InboxHandoff;
use Illuminate\Support\Facades\Gate;
use Modules\People\Entities\Customer;
use Modules\People\Services\CustomerUtangService;

class CustomerUtangController extends Controller
{
    public function index(Request $request, CustomerUtangService $utang)
    {
        abort_if(Gate::denies('access_customers'), 403);

        $status = (string) $request->query('status', 'open');
        if (! in_array($status, ['open', 'settled', 'all'], true)) {
            $status = 'open';
        }

        $search = trim((string) $request->query('q', ''));

        return view('people::customers.utang-index', [
            'customers' => $utang->customerSummaries($search, $status),
            'summary' => $utang->summary(),
            'status' => $status,
            'search' => $search,
            'inboxId' => InboxHandoff::fromRequest($request),
        ]);
    }

    public function show(Request $request, Customer $customer, CustomerUtangService $utang)
    {
        abort_if(Gate::denies('show_customers'), 403);

        return view('people::customers.utang-show', array_merge(
            ['customer' => $customer, 'inboxId' => InboxHandoff::fromRequest($request)],
            $utang->statement($customer)
        ));
    }
}
