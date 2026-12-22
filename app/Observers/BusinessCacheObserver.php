<?php

namespace App\Observers;

use App\Services\Cache\CacheInvalidator;
use Illuminate\Database\Eloquent\Model;

class BusinessCacheObserver
{
    public function __construct(
        private readonly CacheInvalidator $invalidator,
    ) {
    }

    public function saved(Model $model): void
    {
        $this->invalidate();
    }

    public function deleted(Model $model): void
    {
        $this->invalidate();
    }

    public function restored(Model $model): void
    {
        $this->invalidate();
    }

    private function invalidate(): void
    {
        $this->invalidator->invalidateBusinessCaches();
    }
}
