<?php
// Local-only kernel regression check; no production route or persisted fixtures.
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);$kernel->bootstrap();
if(!app()->environment('local'))throw new RuntimeException('Local only.');
use Illuminate\Support\Facades\{Auth,DB,Route};
use Illuminate\Http\Request;
$admin=\App\Models\User::where('role','admin')->where('is_active',true)->firstOrFail();
Route::middleware('web')->get('/__session_regression',function(Request $r)use($admin){
    if(!$r->user()){Auth::guard('web')->login($admin);$r->session()->put('password_hash_web',$admin->getAuthPassword());$r->session()->regenerate();}
    return ['role'=>$r->user()->role];
});
$cookies=[];$counter=1;
function sessionCall(string $path,string $method='GET',array $data=[]){
    global $cookies,$counter,$kernel;
    Auth::forgetGuards();app('session')->forgetDrivers();app()->forgetInstance('session.store');
    $headers=['HTTP_ACCEPT'=>'application/json','HTTP_ORIGIN'=>'http://localhost:3000','CONTENT_TYPE'=>'application/json','REMOTE_ADDR'=>'127.97.1.'.$counter++];
    if(isset($cookies['MYA-XSRF-TOKEN']))$headers['HTTP_X_XSRF_TOKEN']=$cookies['MYA-XSRF-TOKEN'];
    $r=Request::create('http://localhost:8080'.$path,$method,[],$cookies,[],$headers,json_encode($data));
    $response=$kernel->handle($r);foreach($response->headers->getCookies() as $cookie)$cookies[$cookie->getName()]=$cookie->getValue();$kernel->terminate($r,$response);
    echo $method.' '.$path.' => '.$response->getStatusCode()."\n";
    return $response;
}
DB::beginTransaction();
try{
    sessionCall('/__session_regression');$adminCookie=config('session.cookie');$savedAdminCookie=$cookies[$adminCookie];$savedAdminCsrf=$cookies['XSRF-TOKEN'];
    foreach(['/api/v1/cart?summary=1','/api/v1/cart','/api/v1/customer/me'] as $path){
        $r=sessionCall($path);if($r->getStatusCode()!==200)throw new RuntimeException(json_decode($r->getContent(),true)['message'] ?? 'Session read failed.');
        if($path==='/api/v1/customer/me' && json_decode($r->getContent(),true)['data']!==null)throw new RuntimeException('Admin leaked into customer profile.');
    }
    if($cookies[$adminCookie]!==$savedAdminCookie)throw new RuntimeException('Storefront replaced admin cookie.');
    if($cookies['XSRF-TOKEN']!==$savedAdminCsrf)throw new RuntimeException('Storefront replaced admin CSRF cookie.');
    $r=sessionCall('/__session_regression');if(json_decode($r->getContent(),true)['role']!=='admin')throw new RuntimeException('Admin session lost.');
    $r=sessionCall('/api/v1/customer/addresses');if($r->getStatusCode()!==401)throw new RuntimeException('Guest gained customer access.');
    sessionCall('/sanctum/csrf-cookie');$password=bin2hex(random_bytes(20));$email='session-'.bin2hex(random_bytes(5)).'@example.test';
    $r=sessionCall('/api/v1/customer/register','POST',['name'=>'Session regression','email'=>$email,'password'=>$password,'password_confirmation'=>$password]);
    if($r->getStatusCode()!==201)throw new RuntimeException('Customer registration failed: '.$r->getContent());
    $r=sessionCall('/api/v1/customer/me');if(json_decode($r->getContent(),true)['data']['email']!==$email)throw new RuntimeException('Customer session missing.');
    $r=sessionCall('/__session_regression');if(json_decode($r->getContent(),true)['role']!=='admin')throw new RuntimeException('Customer login replaced admin.');
    $r=sessionCall('/api/v1/customer/logout','POST');if($r->getStatusCode()!==204)throw new RuntimeException('Logout failed.');
    $r=sessionCall('/__session_regression');if(json_decode($r->getContent(),true)['role']!=='admin')throw new RuntimeException('Customer logout affected admin.');
    echo "PASS: admin/customer cookies isolated; guest reads 200; protected guest API 401; registration/CSRF/logout preserve admin; DB rolled back.\n";
}finally{DB::rollBack();Auth::forgetGuards();app('session')->driver()->invalidate();}
