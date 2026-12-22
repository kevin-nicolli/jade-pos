<?php

namespace App\Services\Cache;

use App\Services\Pos\SyncCacheService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CacheInvalidator
{
    private const ANALYTICS_INDEX_KEY = 'analytics:cache:index';

    private const ANALYTICS_VERSION_KEY = 'analytics:cache:version';

    private const POS_SYNC_KEYS = [
        SyncCacheService::PRODUCTS_KEY,
        SyncCacheService::UNITS_KEY,
        SyncCacheService::SETTINGS_KEY,
        SyncCacheService::CUSTOMERS_KEY,
    ];

    public function key(string $baseKey): string
    {
        return $baseKey . ':v=' . $this->version();
    }

    public function track(string $cacheKey): void
    {
        $keys = Cache::get(self::ANALYTICS_INDEX_KEY, []);
        if (!is_array($keys)) {
            $keys = [];
        }

        if (isset($keys[$cacheKey])) {
            return;
        }

        $keys[$cacheKey] = true;
        Cache::forever(self::ANALYTICS_INDEX_KEY, $keys);
    }

    public function invalidateAnalyticsAndAi(): void
    {
        $keys = Cache::get(self::ANALYTICS_INDEX_KEY, []);
        if (is_array($keys)) {
            foreach (array_keys($keys) as $key) {
                Cache::forget($key);
            }
        }

        Cache::forget(self::ANALYTICS_INDEX_KEY);
        Cache::forever(self::ANALYTICS_VERSION_KEY, (string) Str::uuid());
    }

    public function invalidatePosSync(): void
    {
        foreach (self::POS_SYNC_KEYS as $key) {
            Cache::forget($key);
        }
    }

    public function invalidateBusinessCaches(): void
    {
        $this->invalidateAnalyticsAndAi();
        $this->invalidatePosSync();
    }

    private function version(): string
    {
        $version = Cache::get(self::ANALYTICS_VERSION_KEY);
        if (is_string($version) && $version !== '') {
            return $version;
        }

        $version = (string) Str::uuid();
        Cache::forever(self::ANALYTICS_VERSION_KEY, $version);

        return $version;
    }
}
