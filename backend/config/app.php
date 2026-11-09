<?php

$proxies = array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES')))));
foreach ($proxies as $entry) {
    [$address, $mask] = array_pad(explode('/', $entry, 2), 2, null);
    if (filter_var($address, FILTER_VALIDATE_IP) === false
        || ($mask !== null && (!ctype_digit($mask) || (int) $mask < 1 || (int) $mask > (str_contains($address, ':') ? 128 : 32)))) {
        $proxies = [];
        break;
    }
}

return [
    'name' => env('APP_NAME', 'Mya Cosmetics'),
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost'),
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),
    'storefront_internal_key' => env('STOREFRONT_INTERNAL_KEY'),
    'trusted_proxies' => $proxies,
    'timezone' => 'UTC',
    'locale' => env('APP_LOCALE', 'vi'),
    'fallback_locale' => 'vi',
    'key' => env('APP_KEY'),
    'cipher' => 'AES-256-CBC',
    'previous_keys' => array_filter(explode(',', env('APP_PREVIOUS_KEYS', ''))),
    'maintenance' => ['driver' => 'file'],
];
