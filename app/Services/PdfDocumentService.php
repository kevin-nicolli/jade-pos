<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;
use Illuminate\Http\Response;

class PdfDocumentService
{
    private const THERMAL_WIDTH_PT = 226.77; // 80mm
    private const THERMAL_MIN_HEIGHT_PT = 226.77; // 80mm
    private const THERMAL_PROBE_HEIGHT_PT = 6000.0;
    private const THERMAL_BOTTOM_PADDING_PT = 20.0;

    /**
     * Render a Blade view as an inline PDF response using DomPDF.
     *
     * Supported paper names: a4, a7, thermal (80mm wide, fitted height), or any
     * paper name accepted by DomPDF. Pass orientation=landscape in $options to
     * rotate. Margin options are numeric millimetres or CSS lengths.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $options
     */
    public function stream(
        string $view,
        array $data,
        string $filename,
        string $paper = 'a4',
        array $options = []
    ): Response {
        $html = view($view, $data)->render();
        $html = $this->inlineLocalImages($html);
        $html = $this->injectPageMargins($html, $options);

        $fontDir = storage_path('fonts');
        if (! is_dir($fontDir)) {
            @mkdir($fontDir, 0775, true);
        }

        $orientation = $this->resolveOrientation($options);
        $paperSize = $this->resolvePaper($paper);

        if ($this->isThermalPaper($paper)) {
            $html = $this->ignoreBrowserPageSize($html);
            $paperSize = [0.0, 0.0, self::THERMAL_WIDTH_PT, $this->measureThermalHeight($html, $orientation, $fontDir)];
        }

        $pdf = $this->makePdf($html, $fontDir);
        $pdf->setPaper($paperSize, $orientation);

        $output = $pdf->output();
        $safeFilename = str_replace(['"', "\r", "\n"], '', $filename);

        return new Response($output, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $safeFilename . '"',
            'Content-Length' => (string) strlen($output),
        ]);
    }

    private function isThermalPaper(string $paper): bool
    {
        return in_array(strtolower(trim($paper)), ['thermal', 'receipt', 'pos'], true);
    }

    private function makePdf(string $html, string $fontDir): DomPdfWrapper
    {
        $pdf = Pdf::loadHTML($html);
        $pdf->setOption('isRemoteEnabled', false);
        $pdf->setOption('isJavascriptEnabled', false);
        $pdf->setOption('enable_php', false);
        $pdf->setOption('chroot', base_path());
        $pdf->setOption('font_dir', $fontDir);
        $pdf->setOption('font_cache', $fontDir);
        $pdf->setOption('default_media_type', 'screen');

        return $pdf;
    }

    /**
     * Keep the browser print fallback rule in the view, but let the service's
     * fitted paper size control the PDF page height.
     */
    private function ignoreBrowserPageSize(string $html): string
    {
        $style = '<style>@page { size: auto; }</style>';

        if (stripos($html, '</head>') !== false) {
            return preg_replace('/<\/head>/i', $style . '</head>', $html, 1) ?? ($style . $html);
        }

        return $style . $html;
    }

    /**
     * Measure the rendered receipt on a tall page, then use the content bottom
     * as the final page height so short receipts have no long blank tail.
     */
    private function measureThermalHeight(string $html, string $orientation, string $fontDir): float
    {
        $probe = $this->makePdf($html, $fontDir);
        $probe->setPaper([0.0, 0.0, self::THERMAL_WIDTH_PT, self::THERMAL_PROBE_HEIGHT_PT], $orientation);

        $maxBottom = 0.0;
        $probe->getDomPDF()->setCallbacks([[
            'event' => 'end_page_render',
            'f' => function ($frame) use (&$maxBottom): void {
                $stack = [$frame];

                while ($stack !== []) {
                    $current = array_pop($stack);
                    $box = $current->get_border_box();
                    $bottom = (float) $box['y'] + (float) $box['h'];

                    if ($bottom > $maxBottom) {
                        $maxBottom = $bottom;
                    }

                    foreach ($current->get_children() as $child) {
                        $stack[] = $child;
                    }
                }
            },
        ]]);

        $probe->render();

        $height = ceil($maxBottom + self::THERMAL_BOTTOM_PADDING_PT);

        return (float) max(self::THERMAL_MIN_HEIGHT_PT, $height);
    }

    /**
     * @return string|array<int, float>
     */
    private function resolvePaper(string $paper): string|array
    {
        $normalized = strtolower(trim($paper));

        return match ($normalized) {
            'thermal', 'receipt', 'pos' => [0.0, 0.0, self::THERMAL_WIDTH_PT, self::THERMAL_MIN_HEIGHT_PT],
            '' => 'a4',
            default => $normalized,
        };
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function resolveOrientation(array $options): string
    {
        return strtolower(trim((string) ($options['orientation'] ?? 'portrait'))) === 'landscape'
            ? 'landscape'
            : 'portrait';
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function injectPageMargins(string $html, array $options): string
    {
        $keys = ['margin-top', 'margin-right', 'margin-bottom', 'margin-left'];
        $present = array_filter($keys, fn (string $key) => array_key_exists($key, $options));

        if ($present === []) {
            return $html;
        }

        $fallback = $this->cssLength($options['margin-top'] ?? 0);
        $values = [
            'margin-top' => $this->cssLength($options['margin-top'] ?? $fallback),
            'margin-right' => $this->cssLength($options['margin-right'] ?? $fallback),
            'margin-bottom' => $this->cssLength($options['margin-bottom'] ?? $fallback),
            'margin-left' => $this->cssLength($options['margin-left'] ?? $fallback),
        ];

        $style = '<style>@page { margin: '
            . $values['margin-top'] . ' '
            . $values['margin-right'] . ' '
            . $values['margin-bottom'] . ' '
            . $values['margin-left'] . '; }</style>';

        if (stripos($html, '</head>') !== false) {
            return preg_replace('/<\/head>/i', $style . '</head>', $html, 1) ?? ($style . $html);
        }

        return $style . $html;
    }

    private function cssLength(mixed $value): string
    {
        if (is_int($value) || is_float($value)) {
            return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') . 'mm';
        }

        $length = trim((string) $value);
        if ($length === '') {
            return '0mm';
        }

        if (preg_match('/^-?\d+(?:\.\d+)?(?:mm|cm|in|pt|px|%)$/i', $length)) {
            return $length;
        }

        if (is_numeric($length)) {
            return rtrim(rtrim($length, '0'), '.') . 'mm';
        }

        return $length;
    }

    private function inlineLocalImages(string $html): string
    {
        return preg_replace_callback('/\bsrc=(["\'])([^"\']+)\1/i', function (array $matches): string {
            $src = html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');

            if (str_starts_with($src, 'data:') || preg_match('#^[a-z][a-z0-9+.-]*://#i', $src)) {
                return $matches[0];
            }

            if (! is_file($src)) {
                return $matches[0];
            }

            $bytes = @file_get_contents($src);

            if ($bytes === false) {
                return $matches[0];
            }

            $mime = @mime_content_type($src) ?: 'application/octet-stream';

            return 'src="data:' . $mime . ';base64,' . base64_encode($bytes) . '"';
        }, $html) ?? $html;
    }
}
