<?php
// Real Laravel middleware, Redis session and CSRF; all DB fixtures rolled back.
require __DIR__.'/../vendor/autoload.php';$app=require __DIR__.'/../bootstrap/app.php';$kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);$kernel->bootstrap();
if(!app()->environment('local'))throw new RuntimeException('Local only.');
use Illuminate\Support\Facades\{Auth,DB};
use Illuminate\Http\Request;
$cookies=[];
$httpNetwork='127.'.random_int(1,250).'.'.random_int(1,250).'.';$httpCounter=1;
function httpCall(string $method,string $path,array $data=[],bool $csrf=true){global $cookies,$kernel;
    global $httpNetwork,$httpCounter;
    Auth::forgetGuards();app('session')->forgetDrivers();app()->forgetInstance('session.store');$server=['HTTP_ACCEPT'=>'application/json','HTTP_ORIGIN'=>'http://localhost:3000','CONTENT_TYPE'=>'application/json','REMOTE_ADDR'=>$httpNetwork.$httpCounter++];
    if($csrf && isset($cookies['MYA-XSRF-TOKEN']))$server['HTTP_X_XSRF_TOKEN']=$cookies['MYA-XSRF-TOKEN'];
    $r=Request::create('http://localhost:8080'.$path,$method,[],$cookies,[],$server,json_encode($data));
    $response=$kernel->handle($r);foreach($response->headers->getCookies() as $cookie)$cookies[$cookie->getName()]=$cookie->getValue();$kernel->terminate($r,$response);return $response;
}
// A forgotten cookie still arrives encrypted (with an empty value and a past expiry).
function guestCookieValue():string{global $cookies;if(empty($cookies['mya_guest']))return '';return \Illuminate\Cookie\CookieValuePrefix::remove(\Illuminate\Support\Facades\Crypt::decryptString($cookies['mya_guest']));}
function httpExpect($response,int $status){if($response->getStatusCode()!==$status)throw new RuntimeException('Expected '.$status.', got '.$response->getStatusCode().': '.$response->getContent());}
DB::beginTransaction();
$quoteId=null;
try{
    foreach (['contact_requests', 'contact_messages', 'posts'] as $table) {
        if (\Illuminate\Support\Facades\Schema::hasTable($table)) {
            throw new RuntimeException("Retired table still exists: {$table}");
        }
    }
    httpExpect(httpCall('POST','/api/v1/contact'),404);
    httpExpect(httpCall('GET','/api/v1/posts'),404);
    httpExpect(httpCall('GET','/api/v1/posts/previous-article'),404);
    httpExpect(httpCall('GET','/admin/contact-messages'),404);
    httpExpect(httpCall('GET','/admin/posts'),404);
    httpExpect(httpCall('GET','/sanctum/csrf-cookie'),204);
    httpExpect(httpCall('POST','/api/v1/customer/login',['email'=>'nobody@example.test','password'=>'unused'],false),419);
    $admin=\App\Models\User::where('role','admin')->where('is_active',true)->firstOrFail();$suffix=bin2hex(random_bytes(5));
    $product=\App\Models\Product::create(['name'=>'HTTP product','slug'=>'http-'.$suffix,'is_active'=>true]);$variant=$product->variants()->create(['sku'=>'HTTP-'.$suffix,'name'=>'Default','price'=>150000,'is_active'=>true]);
    app(\App\Services\InventoryService::class)->receive(['variant_id'=>$variant->id,'batch_code'=>'HTTP-'.$suffix,'expiry_date'=>now()->addYear()->toDateString()],5,$admin->id);
    $cartCount=\App\Models\Cart::count();
    foreach(['/api/v1/cart','/api/v1/cart?summary=1'] as $path){
        $empty=httpCall('GET',$path);httpExpect($empty,200);$emptyData=json_decode($empty->getContent(),true)['data'];
        if($emptyData['entries']!==[] || $emptyData['products']!==[] || \App\Models\Cart::count()!==$cartCount || isset($cookies['mya_guest']))throw new RuntimeException('Reading an empty guest cart created a cart/identity or returned products.');
    }
    httpExpect(httpCall('DELETE','/api/v1/cart/items/'.$variant->id),200);
    if(\App\Models\Cart::count()!==$cartCount || isset($cookies['mya_guest']))throw new RuntimeException('Deleting from an empty cart created a cart/identity.');
    $beforeGuestCookie=$cookies;
    httpExpect(httpCall('PUT','/api/v1/cart/items/'.$variant->id,['quantity'=>2]),200);
    $firstGuestCookie=isset($cookies['mya_guest']) ? \Illuminate\Support\Facades\Crypt::decryptString($cookies['mya_guest']) : null;
    $cookies=$beforeGuestCookie;
    httpExpect(httpCall('PUT','/api/v1/cart/items/'.$variant->id,['quantity'=>2]),200);
    if(!$firstGuestCookie || !isset($cookies['mya_guest']) || \Illuminate\Support\Facades\Crypt::decryptString($cookies['mya_guest'])!==$firstGuestCookie || \App\Models\Cart::count()!==$cartCount+1)throw new RuntimeException('First writes from the same CSRF session created different guest identities/carts.');
    $summary=httpCall('GET','/api/v1/cart?summary=1');httpExpect($summary,200);$summaryData=json_decode($summary->getContent(),true)['data'];
    if($summaryData['detailed'] || $summaryData['products']!==[] || $summaryData['entries'][0]['quantity']!==2)throw new RuntimeException('Cart summary incorrect.');
    $input=['receiver_name'=>'HTTP fixture','receiver_phone'=>'0900000001','province'=>'Test','ward'=>'Test','street'=>'Test','items'=>[['variant_id'=>$variant->id,'quantity'=>1]],'coupon_code'=>null];
    httpExpect(httpCall('POST','/api/v1/checkout/quote',$input+['shipping_method'=>'bogus']),422);
    $input += ['shipping_method'=>'province','shipping_method_label'=>'Ignored client label'];
    $quote=httpCall('POST','/api/v1/checkout/quote',$input);httpExpect($quote,200);$quoteId=json_decode($quote->getContent(),true)['data']['quote_id'];$key=(string)\Illuminate\Support\Str::uuid();
    $checkout=httpCall('POST','/api/v1/checkout',$input+['request_key'=>$key,'quote_id'=>$quoteId]);httpExpect($checkout,201);$orderId=json_decode($checkout->getContent(),true)['data']['id'];
    $stored=\App\Models\Order::findOrFail($orderId);
    if($stored->shipping_method!=='province' || $stored->shipping_method_label!=='Giao tỉnh' || $stored->shipping_fee_status!=='pending')throw new RuntimeException('Shipping method snapshot or quote fee was not preserved.');
    httpExpect(httpCall('POST','/api/v1/checkout',array_replace($input,['shipping_method'=>'express','request_key'=>$key,'quote_id'=>$quoteId])),409);
    httpExpect(httpCall('GET','/api/v1/orders/'.$orderId),200);httpExpect(httpCall('POST','/api/v1/checkout',$input+['request_key'=>$key,'quote_id'=>$quoteId]),201);
    httpExpect(httpCall('GET','/api/v1/checkout/requests/'.$key),200);$original=$cookies;$cookies=[];httpExpect(httpCall('GET','/api/v1/orders/'.$orderId),404);$cookies=$original;
    $email='http-'.bin2hex(random_bytes(5)).'@example.test';$password=bin2hex(random_bytes(20));
    httpExpect(httpCall('POST','/api/v1/customer/register',['name'=>'HTTP smoke','email'=>$email,'password'=>$password,'password_confirmation'=>$password,'role'=>'admin']),201);
    if(guestCookieValue()!=='')throw new RuntimeException('Guest cookie kept after registration merged the guest cart.');
    $me=httpCall('GET','/api/v1/customer/me');httpExpect($me,200);
    $profile=json_decode($me->getContent(),true)['data'];if($profile['orders_count']!==0 || $profile['addresses_count']!==0 || $profile['wishlist_count']!==0)throw new RuntimeException('Profile counts incorrect.');
    httpExpect(httpCall('PATCH','/api/v1/customer/me',['name'=>'Updated profile','phone'=>'090 123 4567']),422);
    $updated=httpCall('PATCH','/api/v1/customer/me',['name'=>'Updated profile','phone'=>'0901234567','email'=>'ignored@example.test']);httpExpect($updated,200);
    $updatedData=json_decode($updated->getContent(),true)['data'];if($updatedData['name']!=='Updated profile' || $updatedData['phone']!=='0901234567' || $updatedData['email']!==$email)throw new RuntimeException('Profile update fields incorrect.');
    $saved=httpCall('PUT','/api/v1/customer/wishlist/'.$product->id.'?summary=1');httpExpect($saved,200);$savedData=json_decode($saved->getContent(),true)['data'];
    if($savedData['products']!==[] || $savedData['ids']!==[$product->id])throw new RuntimeException('Wishlist summary incorrect.');
    $saved=httpCall('GET','/api/v1/customer/wishlist');httpExpect($saved,200);$savedData=json_decode($saved->getContent(),true);
    if($savedData['meta']['total']!==1 || count($savedData['data']['products'])!==1 || isset($savedData['data']['products'][0]['description']))throw new RuntimeException('Wishlist compact pagination incorrect.');
    $u=\App\Models\User::where('email',$email)->firstOrFail();if($u->role!=='customer')throw new RuntimeException('Role injection');
    httpExpect(httpCall('GET','/api/v1/orders/'.$orderId),404);
    $cart=httpCall('GET','/api/v1/cart');httpExpect($cart,200);if(json_decode($cart->getContent(),true)['data']['entries'][0]['quantity']!==1)throw new RuntimeException('HTTP guest merge failed');
    httpExpect(httpCall('GET','/api/v1/cart'),200);httpExpect(httpCall('GET','/api/v1/customer/addresses'),200);
    httpExpect(httpCall('POST','/api/v1/customer/logout'),204);if(guestCookieValue()!=='')throw new RuntimeException('Guest cookie kept after logout.');httpExpect(httpCall('GET','/api/v1/orders/'.$orderId),404);$guestMe=httpCall('GET','/api/v1/customer/me');httpExpect($guestMe,200);if(json_decode($guestMe->getContent(),true)['data']!==null)throw new RuntimeException('Guest profile exposed.');
    httpExpect(httpCall('GET','/sanctum/csrf-cookie'),204);httpExpect(httpCall('POST','/api/v1/customer/login',['email'=>$email,'password'=>$password]),200);
    httpExpect(httpCall('GET','/api/v1/customer/me'),200);
    $deviceOne=$cookies;$cookies=[];httpExpect(httpCall('GET','/sanctum/csrf-cookie'),204);
    httpExpect(httpCall('POST','/api/v1/customer/login',['email'=>$email,'password'=>$password]),200);
    $deviceTwo=$cookies;$newPassword=bin2hex(random_bytes(20));
    httpExpect(httpCall('PUT','/api/v1/customer/password',['current_password'=>$password,'password'=>$newPassword,'password_confirmation'=>$newPassword]),204);
    httpExpect(httpCall('GET','/api/v1/customer/me'),200);$deviceTwo=$cookies;
    $cookies=$deviceOne;httpExpect(httpCall('GET','/api/v1/customer/me'),401);
    $cookies=$deviceTwo;$token=\Illuminate\Support\Facades\Password::createToken($u->fresh());
    $resetPassword=bin2hex(random_bytes(20));
    httpExpect(httpCall('POST','/api/v1/customer/reset',['email'=>$email,'token'=>$token,'password'=>$resetPassword,'password_confirmation'=>$resetPassword]),200);
    httpExpect(httpCall('GET','/api/v1/customer/me'),401);
    $cookies=[];httpExpect(httpCall('GET','/sanctum/csrf-cookie'),204);
    httpExpect(httpCall('POST','/api/v1/customer/login',['email'=>$email,'password'=>$resetPassword]),200);
    $u->fresh()->forceFill(['is_active'=>false])->save();httpExpect(httpCall('GET','/api/v1/customer/me'),401);
    $u->fresh()->forceFill(['is_active'=>true])->save();
    $admin=\App\Models\User::where('role','admin')->firstOrFail();httpExpect(httpCall('GET','/sanctum/csrf-cookie'),204);
    httpExpect(httpCall('POST','/api/v1/customer/login',['email'=>$admin->email,'password'=>'not-admin-password']),422);
    echo "PASS: HTTP checkout/isolation/CSRF, role/session/login/logout, two-device password revocation, reset revokes current session, inactive account revoked, guest cookie cleared on merge/logout; DB rolled back\n";
}finally{DB::rollBack();Auth::forgetGuards();app('session')->driver()->invalidate();if($quoteId)\Illuminate\Support\Facades\Cache::forget('checkout:quote:'.$quoteId);}
// Public cache is skipped inside transactions, so check search caching after the rollback (read-only GETs, 30 s TTL).
$cacheKeys=fn()=>count(\Illuminate\Support\Facades\Cache::getStore()->connection()->keys('*public:catalog:*'));$beforeSearch=$cacheKeys();
httpExpect(httpCall('GET','/api/v1/products?q='.bin2hex(random_bytes(4))),200);httpExpect(httpCall('GET','/api/v1/products?per_page=7&page='.random_int(2,99999)),200);
if($cacheKeys()!==$beforeSearch+1)throw new RuntimeException('Free-text search was cached or the plain listing was not.');
echo "PASS: free-text product searches bypass the public cache; plain listings are cached\n";
