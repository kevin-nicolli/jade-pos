<?php

namespace Modules\Setting\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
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
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'short_name' => 'required|string|max:255',
            'conversion_factor' => 'nullable|numeric|min:0.000001',
            'allow_decimal' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'base_unit_id' => 'nullable|integer|exists:units,id',
        ]);

        $conversion = $validated['conversion_factor']
            ?? ($request->operator === '/' && (float) $request->operation_value > 0
                ? 1 / (float) $request->operation_value
                : ((float) $request->operation_value ?: 1));

        Unit::create([
            'name' => $validated['name'],
            'short_name' => $validated['short_name'],
            'operator' => $request->operator,
            'operation_value' => $request->operation_value,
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
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'short_name' => 'required|string|max:255',
            'conversion_factor' => 'nullable|numeric|min:0.000001',
            'allow_decimal' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'base_unit_id' => 'nullable|integer|exists:units,id',
        ]);

        $conversion = $validated['conversion_factor']
            ?? ($unit->conversion_factor ?: 1);

        $unit->update([
            'name' => $validated['name'],
            'short_name' => $validated['short_name'],
            'operator' => $request->operator,
            'operation_value' => $request->operation_value,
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
        $unit->delete();

        toast('Unit Deleted!', 'warning');

        return redirect()->route('units.index');
    }
}
