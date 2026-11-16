<?php
// Local-only check: admin routes outside the Filament panel end sessions after a password change,
// redirect guests to the panel login, and public /api/v1/health hides component details.
// Writes run in one DB transaction that is rolled back; the Redis session keys it creates are deleted.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! app()->environment('local')) {
    throw new RuntimeException('Local only.');
}

use App\Models\User;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function adminRouteCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}

$kernel = app(\Illuminate\Contracts\Http\Kernel::class);
$send = function (string $uri, array $cookies = [], array $headers = []) use ($kernel) {
    app('auth')->forgetGuards();
    $request = Request::create($uri, 'GET', [], $cookies, [], array_combine(
        array_map(fn ($name) => 'HTTP_'.strtoupper(str_replace('-', '_', $name)), array_keys($headers)),
        array_values($headers),
    ) ?: []);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
};
$sessionCookie = fn (string $id) => [config('session.cookie') => encrypt(
    CookieValuePrefix::create(config('session.cookie'), app('encrypter')->getKey()).$id, false)];

$sessionId = Str::random(40);
DB::beginTransaction();
try {
    $admin = (new User)->forceFill([
        'name' => 'Admin route check', 'email' => 'admin-route-'.bin2hex(random_bytes(5)).'@example.test',
        'password' => bin2hex(random_bytes(16)), 'role' => 'admin', 'is_active' => true,
    ]);
    $admin->app_authentication_secret = (new \PragmaRX\Google2FA\Google2FA)->generateSecretKey();
    $admin->save();

    $store = app('session')->driver();
    $store->setId($sessionId);
    $store->start();
    $store->put(app('auth')->guard('web')->getName(), $admin->id);
    $store->save();

    $missingExport = '/admin/report-downloads/'.Str::uuid();
    $invalidMedia = '/admin/media?path=not-allowed';
    foreach ([$missingExport, $invalidMedia] as $uri) {
        $response = $send($uri, $sessionCookie($sessionId));
        adminRouteCheck($response->getStatusCode() === 404, "Signed-in admin should reach $uri (got {$response->getStatusCode()}).");
    }

    $admin->forceFill(['password' => bin2hex(random_bytes(16))])->save();
    foreach ([$missingExport, $invalidMedia] as $uri) {
        $response = $send($uri, $sessionCookie($sessionId));
        adminRouteCheck($response->isRedirect() && str_ends_with((string) $response->headers->get('Location'), '/admin/login'),
            "Session from before the password change still reaches $uri (got {$response->getStatusCode()}).");
    }

    $response = $send($invalidMedia);
    adminRouteCheck($response->isRedirect() && str_ends_with((string) $response->headers->get('Location'), '/admin/login'),
        "Guest is not redirected to the admin login from /admin/media (got {$response->getStatusCode()}).");

    $public = json_decode($send('/api/v1/health')->getContent(), true);
    adminRouteCheck(is_array($public) && array_keys($public) === ['status'], 'Public health exposes component details.');
    $key = (string) config('app.storefront_internal_key');
    if (strlen($key) >= 32) {
        $internal = json_decode($send('/api/v1/health', [], ['X-Mya-Storefront-Key' => $key])->getContent(), true);
        adminRouteCheck(isset($internal['database'], $internal['redis'], $internal['internal_key_config']), 'Internal health lacks details.');
    }
} finally {
    DB::rollBack();
    app('session')->driver()->getHandler()->destroy($sessionId);
}
echo "PASS: admin web routes end sessions after a password change, redirect guests to /admin/login; public health returns status only; DB changes rolled back.\n";
