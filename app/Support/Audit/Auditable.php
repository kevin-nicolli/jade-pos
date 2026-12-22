<?php

namespace App\Support\Audit;

use App\Services\Audit\AuditTrailService;

trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function ($model) {
            AuditTrailService::record($model, 'created', null, $model->getAttributes());
        });

        static::updated(function ($model) {
            AuditTrailService::record($model, 'updated', $model->getRawOriginal(), $model->getAttributes());
        });

        static::deleting(function ($model) {
            AuditTrailService::captureBeforeDelete($model);
        });

        static::deleted(function ($model) {
            AuditTrailService::record(
                $model,
                'deleted',
                AuditTrailService::pullBeforeDelete($model),
                $model->getAttributes()
            );
        });
    }
}
