<?php

namespace Modules\Reports\Http\Controllers;

use App\Models\ZReading;
use App\Services\BirZReadingService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\Setting\Entities\Setting;

class BirReportController extends Controller
{
    public function xReading(Request $request, BirZReadingService $service)
    {
        abort_if(Gate::denies('access_reports'), 403);

        $validated = $request->validate([
            'terminal_id' => ['nullable', 'integer', 'exists:settings,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $terminalId = isset($validated['terminal_id']) ? (int) $validated['terminal_id'] : null;
        $date = $validated['date'] ?? now()->format('Y-m-d');
        $reading = $service->generateXReading($terminalId, $date);
        $terminals = Setting::query()->orderBy('id')->get();

        return view('reports.x-reading', compact('reading', 'terminals', 'terminalId', 'date'));
    }

    public function zReading(Request $request, BirZReadingService $service)
    {
        abort_if(Gate::denies('access_reports'), 403);

        $validated = $request->validate([
            'terminal_id' => ['nullable', 'integer', 'exists:settings,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $terminalId = isset($validated['terminal_id']) ? (int) $validated['terminal_id'] : null;
        $date = $validated['date'] ?? now()->format('Y-m-d');
        $reading = $service->generateXReading($terminalId, $date);
        $terminals = Setting::query()->orderBy('id')->get();

        $effectiveTerminalId = $terminalId ?? Setting::query()->orderBy('id')->value('id');
        $zReadings = ZReading::with('terminal')
            ->when(
                $effectiveTerminalId !== null,
                fn ($query) => $query->where('terminal_id', (int) $effectiveTerminalId),
                fn ($query) => $query->whereNull('terminal_id')
            )
            ->orderByDesc('z_counter')
            ->limit(100)
            ->get();

        return view('reports.z-reading', compact('reading', 'terminals', 'zReadings', 'terminalId', 'date'));
    }

    public function closeZReading(Request $request, BirZReadingService $service)
    {
        abort_if(Gate::denies('access_reports'), 403);

        $validated = $request->validate([
            'terminal_id' => ['nullable', 'integer', 'exists:settings,id'],
            'reading_date' => ['nullable', 'date_format:Y-m-d'],
            'actual_cash' => ['nullable', 'numeric', 'min:0'],
            'actual_ewallet' => ['nullable', 'numeric', 'min:0'],
        ]);

        $zReading = $service->closeZReading(
            isset($validated['terminal_id']) ? (int) $validated['terminal_id'] : null,
            $validated['reading_date'] ?? now()->format('Y-m-d'),
            (float) ($validated['actual_cash'] ?? 0),
            (float) ($validated['actual_ewallet'] ?? 0),
            auth()->id()
        );

        return redirect()->route('z-reading.index', [
            'terminal_id' => $zReading->terminal_id,
            'date' => $zReading->reading_date?->format('Y-m-d'),
        ])->with('success', 'Z-reading closed.');
    }
}
