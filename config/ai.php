<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Business Insights (AI Summary & Recommendations)
    |--------------------------------------------------------------------------
    |
    | The feature is off by default. The Settings > AI toggle saves an explicit
    | on/off value in the database; when it is unset, this env value is used.
    | When disabled, missing a provider key, or when the provider fails, the
    | deterministic PHP rule-based generator produces the insights with zero errors.
    |
    */

    'insights' => [
        'enabled' => filter_var(env('AI_INSIGHTS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'provider' => env('AI_INSIGHTS_PROVIDER'),
        'model' => env('AI_INSIGHTS_MODEL'),
        'fallback_key' => env('GEMINI_API_KEY_FALLBACK'),
        'cache_minutes' => (int) env('AI_INSIGHTS_CACHE_MINUTES', 30),
        'timeout' => (int) env('AI_INSIGHTS_TIMEOUT', 20),
    ],

];
