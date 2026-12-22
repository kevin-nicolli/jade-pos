<?php

namespace Modules\Adjustment\Http\Controllers;

use App\Services\Pos\StockService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Adjustment\DataTables\AdjustmentsDataTable;
use Modules\Adjustment\Entities\AdjustedProduct;
use Modules\Adjustment\Entities\Adjustment;
use Modules\Product\Entities\Product;
use Modules\Setting\Entities\Unit;

class AdjustmentController extends Controller
{
    public function index(AdjustmentsDataTable $dataTable)
    {
        abort_if(Gate::denies('access_adjustments'), 403);

        return $dataTable->render('adjustment::index');
    }

    public function create()
    {
        abort_if(Gate::denies('create_adjustments'), 403);

        return view('adjustment::create');
    }

    public function store(Request $request)
    {
        abort_if(Gate::denies('create_adjustments'), 403);

        $validated = $this->validateAdjustment($request);

        DB::transaction(function () use ($validated) {
            $adjustment = Adjustment::create([
                'date' => $validated['date'],
                'note' => $validated['note'] ?? null,
                'created_by' => auth()->id()
            ]);

            $this->applyLines($adjustment, $validated);
        });

        toast('Adjustment Created!', 'success');

        return redirect()->route('adjustments.index');
    }

    public function show(Adjustment $adjustment)
    {
        abort_if(Gate::denies('show_adjustments'), 403);

        return view('adjustment::show', compact('adjustment'));
    }

    public function edit(Adjustment $adjustment)
    {
        abort_if(Gate::denies('edit_adjustments'), 403);

        return view('adjustment::edit', compact('adjustment'));
    }

    public function update(Request $request, Adjustment $adjustment)
    {
        abort_if(Gate::denies('edit_adjustments'), 403);

        $validated = $this->validateAdjustment($request);

        DB::transaction(function () use ($validated, $adjustment) {
            $stock = app(StockService::class);
            $adjustment->update([
                'reference' => $adjustment->reference,
                'date' => $validated['date'],
                'note' => $validated['note'] ?? null,
                'updated_by' => auth()->id()
            ]);

            $oldLines = $adjustment->adjustedProducts()->get();

            foreach ($oldLines as $adjustedProduct) {
                $delta = $adjustedProduct->type === 'add'
                    ? -(float) $adjustedProduct->quantity
                    : (float) $adjustedProduct->quantity;

                $stock->applyDeltas(
                    [(int) $adjustedProduct->product_id => $delta],
                    'adjustment',
                    (int) $adjustment->id,
                    ['reason' => 'Adjustment updated', 'error_key' => 'quantities']
                );

                $adjustedProduct->delete();
            }

            $this->applyLines($adjustment, $validated);
        });

        toast('Adjustment Updated!', 'info');

        return redirect()->route('adjustments.index');
    }

    public function destroy(Adjustment $adjustment)
    {
        abort_if(Gate::denies('delete_adjustments'), 403);

        DB::transaction(function () use ($adjustment) {
            $stock = app(StockService::class);

            foreach ($adjustment->adjustedProducts()->get() as $adjustedProduct) {
                $delta = $adjustedProduct->type === 'add'
                    ? -(float) $adjustedProduct->quantity
                    : (float) $adjustedProduct->quantity;

                $stock->applyDeltas(
                    [(int) $adjustedProduct->product_id => $delta],
                    'adjustment',
                    (int) $adjustment->id,
                    ['reason' => 'Adjustment deleted', 'error_key' => 'quantities']
                );
            }

            $adjustment->updated_by = auth()->id();
            $adjustment->delete();
        });

        toast('Adjustment Deleted!', 'warning');

        return redirect()->route('adjustments.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAdjustment(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'reference' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:1000'],
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'quantities' => ['required', 'array', 'min:1'],
            'quantities.*' => ['required', 'numeric', 'gt:0', 'max:999999999.999'],
            'types' => ['required', 'array', 'min:1'],
            'types.*' => ['required', 'string', Rule::in(['add', 'sub'])],
        ]);

        $validator->after(function ($validator) use ($request) {
            $productIds = $request->input('product_ids', []);
            $quantities = $request->input('quantities', []);
            $types = $request->input('types', []);

            if (!is_array($productIds) || !is_array($quantities) || !is_array($types)) {
                return;
            }

            $productIds = array_values($productIds);
            $quantities = array_values($quantities);
            $types = array_values($types);

            if (count($productIds) !== count($quantities) || count($types) !== count($quantities)) {
                $validator->errors()->add('quantities', 'Each product must have one quantity and one adjustment type.');
                return;
            }

            foreach ($productIds as $index => $productId) {
                $quantity = $quantities[$index] ?? null;
                if (!is_numeric($quantity)) {
                    continue;
                }

                $product = Product::find($productId);
                if (!$product) {
                    continue;
                }

                $unit = Unit::where('short_name', (string) $product->product_unit)->first();
                $allowDecimal = (bool) ($unit?->allow_decimal ?? false);

                if (!$allowDecimal && abs((float) $quantity - round((float) $quantity)) > 0.0001) {
                    $validator->errors()->add("quantities.$index", 'Fractional quantities are not allowed for this product unit.');
                }
            }
        });

        return $validator->validate();
    }

    private function applyLines(Adjustment $adjustment, array $validated): void
    {
        $productIds = array_values($validated['product_ids']);
        $quantities = array_values($validated['quantities']);
        $types = array_values($validated['types']);
        $stock = app(StockService::class);

        foreach ($productIds as $key => $id) {
            $quantity = round((float) $quantities[$key], 3);
            $type = $types[$key];
            $product = Product::find($id);

            if (!$product) {
                throw ValidationException::withMessages(["product_ids.$key" => 'The selected product does not exist.']);
            }

            if ($type === 'sub' && $quantity > (float) $product->product_quantity + 0.0001) {
                throw ValidationException::withMessages([
                    "quantities.$key" => 'The quantity exceeds available stock for ' . $product->product_name . '.',
                ]);
            }

            AdjustedProduct::create([
                'adjustment_id' => $adjustment->id,
                'product_id' => $id,
                'quantity' => $quantity,
                'conversion_factor' => 1,
                'base_quantity' => $quantity,
                'type' => $type
            ]);

            $delta = $type === 'add' ? $quantity : -$quantity;

            $stock->applyDeltas(
                [(int) $id => $delta],
                'adjustment',
                (int) $adjustment->id,
                ['reason' => 'Adjustment', 'error_key' => "quantities.$key"]
            );
        }
    }
}
