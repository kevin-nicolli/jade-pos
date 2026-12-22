<?php

namespace App\Http\Controllers;

use App\Http\Requests\AnalyticsInsightsRequest;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Requests\AskAnalyticsRequest;
use App\Http\Resources\Analytics\AnalyticsChartResource;
use App\Http\Resources\Analytics\AnalyticsOverviewResource;
use App\Http\Resources\Analytics\BusinessInsightsResource;
use App\Services\Analytics\AnalyticsAskService;
use App\Services\Analytics\AnalyticsService;
use App\Services\Analytics\BusinessInsightsService;
use App\Services\Analytics\ChartSpecValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class AnalyticsController extends Controller
{
    public function __construct(
        private readonly AnalyticsAskService $askService,
        private readonly ChartSpecValidator $specValidator,
        private readonly AnalyticsService $analytics,
        private readonly BusinessInsightsService $insights,
    ) {
    }

    public function overview(AnalyticsRequest $request): JsonResponse
    {
        $this->ensureReportsAccess();
        $options = $request->analyticsOptions();
        $range = $this->resolveRange($request);

        $overview = $this->analytics->overview($range, [
            'group_by' => $options['group_by'],
            'metric' => $options['metric'],
        ]);

        return response()->json((new AnalyticsOverviewResource($overview))->resolve($request));
    }

    public function kpis(AnalyticsRequest $request): JsonResponse
    {
        $this->ensureReportsAccess();
        $range = $this->resolveRange($request);

        return response()->json((new AnalyticsOverviewResource([
            'range' => $this->analytics->rangeForResponse($range),
            'kpis' => $this->analytics->kpis($range),
            'meta' => $this->meta($range),
        ]))->resolve($request));
    }

    public function timeseries(AnalyticsRequest $request): JsonResponse
    {
        $this->ensureReportsAccess();
        $options = $request->analyticsOptions();
        $range = $this->resolveRange($request);

        $payload = $this->analytics->timeSeries($range, $options['group_by']);
        $payload['range'] = $this->analytics->rangeForResponse($range);
        $payload['meta'] = $this->meta($range);

        return response()->json((new AnalyticsChartResource($payload))->resolve($request));
    }

    public function breakdown(AnalyticsRequest $request): JsonResponse
    {
        $this->ensureReportsAccess();
        $range = $this->resolveRange($request);

        return response()->json((new AnalyticsChartResource([
            'breakdown' => $this->analytics->breakdown($range),
            'range' => $this->analytics->rangeForResponse($range),
            'meta' => $this->meta($range),
        ]))->resolve($request));
    }

    public function payments(AnalyticsRequest $request): JsonResponse
    {
        $this->ensureReportsAccess();
        $range = $this->resolveRange($request);

        $payload = $this->analytics->paymentMix($range);
        $payload['cash_summary'] = $this->analytics->cashSummary($range);
        $payload['range'] = $this->analytics->rangeForResponse($range);
        $payload['meta'] = $this->meta($range);

        return response()->json((new AnalyticsChartResource($payload))->resolve($request));
    }

    public function peak(AnalyticsRequest $request): JsonResponse
    {
        $this->ensureReportsAccess();
        $range = $this->resolveRange($request);

        $payload = $this->analytics->peakHours($range);
        $payload['range'] = $this->analytics->rangeForResponse($range);
        $payload['meta'] = $this->meta($range);

        return response()->json((new AnalyticsChartResource($payload))->resolve($request));
    }

    public function products(AnalyticsRequest $request): JsonResponse
    {
        $this->ensureReportsAccess();
        $options = $request->analyticsOptions();
        $range = $this->resolveRange($request);

        return response()->json((new AnalyticsChartResource([
            'metric' => $options['metric'],
            'top' => $this->analytics->topProducts($range, $options['metric'], 10),
            'slow' => $this->analytics->slowProducts($range, 15),
            'low_stock_items' => $this->analytics->lowStockItems(10),
            'range' => $this->analytics->rangeForResponse($range),
            'meta' => $this->meta($range),
        ]))->resolve($request));
    }

    public function exceptions(AnalyticsRequest $request): JsonResponse
    {
        $this->ensureReportsAccess();
        $range = $this->resolveRange($request);

        $payload = $this->analytics->exceptions($range);
        $payload['cash_summary'] = $this->analytics->cashSummary($range);
        $payload['range'] = $this->analytics->rangeForResponse($range);
        $payload['meta'] = $this->meta($range);

        return response()->json((new AnalyticsChartResource($payload))->resolve($request));
    }

    public function insights(AnalyticsInsightsRequest $request): JsonResponse
    {
        $this->ensureReportsAccess();
        $result = $this->insights->summary($request->reportType(), $request->analyticsOptions(), false);

        return response()->json((new BusinessInsightsResource($result))->resolve($request));
    }

    public function regenerateInsights(AnalyticsInsightsRequest $request): JsonResponse
    {
        $this->ensureReportsAccess();
        $result = $this->insights->summary($request->reportType(), $request->analyticsOptions(), true);

        return response()->json((new BusinessInsightsResource($result))->resolve($request));
    }

    public function ask(AskAnalyticsRequest $request): JsonResponse
    {
        $this->ensureReportsAccess();

        $range = $request->dateRange();
        $result = $this->askService->ask(
            (string) $request->validated('question'),
            $range['preset'],
            $range['start_date'],
            $range['end_date'],
            $request->reportType(),
            $request->boolean('refresh'),
            $range['channel']
        );

        return response()->json($result);
    }

    public function pin(Request $request): JsonResponse
    {
        $this->ensureReportsAccess();

        if (is_string($request->input('title'))) {
            $request->merge(['title' => trim($request->input('title'))]);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'chart_spec' => ['required', 'array'],
        ]);

        $spec = $this->specValidator->validateSpec($validated['chart_spec']);
        $pins = $this->pinnedCharts();

        $pin = [
            'id' => (string) Str::uuid(),
            'title' => trim((string) $validated['title']),
            'chart_spec' => $spec,
            'pinned_at' => now()->toIso8601String(),
        ];

        array_unshift($pins, $pin);
        $pins = array_slice(array_values($pins), 0, 4);
        session()->put('analytics.pinned_charts', $pins);

        return response()->json([
            'pinned' => true,
            'pin' => $pin,
            'count' => count($pins),
        ]);
    }

    public function unpin(Request $request): JsonResponse|RedirectResponse
    {
        $this->ensureReportsAccess();

        $validated = $request->validate([
            'id' => ['required', 'string', 'max:64'],
        ]);

        $pins = array_values(array_filter(
            $this->pinnedCharts(),
            fn ($pin) => ($pin['id'] ?? null) !== $validated['id']
        ));
        session()->put('analytics.pinned_charts', $pins);

        if ($request->expectsJson()) {
            return response()->json(['unpinned' => true, 'count' => count($pins)]);
        }

        return back()->with('success', 'Pinned chart removed from the dashboard.');
    }

    private function ensureReportsAccess(): void
    {
        abort_if(Gate::denies('access_reports'), 403);
    }

    private function resolveRange(AnalyticsRequest $request): array
    {
        $options = $request->analyticsOptions();

        return $this->analytics->resolveRange(
            $options['preset'],
            $options['start_date'],
            $options['end_date'],
            $options['channel'] ?? 'all'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function meta(array $range): array
    {
        return [
            'report_type' => 'dashboard',
            'generated_at' => now()->toIso8601String(),
            'start_date' => $range['start_date'] ?? null,
            'end_date' => $range['end_date'] ?? null,
            'channel' => $range['channel'] ?? 'all',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function pinnedCharts(): array
    {
        $pins = session()->get('analytics.pinned_charts', []);

        return is_array($pins) ? array_values(array_filter($pins, 'is_array')) : [];
    }
}
