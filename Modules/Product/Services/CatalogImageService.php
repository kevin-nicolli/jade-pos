<?php

namespace Modules\Product\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Product\Entities\Product;

class CatalogImageService
{
    private const MAX_BYTES = 15728640; // 15 MB
    private const MAX_DIMENSION = 1200;

    public function fetchAndStoreWebp(?string $source, string $baseName): ?string
    {
        $source = trim((string) $source);
        if ($source === '') {
            return null;
        }

        try {
            $bytes = $this->readBytes($source);
            if ($bytes === null) {
                return null;
            }

            $webp = $this->convertToWebp($bytes);
            if ($webp === null) {
                return null;
            }

            $name = Str::slug($baseName) ?: 'product';
            $name = substr($name, 0, 80);
            $relative = 'products/' . $name . '.webp';

            if (Storage::disk('public')->exists($relative)) {
                $relative = 'products/' . $name . '-' . substr(sha1($baseName . microtime(true)), 0, 6) . '.webp';
            }

            Storage::disk('public')->put($relative, $webp);

            return $relative;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    public function attachToProduct(Product $product, string $relativePath): void
    {
        try {
            if (!Storage::disk('public')->exists($relativePath)) {
                return;
            }

            $absolutePath = Storage::disk('public')->path($relativePath);

            $product->addMedia($absolutePath)
                ->usingFileName(basename($relativePath))
                ->preservingOriginal()
                ->toMediaCollection('images');
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function readBytes(string $source): ?string
    {
        if (preg_match('/^data:image\/[a-zA-Z0-9.+-]+;base64,(.+)$/s', $source, $matches) === 1) {
            $decoded = base64_decode($matches[1], true);

            return $decoded !== false ? $decoded : null;
        }

        if (preg_match('/^https?:\/\//i', $source) === 1) {
            $response = Http::timeout(20)
                ->withHeaders(['User-Agent' => 'JadePOS-Catalog-Import/1.0'])
                ->get($source);

            if (!$response->successful()) {
                return null;
            }

            $body = $response->body();

            return strlen($body) > 0 && strlen($body) <= self::MAX_BYTES ? $body : null;
        }

        $candidates = [];
        if (str_starts_with($source, '/storage/')) {
            $candidates[] = storage_path('app/public/' . ltrim(substr($source, 9), '/'));
        } elseif (str_starts_with($source, 'storage/')) {
            $candidates[] = storage_path('app/public/' . ltrim(substr($source, 8), '/'));
            $candidates[] = storage_path('app/' . $source);
        } else {
            $candidates[] = public_path(ltrim($source, '/'));
            $candidates[] = storage_path('app/' . ltrim($source, '/'));
        }

        foreach ($candidates as $candidate) {
            if (is_file($candidate) && filesize($candidate) <= self::MAX_BYTES) {
                $bytes = file_get_contents($candidate);

                if ($bytes !== false) {
                    return $bytes;
                }
            }
        }

        return null;
    }

    private function convertToWebp(string $bytes): ?string
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagewebp')) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }

        try {
            $width = imagesx($image);
            $height = imagesy($image);
            if ($width <= 0 || $height <= 0) {
                return null;
            }

            $scale = min(1, self::MAX_DIMENSION / max($width, $height));
            $targetWidth = max(1, (int) round($width * $scale));
            $targetHeight = max(1, (int) round($height * $scale));

            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
            if ($canvas === false) {
                return null;
            }

            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);
            imagecopyresampled($canvas, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

            ob_start();
            $ok = imagewebp($canvas, null, 82);
            $webp = ob_get_clean();
            imagedestroy($canvas);

            return $ok && is_string($webp) && $webp !== '' ? $webp : null;
        } finally {
            imagedestroy($image);
        }
    }
}
