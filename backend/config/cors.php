<?php

// A credentialed CORS response is only for an explicitly configured origin.
$normalizeOrigin = static function (string $value): ?string {
    $value = rtrim(trim($value), '/');
    $parts = parse_url($value);
    if ($parts === false || !filter_var($value, FILTER_VALIDATE_URL)
        || !in_array($parts['scheme'] ?? null, ['https', 'http'], true)
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
        || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])
        || str_contains($value, '*')) {
        return null;
    }
    return $value;
};
$frontend = $normalizeOrigin((string)env('FRONTEND_URL', 'http://localhost:3000'));
$origins = array_values(array_unique(array_filter(array_map(
    $normalizeOrigin,
    explode(',', (string)env('CORS_ALLOWED_ORIGINS', $frontend ?? ''))
))));
if (env('APP_ENV') === 'production') {
    // Fail closed for a wildcard, a second domain, a typo or an HTTP storefront in production.
    $origins = $frontend && str_starts_with($frontend, 'https://')
        ? array_values(array_intersect($origins, [$frontend])) : [];
}

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => $origins,
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['X-Request-ID'],
    'max_age' => 0,
    'supports_credentials' => true,
];