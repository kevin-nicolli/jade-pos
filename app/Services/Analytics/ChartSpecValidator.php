<?php

namespace App\Services\Analytics;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Strict whitelist validation for AI-generated structured answers and chart specs.
 * Only validated labels/datasets are kept; images, URLs and unknown keys are dropped.
 */
class ChartSpecValidator
{
    public const CHART_TYPES = ['bar', 'line', 'doughnut'];

    public const VALUE_FORMATS = ['currency', 'number', 'percent'];

    /**
     * @return array{title: string, summary: string, recommendations: array<int, string>, chart_spec: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public function validateResponse(array $data): array
    {
        $validator = Validator::make($data, [
            'title' => ['required', 'string', 'max:160'],
            'summary' => ['required', 'string', 'max:2000'],
            'recommendations' => ['required', 'array', 'min:1', 'max:5'],
            'recommendations.*' => ['required', 'string', 'max:300'],
            'chart_spec' => ['required', 'array'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $validated = $validator->validated();
        $title = trim((string) $validated['title']);
        $summary = trim((string) $validated['summary']);
        $recommendations = array_values(array_map(
            fn ($item) => trim((string) $item),
            (array) $validated['recommendations']
        ));

        if ($title === '' || $summary === '' || in_array('', $recommendations, true)) {
            throw ValidationException::withMessages([
                'title' => 'Title, summary and recommendations must not be blank.',
            ]);
        }

        $spec = $this->validateSpec((array) ($validated['chart_spec'] ?? []));

        return [
            'title' => $title,
            'summary' => $summary,
            'recommendations' => $recommendations,
            'chart_spec' => $spec,
        ];
    }

    /**
     * @return array{type: string, labels: array<int, string>, datasets: array<int, array{label: string, data: array<int, float|int>}>, value_format: string}
     *
     * @throws ValidationException
     */
    public function validateSpec(mixed $spec): array
    {
        if (!is_array($spec)) {
            throw ValidationException::withMessages(['chart_spec' => 'The chart specification must be an object.']);
        }

        $validator = Validator::make($spec, [
            'type' => ['required', 'string', Rule::in(self::CHART_TYPES)],
            'labels' => ['required', 'array', 'min:1', 'max:40'],
            'labels.*' => ['required', 'string', 'max:80'],
            'datasets' => ['required', 'array', 'min:1', 'max:6'],
            'datasets.*' => ['required', 'array'],
            'datasets.*.label' => ['required', 'string', 'max:80'],
            'datasets.*.data' => ['required', 'array', 'min:1', 'max:40'],
            'datasets.*.data.*' => ['required', 'numeric'],
            'value_format' => ['required', 'string', Rule::in(self::VALUE_FORMATS)],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $validated = $validator->validated();
        $labels = array_values(array_map(fn ($label) => trim((string) $label), $validated['labels']));

        if ($labels === [] || in_array('', $labels, true)) {
            throw ValidationException::withMessages(['chart_spec.labels' => 'Chart labels must be non-empty strings.']);
        }

        $datasets = [];
        foreach ((array) $validated['datasets'] as $index => $dataset) {
            $data = [];
            foreach ((array) ($dataset['data'] ?? []) as $value) {
                if (!is_numeric($value) || !is_finite((float) $value)) {
                    throw ValidationException::withMessages([
                        "chart_spec.datasets.{$index}.data" => 'Chart data must contain finite numbers only.',
                    ]);
                }
                if (is_int($value)) {
                    $data[] = $value;
                } elseif (is_string($value) && preg_match('/^-?\d+$/', trim($value))) {
                    $data[] = (int) trim($value);
                } else {
                    $data[] = round((float) $value, 4);
                }
            }

            if (count($data) !== count($labels)) {
                throw ValidationException::withMessages([
                    "chart_spec.datasets.{$index}.data" => 'Each dataset must have one value per label.',
                ]);
            }

            $datasetLabel = trim((string) $dataset['label']);
            if ($datasetLabel === '') {
                throw ValidationException::withMessages([
                    "chart_spec.datasets.{$index}.label" => 'Dataset labels must be non-empty strings.',
                ]);
            }

            $datasets[] = [
                'label' => $datasetLabel,
                'data' => $data,
            ];
        }

        if ($datasets === []) {
            throw ValidationException::withMessages(['chart_spec.datasets' => 'At least one dataset is required.']);
        }

        return [
            'type' => (string) $validated['type'],
            'labels' => $labels,
            'datasets' => $datasets,
            'value_format' => (string) $validated['value_format'],
        ];
    }
}
