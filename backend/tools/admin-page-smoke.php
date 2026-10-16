<?php
// Regression: CLI Blade rendering and real FPM rendering must share writable cache.
require __DIR__.'/../vendor/autoload.php';$app=require __DIR__.'/../bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('local')){fwrite(STDERR,"Local only.\n");exit(1);}
if(function_exists('posix_geteuid') && posix_geteuid()!==posix_getpwnam('www-data')['uid']){fwrite(STDERR,"Run this check as www-data.\n");exit(1);}
use Illuminate\Support\Facades\{Auth,Crypt,DB,Http};
$session=app('session')->driver();$session->start();DB::beginTransaction();$failed=false;
try {
    $admin=\App\Models\User::where('role','admin')->where('is_active',true)->firstOrFail();
    Auth::guard('web')->login($admin);
    // Compile views through CLI first, reproducing the original ownership boundary.
    app('blade.compiler')->compile(resource_path('views/filament/reports/dashboard.blade.php'));
    $session->save();$name=config('session.cookie');
    $value=\Illuminate\Cookie\CookieValuePrefix::create($name,app('encrypter')->getKey()).$session->getId();
    $response=Http::timeout(45)->withOptions(['allow_redirects'=>false])->withCookies([$name=>Crypt::encryptString($value)],'nginx')->get('http://nginx/admin');
    if($response->status()!==200)throw new RuntimeException('Authenticated admin returned HTTP '.$response->status());
    if(!str_contains($response->body(),'wire:'))throw new RuntimeException('Admin page did not render Livewire.');
    echo "PASS: CLI Blade cache then authenticated HTTP /admin rendered 200 through nginx/FPM.\n";
}catch(\Throwable $error){fwrite(STDERR,'FAIL: '.$error->getMessage()."\n");$failed=true;}
finally{DB::rollBack();$session->getHandler()->destroy($session->getId());Auth::forgetGuards();}
exit($failed ? 1 : 0);
