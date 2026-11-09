<?php

// Regression: CLI Blade rendering and real FPM rendering must share writable cache.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\{Auth, Crypt, DB, Http};

if (!app()->environment('local') || posix_geteuid() !== posix_getpwnam('www-data')['uid']) {
    fwrite(STDERR, "Run this local check as www-data.\n");
    exit(1);
}

$session = app('session')->driver();
$session->start();
DB::beginTransaction();
$failed = false;
try {
    $admin = User::where('role', 'admin')->where('is_active', true)->firstOrFail();
    Auth::guard('web')->login($admin);
    $session->save();
    $name = config('session.cookie');
    $value = CookieValuePrefix::create($name, app('encrypter')->getKey()).$session->getId();
    $http = Http::timeout(45)->withOptions(['allow_redirects' => false])
        ->withCookies([$name => Crypt::encryptString($value)], 'nginx');

    $enrolled = filled($admin->getAppAuthenticationSecret());
    $view = $enrolled ? resource_path('views/filament/reports/dashboard.blade.php')
        : app('view')->getFinder()->find('filament-panels::pages.simple');
    app('blade.compiler')->compile($view);

    $response = $http->get('http://nginx/admin');
    if (!$enrolled) {
        $setupPath = parse_url(Filament::getPanel('admin')->getSetUpRequiredMultiFactorAuthenticationUrl(), PHP_URL_PATH);
        if (!$response->redirect() || parse_url($response->header('Location'), PHP_URL_PATH) !== $setupPath) {
            throw new RuntimeException('Unenrolled admin was not sent to MFA setup.');
        }

        $privatePaths = [
            '/admin/media',
            '/admin/report-downloads/'.\Illuminate\Support\Str::uuid(),
            '/admin/reviews/0/image/0',
            '/admin/orders/0/print',
            '/admin/orders/0/image/0',
            '/horizon',
        ];
        foreach ($privatePaths as $path) {
            if ($http->get('http://nginx'.$path)->status() !== 403) {
                throw new RuntimeException("Unenrolled admin was not blocked on {$path}.");
            }
        }

        $response = $http->get('http://nginx'.$setupPath);
    }

    if ($response->status() !== 200 || !str_contains($response->body(), 'wire:')) {
        throw new RuntimeException('Admin destination did not render Livewire. HTTP '.$response->status());
    }

    echo "PASS: CLI Blade cache and admin MFA routing through nginx/FPM.\n";
} catch (\Throwable $error) {
    fwrite(STDERR, 'FAIL: '.$error->getMessage()."\n");
    $failed = true;
} finally {
    DB::rollBack();
    $session->getHandler()->destroy($session->getId());
    Auth::forgetGuards();
}
exit($failed ? 1 : 0);
