<?php

namespace App\Http\Controllers\Api\Sync;

use App\Http\Controllers\Api\Sync\Concerns\RespondsWithJsonApi;
use App\Http\Resources\ProductResource;
use App\Services\Pos\SyncCacheService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Routing\Controller;
use Modules\Product\Entities\Product;

#[Middleware('auth:api')]
class SyncProductsController extends Controller
{
    use RespondsWithJsonApi;

    public function __invoke(Request $request, SyncCacheService $cache): JsonResponse
    {
        $cache->warm();
        $cache->touch();

        $serverTime = now();
        $limit = $this->syncLimit($request);
        $updatedSince = $request->query('updated_since');
        $cursor = $this->decodeCursor($request->query('cursor'));

        $query = Product::withTrashed()->with('productUnits.unit');

        try {
            if (is_string($updatedSince) && $updatedSince !== '') {
                $query->where('updated_at', '>=', Carbon::parse($updatedSince)->format('Y-m-d H:i:s'));
            }
        } catch (\Throwable) {
            return $this->jsonApiError('Invalid updated_since', 'The updated_since value must be a valid date or datetime.');
        }

        if ($cursor !== null) {
            $query->where(function ($inner) use ($cursor) {
                $inner->where('updated_at', '>', $cursor['updated_at'])
                    ->orWhere(function ($tie) use ($cursor) {
                        $tie->where('updated_at', '=', $cursor['updated_at'])
                            ->where('id', '>', $cursor['id']);
                    });
            });
        }

        $items = $query
            ->orderBy('updated_at')
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();

        $hasMore = $items->count() > $limit;
        $page = $items->take($limit)->values();
        $nextCursor = null;

        if ($hasMore && $page->isNotEmpty()) {
            $last = $page->last();
            $nextCursor = $this->encodeCursor($last->updated_at->format('Y-m-d H:i:s'), $last->id);
        }

        $data = $page->map(fn (Product $product) => $this->resourceData(new ProductResource($product), $request))->all();

        return $this->jsonApiResponse($data, [
            'server_time' => $serverTime->toIso8601String(),
            'next_cursor' => $nextCursor,
            'updated_since' => $updatedSince,
            'count' => count($data),
        ]);
    }
}
