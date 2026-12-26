<?php

namespace Modules\Expense\Http\Controllers;

use Modules\Expense\DataTables\ExpensesDataTable;
use Illuminate\Contracts\Support\Renderable;
use App\Http\Requests\Concerns\NormalizesFormInput;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use App\Support\Inbox\InboxHandoff;
use Modules\Expense\Entities\Expense;
use PhpOffice\PhpSpreadsheet\Calculation\MathTrig\Exp;

class ExpenseController extends Controller
{
    use NormalizesFormInput;


    public function index(ExpensesDataTable $dataTable) {
        abort_if(Gate::denies('access_expenses'), 403);

        return $dataTable->render('expense::expenses.index');
    }


    public function create(Request $request) {
        abort_if(Gate::denies('create_expenses'), 403);

        $inboxId = InboxHandoff::fromRequest($request);

        return view('expense::expenses.create', compact('inboxId'));
    }


    public function store(Request $request) {
        abort_if(Gate::denies('create_expenses'), 403);

        $request->merge(['amount' => $this->normalizeMoney($request->input('amount'))]);

        $request->validate([
            'date' => 'required|date',
            'reference' => 'required|string|max:255',
            'category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')],
            'amount' => 'required|numeric|min:0|max:2147483647',
            'details' => 'nullable|string|max:1000'
        ]);

        $expense = Expense::create([
            'date' => $request->date,
            'reference' => $request->reference,
            'category_id' => $request->category_id,
            'amount' => $request->amount,
            'details' => $request->details,
            'created_by' => auth()->id()
        ]);

        toast('Expense Created!', 'success');

        InboxHandoff::flashReviewed(InboxHandoff::fromRequest($request), 'expense', $expense->id);

        if ($request->input('save_action') === 'add_another') {
            return redirect()->route('expenses.create');
        }

        return redirect()->route('expenses.index');
    }


    public function edit(Expense $expense) {
        abort_if(Gate::denies('edit_expenses'), 403);

        return view('expense::expenses.edit', compact('expense'));
    }


    public function update(Request $request, Expense $expense) {
        abort_if(Gate::denies('edit_expenses'), 403);

        $request->merge(['amount' => $this->normalizeMoney($request->input('amount'))]);

        $request->validate([
            'date' => 'required|date',
            'reference' => 'required|string|max:255',
            'category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')],
            'amount' => 'required|numeric|min:0|max:2147483647',
            'details' => 'nullable|string|max:1000'
        ]);

        $expense->update([
            'date' => $request->date,
            'reference' => $request->reference,
            'category_id' => $request->category_id,
            'amount' => $request->amount,
            'details' => $request->details,
            'updated_by' => auth()->id()
        ]);

        toast('Expense Updated!', 'info');

        return redirect()->route('expenses.index');
    }


    public function destroy(Expense $expense) {
        abort_if(Gate::denies('delete_expenses'), 403);

        $expense->updated_by = auth()->id();
        $expense->save();
        $expense->delete();

        toast('Expense Deleted!', 'warning');

        return redirect()->route('expenses.index');
    }
}
