<?php

namespace App\Support\Validation;

class ValidationOptions
{
    public const PAYMENT_METHODS = [
        'Cash',
        'GCash',
        'Maya',
        'GrabPay',
        'Store Credit',
        'Bank Transfer',
        'Cheque',
        'Credit Card',
        'Other',
    ];

    public const SALE_STATUSES = ['Pending', 'Shipped', 'Completed', 'On Hold', 'Resumed', 'Void'];

    public const PURCHASE_STATUSES = ['Pending', 'Ordered', 'Completed'];

    public const RETURN_STATUSES = ['Pending', 'Shipped', 'Completed'];

    public const QUOTATION_STATUSES = ['Pending', 'Sent'];

    public const PRODUCT_SYMBOLOGIES = ['C128', 'C39', 'UPCA', 'UPCE', 'EAN13', 'EAN8'];

    public const POS_REDIRECT_ROUTES = ['pos_index', 'sale_index', 'sale_details', 'sale_invoice', 'sale_invoice_full'];
}
