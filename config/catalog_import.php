<?php

return [
    'staging_path' => env('CATALOG_IMPORT_STAGING_PATH', storage_path('app/imports/suysing_staging.json')),
    'max_list_items' => (int) env('CATALOG_IMPORT_MAX_LIST_ITEMS', 25),
];
