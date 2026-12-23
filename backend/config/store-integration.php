<?php

return [
    'enabled' => (bool) env('STORE_INTEGRATION_ENABLED', false),
    'base_url' => env('STORE_INTEGRATION_BASE_URL'),
    'token_url' => env('STORE_INTEGRATION_TOKEN_URL'),
    'client_id' => env('STORE_INTEGRATION_CLIENT_ID'),
    'client_secret' => env('STORE_INTEGRATION_CLIENT_SECRET'),
    'allow_local_http' => (bool) env('STORE_INTEGRATION_ALLOW_LOCAL_HTTP', false),
    'shipping_fees' => [
        'express' => env('STORE_INTEGRATION_SHIPPING_FEE_EXPRESS_VND'),
        'inner_city' => env('STORE_INTEGRATION_SHIPPING_FEE_INNER_CITY_VND'),
        'province' => env('STORE_INTEGRATION_SHIPPING_FEE_PROVINCE_VND'),
    ],
    'poll_seconds' => 20,
    'stale_seconds' => 60,
];
