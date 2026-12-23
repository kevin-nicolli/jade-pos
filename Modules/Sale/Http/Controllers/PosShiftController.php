<?php

namespace Modules\Sale\Http\Controllers;

use App\Models\ZReading;
use App\Services\BirZReadingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\Setting\Entities\Setting;

class PosShiftController extends Controller
{
    public function preview(Request $request, BirZReadingService $service): JsonResponse
    {
        $this->authorizePos();

        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $date = $validated['date'] ?? now()->format('Y-m-d');
        $reading = $service->generateXReading(null, $date);

        return response()->json([
            'terminal_id' => $reading['terminal_id'],
            'terminal_name' => $this->terminalName($reading['terminal_id']),
            'reading_date' => $reading['reading_date'],
            'reading' => $reading,
            'next_z_counter' => ((int) ZReading::query()->max('z_counter')) + 1,
            'generated_by' => $request->user()?->name,
        ]);
    }

    public function xReading(Request $request, BirZReadingService $service): JsonResponse
    {
        $this->authorizePos();

        [$validated, $date] = $this->validatedCount($request);
        $reading = $service->generateXReading(null, $date);
        $actualCash = round((float) $validated['actual_cash'], 2, PHP_ROUND_HALF_UP);
        $actualEwallet = round((float) ($validated['actual_ewallet'] ?? 0), 2, PHP_ROUND_HALF_UP);

        return response()->json($this->readingResponse(
            'x',
            $reading,
            $actualCash,
            $actualEwallet,
            $request->user()?->name,
            [
                'terminal_name' => $this->terminalName($reading['terminal_id']),
            ]
        ));
    }

    public function close(Request $request, BirZReadingService $service): JsonResponse
    {
        $this->authorizePos();

        [$validated, $date] = $this->validatedCount($request);
        $preview = $service->generateXReading(null, $date);
        $actualCash = round((float) $validated['actual_cash'], 2, PHP_ROUND_HALF_UP);
        $actualEwallet = round((float) ($validated['actual_ewallet'] ?? 0), 2, PHP_ROUND_HALF_UP);

        $zReading = $service->closeZReading(
            $preview['terminal_id'],
            $date,
            $actualCash,
            $actualEwallet,
            auth()->id()
        );

        $terminalName = $this->terminalName($zReading->terminal_id);
        $tenderBreakdown = $zReading->tender_breakdown_json ?: array_fill_keys(BirZReadingService::CHANNELS, 0.0);

        $reading = [
            'terminal_id' => $zReading->terminal_id !== null ? (int) $zReading->terminal_id : null,
            'reading_date' => $zReading->reading_date?->format('Y-m-d') ?? $date,
            'beg_invoice_no' => $zReading->beg_invoice_no,
            'end_invoice_no' => $zReading->end_invoice_no,
            'gross_sales' => (float) $zReading->gross_sales,
            'discounts_total' => (float) $zReading->discounts_total,
            'vat_amount' => (float) $zReading->vat_amount,
            'expected_cash' => (float) $zReading->expected_cash,
            'ewallet_expected_total' => (float) $zReading->ewallet_expected_total,
            'tender_breakdown' => $tenderBreakdown,
            'sale_count' => $preview['sale_count'],
        ];

        $response = $this->readingResponse(
            'z',
            $reading,
            (float) $zReading->actual_cash,
            (float) $zReading->ewallet_actual_total,
            $request->user()?->name,
            [
                'terminal_name' => $terminalName,
            ]
        );

        $response['z_counter'] = $zReading->z_counter;
        $response['z_reading'] = [
            'id' => $zReading->id,
            'z_counter' => $zReading->z_counter,
            'prev_grand_total' => (float) $zReading->prev_grand_total,
            'new_grand_total' => (float) $zReading->new_grand_total,
        ];

        return response()->json($response, 201);
    }

    private function authorizePos(): void
    {
        abort_if(Gate::denies('create_pos_sales'), 403);
    }

    /**
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function validatedCount(Request $request): array
    {
        $validated = $request->validate([
            'actual_cash' => ['required', 'numeric', 'min:0'],
            'actual_ewallet' => ['nullable', 'numeric', 'min:0'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return [$validated, $validated['date'] ?? now()->format('Y-m-d')];
    }

    /**
     * @param  array<string, mixed>  $reading
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function readingResponse(
        string $type,
        array $reading,
        float $actualCash,
        float $actualEwallet,
        ?string $generatedBy,
        array $extra = []
    ): array {
        $expectedCash = round((float) ($reading['expected_cash'] ?? 0), 2, PHP_ROUND_HALF_UP);
        $expectedEwallet = round((float) ($reading['ewallet_expected_total'] ?? 0), 2, PHP_ROUND_HALF_UP);

        return array_merge([
            'type' => $type,
            'title' => $type === 'z' ? 'Z-Reading' : 'X-Reading',
            'terminal_id' => $reading['terminal_id'] ?? null,
            'terminal_name' => 'Default terminal',
            'reading_date' => $reading['reading_date'] ?? now()->format('Y-m-d'),
            'generated_at' => now()->toIso8601String(),
            'generated_by' => $generatedBy,
            'reading' => $reading,
            'actual_cash' => $actualCash,
            'actual_ewallet' => $actualEwallet,
            'cash_variance' => round($actualCash - $expectedCash, 2, PHP_ROUND_HALF_UP),
            'ewallet_variance' => round($actualEwallet - $expectedEwallet, 2, PHP_ROUND_HALF_UP),
        ], $extra);
    }

    private function terminalName(int|string|null $terminalId): string
    {
        if ($terminalId === null || $terminalId === '') {
            return 'Default terminal';
        }

        $terminal = Setting::query()->find($terminalId);
        $code = trim((string) ($terminal?->terminal_code ?? ''));

        return $code !== '' ? $code : 'Terminal ' . $terminalId;
    }
}
