<?php
// Customer email verification over real HTTP middleware; all DB fixtures rolled back.
require __DIR__.'/../vendor/autoload.php';$app=require __DIR__.'/../bootstrap/app.php';$kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);$kernel->bootstrap();
if(!app()->environment('local'))throw new RuntimeException('Local only.');
use App\Models\User;
use App\Notifications\VerifyCustomerEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Artisan,Auth,DB,Notification};
$cookies=[];$httpNetwork='127.'.random_int(1,250).'.'.random_int(1,250).'.';$httpCounter=1;
function httpCall(string $method,string $path,array $data=[]){global $cookies,$kernel,$httpNetwork,$httpCounter;
    Auth::forgetGuards();app('session')->forgetDrivers();app()->forgetInstance('session.store');
    $server=['HTTP_ACCEPT'=>'application/json','HTTP_ORIGIN'=>'http://localhost:3000','CONTENT_TYPE'=>'application/json','REMOTE_ADDR'=>$httpNetwork.$httpCounter++];
    if(isset($cookies['MYA-XSRF-TOKEN']))$server['HTTP_X_XSRF_TOKEN']=$cookies['MYA-XSRF-TOKEN'];
    $r=Request::create('http://localhost:8080'.$path,$method,[],$cookies,[],$server,json_encode($data));
    $response=$kernel->handle($r);foreach($response->headers->getCookies() as $cookie)$cookies[$cookie->getName()]=$cookie->getValue();$kernel->terminate($r,$response);return $response;
}
function expectStatus($response,int $status,string $label){if($response->getStatusCode()!==$status)throw new RuntimeException("$label: expected $status, got ".$response->getStatusCode().': '.$response->getContent());}
function check(bool $ok,string $message){if(!$ok)throw new RuntimeException($message);}
function linkParams(User $u,?int $expires=null):array{parse_str((string)parse_url(VerifyCustomerEmail::url($u,$expires),PHP_URL_QUERY),$q);return $q;}
Notification::fake();
DB::beginTransaction();
try{
    expectStatus(httpCall('GET','/sanctum/csrf-cookie'),204,'csrf');
    $email='verify-'.bin2hex(random_bytes(5)).'@example.test';$password=bin2hex(random_bytes(20));
    expectStatus(httpCall('POST','/api/v1/customer/register',['name'=>'Verify smoke','email'=>$email,'password'=>$password,'password_confirmation'=>$password]),201,'register');
    $u=User::where('email',$email)->firstOrFail();
    check(Notification::sent($u,VerifyCustomerEmail::class)->count()===1,"Expected 1 verification email(s).");
    $me=json_decode(httpCall('GET','/api/v1/customer/me')->getContent(),true)['data'];check($me['email_verified']===false,'New customer must start unverified.');
    $mail=(new VerifyCustomerEmail)->toMail($u);check(str_starts_with($mail->actionUrl,rtrim(config('app.frontend_url'),'/').'/tai-khoan/xac-minh-email?'),'Verification link must open the storefront page.');

    $quoteInput=['receiver_name'=>'Verify','receiver_phone'=>'0900000002','province'=>'Test','ward'=>'Test','street'=>'Test','items'=>[['variant_id'=>(string)\Illuminate\Support\Str::uuid(),'quantity'=>1]],'coupon_code'=>'NO-SUCH-CODE'];
    config(['shop.coupons_require_verified_email'=>true]);
    $blocked=httpCall('POST','/api/v1/checkout/quote',$quoteInput);expectStatus($blocked,422,'unverified coupon');
    check(str_contains(json_encode(json_decode($blocked->getContent(),true),JSON_UNESCAPED_UNICODE),'xác minh email'),'Unverified customer must be told to verify before using a coupon.');

    expectStatus(httpCall('POST','/api/v1/customer/email/verification-notification'),200,'resend');
    check(Notification::sent($u,VerifyCustomerEmail::class)->count()===2,"Expected 2 verification email(s).");

    $customerCookies=$cookies;$cookies=[];expectStatus(httpCall('GET','/sanctum/csrf-cookie'),204,'fresh csrf');
    $valid=linkParams($u);
    foreach([
        'tampered signature'=>array_replace($valid,['signature'=>str_repeat('0',64)]),
        'expired link'=>linkParams($u,now()->subMinute()->getTimestamp()),
        'other email hash'=>(function()use($u){$q=linkParams($u);$q['hash']=sha1('someone@example.test');$q['signature']=VerifyCustomerEmail::signature($q['id'],$q['hash'],(int)$q['expires']);return $q;})(),
        'extended expiry'=>array_replace($valid,['expires'=>(int)$valid['expires']+86400]),
    ] as $label=>$params){
        expectStatus(httpCall('POST','/api/v1/customer/verify',$params),422,$label);
        check($u->fresh()->email_verified_at===null,"$label must not verify the account.");
    }
    $admin=User::where('role','admin')->firstOrFail();$adminVerified=$admin->email_verified_at;
    expectStatus(httpCall('POST','/api/v1/customer/verify',linkParams($admin)),422,'backoffice account');
    check($admin->fresh()->email_verified_at?->eq($adminVerified) ?? $adminVerified===null,'Backoffice accounts must not be verified through the storefront.');

    $verified=httpCall('POST','/api/v1/customer/verify',$valid);expectStatus($verified,200,'valid link without login');
    check($u->fresh()->email_verified_at!==null,'Valid link must verify the email.');
    expectStatus(httpCall('POST','/api/v1/customer/verify',$valid),200,'link reused after verification');

    $cookies=$customerCookies;
    $me=json_decode(httpCall('GET','/api/v1/customer/me')->getContent(),true)['data'];check($me['email_verified']===true,'Profile must show the verified email.');
    $allowed=httpCall('POST','/api/v1/checkout/quote',$quoteInput);
    check(!str_contains(json_encode(json_decode($allowed->getContent(),true),JSON_UNESCAPED_UNICODE),'xác minh email'),'Verified customer must pass the coupon verification gate: '.$allowed->getContent());
    $resend=json_decode(httpCall('POST','/api/v1/customer/email/verification-notification')->getContent(),true);
    check($resend['data']['email_verified']===true,'Resend after verification must report verified.');
    check(Notification::sent($u,VerifyCustomerEmail::class)->count()===2,"Expected 2 verification email(s).");

    $cookies=[];expectStatus(httpCall('GET','/sanctum/csrf-cookie'),204,'guest csrf');
    expectStatus(httpCall('POST','/api/v1/customer/email/verification-notification'),401,'guest resend');

    config(['mail.default'=>'array']);
    check(Artisan::call('shop:mail-test',['to'=>'smtp-check@example.test'])===0,'shop:mail-test failed.');
    echo "Email verification smoke passed\n";
}finally{DB::rollBack();}
