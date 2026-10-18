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
function reject(callable $f,int $status=422,string $label='Invalid request accepted'):void{try{$f();}catch(\Illuminate\Validation\ValidationException $e){check($status===422,'Wrong validation');return;}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){check($e->getStatusCode()===$status,'Wrong status '.$e->getStatusCode());return;}catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e){check($status===404,'Wrong not found');return;}throw new RuntimeException($label);}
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
    $ctl->review(req(['product_id'=>$p->id,'rating'=>5,'content'=>'Bought and received'],$u),$customerOrder->id);$review=M\Review::where('order_id',$customerOrder->id)->firstOrFail();check(!$review->is_approved,'Review self-approved');check($ctl->reviews(req(),$p->slug)['data']===[],'Pending review leaked');$review->forceFill(['is_approved'=>true])->save();check(count($ctl->reviews(req(),$p->slug)['data'])===1,'Approved review missing');reject(fn()=>$ctl->review(req(['product_id'=>$p->id,'rating'=>5],$u),$customerOrder->id));
    $contact=['request_key'=>(string)Str::uuid(),'name'=>'Test','email'=>'support@example.test','message'=>'Please help with this product.'];$ctl->contact(req($contact));$ctl->contact(req($contact));check(M\ContactMessage::where('email','support@example.test')->where('message',$contact['message'])->count()===1,'Duplicate contact');
    $post=M\Post::create(['title'=>'Published','slug'=>'post-'.$suffix,'content'=>'Body','is_published'=>true,'published_at'=>now()->subMinute()]);check($ctl->postDetail($post->slug)['data']['content']==='Body','Published post missing');$post->update(['published_at'=>now()->addDay()]);reject(fn()=>$ctl->postDetail($post->slug),404);
    app(StorefrontSession::class)->merge(req([],$u),$u);check($ctl->cart(req([],$u))['data']['entries'][0]['quantity']===1,'Guest merge quantity wrong');app(StorefrontSession::class)->merge(req([],$u),$u);check($ctl->cart(req([],$u))['data']['entries'][0]['quantity']===1,'Guest merge repeated');
    check($ctl->checkoutResult(req(),$key)['data']['id']===$order->id,'Lost response lookup failed');reject(fn()=>$ctl->checkoutResult(req([],null,str_repeat('b',64)),$key),404);
    // Existing carts/quotes and new orders must obey the same parent/child visibility.
    $parent=M\Category::create(['name'=>'Order parent probe','slug'=>'order-parent-'.$suffix,'is_active'=>true]);
    $child=M\Category::create(['name'=>'Order child probe','slug'=>'order-child-'.$suffix,'parent_id'=>$parent->id,'is_active'=>true]);
    $probe=M\Product::create(['name'=>'Order category probe','slug'=>'order-category-'.$suffix,'category_id'=>$child->id,'is_active'=>true]);
    $sku=$probe->variants()->create(['sku'=>'BRANCH-'.$suffix,'name'=>'Default','price'=>100000,'is_active'=>true]);
    $stock=app(InventoryService::class)->receive(['variant_id'=>$sku->id,'batch_code'=>'BRANCH-'.$suffix,'expiry_date'=>now()->addYear()->toDateString()],10,$admin->id);
    $branchInput=array_replace($input,['items'=>[['variant_id'=>$sku->id,'quantity'=>2]]]);
    foreach(['parent','child','root-category'] as $case){
        $probe->update(['category_id'=>$case==='root-category' ? $parent->id : $child->id]);
        $secret=bin2hex(random_bytes(32));
        $branchRequest=fn(array $data=[])=>req($data,null,$secret);
        $ctl->putCart($branchRequest(['quantity'=>2]),$sku->id);
        $branchQuote=$service->quote($branchRequest($branchInput));$quoteKeys[]=$branchQuote['quote_id'];
        $createInput=$branchInput+['quote_id'=>$branchQuote['quote_id'],'request_key'=>(string)Str::uuid()];
        $internalInput=$branchInput+['shipping_fee'=>0,'idempotency_key'=>(string)Str::uuid()];
        $draft=$os->create($admin,$internalInput);
        $node=$case==='child' ? $child : $parent;
        $node->update(['is_active'=>false]);
        check(!$catalog->available()->whereKey($probe->id)->exists(),'Hidden category leaked catalog: '.$case);
        reject(fn()=>$service->quote($branchRequest($branchInput)),422,'Hidden category accepted at checkout quote: '.$case);
        $orderCount=M\Order::count();
        reject(fn()=>$service->create($branchRequest($createInput)),422,'Stale quote created an order from hidden category: '.$case);
        reject(fn()=>$os->create($admin,array_replace($internalInput,['idempotency_key'=>(string)Str::uuid()])),422,'Internal order accepted hidden category: '.$case);
        check(M\Order::count()===$orderCount && $ctl->cart($branchRequest())['data']['entries'][0]['quantity']===2,'Rejected checkout changed orders/cart: '.$case);
        check(!DB::table('checkout_requests')->where('request_key',$createInput['request_key'])->exists(),'Rejected checkout saved replay result: '.$case);
        reject(fn()=>app(OrderStatusService::class)->transition($admin,$draft->id,'new','confirmed'),422,'Hidden category accepted at confirmation: '.$case);
        check($draft->refresh()->status==='new' && $draft->statusHistory()->count()===1 && $draft->inventoryMovements()->count()===0 && $draft->items()->whereNotNull('batch_id')->count()===0 && $stock->refresh()->quantity===10,'Rejected confirmation mutated stock/history/allocation: '.$case);
        // An adjustment may keep snapshots; it must not reprice old lines.
        $snapshot=$os->quote($admin,$internalInput,$draft);
        check($snapshot['total']===200000,'Hidden category changed an existing price snapshot.');
        $node->update(['is_active'=>true]);
        check($catalog->available()->whereKey($probe->id)->exists(),'Re-enabled category stayed hidden.');
        $created=$service->create($branchRequest($createInput));
        check($created->status==='new' && $stock->refresh()->quantity===10,'Re-enabled checkout failed or reserved stock.');
        app(OrderStatusService::class)->transition($admin,$draft->id,'new','confirmed');
        check($stock->refresh()->quantity===8,'Re-enabled confirmation did not allocate stock.');
        app(OrderStatusService::class)->transition($admin,$draft->id,'confirmed','cancelled',['reason'=>'Synthetic branch cleanup']);
        check($stock->refresh()->quantity===10,'Cancelled fixture did not restore stock.');
        $node->update(['is_active'=>false]);
        check($service->create($branchRequest($createInput))->id===$created->id,'Hidden category blocked recovery of an already saved order.');
        $node->update(['is_active'=>true]);
    }
    // Put the hidden SKU last so a valid line is allocated before rejection.
    $hiddenProduct=strcmp($v->id,$sku->id)>0 ? $p : $probe;
    $visibleProduct=$hiddenProduct->id===$p->id ? $probe : $p;
    $hiddenProduct->update(['category_id'=>$child->id]);$visibleProduct->update(['category_id'=>null]);
    $mixedInput=$branchInput+['shipping_fee'=>0,'idempotency_key'=>(string)Str::uuid()];
    $mixedInput['items']=[['variant_id'=>$v->id,'quantity'=>1],['variant_id'=>$sku->id,'quantity'=>1]];
    $mixed=$os->create($admin,$mixedInput);$oldStock=$batch->refresh()->quantity;
    $parent->update(['is_active'=>false]);
    reject(fn()=>app(OrderStatusService::class)->transition($admin,$mixed->id,'new','confirmed'),422,'Mixed order accepted a hidden branch.');
    check($mixed->refresh()->status==='new' && $mixed->statusHistory()->count()===1 && $mixed->inventoryMovements()->count()===0 && $mixed->items()->whereNotNull('batch_id')->count()===0 && $batch->refresh()->quantity===$oldStock && $stock->refresh()->quantity===10,'Mixed-order rejection did not roll back earlier allocations.');
    $parent->update(['is_active'=>true]);$p->update(['category_id'=>null]);$probe->update(['category_id'=>$child->id]);
    $brand=M\Brand::create(['name'=>'Order brand probe','slug'=>'order-brand-'.$suffix,'is_active'=>false]);
    $probe->update(['brand_id'=>$brand->id]);
    reject(fn()=>$service->quote(req($branchInput)),422,'Inactive brand accepted after shared visibility change.');
    $probe->update(['brand_id'=>null]);$sku->update(['is_active'=>false]);
    reject(fn()=>$service->quote(req($branchInput)),422,'Inactive SKU accepted after shared visibility change.');
    $sku->update(['is_active'=>true]);$probe->update(['is_active'=>false]);
    reject(fn()=>$service->quote(req($branchInput)),422,'Inactive product accepted after shared visibility change.');
    echo "PASS: parent/child/root visibility blocks quote, stale checkout, internal create and confirmation; unchanged cart/stock/history; reactivation, snapshots and durable replay preserved\n";
    echo "PASS: catalog, guest/customer cart+checkout, durable replay+ownership, pending shipping/FEFO, address/wishlist, reviews, contact idempotency, published posts; fixtures rolled back\n";
}finally{DB::rollBack();Auth::logout();foreach($quoteKeys as $id)Cache::forget('checkout:quote:'.$id);}
