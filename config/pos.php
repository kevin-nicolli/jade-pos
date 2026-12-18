<?php

return [
    'payments' => [
        'allow_partial' => filter_var(env('POS_ALLOW_PARTIAL_PAYMENT', false), FILTER_VALIDATE_BOOL),
        'credit_methods' => ['Store Credit'],
    ],
];
