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

// Without credentials both entry points return to the sign-in page, not a bare 404.
config(['services.google.client_secret' => null]);
$bare = Request::create('/api/v1/customer/oauth/google/redirect', 'GET');
$bare->setLaravelSession(new Store('google-unconfigured', new ArraySessionHandler(10)));
$app->instance('request', $bare);
$expected = 'https://shop.example.test/tai-khoan/dang-nhap?oauth=error';
if ($controller->start($bare)->getTargetUrl() !== $expected) {
    throw new RuntimeException('An unconfigured redirect must return to the sign-in page.');
}
$unconfigured = Request::create('/api/v1/customer/oauth/google/callback', 'GET', ['state' => 'unused', 'code' => 'unused']);
$unconfigured->setLaravelSession(new Store('google-unconfigured-callback', new ArraySessionHandler(10)));
$app->instance('request', $unconfigured);
if ($controller->callback($unconfigured, $app->make(GoogleCustomerAccount::class))->getTargetUrl() !== $expected) {
    throw new RuntimeException('An unconfigured callback must return to the sign-in page.');
}
echo "PASS: missing Google configuration returns to the sign-in page with an error.\n";
