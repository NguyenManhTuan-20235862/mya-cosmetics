<?php
// No database writes. Run in an isolated APP_ENV=production config with a synthetic
// HTTPS FRONTEND_URL and a CORS_ALLOWED_ORIGINS list that includes an adversarial origin.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

if (!app()->environment('production') || config('app.frontend_url') !== 'https://shop.example.test'
    || config('session.driver') !== 'array') {
    throw new RuntimeException('Use synthetic production configuration and array session storage.');
}

$allowed = 'https://shop.example.test';
if (config('cors.allowed_origins') !== [$allowed]) {
    throw new RuntimeException('Unexpected CORS allowlist.');
}

foreach ([$allowed, 'https://other.example.test', 'https://shop.example.test.evil.test', 'null'] as $origin) {
    $request = \Illuminate\Http\Request::create('https://api.example.test/sanctum/csrf-cookie', 'GET', [], [], [],
        ['HTTP_ORIGIN' => $origin, 'HTTPS' => 'on', 'HTTP_ACCEPT' => 'application/json']);
    $response = $kernel->handle($request);
    if ($origin === $allowed) {
        if ($response->getStatusCode() !== 204 || $response->headers->get('Access-Control-Allow-Origin') !== $allowed
            || $response->headers->get('Access-Control-Allow-Credentials') !== 'true') {
            throw new RuntimeException('Expected storefront CORS response.');
        }
        $session = null;
        foreach ($response->headers->getCookies() as $cookie) {
            if (str_ends_with($cookie->getName(), '_storefront')) {
                $session = $cookie;
            }
        }
        if (!$session || !$session->isHttpOnly() || !$session->isSecure() || $session->getSameSite() !== 'lax') {
            throw new RuntimeException('Storefront session cookie missing its security flags.');
        }
    } elseif (in_array($response->headers->get('Access-Control-Allow-Origin'), [$origin, '*'], true)) {
        throw new RuntimeException('Unexpected cross-origin access.');
    }
    $kernel->terminate($request, $response);
}
echo "PASS: actual Laravel cookie response (HttpOnly, Secure, SameSite=Lax); exact storefront origin, three other origins denied.\n";
