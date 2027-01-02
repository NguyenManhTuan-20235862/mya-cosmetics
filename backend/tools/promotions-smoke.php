<?php
require __DIR__.'/../vendor/autoload.php'; $app=require __DIR__.'/../bootstrap/app.php'; $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('local')) { throw new RuntimeException('Local only.'); }
use App\Models as M;
use App\Services\{CouponService, OrderService, OrderStatusService, InventoryService, ReviewService};
use Illuminate\Support\Facades\{DB, Auth};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
function promotionCheck(bool $ok,string $why):void { if(!$ok){throw new RuntimeException($why);} }
function promotionReject(callable $f):void {try{$f();}catch(ValidationException){return;}throw new RuntimeException('Invalid promotion accepted.');}
function promotionDeny(callable $f):void {try{$f();}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){promotionCheck($e->getStatusCode()===403,'Wrong denied status');return;}throw new RuntimeException('Permission bypass.');}
config(['shop.coupons_enabled'=>true]);
$panel=\Filament\Facades\Filament::getPanel('admin'); \Filament\Facades\Filament::setCurrentPanel($panel); \Filament\Facades\Filament::bootCurrentPanel();
$suffix=bin2hex(random_bytes(5)); DB::beginTransaction();
try{
    $admin=M\User::where('role','admin')->where('is_active',true)->firstOrFail();
    $makeUser=function($role,$label)use($suffix){$u=(new M\User())->forceFill(['name'=>$label,'email'=>"$label-$suffix@example.test",'password'=>bin2hex(random_bytes(16)),'role'=>$role,'is_active'=>true]);$u->save();return $u;};
    $staff=$makeUser('staff','staff'); $buyer=$makeUser('customer','buyer');
    Livewire::actingAs($admin); $coupons=app(CouponService::class);
    $couponData=['code'=>"SAVE-$suffix",'type'=>'percent','value'=>'12.50','min_order'=>0,'max_discount'=>null,'usage_limit'=>1,'per_user_limit'=>1,'starts_at'=>null,'ends_at'=>null,'is_active'=>true];
    $couponPage=Livewire::test(\App\Filament\Resources\CouponResource\Pages\ManageCoupons::class);
    $couponPage->call('mountAction','create')->set('mountedActions.0.data',$couponData)->call('callMountedAction');
    promotionCheck($couponPage->instance()->getErrorBag()->isEmpty(),'Coupon create form: '.json_encode($couponPage->instance()->getErrorBag()->toArray()));
    $coupon=M\Coupon::where('code',$couponData['code'])->firstOrFail();
    promotionCheck($coupons->quote(strtolower($coupon->code),$buyer->id,100005)['discount_amount']===12500,'Coupon rounding/CITEXT wrong.');
    $fixed = $coupons->save($admin, array_replace($couponData, ['code' => "FIXED-$suffix", 'type' => 'fixed', 'value' => 20000]));
    promotionCheck($coupons->quote($fixed->code, $buyer->id, 10005)['discount_amount'] === 10005, 'Fixed coupon must not exceed subtotal.');
    promotionCheck($coupons->quote($fixed->code, $buyer->id, 100005)['discount_amount'] === 20000, 'Fixed coupon amount incorrect.');
    $capped = $coupons->save($admin, array_replace($couponData, ['code' => "CAP-$suffix", 'max_discount' => 5000]));
    promotionCheck($coupons->quote($capped->code, $buyer->id, 100005)['discount_amount'] === 5000, 'Percentage coupon maximum discount ignored.');
    promotionReject(fn()=>$coupons->quote($coupon->code,null,100005)); promotionDeny(fn()=>$coupons->save($staff,$couponData));
    $product=M\Product::create(['name'=>'Promotion product','slug'=>"promo-$suffix",'is_active'=>true]);
    $sku=$product->variants()->create(['sku'=>"P-$suffix",'name'=>'Default','price'=>100005,'is_active'=>true]);
    $batch=app(InventoryService::class)->receive(['variant_id'=>$sku->id,'batch_code'=>"B-$suffix",'expiry_date'=>now()->addYear()->toDateString()],5,$admin->id);
    $orders=app(OrderService::class);$status=app(OrderStatusService::class);
    $input=['idempotency_key'=>(string)Str::uuid(),'receiver_name'=>'Test','receiver_phone'=>'0900000001','province'=>'Test','ward'=>'Test','street'=>'Test',
        'shipping_fee'=>10000,'user_id'=>$buyer->id,'coupon_code'=>$coupon->code,'items'=>[['variant_id'=>$sku->id,'quantity'=>1]]];
    $orderPage=Livewire::test(\App\Filament\Resources\OrderResource\Pages\ManageOrders::class);
    $orderPage->call('mountAction','create')->set('mountedActions.0.data',$input)->call('callMountedAction');
    promotionCheck($orderPage->instance()->getErrorBag()->isEmpty(),'Order coupon form: '.json_encode($orderPage->instance()->getErrorBag()->toArray()));
    $order=M\Order::where('idempotency_key',$input['idempotency_key'])->firstOrFail();
    $second=$orders->create($staff,array_replace($input,['idempotency_key'=>(string)Str::uuid()]));
    promotionCheck((int)$order->total===97505 && $coupon->refresh()->used_count===0 && !$order->couponUsage()->exists(),'New order consumes coupon or wrong total.');
    promotionReject(fn()=>$orders->create($admin,array_replace($input,['idempotency_key'=>(string)Str::uuid(),'discount_amount'=>1])));
    $status->transition($staff,$order->id,'new','confirmed');
    promotionCheck($coupon->refresh()->used_count===1 && $order->couponUsage()->count()===1 && $batch->refresh()->quantity===4,'Confirm coupon/stock not atomic.');
    promotionReject(fn()=>$status->transition($staff,$second->id,'new','confirmed'));
    promotionCheck($second->refresh()->status==='new' && $second->inventoryMovements()->count()===0,'Exhausted coupon wrote stock.');
    promotionReject(fn()=>$coupons->save($admin,array_replace($couponData,['value'=>'15']),$coupon));
    promotionCheck($coupon->is_public === false, 'Mã mới mặc định phải riêng tư.');
    promotionReject(fn() => $coupons->save($admin, $couponData + ['is_public' => 'invalid'], $coupon));
    foreach ([true, false, true] as $visible) {
        $coupons->save($admin, $couponData + ['is_public' => $visible], $coupon);
        promotionCheck($coupon->refresh()->is_public === $visible, 'Không đổi được hiển thị mã đã dùng.');
    }
    $readOffers = function () use ($suffix) {
        $request = \Illuminate\Http\Request::create('/api/v1/offers', 'GET', [], [], [], [
            'HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => 'http://localhost:3000',
            'REMOTE_ADDR' => '2001:db8:'.substr($suffix, 0, 4).':'.substr($suffix, 4, 4).'::1',
        ]);
        $response = app(\Illuminate\Contracts\Http\Kernel::class)->handle($request);
        promotionCheck($response->getStatusCode() === 200 && !$request->hasSession() && !$response->headers->getCookies(), 'API ưu đãi cần hoạt động không phiên.');
        promotionCheck($response->headers->hasCacheControlDirective('public') && $response->getMaxAge() === 30, 'Cache ưu đãi sai.');
        $body = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        promotionCheck($body['meta']['requires_account'] === true && $body['meta']['requires_verified_email'] === config('shop.coupons_require_verified_email'), 'Sai điều kiện tài khoản.');
        promotionCheck(count($body['data']) <= 50, 'Quá 50 mã ưu đãi.');
        foreach ($body['data'] as $item) {
            promotionCheck(array_keys($item) === ['code','type','value','max_discount','min_order','ends_at','per_user_limit'], 'Sai trường công khai của mã ưu đãi.');
        }
        return $body['data'];
    };
    $offer = fn (string $name, array $fields) => $coupons->save($admin, array_replace(
        $couponData, ['code' => "$name-$suffix", 'is_public' => true], $fields
    ));
    $open = $offer('OPEN', ['usage_limit' => null]);
    $ending = $offer('ENDING', ['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
    $offer('OFF', ['is_active' => false]);
    $offer('FUTURE', ['starts_at' => now()->addDay()]);
    $offer('EXPIRED', ['ends_at' => now()->subDay()]);
    $fixtures = fn () => array_values(array_filter($readOffers(), fn ($item) => str_ends_with($item['code'], '-'.strtoupper($suffix))));
    $listed = $fixtures();
    promotionCheck(array_column($listed, 'code') === [$ending->code, $open->code], 'Lọc hoặc sắp xếp mã công khai sai.');
    promotionCheck($listed[0]['value'] === '12.50' && $listed[0]['ends_at'] === $ending->refresh()->ends_at->toISOString() && $listed[1]['ends_at'] === null, 'Sai mức giảm hoặc hạn dùng.');
    $coupons->save($admin, array_replace($couponData, ['usage_limit' => 2]), $coupon);
    promotionCheck($coupon->refresh()->is_public === true && $coupon->usage_limit === 2, 'Tăng hạn mức khi thiếu is_public phải giữ mã công khai.');
    if (\Illuminate\Support\Facades\Schema::hasTable('store_coupon_holds')) {
        $originId = (string) Str::uuid();
        $hash = hash('sha256', "offers-$suffix");
        DB::table('store_checkout_requests')->insert([
            'origin_order_id' => $originId, 'principal_hash' => $hash, 'request_key' => (string) Str::uuid(),
            'store_request_key' => (string) Str::uuid(), 'fingerprint' => $hash, 'state' => 'PENDING_RESULT',
            'user_id' => $buyer->id, 'payload' => '{}', 'local_snapshot' => '{}', 'receiver_phone_hash' => $hash,
        ]);
        DB::table('store_coupon_holds')->insert([
            'origin_order_id' => $originId, 'coupon_id' => $coupon->id, 'user_id' => $buyer->id, 'state' => 'HELD',
        ]);
        promotionCheck(!in_array($coupon->code, array_column($fixtures(), 'code'), true), 'Chưa tính lượt Store đang giữ.');
        \App\Services\StoreIntegration\StoreCouponLifecycle::reject($originId);
    }
    promotionCheck(array_column($fixtures(), 'code') === [$ending->code, $coupon->code, $open->code], 'Mã còn lượt phải hiện theo thứ tự hạn và ID.');
    echo "PASS: danh sách ưu đãi công khai, hạn dùng, lượt tổng và dữ liệu trả về\n";
    promotionReject(fn()=>$status->transition($staff,$second->id,'new','confirmed'));
    $status->transition($staff,$order->id,'confirmed','cancelled',['reason'=>'Customer cancellation']);
    promotionCheck($coupon->refresh()->used_count===1 && $batch->refresh()->quantity===5,'Cancellation improperly restores coupon or stock.');
    $rollbackCoupon=$coupons->save($admin,array_replace($couponData,['code'=>"ROLLBACK-$suffix",'usage_limit'=>3]));
    $short=$orders->create($admin,array_replace($input,['idempotency_key'=>(string)Str::uuid(),'coupon_code'=>$rollbackCoupon->code,'items'=>[['variant_id'=>$sku->id,'quantity'=>6]]]));
    promotionReject(fn()=>$status->transition($staff,$short->id,'new','confirmed'));
    promotionCheck($rollbackCoupon->refresh()->used_count===0 && !$short->couponUsage()->exists() && $batch->refresh()->quantity===5,'Stock shortage consumed coupon outside transaction.');
    $changed=$orders->create($admin,array_replace($input,['idempotency_key'=>(string)Str::uuid(),'coupon_code'=>$rollbackCoupon->code]));
    $coupons->save($admin,array_replace($couponData,['code'=>$rollbackCoupon->code,'usage_limit'=>3,'value'=>'15']),$rollbackCoupon);
    promotionReject(fn()=>$status->transition($staff,$changed->id,'new','confirmed'));
    promotionCheck($changed->refresh()->status==='new' && $rollbackCoupon->refresh()->used_count===0,'Changed quotation silently repriced order.');
    config(['shop.coupons_enabled'=>false]);
    promotionCheck($readOffers() === [], 'Tắt coupon phải trả danh sách rỗng.');
    $adjust=['items'=>[['variant_id'=>$sku->id,'quantity'=>1]],'shipping_fee'=>10000,'discount_amount'=>0,'reason'=>'Keep existing coupon',
        'expected_revision'=>$orders->revision($changed)];
    $adjust['preview_total']=$orders->previewAdjustment($admin,$changed->id,$adjust)['total'];
    $orders->adjust($admin,$changed->id,$adjust);
    promotionCheck($changed->refresh()->coupon_id===$rollbackCoupon->id,'Feature flag silently removes existing coupon.');
    config(['shop.coupons_enabled'=>true]);
    echo "PASS: coupon/order Livewire, exact rounding, new quote only, confirmed consumption, caps/atomic failure and cancellation usage retained\n";

    $plain=$orders->create($admin,array_replace($input,['idempotency_key'=>(string)Str::uuid(),'coupon_code'=>null]));
    foreach(['confirmed','packing','shipping','delivered']as$next){$status->transition($staff,$plain->id,$plain->refresh()->status,$next);}
    $review=(new M\Review())->forceFill(['product_id'=>$product->id,'user_id'=>$buyer->id,'order_id'=>$plain->id,'order_item_id'=>$plain->items()->first()->id,'rating'=>4,'content'=>'Customer review']);$review->save();
    Livewire::actingAs($staff);
    $reviews=Livewire::test(\App\Filament\Resources\ReviewResource\Pages\ManageReviews::class);
    $reviews->call('mountAction','edit',[],['table'=>true,'recordKey'=>$review->id])->set('mountedActions.0.data.is_approved',true)
        ->set('mountedActions.0.data.admin_reply','Thanks')->set('mountedActions.0.data.rating',1)->set('mountedActions.0.data.content','Tampered')->call('callMountedAction');
    promotionCheck($reviews->instance()->getErrorBag()->isEmpty(),'Review form: '.json_encode($reviews->instance()->getErrorBag()->toArray()));
    promotionCheck($review->refresh()->rating===4 && $review->content==='Customer review' && $review->is_approved,'Moderation changes customer data.');
    promotionCheck(M\ProductReviewStat::findOrFail($product->id)->rating_count===1,'Approved ratings not derived.');
    $status->transition($staff,$plain->id,'delivered','returned',['reason'=>'Full return','received_all'=>true]);
    app(ReviewService::class)->moderate($staff,$review->id,['is_approved'=>false,'admin_reply'=>'Hidden after review']);
    promotionCheck(M\ProductReviewStat::findOrFail($product->id)->rating_count===0 && M\LoyaltyTransaction::where('order_id',$plain->id)->count()===0,'Review hide/reward off failure.');
    promotionDeny(fn()=>app(ReviewService::class)->moderate($buyer,$review->id,['is_approved'=>true]));
    echo "PASS: staff review moderation, immutable buyer/rating/content, derived rating view, returned reviews retained, no rewards\n";

}catch(Throwable$e){$failure=$e;fwrite(STDERR,get_class($e).': '.$e->getMessage()."\n".$e->getTraceAsString()."\n");}
finally{DB::rollBack();Auth::forgetGuards();}
if(isset($failure)){exit(1);}echo "PASS: all promotion/review fixtures rolled back\n";
