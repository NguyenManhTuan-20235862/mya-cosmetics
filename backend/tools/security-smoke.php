<?php
require __DIR__.'/../vendor/autoload.php';$app=require __DIR__.'/../bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('local'))throw new RuntimeException('Local only.');
require __DIR__.'/provision-db-role.php';
$connection=config('database.connections.pgsql');
$pdo=new PDO('pgsql:host='.$connection['host'].';dbname='.$connection['database'],$connection['username'],$connection['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$role='security_test_'.bin2hex(random_bytes(5));$pdo->beginTransaction();
try {
    provisionApplicationRole($pdo,$connection['database'],$connection['username'],$role,bin2hex(random_bytes(24)));
    $pdo->exec('SET LOCAL ROLE "'.$role.'"');
    $pdo->query('SELECT id FROM users LIMIT 1')->fetchAll();
    $pdo->exec("UPDATE users SET name=name WHERE false");
    foreach(['CREATE TABLE public.security_forbidden(id int)','CREATE TEMP TABLE security_forbidden(id int)','ALTER TABLE users ADD COLUMN security_forbidden int','CREATE ROLE security_forbidden'] as $sql) {
        $pdo->exec('SAVEPOINT denied');$denied=false;
        try{$pdo->exec($sql);}catch(PDOException $e){if($e->getCode()!=='42501')throw $e;$denied=true;}
        $pdo->exec('ROLLBACK TO SAVEPOINT denied');if(!$denied)throw new RuntimeException('Runtime role allowed privileged operation.');
    }
}finally{$pdo->rollBack();}
$pipeline=app(\App\Services\StorefrontImage::class);$image=imagecreatetruecolor(5,5);ob_start();imagepng($image);$png=ob_get_clean();imagedestroy($image);
$encoded=$pipeline->optimize($png.'<?php echo "UNTRUSTED_MARKER"; ?>');
if(str_contains($encoded['bytes'],'UNTRUSTED_MARKER'))throw new RuntimeException('Uploaded trailing payload preserved.');
$rejected=false;try{$pipeline->optimize('<svg onload="alert(1)"></svg>');}catch(\Illuminate\Validation\ValidationException){$rejected=true;}
if(!$rejected)throw new RuntimeException('SVG accepted.');
\Illuminate\Support\Facades\DB::beginTransaction();
try {
    $admin=\App\Models\User::where('role','admin')->where('is_active',true)->firstOrFail();
    $provider=\Filament\Auth\MultiFactor\App\AppAuthentication::make()->recoverable()->codeWindow(1);
    $secret=$provider->generateSecret();$admin->saveAppAuthenticationSecret($secret);
    $codes=$provider->generateRecoveryCodes();$provider->saveRecoveryCodes($admin,$codes);
    $fresh=$admin->fresh();$raw=\Illuminate\Support\Facades\DB::table('users')->where('id',$admin->id)->first();
    if($fresh->getAppAuthenticationSecret()!==$secret || $raw->app_authentication_secret===$secret || str_contains($raw->app_authentication_recovery_codes,$codes[0]))throw new RuntimeException('MFA data not protected at rest.');
    if(isset($fresh->toArray()['app_authentication_secret']) || isset($fresh->toArray()['app_authentication_recovery_codes']))throw new RuntimeException('MFA fields exposed.');
    if(!$provider->verifyRecoveryCode($codes[0],$fresh) || $provider->verifyRecoveryCode($codes[0],$fresh->fresh()))throw new RuntimeException('Recovery code replay protection failed.');
    $otp=$provider->getCurrentCode($fresh);
    if(!(new \PragmaRX\Google2FA\Google2FA())->verifyKey($secret,$otp))throw new RuntimeException('MFA OTP invalid.');
}finally{\Illuminate\Support\Facades\DB::rollBack();}
echo "PASS: runtime DB role permits DML, rejects DDL/role creation/temp tables; image payload stripped and SVG rejected; MFA encrypted/hidden, OTP valid, recovery code consumed once; DB changes rolled back.\n";
