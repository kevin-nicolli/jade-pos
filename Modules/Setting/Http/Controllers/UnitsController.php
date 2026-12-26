<?php

namespace Modules\Setting\Http\Controllers;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Product\Entities\Product;
use Modules\Setting\Entities\Unit;

class UnitsController extends Controller
{
    public function index()
    {
        $units = Unit::all();

        return view('setting::units.index', [
            'units' => $units
        ]);
    }

    public function create()
    {
        return view('setting::units.create');
    }

    public function store(Request $request)
    {
        $this->normalizeInput($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('units', 'name')],
            'short_name' => ['required', 'string', 'max:255', $this->uniqueShortName()],
            'operator' => ['nullable', 'string', Rule::in(['*', '/', '+', '-'])],
            'operation_value' => ['nullable', 'required_with:operator', 'integer', 'min:1', 'max:2147483647'],
            'conversion_factor' => ['nullable', 'numeric', 'min:0.000001', 'max:999999999'],
            'allow_decimal' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'base_unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
        ]);

        $conversion = $this->resolveConversion($validated, $request);

        Unit::create([
            'name' => $validated['name'],
            'short_name' => $validated['short_name'],
            'operator' => $validated['operator'] ?? null,
            'operation_value' => $validated['operation_value'] ?? null,
            'conversion_factor' => $conversion,
            'base_unit_id' => $validated['base_unit_id'] ?? null,
            'allow_decimal' => $request->boolean('allow_decimal'),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'created_by' => auth()->id() ?? 1,
        ]);

        toast('Unit Created!', 'success');

        return redirect()->route('units.index');
    }

    public function edit(Unit $unit)
    {
        return view('setting::units.edit', [
            'unit' => $unit
        ]);
    }

    public function update(Request $request, Unit $unit)
    {
        $this->normalizeInput($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', $this->uniqueOnChange('name', $unit)],
            'short_name' => ['required', 'string', 'max:255', $this->uniqueShortName($unit)],
            'operator' => ['nullable', 'string', Rule::in(['*', '/', '+', '-'])],
            'operation_value' => ['nullable', 'required_with:operator', 'integer', 'min:1', 'max:2147483647'],
            'conversion_factor' => ['nullable', 'numeric', 'min:0.000001', 'max:999999999'],
            'allow_decimal' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'base_unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
        ]);

        $baseUnitId = $validated['base_unit_id'] ?? $unit->base_unit_id;
        if ($baseUnitId !== null) {
            if ((int) $baseUnitId === (int) $unit->id) {
                throw ValidationException::withMessages(['base_unit_id' => 'A unit cannot be based on itself.']);
            }
            if ($this->wouldCreateCycle($unit, (int) $baseUnitId)) {
                throw ValidationException::withMessages(['base_unit_id' => 'The selected base unit creates a conversion cycle.']);
            }
        }

        $conversion = $this->resolveConversion($validated, $request, (float) ($unit->conversion_factor ?: 1));

        $unit->update([
            'name' => $validated['name'],
            'short_name' => $validated['short_name'],
            'operator' => array_key_exists('operator', $validated) ? $validated['operator'] : $unit->operator,
            'operation_value' => array_key_exists('operation_value', $validated) ? $validated['operation_value'] : $unit->operation_value,
            'conversion_factor' => $conversion,
            'base_unit_id' => $validated['base_unit_id'] ?? $unit->base_unit_id,
            'allow_decimal' => $request->has('allow_decimal') ? $request->boolean('allow_decimal') : $unit->allow_decimal,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $unit->is_active,
        ]);

        toast('Unit Updated!', 'info');

        return redirect()->route('units.index');
    }

    public function destroy(Unit $unit)
    {
        $inUse = $unit->productUnits()->exists()
            || Product::where('product_unit', $unit->short_name)->exists()
            || Unit::where('base_unit_id', $unit->id)->exists();

        if ($inUse) {
            return back()->withErrors('Cannot delete a unit that is in use by products or other units.');
        }

        $unit->updated_by = auth()->id();
        $unit->save();
        $unit->delete();

        toast('Unit Deleted!', 'warning');

        return redirect()->route('units.index');
    }

    private function uniqueOnChange(string $column, Unit $unit): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($column, $unit) {
            if ((string) $value === (string) $unit->{$column}) {
                return;
            }
            if (Unit::where($column, $value)->where('id', '!=', $unit->id)->exists()) {
                $fail('The ' . str_replace('_', ' ', $attribute) . ' has already been taken.');
            }
        };
    }

    private function uniqueShortName(?Unit $unit = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($unit) {
            $normalized = mb_strtolower(trim((string) $value));
            if ($normalized === '') {
                return;
            }
            if ($unit && $normalized === mb_strtolower(trim((string) $unit->short_name))) {
                return;
            }
            $query = Unit::withTrashed()
                ->whereRaw('LOWER(TRIM(short_name)) = ?', [$normalized]);
            if ($unit) {
                $query->where('id', '!=', $unit->id);
            }
            if ($query->exists()) {
                $fail('The short name has already been taken.');
            }
        };
    }

    private function normalizeInput(Request $request): void
    {
        $request->merge([
            'name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name'),
            'short_name' => is_string($request->input('short_name')) ? trim($request->input('short_name')) : $request->input('short_name'),
        ]);
    }

    private function resolveConversion(array $validated, Request $request, ?float $fallback = null): float
    {
        if (isset($validated['conversion_factor'])) {
            return (float) $validated['conversion_factor'];
        }

        $operation = (int) ($validated['operation_value'] ?? 0);
        if ($operation > 0) {
            return ($validated['operator'] ?? null) === '/' ? 1 / $operation : (float) $operation;
        }

        return max(0.000001, $fallback ?? 1.0);
    }

    private function wouldCreateCycle(Unit $unit, int $baseUnitId): bool
    {
        $seen = [];
        $currentId = $baseUnitId;

        while ($currentId !== null && !in_array($currentId, $seen, true)) {
            if ($currentId === (int) $unit->id) {
                return true;
            }
            $seen[] = $currentId;
            $current = Unit::find($currentId);
            if (!$current) {
                break;
            }
            $currentId = $current->base_unit_id !== null ? (int) $current->base_unit_id : null;
        }

        return false;
    }
}
