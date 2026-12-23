<?php
// All fixtures are rolled back. This tests schema/models, not an HTTP checkout.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\App\Services\StoreOwnedWrites::assertLocal('legacy data tool');

use App\Models\Address;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function verify(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
function deny(string $label, callable $callback, string $state): void {
    DB::beginTransaction();
    try { $callback(); }
    catch (QueryException $exception) {
        DB::rollBack();
        verify(($exception->errorInfo[0] ?? null) === $state, "Wrong SQLSTATE: $label");
        $GLOBALS['rejected']++;
        return;
    } catch (Throwable $exception) { DB::rollBack(); throw $exception; }
    DB::rollBack();
    throw new RuntimeException("Invalid write accepted: $label");
}

$rejected = 0;
DB::beginTransaction();
try {
    $suffix = bin2hex(random_bytes(6));
    $user = User::create(['name'=>'Commerce test','email'=>"$suffix@example.test",'password'=>Str::random(32),
        'gender'=>'other','skin_concerns'=>['mụn','nhạy cảm']]);
    $otherUser = User::create(['name'=>'Other user','email'=>"other-$suffix@example.test",'password'=>Str::random(32)]);
    verify($user->refresh()->skin_concerns === ['mụn','nhạy cảm'], 'Profile TEXT[] round trip');
    $addressData = ['user_id'=>$user->id,'receiver_name'=>'Test customer','phone'=>'0900000000',
        'province'=>'Test province','ward'=>'Test ward','street'=>'1 Test Street','is_default'=>true];
    $address = Address::create($addressData);
    $oauth = $user->oauthAccounts()->create(['provider'=>'google','provider_id'=>$suffix]);
    $cart = Cart::create(['user_id'=>$user->id]);
    $guest = Cart::create(['session_id'=>hash('sha256',$suffix)]);
    $product = Product::create(['name'=>'Commerce product','slug'=>"commerce-$suffix"]);
    $variant = $product->variants()->create(['sku'=>"COMMERCE-$suffix",'name'=>'100ml','price'=>100000]);
    $otherProduct = Product::create(['name'=>'Other product','slug'=>"other-commerce-$suffix"]);
    $otherVariant = $otherProduct->variants()->create(['sku'=>"OTHER-COMMERCE-$suffix",'name'=>'200ml','price'=>200000]);
    $item = $cart->items()->create(['variant_id'=>$variant->id,'quantity'=>2]);
    $user->wishlistProducts()->attach($product->id);
    verify($user->wishlistProducts()->count() === 1 && $product->wishlistUsers()->count() === 1, 'Wishlist pivot relations');
    $coupon = Coupon::create(['code'=>"SAVE-$suffix",'type'=>'percent','value'=>10,'usage_limit'=>100]);
    $otherCoupon = Coupon::create(['code'=>"OTHER-$suffix",'type'=>'fixed','value'=>10000]);
    $shipping = ['province'=>$address->province,'district'=>null,'ward'=>$address->ward,'street'=>$address->street];
    $orderData = ['order_code'=>"ORDER-$suffix",'user_id'=>$user->id,'coupon_id'=>$coupon->id,'coupon_code'=>$coupon->code,
        'receiver_name'=>$address->receiver_name,'receiver_phone'=>$address->phone,'shipping_address'=>$shipping,
        'subtotal'=>200000,'discount_amount'=>20000,'shipping_fee'=>30000,'total'=>210000,'idempotency_key'=>(string)Str::uuid()];
    $order = new Order(); $order->forceFill($orderData)->save();
    $lineData = ['product_id'=>$product->id,'variant_id'=>$variant->id,'product_name'=>$product->name,
        'variant_name'=>$variant->name,'sku'=>$variant->sku,'unit_price'=>100000,'quantity'=>2];
    $line = $order->items()->make(); $line->forceFill($lineData)->save();
    verify((int)$line->refresh()->line_total === 200000, 'Generated line total');
    $history = $order->statusHistory()->make(); $history->forceFill(['status'=>'new','changed_by'=>null])->save();
    $usage = $order->couponUsage()->make(); $usage->forceFill(['coupon_id'=>$coupon->id,'user_id'=>$user->id,'used_at'=>now()])->save();
    $coupon->forceFill(['used_count'=>1])->save();
    $loyalty = $user->loyaltyTransactions()->make(); $loyalty->forceFill(['points'=>10,'reason'=>'order_completed','order_id'=>$order->id])->save();
    $user->forceFill(['loyalty_points'=>10])->save();
    $batch = DB::table('inventory_batches')->insertGetId(['variant_id'=>$variant->id,'batch_code'=>$suffix,'expiry_date'=>'2028-01-01']);
    $wrongBatch = DB::table('inventory_batches')->insertGetId(['variant_id'=>$otherVariant->id,'batch_code'=>$suffix,'expiry_date'=>'2028-01-01']);
    DB::table('order_items')->where('id',$line->id)->update(['batch_id'=>$batch]);
    $saleData = ['batch_id'=>$batch,'change_qty'=>-1,'reason'=>'sale','order_id'=>$order->id,'operation_key'=>'commerce-sale-test'];

    $guestData = $orderData;
    $guestData['order_code'] = "GUEST-$suffix"; $guestData['user_id'] = null;
    $guestData['coupon_id'] = null; $guestData['coupon_code'] = null;
    $guestData['idempotency_key'] = (string)Str::uuid();
    $guestOrder = new Order(); $guestOrder->forceFill($guestData)->save();
    $guestLine = $guestOrder->items()->make(); $guestLine->forceFill($lineData)->save();
    verify($guestOrder->refresh()->status === 'new' && $guestOrder->user_id === null, 'Guest order without payment');
    foreach (['payment_method','is_paid','paid_at'] as $field) {
        verify(!\Illuminate\Support\Facades\Schema::hasColumn('orders',$field), "Unexpected payment field $field");
    }
    verify(!\Illuminate\Support\Facades\Schema::hasTable('payments'), 'Unexpected payments table');
    $address->update(['street'=>'Changed address']);
    $product->update(['name'=>'Changed product']);
    $variant->update(['price'=>999999,'name'=>'Changed variant']);
    verify($order->refresh()->shipping_address['street']==='1 Test Street', 'Address snapshot changed');
    verify($line->refresh()->product_name==='Commerce product' && $line->variant_name==='100ml' && (int)$line->unit_price===100000, 'Product/price snapshot changed');
    echo "PASS: account profiles, addresses, OAuth, guest/user carts, wishlist, guest/user orders without payment, generated line totals, independent source snapshots\n";

    $reviewData = ['product_id'=>$product->id,'user_id'=>$user->id,'order_id'=>$order->id,'order_item_id'=>$line->id,'rating'=>5];
    $cases = [
        ['two default addresses',fn()=>Address::create($addressData),'23505'],
        ['blank address',fn()=>DB::table('addresses')->where('id',$address->id)->update(['street'=>' ']),'23514'],
        ['duplicate OAuth identity',fn()=>DB::table('user_oauth_accounts')->insert(['user_id'=>$otherUser->id,'provider'=>'google','provider_id'=>$suffix]),'23505'],
        ['unsupported Zalo provider',fn()=>DB::table('user_oauth_accounts')->where('id',$oauth->id)->update(['provider'=>'zalo']),'23514'],
        ['negative points balance',fn()=>DB::table('users')->where('id',$user->id)->update(['loyalty_points'=>-1]),'23514'],
        ['invalid gender',fn()=>DB::table('users')->where('id',$user->id)->update(['gender'=>'unknown']),'23514'],
        ['cart without owner',fn()=>DB::table('carts')->insert(['id'=>(string)Str::uuid()]),'23514'],
        ['cart with two owners',fn()=>DB::table('carts')->insert(['user_id'=>$user->id,'session_id'=>hash('sha256','other')]),'23514'],
        ['duplicate user cart',fn()=>DB::table('carts')->insert(['user_id'=>$user->id]),'23505'],
        ['duplicate guest cart',fn()=>DB::table('carts')->insert(['session_id'=>hash('sha256',$suffix)]),'23505'],
        ['invalid guest token hash',fn()=>DB::table('carts')->insert(['session_id'=>'raw-token']),'23514'],
        ['zero cart quantity',fn()=>DB::table('cart_items')->where('id',$item->id)->update(['quantity'=>0]),'23514'],
        ['duplicate cart SKU',fn()=>DB::table('cart_items')->insert(['cart_id'=>$cart->id,'variant_id'=>$variant->id,'quantity'=>1]),'23505'],
        ['duplicate wishlist',fn()=>DB::table('wishlists')->insert(['user_id'=>$user->id,'product_id'=>$product->id]),'23505'],
        ['coupon code insensitive unique',fn()=>DB::table('coupons')->insert(['code'=>strtolower($coupon->code),'type'=>'fixed','value'=>1]),'23505'],
        ['coupon percent above 100',fn()=>DB::table('coupons')->where('id',$coupon->id)->update(['value'=>101]),'23514'],
        ['coupon negative value',fn()=>DB::table('coupons')->where('id',$coupon->id)->update(['value'=>-1]),'23514'],
        ['coupon fractional VND',fn()=>DB::table('coupons')->where('id',$otherCoupon->id)->update(['value'=>0.5]),'23514'],
        ['coupon usage above limit',fn()=>DB::table('coupons')->where('id',$coupon->id)->update(['used_count'=>101]),'23514'],
        ['coupon invalid dates',fn()=>DB::table('coupons')->where('id',$coupon->id)->update(['starts_at'=>'2028-01-02','ends_at'=>'2028-01-01']),'23514'],
        ['order wrong total',fn()=>DB::table('orders')->where('id',$order->id)->update(['total'=>1]),'23514'],
        ['order excess discount',fn()=>DB::table('orders')->where('id',$order->id)->update(['discount_amount'=>200001,'total'=>29999]),'23514'],
        ['order unknown status',fn()=>DB::table('orders')->where('id',$order->id)->update(['status'=>'unknown']),'23514'],
        ['order negative shipping fee',fn()=>DB::table('orders')->where('id',$order->id)->update(['shipping_fee'=>-1,'total'=>179999]),'23514'],
        ['order invalid delivery dates',fn()=>DB::table('orders')->where('id',$order->id)->update(['shipped_at'=>'2028-01-02','delivered_at'=>'2028-01-01']),'23514'],
        ['order missing address key',fn()=>DB::table('orders')->where('id',$order->id)->update(['shipping_address'=>json_encode(['province'=>'Test','street'=>'Test'])]),'23514'],
        ['order null address field',fn()=>DB::table('orders')->where('id',$order->id)->update(['shipping_address'=>json_encode(['province'=>null,'ward'=>'Test','street'=>'Test'])]),'23514'],
        ['duplicate order code',fn()=>DB::table('orders')->insert([...$orderData,'shipping_address'=>json_encode($shipping),'idempotency_key'=>(string)Str::uuid()]),'23505'],
        ['duplicate checkout key',fn()=>DB::table('orders')->insert([...$orderData,'shipping_address'=>json_encode($shipping),'order_code'=>"DUP-$suffix"]),'23505'],
        ['order wrong variant product',fn()=>DB::table('order_items')->where('id',$line->id)->update(['variant_id'=>$otherVariant->id,'batch_id'=>null]),'23503'],
        ['order wrong batch variant',fn()=>DB::table('order_items')->where('id',$line->id)->update(['batch_id'=>$wrongBatch]),'23503'],
        ['zero order quantity',fn()=>DB::table('order_items')->where('id',$line->id)->update(['quantity'=>0]),'23514'],
        ['negative unit price',fn()=>DB::table('order_items')->where('id',$line->id)->update(['unit_price'=>-1]),'23514'],
        ['wrong usage coupon',fn()=>DB::table('coupon_usages')->where('id',$usage->id)->update(['coupon_id'=>$otherCoupon->id]),'23503'],
        ['duplicate coupon usage',fn()=>DB::table('coupon_usages')->insert(['coupon_id'=>$coupon->id,'order_id'=>$order->id,'user_id'=>$user->id]),'23505'],
        ['unknown history status',fn()=>DB::table('order_status_history')->where('id',$history->id)->update(['status'=>'unknown']),'23514'],
        ['sale without order',fn()=>DB::table('inventory_movements')->insert([...$saleData,'order_id'=>null]),'23514'],
        ['sale positive quantity',fn()=>DB::table('inventory_movements')->insert([...$saleData,'change_qty'=>1]),'23514'],
        ['review before delivery',fn()=>DB::table('reviews')->insert($reviewData),'23514'],
        ['loyalty zero change',fn()=>DB::table('loyalty_transactions')->insert(['user_id'=>$user->id,'points'=>0,'reason'=>'adjust']),'23514'],
        ['loyalty positive redeem',fn()=>DB::table('loyalty_transactions')->insert(['user_id'=>$user->id,'points'=>1,'reason'=>'redeem','order_id'=>$order->id]),'23514'],
        ['loyalty negative reward',fn()=>DB::table('loyalty_transactions')->insert(['user_id'=>$user->id,'points'=>-1,'reason'=>'order_completed','order_id'=>$order->id]),'23514'],
        ['loyalty reward without order',fn()=>DB::table('loyalty_transactions')->insert(['user_id'=>$user->id,'points'=>1,'reason'=>'order_completed']),'23514'],
        ['loyalty wrong order owner',fn()=>DB::table('loyalty_transactions')->insert(['user_id'=>$otherUser->id,'points'=>1,'reason'=>'order_completed','order_id'=>$order->id]),'23503'],
        ['delete used coupon',fn()=>DB::table('coupons')->where('id',$coupon->id)->delete(),'23503'],
        ['delete purchased variant',fn()=>DB::table('product_variants')->where('id',$variant->id)->delete(),'23503'],
        ['delete order with ledger',fn()=>DB::table('orders')->where('id',$order->id)->delete(),'23503'],
    ];
    foreach ($cases as [$label,$callback,$state]) { deny($label,$callback,$state); }
    DB::table('orders')->where('id',$order->id)->update(['status'=>'delivered','delivered_at'=>now()]);
    $delivered = $order->statusHistory()->make(); $delivered->forceFill(['status'=>'delivered','changed_by'=>null])->save();
    $review = new Review(); $review->forceFill($reviewData + ['image_paths'=>['reviews/'.str_repeat('a',90).'.png']])->save();
    verify($review->refresh()->rating===5 && strlen($review->image_paths[0])>80, 'Review casts');
    verify($product->reviewStats()->firstOrFail()->rating_count===0, 'Unapproved review counted');
    $review->forceFill(['is_approved'=>true])->save();
    $stats = $product->reviewStats()->firstOrFail();
    verify($stats->rating_count===1 && $stats->rating_avg==='5.00', 'Derived review stats');
    deny('duplicate purchase review',fn()=>DB::table('reviews')->insert($reviewData),'23505');
    deny('invalid review rating',fn()=>DB::table('reviews')->where('id',$review->id)->update(['rating'=>6]),'23514');
    deny('wrong review buyer',fn()=>DB::table('reviews')->insert([...$reviewData,'user_id'=>$otherUser->id]),'23503');
    deny('wrong review product',fn()=>DB::table('reviews')->insert([...$reviewData,'product_id'=>$otherProduct->id]),'23503');
    deny('review without purchase',fn()=>DB::table('reviews')->insert([...$reviewData,'order_item_id'=>null]),'23514');
    deny('delete reviewed purchase line',fn()=>DB::table('order_items')->where('id',$line->id)->delete(),'23503');
    echo "PASS: $rejected commerce invalid writes rejected; reviews require delivered orders, correct buyer and purchased product; approved ratings derived correctly\n";

    // Coupon/user composite FK is deferred so deleting a user can null history references.
    deny('wrong coupon usage buyer',function () use ($usage,$otherUser) {
        DB::table('coupon_usages')->where('id',$usage->id)->update(['user_id'=>$otherUser->id]);
        DB::statement('SET CONSTRAINTS coupon_usage_order_user_fk IMMEDIATE');
    },'23503');
    DB::table('addresses')->where('id',$address->id)->delete();
    verify($order->refresh()->shipping_address['street']==='1 Test Street', 'Deleting address lost order snapshot');
    $cart->delete();
    verify(!DB::table('cart_items')->where('id',$item->id)->exists(), 'Cart item cascade');
    verify($order->exists && $order->items()->count()===1, 'Cart deletion changed order');
    DB::table('orders')->where('id',$guestOrder->id)->delete();
    verify(!DB::table('order_items')->where('id',$guestLine->id)->exists(), 'Unused order item cascade');
    echo "PASS: snapshot survives address deletion; deleting cart leaves order intact; order-item cascade; deferred usage ownership\n";
} catch (Throwable $exception) {
    $failure = $exception;
    fwrite(STDERR,get_class($exception).': '.$exception->getMessage()."\n".$exception->getTraceAsString()."\n");
} finally {
    DB::rollBack();
}
if (isset($failure)) { exit(1); }
echo "PASS: commerce suite complete, $rejected invalid writes rejected, all fixtures rolled back\n";
