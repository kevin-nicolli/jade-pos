<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuditTrailService
{
    /**
     * Before snapshots captured on deleting, keyed by object id.
     *
     * @var array<int, array<string, mixed>>
     */
    private static array $beforeDelete = [];

    /**
     * Optional reason override for code paths without a request reason field.
     *
     * @var array<int, string|null>
     */
    private static array $reasonStack = [];

    public static function record(Model $model, string $action, ?array $before, ?array $after, ?string $reason = null): ?AuditLog
    {
        return AuditLog::create([
            'user_id' => self::actorId(),
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'action' => $action,
            'reason' => $reason ?? self::resolveReason($model, $action),
            'before_json' => $before,
            'after_json' => $after,
        ]);
    }

    public static function captureBeforeDelete(Model $model): void
    {
        self::$beforeDelete[spl_object_id($model)] = $model->getRawOriginal();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function pullBeforeDelete(Model $model): ?array
    {
        $key = spl_object_id($model);
        $before = self::$beforeDelete[$key] ?? null;
        unset(self::$beforeDelete[$key]);

        return $before;
    }

    /**
     * Run a callback with an explicit audit reason.
     *
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withReason(?string $reason, callable $callback): mixed
    {
        self::$reasonStack[] = $reason;

        try {
            return $callback();
        } finally {
            array_pop(self::$reasonStack);
        }
    }

    public static function actorId(): ?int
    {
        if (Auth::check()) {
            return (int) Auth::id();
        }

        foreach (array_keys((array) config('auth.guards', [])) as $guard) {
            if (Auth::guard($guard)->check()) {
                return (int) Auth::guard($guard)->id();
            }
        }

        return null;
    }

    public static function resolveReason(Model $model, string $action): string
    {
        $override = end(self::$reasonStack);
        if (is_string($override) && trim($override) !== '') {
            return trim($override);
        }

        if (app()->bound('request')) {
            $request = request();

            foreach (['reason', 'audit_reason', 'void_reason'] as $key) {
                $value = $request->input($key);
                if (is_string($value) && trim($value) !== '') {
                    return trim($value);
                }
            }
        }

        return Str::headline(class_basename($model)) . ' ' . $action;
    }

    public static function flushState(): void
    {
        self::$beforeDelete = [];
        self::$reasonStack = [];
    }
}
