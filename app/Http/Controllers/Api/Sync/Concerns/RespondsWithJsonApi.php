<?php

namespace App\Http\Controllers\Api\Sync\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiRequest;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Illuminate\Support\Facades\Config;

trait RespondsWithJsonApi
{
    protected function jsonApiResponse(array $data, array $meta = [], int $status = 200): JsonResponse
    {
        $payload = [
            'jsonapi' => ['version' => '1.0'],
            'data' => $data,
        ];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()
            ->json($this->normalizeUtf8Value($payload), $status)
            ->header('Content-Type', 'application/vnd.api+json');
    }

    protected function jsonApiError(string $title, string $detail, int $status = 422): JsonResponse
    {
        return response()
            ->json([
                'jsonapi' => ['version' => '1.0'],
                'errors' => [[
                    'status' => (string) $status,
                    'title' => $title,
                    'detail' => $detail,
                ]],
                'meta' => ['server_time' => now()->toIso8601String()],
            ], $status)
            ->header('Content-Type', 'application/vnd.api+json');
    }

    private function normalizeUtf8Value(mixed $value): mixed
    {
        if (is_array($value)) {
            $normalized = [];
            foreach ($value as $key => $item) {
                $normalizedKey = is_string($key) ? $this->normalizeUtf8String($key) : $key;
                $normalized[$normalizedKey] = $this->normalizeUtf8Value($item);
            }

            return $normalized;
        }

        if (is_object($value)) {
            $normalized = new \stdClass();
            foreach (get_object_vars($value) as $key => $item) {
                $normalizedKey = is_string($key) ? $this->normalizeUtf8String($key) : $key;
                $normalized->{$normalizedKey} = $this->normalizeUtf8Value($item);
            }

            return $normalized;
        }

        return is_string($value) ? $this->normalizeUtf8String($value) : $value;
    }

    private function normalizeUtf8String(string $value): string
    {
        if (mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        // Legacy rows may contain Windows-1252 bytes such as 0xA9 for ©.
        $converted = @mb_convert_encoding($value, 'UTF-8', 'Windows-1252');

        return is_string($converted) && mb_check_encoding($converted, 'UTF-8')
            ? $converted
            : mb_convert_encoding($value, 'UTF-8', 'UTF-8');
    }

    protected function resourceData(JsonApiResource $resource, Request $request): array
    {
        return $resource->resolveResourceData(JsonApiRequest::createFrom($request));
    }

    protected function syncLimit(Request $request): int
    {
        $default = (int) Config::integer('pos.sync.page_size', 100);
        if ($default < 1) {
            $default = 100;
        }

        $max = (int) Config::integer('pos.sync.max_page_size', 500);
        if ($max < 1) {
            $max = 500;
        }

        $limit = $request->query('limit', $default);
        if (!is_numeric($limit) || (int) $limit < 1) {
            $limit = $default;
        }

        return min((int) $limit, $max);
    }

    protected function encodeCursor(string $updatedAtDb, int $id): string
    {
        return base64_encode(json_encode([
            'updated_at' => $updatedAtDb,
            'id' => $id,
        ]));
    }

    protected function decodeCursor(mixed $cursor): ?array
    {
        if (!is_string($cursor) || $cursor === '') {
            return null;
        }

        $decoded = base64_decode($cursor, true);
        if ($decoded === false) {
            return null;
        }

        $data = json_decode($decoded, true);
        if (!is_array($data) || empty($data['updated_at']) || empty($data['id'])) {
            return null;
        }

        return [
            'updated_at' => (string) $data['updated_at'],
            'id' => (int) $data['id'],
        ];
    }
}
