<?php
require __DIR__.'/../vendor/autoload.php';$app=require __DIR__.'/../bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('local'))throw new RuntimeException('Local only; fixtures are rolled back.');
// Fixtures reuse one receiver phone; storefront-abuse-smoke.php covers the per-phone limit itself.
config(['shop.pending_orders_per_phone'=>1000]);
use App\Models as M;
use App\Services\{PublicCatalog,PublicCheckout,StorefrontSession,OrderService,OrderStatusService,InventoryService};
use App\Http\Controllers\{AddressController,CartController,CheckoutController,PublicCatalogController,StorefrontReviewController,WishlistController};
use App\Http\Requests\{SaveCustomerAddressRequest,SubmitStorefrontReviewRequest,UpdateCartItemRequest};
use App\Http\Resources\OrderResource;
use App\Services\StorefrontOrderLines;
use Illuminate\Support\Facades\{DB,Auth,Cache};
use Illuminate\Http\Request;
use Illuminate\Support\Str;
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function reject(callable $f,int $status=422,string $label='Invalid request accepted'):void{try{$f();}catch(\Illuminate\Validation\ValidationException $e){check($status===422,'Wrong validation');return;}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){check($e->getStatusCode()===$status,'Wrong status '.$e->getStatusCode());return;}catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e){check($status===404,'Wrong not found');return;}throw new RuntimeException($label);}
function req(array $data=[],?M\User $u=null,string $secret='',array $files=[]):Request{$r=Request::create('/api/v1','POST',$data,['mya_guest'=>$secret ?: str_repeat('a',64)],$files);app()->instance('request',$r);$r->setUserResolver(fn()=>$u);return $r;}
function form(string $type, Request $request): Request
{
    $form = $type::createFrom($request)->setContainer(app())->setRedirector(app('redirect'));
    $form->validateResolved();

    return $form;
}
$suffix=bin2hex(random_bytes(6));$quoteKeys=[];DB::beginTransaction();
try{
    $admin=M\User::where('role','admin')->where('is_active',true)->firstOrFail();$u=(new M\User())->forceFill(['name'=>'Smoke customer','email'=>"storefront-$suffix@example.test",'password'=>bin2hex(random_bytes(20)),'role'=>'customer','is_active'=>true]);$u->save();
    $p=M\Product::create(['name'=>'Son Đỏ '.$suffix,'slug'=>'live-'.$suffix,'is_active'=>true]);
    $v=$p->variants()->create(['sku'=>'LIVE-'.$suffix,'name'=>'Đỏ','price'=>100000,'compare_price'=>120000,'is_active'=>true]);
    $batch=app(InventoryService::class)->receive(['variant_id'=>$v->id,'batch_code'=>'L-'.$suffix,'expiry_date'=>now()->addYear()->toDateString()],10,$admin->id);
    $catalog=app(PublicCatalog::class);$found=$catalog->products(['q'=>'Son Do '.$suffix,'min'=>90000,'max'=>110000,'sale'=>'1','stock'=>'in']);check(count($found['data'])===1,'Accent/same-SKU search failed');
    $publicVariant = $found['data'][0]['variants'][0];
    check($found['data'][0]['brand']===null && in_array($publicVariant['stock_status'], ['in', 'low'], true),'Nullable DTO/stock wrong');
    check(!array_key_exists('sellable_stock', $publicVariant) && !str_contains(json_encode($found),'cost_price') && !str_contains(json_encode($found),'batch_code'),'Private catalog leaked');
    check(count($catalog->products(['q'=>$suffix,'min'=>130000])['data'])===0,'Price filter failed');

    config(['shop.catalog_new_badge_days' => 7, 'shop.catalog_budgets' => [150000, 800000]]);
    $oilySkin = 'Da dầu '.$suffix;
    $combinationSkin = 'Da hỗn hợp, thiên dầu '.$suffix;
    $outOfStockSkin = 'Da thường '.$suffix;
    $hiddenSkin = 'Da ẩn '.$suffix;
    $p->update(['attributes' => [
        'limited_edition' => true, 'online_only' => true, 'other_flag' => false, 'finish' => 'Matte',
    ], 'skin_types' => [' '.$oilySkin.'  ']]);
    $listItem = $catalog->products(['q' => $p->name])['data'][0];
    $detail = $catalog->detail($p->slug);
    $hydrated = $catalog->hydrate([$v->id])[0];
    foreach ([$listItem, $detail, $hydrated] as $item) {
        check($item['badges'] === ['new', 'limited_edition', 'online_only'], 'Missing catalog badges');
    }
    check(!array_key_exists('attributes', $listItem) && !array_key_exists('attributes', $hydrated)
        && $detail['attributes'] === ['finish' => 'Matte'], 'DTO changed the public attributes contract');

    $suggestionName = 'Dưỡng '.$suffix;
    for ($index = 0; $index < 3; $index++) {
        M\Brand::create(['name' => "$suggestionName Brand $index", 'slug' => "suggest-brand-$index-$suffix", 'is_active' => true]);
        M\Category::create(['name' => "$suggestionName Category $index", 'slug' => "suggest-category-$index-$suffix", 'is_active' => true]);
    }
    $suggestionProducts = [];
    $fixtureTime = now();
    for ($index = 0; $index < 7; $index++) {
        $product = M\Product::create([
            'name' => "$suggestionName Product $index",
            'slug' => "suggest-product-$index-$suffix",
            'is_active' => $index !== 6,
            'is_featured' => $index === 0,
            'attributes' => ['limited_edition' => 'true', 'online_only' => 'true'],
        ]);
        $createdAt = $index < 2 ? $fixtureTime->copy()->subDays(10 - $index) : $fixtureTime;
        $product->forceFill(['created_at' => $createdAt])->save();
        $variant = $product->variants()->create([
            'sku' => "SUGGEST-$suffix-$index", 'name' => 'Default', 'is_active' => true,
            'price' => 110000, 'compare_price' => 130000,
        ]);
        if ($index !== 5) {
            app(InventoryService::class)->receive([
                'variant_id' => $variant->id, 'batch_code' => "SUGGEST-$index-$suffix",
                'expiry_date' => now()->addYear()->toDateString(),
            ], 2, $admin->id);
        }
        $suggestionProducts[] = $product;
    }
    $suggestionProducts[0]->update(['skin_types' => [mb_strtolower($oilySkin), $combinationSkin]]);
    $suggestionProducts[5]->update(['skin_types' => [$outOfStockSkin]]);
    $suggestionProducts[6]->update(['skin_types' => [$hiddenSkin]]);
    $expensiveVariant = $suggestionProducts[0]->variants()->create([
        'sku' => "SUGGEST-HIGH-$suffix", 'name' => 'Large', 'is_active' => true, 'price' => 160000,
    ]);
    app(InventoryService::class)->receive([
        'variant_id' => $expensiveVariant->id, 'batch_code' => "SUGGEST-HIGH-$suffix",
        'expiry_date' => now()->addYear()->toDateString(),
    ], 2, $admin->id);
    $suggestionProducts[0]->variants()->create([
        'sku' => "SUGGEST-OUT-$suffix", 'name' => 'Small', 'is_active' => true, 'price' => 90000,
    ]);
    $term = 'Duong '.$suffix;
    $controller = app(PublicCatalogController::class);
    $list = fn (string $sort) => $controller->products(req(['q' => $term, 'sort' => $sort]), $catalog)->getData(true)['data'];
    $newest = $list('newest');
    $newestFirst = array_map(fn ($product) => $product->id, array_slice($suggestionProducts, 2, 4));
    sort($newestFirst);
    check(array_column($newest, 'id') === [...$newestFirst, $suggestionProducts[1]->id, $suggestionProducts[0]->id], 'Newest ordering or ID tie-break failed');
    $featured = $list('featured');
    check($featured[0]['id'] === $suggestionProducts[0]->id && $featured === $list('default'), 'Featured ordering changed the default');
    check($featured[0]['badges'] === [], 'Old product or string true generated badges');

    $suggest = fn (string $q) => $controller->suggest(req(['q' => $q]), $catalog);
    $response = $suggest($term);
    $suggestions = $response->getData(true)['data'];
    check($response->headers->hasCacheControlDirective('no-store'), 'Suggestions must not be cached');
    check(array_count_values(array_column($suggestions, 'type')) === ['product' => 4, 'brand' => 2, 'category' => 2], 'Suggestion limit or cap by group failed');
    check($suggestions[0]['slug'] === $suggestionProducts[0]->slug
        && $suggestions[0]['price'] === 110000 && $suggestions[0]['price_max'] === 160000
        && $suggestions[0]['compare_price'] === 130000 && isset($suggestions[0]['image']['url']), 'Wrong suggestion card price or image');
    $defaultSuggestions = $suggest("SUGGEST-$suffix-")->getData(true)['data'];
    check(count($defaultSuggestions) === 5, 'Product suggestions failed to return five eligible products');
    foreach ([5, 6] as $index) {
        check($suggest("SUGGEST-$suffix-$index")->getData(true)['data'] === [], 'Unsellable product was suggested');
    }
    check($suggest('%'.$term)->getData(true)['data'] === [], 'Search wildcard was not escaped');
    reject(fn () => $suggest(''));
    reject(fn () => $suggest(str_repeat('a', 121)));
    $navigation = $controller->navigation($catalog)->getData(true)['data'];
    check($navigation['budgets'] === [150000, 800000], 'Navigation did not return configured budgets');
    $fixtureSkinTypes = array_values(array_filter($navigation['skin_types'], fn ($label) => str_contains($label, $suffix)));
    sort($fixtureSkinTypes);
    $expectedSkinTypes = [$oilySkin, $combinationSkin, $outOfStockSkin];
    sort($expectedSkinTypes);
    check($fixtureSkinTypes === $expectedSkinTypes, 'Navigation did not normalize tags or use public availability');
    $withSkin = fn (string $skin) => $controller->products(req(['skin' => $skin]), $catalog)->getData(true)['data'];
    $oilyIds = array_column($withSkin('  '.mb_strtoupper($oilySkin).'  '), 'id');
    check(count($oilyIds) === 2 && in_array($p->id, $oilyIds, true)
        && in_array($suggestionProducts[0]->id, $oilyIds, true), 'Skin filter did not match both case variants');
    check(array_column($withSkin('"'.$combinationSkin.'"'), 'id') === [$suggestionProducts[0]->id], 'CSV-quoted skin tag did not match');
    check(array_column($withSkin('"'.$combinationSkin.'",'.$oilySkin), 'id') === $oilyIds, 'Skin filter did not match any selected tag');
    $outOfStock = $withSkin($outOfStockSkin);
    check(array_column($outOfStock, 'id') === [$suggestionProducts[5]->id]
        && $outOfStock[0]['variants'][0]['stock_status'] === 'out', 'Skin filter excluded an out-of-stock product');
    reject(fn () => $withSkin('Unknown '.$suffix));
    reject(fn () => $withSkin($hiddenSkin));
    reject(fn () => $withSkin(implode(',', array_fill(0, 6, $oilySkin))));
    echo "PASS: catalog ordering, badges, suggestions, navigation budgets and normalized skin filters\n";

    $guest=req();app(CartController::class)->putCart(form(UpdateCartItemRequest::class, req(['quantity'=>3])),$v->id);check(count(app(CartController::class)->cart($guest)['data']['entries'])===1,'Guest cart failed');
    $input=['receiver_name'=>'Test','receiver_phone'=>'0900000001','province'=>'Test','ward'=>'Test','street'=>'Test','items'=>[['variant_id'=>$v->id,'quantity'=>2]],'coupon_code'=>null];
    reject(fn()=>app(PublicCheckout::class)->input(req(array_replace($input,['items'=>[['variant_id'=>$v->id,'quantity'=>1],['variant_id'=>strtoupper($v->id),'quantity'=>1]]]))));
    $service=app(PublicCheckout::class);$quote=$service->quote(req($input));$quoteKeys[]=$quote['quote_id'];$key=(string)Str::uuid();$r=req($input+['request_key'=>$key,'quote_id'=>$quote['quote_id']]);$order=$service->create($r);
    check($order->shipping_fee_status==='pending' && $order->status==='new' && $batch->refresh()->quantity===10,'New order reserves stock/status wrong');
    check($order->statusHistory()->first()->changed_by===null,'Guest actor impersonation');check(app(CartController::class)->cart(req())['data']['entries'][0]['quantity']===1,'Checkout removed more than reviewed');
    Cache::forget('checkout:quote:'.$quote['quote_id']);check($service->create($r)->id===$order->id && $order->statusHistory()->count()===1,'Replay requires quote or duplicates');
    reject(fn()=>$service->create(req(array_replace($input,['items'=>[['variant_id'=>$v->id,'quantity'=>1]],'request_key'=>$key,'quote_id'=>$quote['quote_id']]))),409);
    check($service->owned(req(),$order->id)->id===$order->id,'Guest own order missing');echo 'Guest isolation check: '; reject(fn()=>$service->owned(req([],null,str_repeat('b',64)),$order->id),404);echo 'PASS'.PHP_EOL;echo 'Customer isolation check: ';reject(fn()=>$service->owned(req([],$u),$order->id),404);echo 'PASS'.PHP_EOL;
    reject(fn()=>app(OrderStatusService::class)->transition($admin,$order->id,'new','confirmed'));check($batch->refresh()->quantity===10,'Pending shipping mutated stock');
    $os=app(OrderService::class);$adjust=['items'=>[['variant_id'=>$v->id,'quantity'=>2]],'shipping_fee'=>25000,'discount_amount'=>0,'reason'=>'Finalize shipping','expected_revision'=>$os->revision($order)];$adjust['preview_total']=$os->previewAdjustment($admin,$order->id,$adjust)['total'];$os->adjust($admin,$order->id,$adjust);
    app(OrderStatusService::class)->transition($admin,$order->id,'new','confirmed');check($batch->refresh()->quantity===8,'FEFO confirmation failed');
    $public=(new OrderResource($order->refresh(),app(StorefrontOrderLines::class)))->resolve(req());check(!str_contains(json_encode($public),'internal_note') && !str_contains(json_encode($public),'changed_by') && $public['shipping_fee']===25000,'Order DTO leak/fee wrong');
    $a=app(AddressController::class)->saveAddress(form(SaveCustomerAddressRequest::class, req(['label'=>'Home','receiver_name'=>'Test','receiver_phone'=>'0900000001','province'=>'Test','ward'=>'Test','street'=>'Test','isDefault'=>true],$u)))['data'];check(app(AddressController::class)->addresses(req([],$u))['data'][0]['id']===$a['id'],'Address missing');reject(fn()=>app(AddressController::class)->deleteAddress(req([],$admin),$a['id']),403);
    $addressInput=['receiver_name'=>'Other','receiver_phone'=>'+84900000001','province'=>'Test','ward'=>'Test','street'=>'Test','isDefault'=>true];
    $other=(new M\User)->forceFill(['name'=>'Other customer','email'=>"storefront-other-$suffix@example.test",'password'=>bin2hex(random_bytes(20)),'role'=>'customer','is_active'=>true]);
    $other->save();
    reject(fn()=>app(AddressController::class)->saveAddress(form(SaveCustomerAddressRequest::class, req($addressInput,$other)),$a['id']),404);
    reject(fn()=>app(AddressController::class)->deleteAddress(req([],$other),$a['id']),404);
    $international=app(AddressController::class)->saveAddress(form(SaveCustomerAddressRequest::class, req($addressInput,$other)))['data'];
    check($international['receiver_phone']==='+84900000001','International phone format changed');
    try {
        form(SaveCustomerAddressRequest::class, req(array_replace($addressInput,['receiver_phone'=>'090 000 0001']),$other));
        throw new RuntimeException('Malformed address phone accepted');
    } catch (\Illuminate\Validation\ValidationException $e) {
        check(isset($e->errors()['receiver_phone']),'Phone validation field changed');
    }
    app(WishlistController::class)->putWishlist(req([],$u),$p->id);check(app(WishlistController::class)->wishlist(req([],$u))['data']['ids']===[$p->id],'Wishlist missing');
    app(CartController::class)->putCart(form(UpdateCartItemRequest::class, req(['quantity'=>1],$u)),$v->id);$customerQuote=$service->quote(req($input,$u));$quoteKeys[]=$customerQuote['quote_id'];
    reject(fn()=>$service->create(req($input+['quote_id'=>$customerQuote['quote_id'],'request_key'=>(string)Str::uuid()],$u)),409);
    app(CartController::class)->putCart(form(UpdateCartItemRequest::class, req(['quantity'=>2],$u)),$v->id);$customerOrder=$service->create(req($input+['quote_id'=>$customerQuote['quote_id'],'request_key'=>(string)Str::uuid()],$u));
    check($customerOrder->user_id===$u->id,'Customer order ownership missing');reject(fn()=>app(StorefrontReviewController::class)->review(form(SubmitStorefrontReviewRequest::class, req(['product_id'=>$p->id,'rating'=>5,'content'=>'Test'],$u)),$customerOrder->id));
    $adjust['expected_revision']=$os->revision($customerOrder);$adjust['preview_total']=$os->previewAdjustment($admin,$customerOrder->id,$adjust)['total'];$os->adjust($admin,$customerOrder->id,$adjust);
    foreach(['confirmed','packing','shipping','delivered'] as $next)app(OrderStatusService::class)->transition($admin,$customerOrder->id,$customerOrder->refresh()->status,$next);
    // Review photos: private fake disk, so nothing is written to MinIO.
    \Illuminate\Support\Facades\Storage::fake('private_reviews');$fakeReviewDisk=\Illuminate\Support\Facades\Storage::disk('private_reviews');
    $photo=fn(string $name='a.jpg')=>\Illuminate\Http\UploadedFile::fake()->image($name,900,700);
    $reviews=app(\App\Services\ReviewService::class);
    $reviewable=$reviews->reviewableOrders($u,$p->id);
    check($reviewable['purchased']===1 && count($reviewable['orders'])===1 && $reviewable['orders'][0]['id']===$customerOrder->id,'Delivered purchase not reviewable');
    check($reviews->reviewableOrders($u,(string)Str::uuid())===['orders'=>[],'purchased'=>0],'Unpurchased product reviewable');
    $submitWith=fn(array $files)=>app(StorefrontReviewController::class)->review(form(SubmitStorefrontReviewRequest::class, req(['product_id'=>$p->id,'rating'=>5,'content'=>'Bought and received'],$u,'',['images'=>$files])),$customerOrder->id);
    reject(fn()=>$submitWith([$photo('1.jpg'),$photo('2.jpg'),$photo('3.jpg'),$photo('4.jpg')]));
    reject(fn()=>$submitWith([\Illuminate\Http\UploadedFile::fake()->create('x.pdf',10,'application/pdf')]));
    reject(fn()=>$submitWith([\Illuminate\Http\UploadedFile::fake()->create('big.jpg',6000,'image/jpeg')]));
    // An undecodable second photo must remove the first stored object and leave no review behind.
    try{$reviews->submitFromStorefront($u,$customerOrder->id,['product_id'=>$p->id,'rating'=>5],[$photo('ok.jpg'),\Illuminate\Http\UploadedFile::fake()->createWithContent('bad.jpg','not an image')]);throw new RuntimeException('Undecodable photo accepted');}catch(\Illuminate\Validation\ValidationException $e){}
    check($fakeReviewDisk->allFiles()===[] && !M\Review::where('order_id',$customerOrder->id)->exists(),'Failed review left photos or a review behind');
    $submitWith([$photo('a.jpg'),$photo('b.png')]);$review=M\Review::where('order_id',$customerOrder->id)->firstOrFail();check(!$review->is_approved,'Review self-approved');
    check(count($review->image_paths)===2 && collect($review->image_paths)->every(fn($x)=>preg_match('#^reviews/[0-9a-f-]{36}\.(jpg|png)$#D',$x)===1 && $fakeReviewDisk->exists($x)),'Review photos not stored under reviews/');
    check($reviews->reviewableOrders($u,$p->id)===['orders'=>[],'purchased'=>1],'Reviewed purchase still reviewable');
    reject(fn()=>$submitWith([$photo('late.jpg')]),422,'Second review for the same purchase accepted');
    check(count($fakeReviewDisk->allFiles())===2,'Rejected duplicate review left photos behind');
    $imageCall=fn(string $slug,string $id,string $i,?Request $r=null)=>app(StorefrontReviewController::class)->image($r ?? req(),$slug,$id,$i);
    reject(fn()=>$imageCall($p->slug,$review->id,'0'),404,'Pending review photo served');
    $moderator=app(\App\Services\ReviewService::class);
    $moderator->moderate($admin,$review->id,['is_approved'=>false,'admin_reply'=>'Not public while pending']);
    check(app(StorefrontReviewController::class)->reviews(req(),$p->slug)['data']===[],'Pending review or reply leaked');
    $moderator->moderate($admin,$review->id,['is_approved'=>true,'admin_reply'=>null]);
    $photoRequest=req();$served=$imageCall($p->slug,$review->id,'0',$photoRequest);
    ob_start();$served->sendContent();$bytes=ob_get_clean();
    check($served->getStatusCode()===200 && str_starts_with((string)$served->headers->get('Content-Type'),'image/jpeg') && str_contains((string)$served->headers->get('Cache-Control'),'public') && $photoRequest->attributes->get('public_media')===true,'Approved review photo headers wrong');
    check($bytes===$fakeReviewDisk->get($review->image_paths[0]) && str_starts_with($bytes,"\xFF\xD8"),'Approved review photo bytes wrong');
    ob_start();$imageCall($p->slug,$review->id,'1')->sendContent();check(str_starts_with(ob_get_clean(),"\x89PNG"),'Second review photo is not the stored PNG');
    reject(fn()=>$imageCall($p->slug,$review->id,'2'),404,'Photo index out of range served');
    reject(fn()=>$imageCall('not-'.$p->slug,$review->id,'0'),404,'Photo served under another product');
    $published=app(StorefrontReviewController::class)->reviews(req(),$p->slug);
    check(count($published['data'])===1 && array_key_exists('admin_reply',$published['data'][0]) && $published['data'][0]['admin_reply']===null,'Approved review missing nullable reply');
    $reply="Cảm ơn bạn!\n<script>alert('synthetic')</script>";
    $moderator->moderate($admin,$review->id,['is_approved'=>true,'admin_reply'=>$reply]);
    $published=app(StorefrontReviewController::class)->reviews(req(),$p->slug);
    check($published['data'][0]['admin_reply']===$reply && $published['data'][0]['content']==='Bought and received','Shop reply missing or customer content changed');
    $publicKeys=array_keys($published['data'][0]);sort($publicKeys);
    check($publicKeys===['admin_reply','author','content','created_at','id','images','rating'],'Review DTO exposes private fields');
    check($published['data'][0]['images']===["products/{$p->slug}/reviews/{$review->id}/images/0","products/{$p->slug}/reviews/{$review->id}/images/1"],'Review DTO photo paths wrong');
    check($published['meta']['summary']===['count'=>1,'average'=>5.0,'distribution'=>[5=>1,4=>0,3=>0,2=>0,1=>0]],'Review summary wrong');
    $later=app(StorefrontReviewController::class)->reviews(req(['page'=>2]),$p->slug);
    check($later['data']===[] && $later['meta']['page']===2 && $later['meta']['total']===1 && $later['meta']['per_page']===10,'Review pagination changed');
    $moderator->moderate($admin,$review->id,['is_approved'=>true,'admin_reply'=>'Updated reply']);
    check(app(StorefrontReviewController::class)->reviews(req(),$p->slug)['data'][0]['admin_reply']==='Updated reply','Edited reply stayed stale');
    $moderator->moderate($admin,$review->id,['is_approved'=>false,'admin_reply'=>'Hidden reply']);
    check(app(StorefrontReviewController::class)->reviews(req(),$p->slug)['data']===[],'Hidden review or reply leaked');
    reject(fn()=>$imageCall($p->slug,$review->id,'0'),404,'Hidden review photo served');
    $hiddenSummary=app(StorefrontReviewController::class)->reviews(req(),$p->slug)['meta']['summary'];
    check($hiddenSummary['count']===0 && $hiddenSummary['average']===0.0 && array_sum($hiddenSummary['distribution'])===0,'Hidden review still counted in the summary');
    echo "PASS: approved review reply nullable/update/hide, unchanged customer content, public field allowlist and pagination, review photos (limits, cleanup, pending/hidden 404, approved public cache)\n";
    reject(fn()=>app(StorefrontReviewController::class)->review(form(SubmitStorefrontReviewRequest::class, req(['product_id'=>$p->id,'rating'=>5],$u)),$customerOrder->id));
    app(StorefrontSession::class)->merge(req([],$u),$u);check(app(CartController::class)->cart(req([],$u))['data']['entries'][0]['quantity']===1,'Guest merge quantity wrong');app(StorefrontSession::class)->merge(req([],$u),$u);check(app(CartController::class)->cart(req([],$u))['data']['entries'][0]['quantity']===1,'Guest merge repeated');
    check(app(CheckoutController::class)->checkoutResult(req(),$key)['data']['id']===$order->id,'Lost response lookup failed');reject(fn()=>app(CheckoutController::class)->checkoutResult(req([],null,str_repeat('b',64)),$key),404);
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
        app(CartController::class)->putCart(form(UpdateCartItemRequest::class, $branchRequest(['quantity'=>2])),$sku->id);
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
        check(M\Order::count()===$orderCount && app(CartController::class)->cart($branchRequest())['data']['entries'][0]['quantity']===2,'Rejected checkout changed orders/cart: '.$case);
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
    echo "PASS: catalog, guest/customer cart+checkout, durable replay+ownership, pending shipping/FEFO, address/wishlist, reviews; fixtures rolled back\n";
}finally{DB::rollBack();Auth::logout();(new \Illuminate\Filesystem\Filesystem)->deleteDirectory(storage_path('framework/testing/disks/private_reviews'));foreach($quoteKeys as $id)Cache::forget('checkout:quote:'.$id);}
