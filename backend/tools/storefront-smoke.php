<?php
require __DIR__.'/../vendor/autoload.php';$app=require __DIR__.'/../bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('local'))throw new RuntimeException('Local only; fixtures are rolled back.');
use App\Models as M;
use App\Services\{PublicCatalog,PublicCheckout,StorefrontSession,OrderService,OrderStatusService,InventoryService};
use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\{DB,Auth,Cache};
use Illuminate\Http\Request;
use Illuminate\Support\Str;
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function reject(callable $f,int $status=422):void{try{$f();}catch(\Illuminate\Validation\ValidationException $e){check($status===422,'Wrong validation');return;}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){check($e->getStatusCode()===$status,'Wrong status '.$e->getStatusCode());return;}catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e){check($status===404,'Wrong not found');return;}throw new RuntimeException('Invalid request accepted');}
function req(array $data=[],?M\User $u=null,string $secret=''):Request{$r=Request::create('/api/v1','POST',$data,['mya_guest'=>$secret ?: str_repeat('a',64)]);app()->instance('request',$r);$r->setUserResolver(fn()=>$u);return $r;}
$suffix=bin2hex(random_bytes(6));$quoteKeys=[];DB::beginTransaction();
try{
    $admin=M\User::where('role','admin')->where('is_active',true)->firstOrFail();$u=(new M\User())->forceFill(['name'=>'Smoke customer','email'=>"storefront-$suffix@example.test",'password'=>bin2hex(random_bytes(20)),'role'=>'customer','is_active'=>true]);$u->save();
    $p=M\Product::create(['name'=>'Son Đỏ '.$suffix,'slug'=>'live-'.$suffix,'is_active'=>true]);
    $v=$p->variants()->create(['sku'=>'LIVE-'.$suffix,'name'=>'Đỏ','price'=>100000,'compare_price'=>120000,'is_active'=>true]);
    $batch=app(InventoryService::class)->receive(['variant_id'=>$v->id,'batch_code'=>'L-'.$suffix,'expiry_date'=>now()->addYear()->toDateString()],10,$admin->id);
    $catalog=app(PublicCatalog::class);$found=$catalog->products(['q'=>'Son Do '.$suffix,'min'=>90000,'max'=>110000,'sale'=>'1','stock'=>'in']);check(count($found['data'])===1,'Accent/same-SKU search failed');
    check($found['data'][0]['brand']===null && $found['data'][0]['variants'][0]['sellable_stock']===10,'Nullable DTO/stock wrong');check(!str_contains(json_encode($found),'cost_price') && !str_contains(json_encode($found),'batch_code'),'Private catalog leaked');
    check(count($catalog->products(['q'=>$suffix,'min'=>130000])['data'])===0,'Price filter failed');
    $ctl=app(StorefrontController::class);$guest=req();$ctl->putCart(req(['quantity'=>3]),$v->id);check(count($ctl->cart($guest)['data']['entries'])===1,'Guest cart failed');
    $input=['receiver_name'=>'Test','receiver_phone'=>'0900000001','province'=>'Test','ward'=>'Test','street'=>'Test','items'=>[['variant_id'=>$v->id,'quantity'=>2]],'coupon_code'=>null];
    reject(fn()=>app(PublicCheckout::class)->input(req(array_replace($input,['items'=>[['variant_id'=>$v->id,'quantity'=>1],['variant_id'=>strtoupper($v->id),'quantity'=>1]]]))));
    $service=app(PublicCheckout::class);$quote=$service->quote(req($input));$quoteKeys[]=$quote['quote_id'];$key=(string)Str::uuid();$r=req($input+['request_key'=>$key,'quote_id'=>$quote['quote_id']]);$order=$service->create($r);
    check($order->shipping_fee_status==='pending' && $order->status==='new' && $batch->refresh()->quantity===10,'New order reserves stock/status wrong');
    check($order->statusHistory()->first()->changed_by===null,'Guest actor impersonation');check($ctl->cart(req())['data']['entries'][0]['quantity']===1,'Checkout removed more than reviewed');
    Cache::forget('checkout:quote:'.$quote['quote_id']);check($service->create($r)->id===$order->id && $order->statusHistory()->count()===1,'Replay requires quote or duplicates');
    reject(fn()=>$service->create(req(array_replace($input,['items'=>[['variant_id'=>$v->id,'quantity'=>1]],'request_key'=>$key,'quote_id'=>$quote['quote_id']]))),409);
    check($service->owned(req(),$order->id)->id===$order->id,'Guest own order missing');echo 'Guest isolation check: '; reject(fn()=>$service->owned(req([],null,str_repeat('b',64)),$order->id),404);echo 'PASS'.PHP_EOL;echo 'Customer isolation check: ';reject(fn()=>$service->owned(req([],$u),$order->id),404);echo 'PASS'.PHP_EOL;
    reject(fn()=>app(OrderStatusService::class)->transition($admin,$order->id,'new','confirmed'));check($batch->refresh()->quantity===10,'Pending shipping mutated stock');
    $os=app(OrderService::class);$adjust=['items'=>[['variant_id'=>$v->id,'quantity'=>2]],'shipping_fee'=>25000,'discount_amount'=>0,'reason'=>'Finalize shipping','expected_revision'=>$os->revision($order)];$adjust['preview_total']=$os->previewAdjustment($admin,$order->id,$adjust)['total'];$os->adjust($admin,$order->id,$adjust);
    app(OrderStatusService::class)->transition($admin,$order->id,'new','confirmed');check($batch->refresh()->quantity===8,'FEFO confirmation failed');
    $public=$service->dto($order->refresh());check(!str_contains(json_encode($public),'internal_note') && !str_contains(json_encode($public),'changed_by') && $public['shipping_fee']===25000,'Order DTO leak/fee wrong');
    $a=$ctl->saveAddress(req(['label'=>'Home','receiver_name'=>'Test','receiver_phone'=>'0900000001','province'=>'Test','ward'=>'Test','street'=>'Test','isDefault'=>true],$u))['data'];check($ctl->addresses(req([],$u))['data'][0]['id']===$a['id'],'Address missing');reject(fn()=>$ctl->deleteAddress(req([],$admin),$a['id']),403);
    $ctl->putWishlist(req([],$u),$p->id);check($ctl->wishlist(req([],$u))['data']['ids']===[$p->id],'Wishlist missing');
    $ctl->putCart(req(['quantity'=>1],$u),$v->id);$customerQuote=$service->quote(req($input,$u));$quoteKeys[]=$customerQuote['quote_id'];
    reject(fn()=>$service->create(req($input+['quote_id'=>$customerQuote['quote_id'],'request_key'=>(string)Str::uuid()],$u)),409);
    $ctl->putCart(req(['quantity'=>2],$u),$v->id);$customerOrder=$service->create(req($input+['quote_id'=>$customerQuote['quote_id'],'request_key'=>(string)Str::uuid()],$u));
    check($customerOrder->user_id===$u->id,'Customer order ownership missing');reject(fn()=>$ctl->review(req(['product_id'=>$p->id,'rating'=>5,'content'=>'Test'],$u),$customerOrder->id));
    $adjust['expected_revision']=$os->revision($customerOrder);$adjust['preview_total']=$os->previewAdjustment($admin,$customerOrder->id,$adjust)['total'];$os->adjust($admin,$customerOrder->id,$adjust);
    foreach(['confirmed','packing','shipping','delivered'] as $next)app(OrderStatusService::class)->transition($admin,$customerOrder->id,$customerOrder->refresh()->status,$next);
    $ctl->review(req(['product_id'=>$p->id,'rating'=>5,'content'=>'Bought and received'],$u),$customerOrder->id);$review=M\Review::where('order_id',$customerOrder->id)->firstOrFail();check(!$review->is_approved,'Review self-approved');
    $moderator=app(\App\Services\ReviewService::class);
    $moderator->moderate($admin,$review->id,['is_approved'=>false,'admin_reply'=>'Not public while pending']);
    check($ctl->reviews(req(),$p->slug)['data']===[],'Pending review or reply leaked');
    $moderator->moderate($admin,$review->id,['is_approved'=>true,'admin_reply'=>null]);
    $published=$ctl->reviews(req(),$p->slug);
    check(count($published['data'])===1 && array_key_exists('admin_reply',$published['data'][0]) && $published['data'][0]['admin_reply']===null,'Approved review missing nullable reply');
    $reply="Cảm ơn bạn!\n<script>alert('synthetic')</script>";
    $moderator->moderate($admin,$review->id,['is_approved'=>true,'admin_reply'=>$reply]);
    $published=$ctl->reviews(req(),$p->slug);
    check($published['data'][0]['admin_reply']===$reply && $published['data'][0]['content']==='Bought and received','Shop reply missing or customer content changed');
    $publicKeys=array_keys($published['data'][0]);sort($publicKeys);
    check($publicKeys===['admin_reply','author','content','created_at','id','rating'],'Review DTO exposes private fields');
    $later=$ctl->reviews(req(['page'=>2]),$p->slug);
    check($later['data']===[] && $later['meta']['page']===2 && $later['meta']['total']===1 && $later['meta']['per_page']===10,'Review pagination changed');
    $moderator->moderate($admin,$review->id,['is_approved'=>true,'admin_reply'=>'Updated reply']);
    check($ctl->reviews(req(),$p->slug)['data'][0]['admin_reply']==='Updated reply','Edited reply stayed stale');
    $moderator->moderate($admin,$review->id,['is_approved'=>false,'admin_reply'=>'Hidden reply']);
    check($ctl->reviews(req(),$p->slug)['data']===[],'Hidden review or reply leaked');
    echo "PASS: approved review reply nullable/update/hide, unchanged customer content, public field allowlist and pagination\n";
    reject(fn()=>$ctl->review(req(['product_id'=>$p->id,'rating'=>5],$u),$customerOrder->id));
    $contact=['request_key'=>(string)Str::uuid(),'name'=>'Test','email'=>'support@example.test','message'=>'Please help with this product.'];$ctl->contact(req($contact));$ctl->contact(req($contact));check(M\ContactMessage::where('email','support@example.test')->where('message',$contact['message'])->count()===1,'Duplicate contact');
    $post=M\Post::create(['title'=>'Published','slug'=>'post-'.$suffix,'content'=>'Body','is_published'=>true,'published_at'=>now()->subMinute()]);check($ctl->postDetail($post->slug)['data']['content']==='Body','Published post missing');$post->update(['published_at'=>now()->addDay()]);reject(fn()=>$ctl->postDetail($post->slug),404);
    app(StorefrontSession::class)->merge(req([],$u),$u);check($ctl->cart(req([],$u))['data']['entries'][0]['quantity']===1,'Guest merge quantity wrong');app(StorefrontSession::class)->merge(req([],$u),$u);check($ctl->cart(req([],$u))['data']['entries'][0]['quantity']===1,'Guest merge repeated');
    check($ctl->checkoutResult(req(),$key)['data']['id']===$order->id,'Lost response lookup failed');reject(fn()=>$ctl->checkoutResult(req([],null,str_repeat('b',64)),$key),404);
    echo "PASS: catalog, guest/customer cart+checkout, durable replay+ownership, pending shipping/FEFO, address/wishlist, reviews, contact idempotency, published posts; fixtures rolled back\n";
}finally{DB::rollBack();Auth::logout();foreach($quoteKeys as $id)Cache::forget('checkout:quote:'.$id);}
