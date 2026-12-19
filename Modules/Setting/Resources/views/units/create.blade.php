@extends('layouts.app')

@section('title', 'Create Unit')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('units.index') }}">Units</a></li>
        <li class="breadcrumb-item active">Add</li>
    </ol>
@endsection

@section('content')
    @php
        $units = \Modules\Setting\Entities\Unit::orderBy('name')->get();
        $baseUnitOptions = $units->map(fn ($item) => [
            'value' => $item->id,
            'label' => $item->name . ' (' . $item->short_name . ')',
            'subtitle' => 'Factor ' . rtrim(rtrim(number_format((float) ($item->conversion_factor ?? 1), 4, '.', ''), '0'), '.'),
        ])->all();
        $baseUnitMap = $units->mapWithKeys(fn ($item) => [(string) $item->id => ($item->short_name ?: $item->name)])->all();
        $previewName = old('short_name', 'unit') ?: 'unit';
        $baseId = old('base_unit_id');
        $previewBase = $baseId && isset($baseUnitMap[(string) $baseId]) ? $baseUnitMap[(string) $baseId] : 'base unit';
        $previewOperator = old('operator');
        $previewOpValue = (float) old('operation_value', 0);
        $previewFactorInput = old('conversion_factor');
        $previewFactor = is_numeric($previewFactorInput) && (float) $previewFactorInput > 0
            ? (float) $previewFactorInput
            : ($previewOperator === '/' && $previewOpValue > 0 ? 1 / $previewOpValue : ($previewOpValue ?: 1));
    @endphp
    <x-ui.drawer id="unitCreateDrawer" title="Add Unit" subtitle="Units are used for product quantities and conversions." :open="true" :close-href="route('units.index')" max-width="sm:max-w-xl">
        <form action="{{ route('units.store') }}" method="POST" class="space-y-4" data-guard-unsaved data-unit-preview data-base-units="{{ json_encode($baseUnitMap) }}">
            @csrf
            <div class="admin-form-grid">
                <x-ui.input label="Unit Name" name="name" required :value="null" placeholder="e.g. Kilogram" autofocus enterkeyhint="next" autocomplete="off" />
                <x-ui.input label="Short Name" name="short_name" required :value="null" placeholder="e.g. kg" enterkeyhint="next" autocomplete="off" />
            </div>
            <div class="admin-form-grid">
                <x-ui.select label="Operator" name="operator" placeholder="None" hint="Optional operator used with Operation Value.">
                    <option value="*" @selected(old('operator') === '*')>Multiply (*)</option>
                    <option value="/" @selected(old('operator') === '/')>Divide (/)</option>
                    <option value="+" @selected(old('operator') === '+')>Add (+)</option>
                    <option value="-" @selected(old('operator') === '-')>Subtract (-)</option>
                </x-ui.select>
                <x-ui.input label="Operation Value" name="operation_value" type="number" step="any" min="0" inputmode="decimal" :value="null" placeholder="Enter a number" enterkeyhint="next" hint="Optional number used with the operator." />
            </div>
            <div class="admin-form-grid">
                <x-ui.combobox label="Base Unit" name="base_unit_id" placeholder="Select base unit" search-placeholder="Search units…" empty-text="No units found" :options="$baseUnitOptions" :selected="old('base_unit_id')" hint="Optional. The unit this unit converts to." />
                <x-ui.input label="Conversion Factor" name="conversion_factor" type="number" min="0.000001" step="0.000001" inputmode="decimal" :value="old('conversion_factor')" placeholder="e.g. 12" hint="Leave blank to calculate from the operator and operation value." />
            </div>
            <div class="rounded-xl border border-stone-200 bg-stone-50 px-3 py-2.5 text-sm font-medium text-emerald-800" data-unit-preview-output aria-live="polite">
                1 {{ $previewName }} = {{ rtrim(rtrim(number_format($previewFactor, 6, '.', ''), '0'), '.') }} {{ $previewBase }}
            </div>
            <div class="space-y-3">
                <x-ui.toggle label="Allow decimal quantities" name="allow_decimal" :checked="old('allow_decimal', false) == 1" hint="Turn off to allow whole numbers only." />
                <x-ui.toggle label="Active unit" name="is_active" :checked="old('is_active', true) == 1" hint="Turn off to hide this unit from new product forms." />
            </div>
            <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-4">
                <a href="{{ route('units.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Create Unit</button>
            </div>
        </form>
    </x-ui.drawer>
@endsection
