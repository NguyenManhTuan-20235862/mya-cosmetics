<?php
if (!is_file(__DIR__.'/../database/seeders/Demo/DemoContext.php')) { fwrite(STDERR, "Legacy demo fixtures were removed. Use php artisan db:seed for admin and categories.\n"); exit(1); }
// Optional local operator tool. Prints a credential only when explicitly invoked.
require __DIR__.'/../vendor/autoload.php';$app=require __DIR__.'/../bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Database\Seeders\Demo\DemoContext;
use Illuminate\Support\Facades\{Crypt,Storage,DB};
DemoContext::guard();$number=(int)($argv[1]??1);if(!in_array($number,[1,2],true))throw new RuntimeException('Choose guest 1 or 2.');
$path='demo/'.DemoContext::VERSION.'-guest-'.$number.'.json';if(!Storage::disk('local')->exists($path))throw new RuntimeException('Run the demo seeder first.');
$secret=Crypt::decryptString(json_decode(Storage::disk('local')->get($path),true,512,JSON_THROW_ON_ERROR)['encrypted_token']);
$encrypter=app('encrypter');$prefix=\Illuminate\Cookie\CookieValuePrefix::create('mya_guest',$encrypter->getKey());
$cookie=$encrypter->encrypt($prefix.$secret,\Illuminate\Cookie\Middleware\EncryptCookies::serialized('mya_guest'));
echo "Local demo credential: do not commit or share. Set this mya_guest cookie on localhost in browser DevTools (Path /, HttpOnly, SameSite Lax):\n";
echo rawurlencode($cookie).PHP_EOL;
foreach(DB::table('guest_order_access')->where('secret_hash',hash('sha256',$secret))->where('expires_at','>',now())->pluck('order_id') as $id)echo 'http://localhost:3000/dat-hang-thanh-cong?order='.$id.PHP_EOL;
