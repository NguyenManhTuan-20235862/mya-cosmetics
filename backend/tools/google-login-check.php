<?php

use App\Http\Controllers\GoogleLoginController;
use App\Services\GoogleCustomerAccount;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, 'FAIL: '.$error::class.' at '.basename($error->getFile()).':'.$error->getLine()."\n");
    exit(1);
});

// Exercise real Socialite session validation with fake configuration and an in-memory session.
config([
    'app.frontend_url' => 'https://shop.example.test',
    'services.google.client_id' => 'local-test-client',
    'services.google.client_secret' => 'local-test-secret',
    'services.google.redirect' => 'https://api.example.test/api/v1/customer/oauth/google/callback',
]);
$session = new Store('google-test', new ArraySessionHandler(10));
$controller = $app->make(GoogleLoginController::class);
$start = Request::create('/api/v1/customer/oauth/google/redirect', 'GET', ['return' => '//other.example.test']);
$start->setLaravelSession($session);
$app->instance('request', $start);
$location = $controller->start($start)->getTargetUrl();
parse_str(parse_url($location, PHP_URL_QUERY), $query);
if (parse_url($location, PHP_URL_HOST) !== 'accounts.google.com' || empty($query['state'])
    || ($query['code_challenge_method'] ?? null) !== 'S256') {
    throw new RuntimeException('Google redirect must include state and PKCE.');
}
$callback = Request::create('/api/v1/customer/oauth/google/callback', 'GET', ['state' => 'wrong', 'code' => 'unused']);
$callback->setLaravelSession($session);
// The driver receives the same session, but the callback query is different.
\Laravel\Socialite\Facades\Socialite::forgetDrivers();
$app->instance('request', $callback);
$result = $controller->callback($callback, $app->make(GoogleCustomerAccount::class));
if ($result->getTargetUrl() !== 'https://shop.example.test/tai-khoan/dang-nhap?oauth=error&return=%2Ftai-khoan'
    || $session->has('google_login')) {
    throw new RuntimeException('Invalid state must fail and consume the attempt without an external redirect.');
}
echo "PASS: Google redirect, PKCE, invalid state and safe return URL.\n";

// Simulate Google's token and JWKS endpoints. All keys and session data are ephemeral.
$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$rsa = openssl_pkey_get_details($key)['rsa'];
$base64url = fn ($bytes) => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
$jwk = ['keys' => [['kid' => 'fixture', 'kty' => 'RSA', 'alg' => 'RS256',
    'n' => $base64url($rsa['n']), 'e' => $base64url($rsa['e'])]]];
$now = time();
$attempt = ['subject' => 'fixture', 'nonce' => bin2hex(random_bytes(16))];
$claims = ['iss' => 'https://accounts.google.com', 'aud' => 'local-test-client', 'sub' => 'fixture',
    'nonce' => $attempt['nonce'], 'exp' => $now + 180, 'iat' => $now, 'auth_time' => $now];
foreach ([[], ['aud' => 'different-client'], ['iss' => 'other-issuer'], ['exp' => $now - 1]] as $override) {
    $driver = \Laravel\Socialite\Facades\Socialite::buildProvider(\App\Services\GoogleSetupProvider::class, config('services.google'))->enablePKCE();
    $location = $driver->redirect()->getTargetUrl();
    parse_str(parse_url($location, PHP_URL_QUERY), $params);
    $req = Request::create('/callback', 'GET', ['state' => $params['state'], 'code' => 'fixture']);
    $req->setLaravelSession($session);
    $driver->setRequest($req);
    $jwt = \Firebase\JWT\JWT::encode($override + $claims, $key, 'RS256', 'fixture');
    $mock = new \GuzzleHttp\Handler\MockHandler([
        new \GuzzleHttp\Psr7\Response(200, [], json_encode(['id_token' => $jwt])),
        new \GuzzleHttp\Psr7\Response(200, [], json_encode($jwk)),
    ]);
    $driver->setHttpClient(new \GuzzleHttp\Client(['handler' => $mock]));
    try {
        $valid = \App\Services\GoogleSetupProvider::confirms($driver->verifiedSetupClaims(), $attempt, $now);
    } catch (\Exception) {
        $valid = false;
    }
    if ($valid !== ($override === [])) {
        throw new RuntimeException('Google signed token verification failed.');
    }
}
echo "PASS: signed OIDC token, issuer, audience and expiry.\n";
