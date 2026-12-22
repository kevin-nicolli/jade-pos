<?php

namespace App\Http\Controllers\Api\Sync;

use App\Http\Controllers\Api\Sync\Concerns\RespondsWithJsonApi;
use App\Http\Resources\SettingResource;
use App\Services\Pos\SyncCacheService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Routing\Controller;
use Modules\Setting\Entities\Setting;

#[Middleware('auth:api')]
class SyncSettingsController extends Controller
{
    use RespondsWithJsonApi;

    public function __invoke(Request $request, SyncCacheService $cache): JsonResponse
    {
        $cache->warm();
        $cache->touch();

        $serverTime = now();
        $updatedSince = $request->query('updated_since');
        $query = Setting::with('currency');

        try {
            if (is_string($updatedSince) && $updatedSince !== '') {
                $query->where('updated_at', '>=', Carbon::parse($updatedSince)->format('Y-m-d H:i:s'));
            }
        } catch (\Throwable) {
            return $this->jsonApiError('Invalid updated_since', 'The updated_since value must be a valid date or datetime.');
        }

        $settings = $query->orderBy('id')->get();
        $data = $settings->map(fn (Setting $setting) => $this->resourceData(new SettingResource($setting), $request))->all();

        return $this->jsonApiResponse($data, [
            'server_time' => $serverTime->toIso8601String(),
            'next_cursor' => null,
            'updated_since' => $updatedSince,
            'count' => count($data),
        ]);
    }
}
