<?php

namespace Modules\Product\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Modules\Product\Services\CatalogImportService;

class CatalogImportReviewController extends Controller
{
    public function __construct(private CatalogImportService $catalog)
    {
    }

    public function index(Request $request)
    {
        abort_if(Gate::denies('access_products'), 403);

        $stagingExists = $this->catalog->exists();
        $allItems = $this->catalog->decorate($this->catalog->loadItems());
        $stagingError = $this->catalog->error();

        $counts = [
            'total' => count($allItems),
            'pending' => 0,
            'already_exists' => 0,
            'ignored' => 0,
        ];
        foreach ($allItems as $item) {
            $status = $item['status'];
            if (isset($counts[$status])) {
                $counts[$status]++;
            }
        }
        $counts['active'] = $counts['pending'] + $counts['already_exists'];

        $category = trim((string) $request->query('category', ''));
        $brand = trim((string) $request->query('brand', ''));
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));
        if (!in_array($status, ['pending', 'ignored', 'already_exists'], true)) {
            $status = '';
        }

        $activeItems = array_values(array_filter($allItems, fn (array $item) => $item['status'] !== 'ignored'));

        $categoryCounts = [];
        foreach ($activeItems as $item) {
            $key = $item['category'] !== '' ? $item['category'] : 'Uncategorized';
            $categoryCounts[$key] = ($categoryCounts[$key] ?? 0) + 1;
        }
        ksort($categoryCounts, SORT_NATURAL | SORT_FLAG_CASE);

        $brands = [];
        foreach ($activeItems as $item) {
            if ($item['brand'] !== '') {
                $brands[] = $item['brand'];
            }
        }
        $brands = array_values(array_unique($brands));
        sort($brands, SORT_NATURAL | SORT_FLAG_CASE);

        $filtered = array_values(array_filter($allItems, function (array $item) use ($category, $brand, $search, $status) {
            if ($status === '') {
                if ($item['status'] === 'ignored') {
                    return false;
                }
            } elseif ($item['status'] !== $status) {
                return false;
            }

            if ($category !== '') {
                $itemCategory = $item['category'] !== '' ? $item['category'] : 'Uncategorized';
                if (mb_strtolower($itemCategory) !== mb_strtolower($category)) {
                    return false;
                }
            }

            if ($brand !== '' && mb_strtolower($item['brand']) !== mb_strtolower($brand)) {
                return false;
            }

            if ($search !== '') {
                $haystack = implode(' ', [
                    $item['source_sku'],
                    $item['barcode'],
                    $item['name'],
                    $item['brand'],
                    $item['category'],
                    $item['pack_info'],
                ]);
                if (mb_stripos($haystack, $search) === false) {
                    return false;
                }
            }

            return true;
        }));

        $perPage = 24;
        $total = count($filtered);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $request->query('page', 1)), $lastPage);
        $pagedItems = array_slice($filtered, ($page - 1) * $perPage, $perPage);

        $paginator = new LengthAwarePaginator(
            $pagedItems,
            $total,
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $filters = [
            'category' => $category,
            'brand' => $brand,
            'search' => $search,
            'status' => $status,
        ];
        $query = array_filter($filters, fn ($value) => $value !== '');
        $filterSuffix = $query !== [] ? '?' . http_build_query($query) : '';

        $clientConfig = [
            'items' => array_map(fn (array $item) => [
                'sku' => $item['source_sku'],
                'blocked' => !$item['selectable'],
            ], $pagedItems),
            'importUrl' => route('admin.products.import-review.commit') . $filterSuffix,
            'ignoreUrl' => route('admin.products.import-review.ignore') . $filterSuffix,
            'resetSelection' => (bool) session('import_reset_selection', false),
        ];

        return view('product::import-review.index', [
            'stagingExists' => $stagingExists,
            'stagingError' => $stagingError,
            'stagingPath' => $this->catalog->path(),
            'paginator' => $paginator,
            'items' => $pagedItems,
            'counts' => $counts,
            'categoryCounts' => $categoryCounts,
            'brands' => $brands,
            'filters' => $filters,
            'clientConfig' => $clientConfig,
            'summary' => session('import_summary'),
        ]);
    }

    public function commit(Request $request): RedirectResponse
    {
        abort_if(Gate::denies('access_products') || Gate::denies('create_products'), 403);

        $validated = $request->validate([
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['string', 'max:255'],
            'overrides' => ['nullable', 'array'],
            'overrides.*.retail_price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'overrides.*.wholesale_price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'overrides.*.case_qty' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);

        $redirect = redirect()->route('admin.products.import-review.index', $this->filterQuery($request));

        if (!$this->catalog->exists()) {
            return $redirect->with('error', 'Staging file was not found at ' . $this->catalog->path() . '.');
        }

        try {
            $summary = $this->catalog->importSelected(
                $validated['selected'],
                $validated['overrides'] ?? []
            );
        } catch (\RuntimeException $e) {
            return $redirect->with('error', $e->getMessage());
        }

        $message = 'Imported ' . $summary['imported'] . ' ' . ($summary['imported'] === 1 ? 'product' : 'products') . '.';
        if ($summary['skipped_existing'] > 0) {
            $message .= ' Skipped ' . $summary['skipped_existing'] . ' already in DB.';
        }
        if ($summary['skipped_ignored'] > 0) {
            $message .= ' Skipped ' . $summary['skipped_ignored'] . ' ignored.';
        }
        if ($summary['skipped_missing'] > 0) {
            $message .= ' Skipped ' . $summary['skipped_missing'] . ' missing.';
        }

        $redirect = $redirect->with('import_summary', $summary)
            ->with('import_reset_selection', true);

        return $summary['imported'] > 0
            ? $redirect->with('success', $message)
            : $redirect->with('warning', $message);
    }

    public function ignore(Request $request): RedirectResponse
    {
        abort_if(Gate::denies('access_products'), 403);

        $validated = $request->validate([
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['string', 'max:255'],
        ]);

        $redirect = redirect()->route('admin.products.import-review.index', $this->filterQuery($request));

        if (!$this->catalog->exists()) {
            return $redirect->with('error', 'Staging file was not found at ' . $this->catalog->path() . '.');
        }

        $count = $this->catalog->ignoreSkus($validated['selected']);
        if ($count === 0) {
            return $redirect->with('warning', 'No matching staging items were ignored.');
        }

        return $redirect
            ->with('success', 'Ignored ' . $count . ' ' . ($count === 1 ? 'item' : 'items') . ' from future reviews.')
            ->with('import_reset_selection', true);
    }

    private function filterQuery(Request $request): array
    {
        $query = [];
        foreach (['category', 'brand', 'search', 'status'] as $key) {
            $value = trim((string) $request->query($key, ''));
            if ($value !== '') {
                $query[$key] = $value;
            }
        }

        return $query;
    }
}
