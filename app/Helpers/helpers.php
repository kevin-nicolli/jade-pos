<?php

if (!function_exists('settings')) {
    function settings() {
        $data = cache()->get('settings');
        if (!is_array($data)) {
            $data = \Modules\Setting\Entities\Setting::with('currency')->firstOrFail()->toArray();
            cache()->put('settings', $data, now()->addMinutes(24 * 60));
        }

        $currency = $data['currency'] ?? null;
        unset($data['currency']);

        if (!is_array($currency)) {
            $fallbackCurrency = \Modules\Currency\Entities\Currency::query()->first();
            $currency = $fallbackCurrency?->toArray();
        }

        $setting = new \Modules\Setting\Entities\Setting();
        $setting->setRawAttributes($data, true);
        if (is_array($currency)) {
            $currencyModel = new \Modules\Currency\Entities\Currency();
            $currencyModel->setRawAttributes($currency, true);
            $setting->setRelation('currency', $currencyModel);
        } else {
            $setting->setRelation('currency', null);
        }

        return $setting;
    }
}

if (!function_exists('brand_logo_url')) {
    function brand_logo_url(?string $path = null): ?string {
        if ($path === null) {
            try {
                $path = settings()->site_logo;
            } catch (\Throwable) {
                $path = null;
            }
        }

        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return asset('storage/' . ltrim($path, '/'));
    }
}

if (!function_exists('brand_logo_file')) {
    function brand_logo_file(?string $path = null): ?string
    {
        $uploaded = null;
        $showOnReceipts = true;
        if ($path === null) {
            try {
                $setting = settings();
                $path = $setting->site_logo;
                $showOnReceipts = (bool) ($setting->receipt_show_logo ?? true);
            } catch (\Throwable) {
                $path = null;
            }
        }

        if (!$showOnReceipts) {
            return null;
        }

        $path = trim((string) $path);
        if ($path !== '' && !str_starts_with($path, 'http://') && !str_starts_with($path, 'https://')) {
            $candidate = storage_path('app/public/' . ltrim($path, '/'));
            if (is_file($candidate)) {
                $uploaded = $candidate;
            }
        }

        if ($uploaded !== null) {
            return $uploaded;
        }

        $default = public_path('images/logo.png');

        return is_file($default) ? $default : null;
    }
}

if (!function_exists('format_currency')) {
    function format_currency($value, $format = true) {
        if (!$format) {
            return $value;
        }

        $settings = settings();
        $position = $settings->default_currency_position;
        $symbol = $settings->currency->symbol;
        $decimal_separator = $settings->currency->decimal_separator;
        $thousand_separator = $settings->currency->thousand_separator;

        if ($position == 'prefix') {
            $formatted_value = $symbol . number_format((float) $value, 2, $decimal_separator, $thousand_separator);
        } else {
            $formatted_value = number_format((float) $value, 2, $decimal_separator, $thousand_separator) . $symbol;
        }

        return $formatted_value;
    }
}

if (!function_exists('make_reference_id')) {
    function make_reference_id($prefix, $number) {
        $padded_text = $prefix . '-' . str_pad($number, 5, 0, STR_PAD_LEFT);

        return $padded_text;
    }
}

if (!function_exists('array_merge_numeric_values')) {
    function array_merge_numeric_values() {
        $arrays = func_get_args();
        $merged = array();
        foreach ($arrays as $array) {
            foreach ($array as $key => $value) {
                if (!is_numeric($value)) {
                    continue;
                }
                if (!isset($merged[$key])) {
                    $merged[$key] = $value;
                } else {
                    $merged[$key] += $value;
                }
            }
        }

        return $merged;
    }
}
