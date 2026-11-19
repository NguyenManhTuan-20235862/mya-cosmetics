<?php
if (!is_file(__DIR__.'/../database/seeders/Demo/DemoContext.php')) { fwrite(STDERR, "Legacy demo fixtures were removed. Use php artisan db:seed for admin and categories.\n"); exit(1); }
// Read-only validation of the default demo fixture. No new orders, users or stock movements.
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Database\Seeders\Demo\DemoContext;
use App\Models as M;
use Illuminate\Support\Facades\{DB,Hash,Crypt,Storage};
DemoContext::guard();
function demoAssert(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
if(in_array('--repeat',$argv,true)){
    // Compare hashes without printing customer/order contents or password hashes.
    $tables=['users','addresses','brands','categories','products','product_variants','product_images','inventory_batches','inventory_movements','orders','order_items','order_status_history','coupons','coupon_usages','reviews','posts','banners','contact_messages','carts','cart_items','wishlists','audit_logs','guest_order_access','shop_settings'];
    $snapshot=function()use($tables){$hashes=[];foreach($tables as $table){$rows=DB::table($table)->get()->map(fn($r)=>json_encode($r,JSON_THROW_ON_ERROR))->sort()->values()->all();$hashes[$table]=hash('sha256',json_encode($rows));}return $hashes;};
    $before=$snapshot();$exit=\Illuminate\Support\Facades\Artisan::call('db:seed',['--class'=>\Database\Seeders\Demo\DemoDatabaseSeeder::class,'--force'=>true]);
    demoAssert($exit===0,'Repeated seeder failed');demoAssert($before===$snapshot(),'Repeat changed existing DB data or added duplicate rows');
    echo "PASS: repeated seed left all business tables, balances, timestamps and audit rows unchanged.\n";
}
$records=M\AuditLog::where('action','demo.seed.created')->get();$ids=[];
foreach($records as $r){if(str_starts_with($r->changes['scope']??'',DemoContext::VERSION.':'))$ids[$r->entity][]=$r->entity_id;}
foreach($ids as &$list)$list=array_values(array_unique($list));unset($list);
$expected=['users'=>23,'brands'=>8,'categories'=>12,'products'=>36,'product_images'=>100,'inventory_batches'=>120,'banners'=>4,'posts'=>15,'coupons'=>8,'orders'=>61,'reviews'=>24,'contact_messages'=>20,'addresses'=>30,'carts'=>10];$counts=[];
foreach($expected as $table=>$n){$counts[$table]=DB::table($table)->whereIn('id',$ids[$table]??[])->count();demoAssert($counts[$table]===$n,"Default fixture count mismatch: $table (expected $n, got {$counts[$table]}).");}
$variants=M\ProductVariant::whereIn('product_id',$ids['products'])->get();$counts['variants']=$variants->count();demoAssert($counts['variants']===90,'SKU count');
$orders=M\Order::whereIn('id',$ids['orders'])->with(['items','statusHistory','user'])->get();
$wanted=['new'=>12,'confirmed'=>9,'packing'=>6,'shipping'=>6,'delivered'=>20,'cancelled'=>5,'returned'=>3];
foreach($wanted as $status=>$n)demoAssert($orders->where('status',$status)->count()===$n,'Order status distribution: '.$status);
demoAssert($orders->whereNull('user_id')->count()===20,'Guest order count');
demoAssert($orders->where('shipping_fee_status','pending')->count()===8,'Pending shipping count');
foreach($orders as $order){
    demoAssert((int)$order->items->sum('line_total')===(int)$order->subtotal,'Order item/subtotal mismatch');
    demoAssert((int)$order->total===(int)$order->subtotal-(int)$order->discount_amount+(int)$order->shipping_fee,'Order total mismatch');
    demoAssert($order->statusHistory->last()->status===$order->status,'Last history/status mismatch');
    demoAssert($order->created_at->lte(now()) && $order->updated_at->lte(now()),'Future order timestamp');
}
$counts['order_lines']=$orders->sum(fn($o)=>$o->items->count());
$counts['status_history']=DB::table('order_status_history')->whereIn('order_id',$ids['orders'])->count();
demoAssert($orders->contains(fn($o)=>$o->items->groupBy('variant_id')->contains(fn($rows)=>$rows->pluck('batch_id')->filter()->unique()->count()>1)),'No FEFO multi-lot order');
$badStock=DB::table('inventory_batches as b')->whereIn('b.id',$ids['inventory_batches'])->whereRaw('b.quantity <> COALESCE((SELECT SUM(m.change_qty) FROM inventory_movements m WHERE m.batch_id=b.id),0)')->count();
demoAssert($badStock===0,'Stock ledger differs from batch quantities');
$counts['inventory_movements']=DB::table('inventory_movements')->whereIn('batch_id',$ids['inventory_batches'])->count();
$counts['coupon_usages']=DB::table('coupon_usages')->whereIn('coupon_id',$ids['coupons'])->count();demoAssert($counts['coupon_usages']===16,'Coupon usage count');
foreach(M\Coupon::whereIn('id',$ids['coupons'])->get() as $coupon)demoAssert($coupon->used_count===$coupon->usages()->count(),'Coupon counter mismatch');
$limit=M\Coupon::where('code','DEMO-LIMIT')->firstOrFail();demoAssert($limit->used_count===$limit->usage_limit,'Coupon exhausted scenario missing');
$customers=M\User::whereIn('id',$ids['users'])->where('role','customer')->get();
foreach($customers as $customer){demoAssert($customer->addresses()->where('is_default',true)->count()===1,'Default address count');demoAssert(Hash::check(config('demo.password'),$customer->password),'Demo password differs from configured environment password');}
$counts['wishlist']=DB::table('wishlists')->whereIn('user_id',$ids['users'])->count();demoAssert($counts['wishlist']===50,'Wishlist count');
demoAssert($customers->firstWhere('email','demo.customer01@example.test')->wishlistProducts()->count()===15,'Wishlist pagination scenario');
$reviews=M\Review::whereIn('id',$ids['reviews'])->with(['order','orderItem'])->get();demoAssert($reviews->where('is_approved',true)->count()===18,'Approved review count');
foreach($reviews as $review)demoAssert($review->order->status==='delivered' && $review->order->user_id===$review->user_id && $review->orderItem->product_id===$review->product_id,'Review purchase ownership');
$catalog=app(\App\Services\PublicCatalog::class);$page=$catalog->products(['q'=>'demo','page'=>1]);demoAssert($page['meta']['total']>=30 && $page['meta']['last_page']>=3,'Live catalog pagination');
$sample=$catalog->detail('demo-product-01');demoAssert(count($sample['variants'])>=2 && count($sample['gallery'])===2,'Live product gallery/variants');
$counts['public_products']=$page['meta']['total'];
foreach([1,2] as $number){
    $secret=Crypt::decryptString(json_decode(Storage::disk('local')->get('demo/'.DemoContext::VERSION.'-guest-'.$number.'.json'),true)['encrypted_token']);
    $cart=M\Cart::where('session_id',hash('sha256',$secret))->firstOrFail();demoAssert($cart->items()->count()===2,'Guest cart fixture missing');
    $request=\Illuminate\Http\Request::create('/','GET',[],['mya_guest'=>$secret]);$request->setUserResolver(fn()=>null);
    $row=DB::table('guest_order_access')->where('secret_hash',hash('sha256',$secret))->whereIn('order_id',$ids['orders'])->first();
    demoAssert($row!==null,'Guest access missing');app(\App\Services\PublicCheckout::class)->owned($request,$row->order_id);
    $other=\Illuminate\Http\Request::create('/','GET',[],['mya_guest'=>bin2hex(random_bytes(32))]);$other->setUserResolver(fn()=>null);
    try{app(\App\Services\PublicCheckout::class)->owned($other,$row->order_id);throw new RuntimeException('Guest isolation failed');}catch(\Illuminate\Database\Eloquent\ModelNotFoundException){}
}
echo "PASS: default counts, ledger/money/history, FEFO, coupons, review ownership, live catalog, guest access isolation.\n";
echo json_encode($counts,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
