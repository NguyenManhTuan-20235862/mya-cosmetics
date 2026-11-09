<?php
// Infrastructure smoke check; run with docker compose exec php php tools/smoke.php.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach (['pdo_pgsql', 'redis', 'zip', 'intl', 'gd', 'pcntl', 'posix'] as $extension) {
    if (!extension_loaded($extension)) { throw new RuntimeException("Missing extension: {$extension}"); }
}
\Illuminate\Support\Facades\DB::select('SELECT 1');
\Illuminate\Support\Facades\Redis::ping();
$admin = \App\Models\User::where('role', 'admin')->where('is_active', true)->firstOrFail();
if (!\Illuminate\Support\Facades\Hash::isHashed($admin->password)) { throw new RuntimeException('Admin password is not hashed'); }
$panel = \Filament\Facades\Filament::getPanel('admin');
$ordinary = (new \App\Models\User())->forceFill(['role' => 'customer', 'is_active' => true]);
$inactive = clone $admin;
$inactive->is_active = false;
if ($inactive->canAccessPanel($panel) || \Illuminate\Support\Facades\Gate::forUser($inactive)->allows('viewHorizon')) { throw new RuntimeException('Inactive admin was allowed'); }
if (!$admin->canAccessPanel($panel) || $ordinary->canAccessPanel($panel)) { throw new RuntimeException('Panel authorization failed'); }
$enrolled = clone $admin;
$enrolled->app_authentication_secret = (new \PragmaRX\Google2FA\Google2FA())->generateSecretKey();
$unenrolled = clone $admin;
$unenrolled->app_authentication_secret = null;
if (\Illuminate\Support\Facades\Gate::forUser($unenrolled)->allows('viewHorizon')) { throw new RuntimeException('Horizon accepted an unenrolled admin'); }
if (!\Illuminate\Support\Facades\Gate::forUser($enrolled)->allows('viewHorizon') || \Illuminate\Support\Facades\Gate::forUser($ordinary)->allows('viewHorizon')) { throw new RuntimeException('Horizon gate failed'); }
// Also verify the callback does not bypass authorization in APP_ENV=local.
foreach ([null, $ordinary, $unenrolled, $enrolled] as $user) {
    $request = \Illuminate\Http\Request::create('/horizon');
    $request->setUserResolver(fn () => $user);
    \Illuminate\Support\Facades\Auth::setUser($user ?? $ordinary);
    if ((bool) \Laravel\Horizon\Horizon::check($request) !== ($user === $enrolled)) { throw new RuntimeException('Horizon callback failed'); }
}
$storage = \Illuminate\Support\Facades\Storage::disk('s3');
$path = '.infrastructure/smoke-'.bin2hex(random_bytes(8)).'.txt';
try {
    $storage->put($path, 'ok');
    if ($storage->get($path) !== 'ok') { throw new RuntimeException('S3 read/write failed'); }
} finally { $storage->delete($path); }
echo "PASS: extensions, database, Redis, seeded admin, Filament/Horizon permissions, S3 read/write\n";
