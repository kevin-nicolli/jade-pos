<?php

return [
    'payments' => [
        'allow_partial' => filter_var(env('POS_ALLOW_PARTIAL_PAYMENT', false), FILTER_VALIDATE_BOOL),
        'credit_methods' => ['Store Credit'],
        'methods' => ['Cash', 'GCash', 'Maya', 'GrabPay', 'Store Credit'],
    ],

    'scanner' => [
        'cooldown_ms' => max(0, (int) env('POS_SCANNER_COOLDOWN_MS', 1500)),
    ],

    'tax' => [
        'product_default_rate' => (float) env('POS_PRODUCT_TAX_RATE', 0),
        'order_default_rate' => (float) env('POS_ORDER_TAX_RATE', 0),
    ],

    'discounts' => [
        'default_type' => (string) env('POS_DISCOUNT_DEFAULT_TYPE', 'fixed'),
        'percentage' => [
            'min' => 0,
            'max' => 100,
        ],
    ],

    'currency' => [
        'code' => (string) env('POS_CURRENCY_CODE', 'PHP'),
        'symbol' => (string) env('POS_CURRENCY_SYMBOL', '₱'),
        'decimal_places' => 2.0,
    ],

    'sync' => [
        'page_size' => (int) env('POS_SYNC_PAGE_SIZE', 100),
        'max_page_size' => (int) env('POS_SYNC_MAX_PAGE_SIZE', 500),
    ],
];
