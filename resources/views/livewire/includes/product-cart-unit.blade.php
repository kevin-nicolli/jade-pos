@php
    $lineUnits = $unitOptions[(string) $cart_item->id] ?? [];
    $selectedUnitId = $cart_item->options->unit_id ?? null;
    $currentUnitShort = $cart_item->options->unit_short_name ?? ($cart_item->options->unit ?? null);
    if ($selectedUnitId === null) {
        foreach ($lineUnits as $lineUnit) {
            if (strcasecmp((string) ($lineUnit['short_name'] ?? ''), (string) $currentUnitShort) === 0) {
                $selectedUnitId = $lineUnit['unit_id'];
                break;
            }
        }
    }
@endphp
@php
    $selectedUnit = null;
    foreach ($lineUnits as $lineUnit) {
        if ((string) ($lineUnit['unit_id'] ?? '') === (string) $selectedUnitId) {
            $selectedUnit = $lineUnit;
            break;
        }
    }
    $baseUnit = collect($lineUnits)->firstWhere('is_base_unit', true);
    $baseUnitShort = is_array($baseUnit) ? ($baseUnit['short_name'] ?? null) : null;
    $formatConversion = function (array $unit) use ($baseUnitShort): ?string {
        $factor = (float) ($unit['conversion_factor'] ?? 0);
        if (!$baseUnitShort || $factor <= 0 || empty($unit['short_name'])) {
            return null;
        }
        $factorText = rtrim(rtrim(number_format($factor, 3, '.', ''), '0'), '.');

        return '1 ' . $unit['short_name'] . ' = ' . $factorText . ' ' . $baseUnitShort;
    };
    $conversionNotes = [];
    if ($selectedUnit && empty($selectedUnit['is_base_unit'])) {
        $note = $formatConversion($selectedUnit);
        if ($note) {
            $conversionNotes[] = $note;
        }
    } elseif ($selectedUnit && !empty($selectedUnit['is_base_unit'])) {
        $nonBaseUnits = collect($lineUnits)
            ->filter(fn ($unit) => empty($unit['is_base_unit']) && (float) ($unit['conversion_factor'] ?? 0) > 0)
            ->sortBy(fn ($unit) => [(float) $unit['conversion_factor'], (string) ($unit['short_name'] ?? '')])
            ->values();
        foreach ($nonBaseUnits as $unit) {
            $note = $formatConversion($unit);
            if ($note) {
                $conversionNotes[] = $note;
            }
        }
    }
    $conversionNote = $conversionNotes ? implode(' · ', $conversionNotes) : null;
@endphp
@if(count($lineUnits) > 1)
    <div class="flex flex-col items-center gap-1">
        <select wire:key="cart-unit-{{ $cart_item->rowId }}-{{ $unitSwitchVersion ?? 0 }}" wire:change="changeUnit('{{ $cart_item->rowId }}', {{ (int) $cart_item->id }}, $event.target.value)"
                data-cart-unit
                aria-label="Unit for {{ $cart_item->name }}"
                title="Change unit. The quantity converts to keep the same stock amount."
                style="min-width: 88px; max-width: 120px;"
                class="min-h-[44px] w-full rounded-xl border border-stone-300 bg-white px-2 py-1 text-xs font-semibold text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
            @foreach($lineUnits as $lineUnit)
                <option value="{{ $lineUnit['unit_id'] }}" @selected((string) $selectedUnitId === (string) $lineUnit['unit_id'])>
                    {{ $lineUnit['short_name'] }}
                </option>
            @endforeach
        </select>
        @if($conversionNote)
            <span data-cart-unit-note class="max-w-[120px] text-center text-[10px] font-medium leading-tight text-stone-500">{{ $conversionNote }}</span>
        @endif
    </div>
@else
    <span class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl border border-stone-200 bg-stone-50 px-2 text-xs font-semibold text-stone-700">
        {{ $cart_item->options->unit ?? $currentUnitShort }}
    </span>
@endif
