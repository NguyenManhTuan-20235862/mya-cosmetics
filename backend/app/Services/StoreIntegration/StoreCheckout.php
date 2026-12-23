<?php
namespace App\Services\StoreIntegration;
use App\Models\{Cart,Order};
use App\Services\{PublicCheckout,StorefrontSession,StorefrontOrderLines,CouponService};
use App\Support\ShippingMethod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,DB,Log,RateLimiter};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
class StoreCheckout {
 private const CAP=999999999999;
 /** Dài hơn thời gian tối đa của một lượt gửi (3 lần thử × 15 giây, cộng lấy token). */
 private const NOT_RECEIVED_SECONDS=180;
 private const GUEST_KEY='guest-checkout-global';
 public function __construct(private readonly StorefrontSession $session,private readonly PublicCheckout $legacy,private readonly StoreClient $client,private readonly CouponService $coupons,private readonly StorefrontOrderLines $formatter){}
 private function hash(array $value):string{return hash('sha256',json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));}
 private function invalid(string $field,string $message):never{throw ValidationException::withMessages([$field=>$message]);}
 private function json(string $value):array{return json_decode($value,true,512,JSON_THROW_ON_ERROR);}
 private function encode(array $value):string{return json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
 private function money(mixed $value):int{if(!is_string($value)&&!is_int($value))$this->invalid('items','Số tiền chưa xác minh.');$value=(string)$value;if(!preg_match('/^(0|[1-9][0-9]{0,11})$/D',$value)||strlen($value)>12)$this->invalid('items','Số tiền vượt giới hạn thanh toán web.');return (int)$value;}
 public static function areas():array{return json_decode(file_get_contents(resource_path('data/store-administrative-areas.json')),true,512,JSON_THROW_ON_ERROR);}
 private function data(Request $r):array{
  $data=$this->legacy->input($r);$areas=self::areas();$p=$data['province'];$w=$data['ward'];
  $province=array_values(array_filter($areas['provinces'],fn($row)=>$row[1]===$p&&(!$r->filled('province_code')||$r->input('province_code')===$row[0])));if(count($province)!==1)$this->invalid('province','Chọn tỉnh/thành phố đúng danh mục hiện hành.');
  $ward=array_values(array_filter($areas['wards'],fn($row)=>$row[1]===$province[0][0]&&$row[2]===$w&&(!$r->filled('ward_code')||$r->input('ward_code')===$row[0])));if(count($ward)!==1)$this->invalid('ward','Chọn phường/xã đúng tỉnh/thành phố.');
  if(mb_strlen($data['receiver_name'])>120||mb_strlen($data['street'])>250||mb_strlen($data['customer_note']??'')>400)$this->invalid('receiver_name','Kiểm tra độ dài người nhận, địa chỉ và ghi chú.');
  $data['province_code']=$province[0][0];$data['ward_code']=$ward[0][0];return $data;
 }
 private function fee(array $data):int{$method=ShippingMethod::tryFrom($data['shipping_method']??'');if(!$method)$this->invalid('shipping_method','Chọn phương thức giao hàng.');$fee=config('store-integration.shipping_fees.'.$method->value);if($fee===null||$fee==='')$this->invalid('shipping_method','Phí giao hàng chưa được xác định. Vui lòng liên hệ shop.');return $this->money($fee);}
 private function quoteData(Request $r,array $data,bool $lockCoupon=false):array{
  abort_unless(StoreProjection::fresh(),503,'Dữ liệu cửa hàng chưa sẵn sàng. Vui lòng thử lại.');$fee=$this->fee($data);$ids=array_column($data['items'],'variant_id');
  $rows=DB::table('store_variant_mappings as m')->join('store_catalog_projections as p','p.store_product_id','=','m.store_product_id')->join('product_variants as v','v.id','=','m.origin_variant_id')->join('products as g','g.id','=','v.product_id')->whereIn('m.origin_variant_id',$ids)->select('m.origin_variant_id','m.store_product_id','p.sku','p.sale_price_vnd','p.active','p.stock_status','p.name','p.base_unit_name','v.product_id','g.name as product_name')->get()->keyBy('origin_variant_id');
  $lines=[];$items=[];$subtotal=0;foreach($data['items'] as $item){$row=$rows->get($item['variant_id']);if(!$row||!$row->active||!in_array($row->stock_status,['in','low'],true))$this->invalid('items','Hàng hóa không còn khả dụng.');$price=$this->money($row->sale_price_vnd);$quantity=$item['quantity'];if($price>intdiv(self::CAP,$quantity)||($subtotal+=$price*$quantity)>self::CAP)$this->invalid('items','Tổng tiền vượt giới hạn thanh toán web.');
   $lines[]=['storeProductId'=>$row->store_product_id,'sku'=>$row->sku,'quantity'=>$quantity,'expectedUnitPriceVnd'=>(string)$price];$items[]=['variant_id'=>$item['variant_id'],'product_id'=>$row->product_id,'product_name'=>$row->product_name,'variant_name'=>$row->base_unit_name,'sku'=>$row->sku,'quantity'=>$quantity,'unit_price'=>$price];}
  // Checkout validation never reserves stock. Store rechecks at acceptance.
  $validated=$this->client->validateCheckout($lines);$validatedRows=collect($validated['lines']??[])->keyBy('storeProductId');foreach($lines as $line){$row=$validatedRows->get($line['storeProductId']);if(!$row||($row['eligible']??false)!==true||($row['priceVnd']??null)!==$line['expectedUnitPriceVnd']||($row['sku']??null)!==$line['sku'])$this->invalid('items','Giá hoặc tồn kho đã thay đổi. Vui lòng tải lại giỏ.');}
  $coupon=empty($data['coupon_code'])?['coupon_id'=>null,'coupon_code'=>null,'discount_amount'=>0]:$this->coupons->quote($data['coupon_code'],$this->session->customer($r)?->id,$subtotal,$lockCoupon);
  $total=$subtotal-$coupon['discount_amount']+$fee;if($total>self::CAP)$this->invalid('items','Tổng tiền vượt giới hạn thanh toán web.');
  return ['lines'=>$lines,'items'=>$this->formatter->format($items),'subtotal'=>$subtotal,'shipping_fee'=>$fee,'total'=>$total]+$coupon;
 }
 public function quote(Request $r):array{
  $data=$this->data($r);try{$quote=$this->quoteData($r,$data);}catch(StoreRequestException $e){$this->unavailable();}$id=(string)Str::uuid();Cache::put('store-checkout:quote:'.$id,['principal'=>$this->session->principal($r),'fingerprint'=>$this->hash($data),'quote'=>$quote],now()->addMinutes(10));
  return ['quote_id'=>$id,'expires_at'=>now()->addMinutes(10)->toIso8601String(),'shipping_fee_status'=>'final','shipping_method'=>$data['shipping_method'],'shipping_method_label'=>ShippingMethod::from($data['shipping_method'])->label()]+collect($quote)->only(['subtotal','discount_amount','total','shipping_fee','items'])->all();
 }
 private function rejected():never{throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json(['message'=>'Cửa hàng từ chối đơn. Vui lòng cập nhật giỏ và thử lại.','code'=>'STORE_CHECKOUT_REJECTED'],409));}
 private function unavailable():never{abort(503,'Chưa xác minh được đơn tại cửa hàng. Vui lòng dùng cùng khóa để kiểm tra lại.');}
 private function lock(string $key):void{DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',[$key]);}
 public function create(Request $r):array{
  $r->validate(['request_key'=>'required|uuid','quote_id'=>'required|uuid']);$data=$this->data($r);$principal=$this->session->principal($r);$fingerprint=$this->hash($data);$key=strtolower($r->input('request_key'));
  $row=DB::transaction(function()use($r,$data,$principal,$fingerprint,$key){
   $this->lock('store-checkout:'.$principal);$old=DB::table('store_checkout_requests')->where('principal_hash',$principal)->where('request_key',$key)->first();if($old){abort_unless(hash_equals($old->fingerprint,$fingerprint),409,'Khóa đã dùng cho nội dung khác.');return $old;}
   abort_if(DB::table('store_checkout_requests')->where('principal_hash',$principal)->where('state','PENDING_RESULT')->exists(),503,'Đang chờ xác minh đơn trước.');
   $saved=Cache::get('store-checkout:quote:'.$r->input('quote_id'));abort_unless($saved&&hash_equals($saved['principal'],$principal)&&hash_equals($saved['fingerprint'],$fingerprint),409,'Bản tính tiền hết hạn hoặc đã thay đổi.');
   $user=$this->session->customer($r);if(!$user&&RateLimiter::tooManyAttempts(self::GUEST_KEY,(int)config('shop.guest_checkouts_per_hour')))throw new ThrottleRequestsException;
   $phone=preg_replace('/^\+84/','0',$data['receiver_phone']);$phoneHash=hash('sha256',$phone);$this->lock('checkout-phone:'.$phone);
   $pending=Order::whereIn('receiver_phone',[$phone,'+84'.substr($phone,1)])->where('status','new')->where('created_at','>=',now()->subDay())->count()+DB::table('store_checkout_requests as c')->leftJoin('store_order_projections as p',fn($join)=>$join->on('p.origin_order_id','=',DB::raw('c.origin_order_id::text')))->where('c.receiver_phone_hash',$phoneHash)->where('c.created_at','>=',now()->subDay())->where(fn($q)=>$q->where('c.state','PENDING_RESULT')->orWhere(fn($q)=>$q->where('c.state','CONFIRMED')->where('p.web_status','PENDING_CONFIRMATION')))->count();if($pending>=(int)config('shop.pending_orders_per_phone'))$this->invalid('receiver_phone','Đã có nhiều đơn đang chờ xác nhận.');
   $cart=$this->session->cart($r);$cart=Cart::whereKey($cart->id)->lockForUpdate()->firstOrFail();foreach($data['items'] as $item)abort_unless($cart->items()->where('variant_id',$item['variant_id'])->where('quantity','>=',$item['quantity'])->exists(),409,'Giỏ đã thay đổi.');
   // No network call inside the durable intent transaction. Store will check live price and stock on POST.
   $quote=$saved['quote'];abort_unless($this->fee($data)===$quote['shipping_fee'],409,'Phí giao đã thay đổi.');if($quote['coupon_id']){$coupon=$this->coupons->quote($quote['coupon_code'],$user?->id,$quote['subtotal'],true);abort_unless($coupon['coupon_id']===$quote['coupon_id']&&$coupon['discount_amount']===$quote['discount_amount'],409,'Coupon đã thay đổi.');}
   $id=(string)Str::uuid();$orderCode='WEB-'.$id;$receiver=['name'=>$data['receiver_name'],'phone'=>$data['receiver_phone'],'address'=>['line'=>$data['street'],'provinceCode'=>$data['province_code'],'wardCode'=>$data['ward_code']]];if(!empty($data['receiver_email']))$receiver['email']=$data['receiver_email'];
   $body=['schemaVersion'=>1,'originOrderId'=>$id,'originOrderCode'=>$orderCode,'receiver'=>$receiver,'lines'=>$quote['lines'],'discountVnd'=>(string)$quote['discount_amount'],'shippingFeeVnd'=>(string)$quote['shipping_fee'],'customerNote'=>$data['customer_note']??'','prepaidVnd'=>'0','expectedTotalVnd'=>(string)$quote['total']];if($quote['coupon_code'])$body['couponCode']=$quote['coupon_code'];
   $snapshot=['id'=>$id,'order_code'=>$orderCode,'receiver_name'=>$data['receiver_name'],'receiver_phone'=>$data['receiver_phone'],'receiver_email'=>$data['receiver_email']??null,'shipping_address'=>['province'=>$data['province'],'ward'=>$data['ward'],'street'=>$data['street']],'customer_note'=>$data['customer_note']??null,'coupon_code'=>$quote['coupon_code'],'shipping_fee_status'=>'final','shipping_method'=>$data['shipping_method'],'shipping_method_label'=>ShippingMethod::from($data['shipping_method'])->label(),'items'=>$quote['items']];
   DB::table('store_checkout_requests')->insert(['origin_order_id'=>$id,'principal_hash'=>$principal,'request_key'=>$key,'store_request_key'=>(string)Str::uuid(),'fingerprint'=>$fingerprint,'state'=>'PENDING_RESULT','user_id'=>$user?->id,'cart_id'=>$cart->id,'payload'=>$this->encode($body),'local_snapshot'=>$this->encode($snapshot),'receiver_phone_hash'=>$phoneHash,'created_at'=>now(),'updated_at'=>now()]);if($quote['coupon_id'])DB::table('store_coupon_holds')->insert(['origin_order_id'=>$id,'coupon_id'=>$quote['coupon_id'],'user_id'=>$user->id,'state'=>'HELD','created_at'=>now(),'updated_at'=>now()]);return DB::table('store_checkout_requests')->where('origin_order_id',$id)->first();
  },3);
  return $this->recover($row,true)??$this->unavailable();
 }
 /** Chỉ create() được gửi đơn; tra cứu ($send=false) trả null khi Store chưa có đơn. */
 private function recover(object $row,bool $send):?array{
  if($row->state==='REJECTED')$this->rejected();if($row->state==='CONFIRMED')return $this->resource($row);if(!StoreClient::enabled())$this->unavailable();
  $body=$this->json($row->payload);$result=null;
  try{$result=$this->client->getOrder($row->origin_order_id);}catch(StoreRequestException $e){if($e->status!==404)$this->unavailable();}
  if($result===null&&!$send)return null;
  if($result===null){
   // Đóng dấu ngay trước khi gửi để việc nền không từ chối một đơn đang được gửi.
   if(!DB::table('store_checkout_requests')->where('origin_order_id',$row->origin_order_id)->where('state','PENDING_RESULT')->update(['updated_at'=>now()]))return $this->recover(DB::table('store_checkout_requests')->where('origin_order_id',$row->origin_order_id)->first(),false);
   try{$result=$this->client->createOrder($body,$row->store_request_key);}catch(StoreRequestException $e){
   // Only a definitive Store rejection (not auth/timeout/rate/idempotency conflict) releases the durable hold.
   if(in_array($e->problemCode,['INVALID_REQUEST','UNKNOWN_SCHEMA_VERSION','SKU_NOT_FOUND','PRICE_CHANGED','STOCK_INSUFFICIENT','SKU_NOT_SELLABLE','PHONE_INVALID','CUSTOMER_FIELDS_REQUIRED','ADDRESS_INVALID','AMOUNT_INVALID','COUPON_INVALID','SHIPPING_FEE_REQUIRED','PREPAYMENT_UNVERIFIED'],true)&&in_array($e->status,[400,404,409,422],true)){
    $this->reject($row->origin_order_id,$e->problemCode);$this->rejected();}
   $this->unavailable();}}
  return $this->confirm($row,$result);
 }
 private function reject(string $id,string $code,?\DateTimeInterface $idleSince=null):bool{return DB::transaction(function()use($id,$code,$idleSince){$query=DB::table('store_checkout_requests')->where('origin_order_id',$id)->where('state','PENDING_RESULT');if($idleSince)$query->where('updated_at','<',$idleSince);if(!$query->update(['state'=>'REJECTED','rejection_code'=>$code,'updated_at'=>now()]))return false;StoreCouponLifecycle::reject($id);return true;});}
 private function confirm(object $row,array $result):array{
  $body=$this->json($row->payload);
  $subtotal=array_sum(array_map(fn($l)=>(int)$l['expectedUnitPriceVnd']*$l['quantity'],$body['lines']));
  if(($result['subtotalVnd']??null)!==(string)$subtotal||($result['originOrderId']??null)!==$row->origin_order_id||($result['totalVnd']??null)!==$body['expectedTotalVnd']||($result['prepaidVnd']??null)!=='0'||($result['shippingFeeVnd']??null)!==$body['shippingFeeVnd']||($result['discountVnd']??null)!==$body['discountVnd'])$this->unavailable();
  DB::transaction(function()use($row,$result){$current=DB::table('store_checkout_requests')->where('origin_order_id',$row->origin_order_id)->lockForUpdate()->first();if($current->state==='CONFIRMED')return;if($current->state!=='PENDING_RESULT')throw new \LogicException('Checkout result reconciliation required');StoreProjection::applyOrder($result);StoreCouponLifecycle::consume($row->origin_order_id);$latest=DB::table('store_order_projections')->where('origin_order_id',$row->origin_order_id)->first();StoreCouponLifecycle::applyProjection($this->json($latest->projection));
   $cart=Cart::whereKey($current->cart_id)->lockForUpdate()->first();if($cart){foreach($this->json($current->local_snapshot)['items'] as $item){$line=$cart->items()->where('variant_id',$item['variant_id'])->lockForUpdate()->first();if(!$line)continue;$left=max(0,$line->quantity-$item['quantity']);if($left)$line->update(['quantity'=>$left]);else $line->delete();}$cart->touch();}
   DB::table('store_checkout_requests')->where('origin_order_id',$row->origin_order_id)->update(['state'=>'CONFIRMED','confirmed_at'=>now(),'updated_at'=>now()]);if(!$current->user_id)DB::afterCommit(static fn()=>RateLimiter::hit(self::GUEST_KEY,3600));
   if(config('order-notifications.shop_email'))DB::afterCommit(static fn()=>\App\Jobs\SendNewWebsiteOrderEmail::dispatch($row->origin_order_id));
  },3);return $this->resource(DB::table('store_checkout_requests')->where('origin_order_id',$row->origin_order_id)->first());
 }
 public function result(Request $r,string $key):?array{$row=DB::table('store_checkout_requests')->where('principal_hash',$this->session->principal($r))->where('request_key',$key)->first();return $row?$this->recover($row,false):null;}
 /**
  * Việc nền: khách đóng trang sau khi mất phản hồi thì đơn vẫn phải có kết quả. Store có đơn thì chốt;
  * Store không có đơn và không còn lượt gửi nào thì từ chối, để khách đặt lại được và nhả lượt coupon.
  */
 public function settlePending():void{
  if(!StoreClient::enabled())return;
  $rows=DB::table('store_checkout_requests')->where('state','PENDING_RESULT')->where('updated_at','<',now()->subSeconds(20))->orderBy('updated_at')->limit(200)->get();if($rows->isEmpty())return;
  $idleSince=now()->subSeconds(self::NOT_RECEIVED_SECONDS);
  try{$found=$this->client->lookupOrders($rows->pluck('origin_order_id')->all());}catch(StoreRequestException $e){Log::warning('Store pending checkout lookup unavailable',['code'=>$e->problemCode]);return;}
  foreach($rows as $row){try{
   $result=$found[$row->origin_order_id]??null;
   if($result!==null){$this->confirm($row,$result);Log::info('Store pending checkout confirmed',['order'=>$row->origin_order_id]);}
   elseif($this->reject($row->origin_order_id,'STORE_NOT_RECEIVED',$idleSince))Log::info('Store pending checkout released',['order'=>$row->origin_order_id]);
  }catch(\Throwable $e){Log::warning('Store pending checkout unresolved',['order'=>$row->origin_order_id,'error'=>class_basename($e)]);}}
 }
 private function ownedRow(Request $r,string $id):?object{$query=DB::table('store_checkout_requests')->where('principal_hash',$this->session->principal($r))->where('origin_order_id',$id)->where('state','CONFIRMED');if(!$this->session->customer($r))$query->where('confirmed_at','>',now()->subDays(7));return $query->first();}
 public function owned(Request $r,string $id):?array{$row=$this->ownedRow($r,$id);return $row?$this->resource($row):null;}
 public function resource(object $row):array{
  $p=DB::table('store_order_projections')->where('origin_order_id',$row->origin_order_id)->first();if(!$p||!$p->verified)$this->unavailable();$projection=$this->json($p->projection);$snapshot=$this->json($row->local_snapshot);return $snapshot+['status'=>$p->web_status,'version'=>(string)$p->version,'can_cancel'=>($projection['canCancel']??false)===true,'created_at'=>\Carbon\Carbon::parse($row->created_at)->toIso8601String(),'subtotal'=>$this->money($projection['subtotalVnd']),'discount_amount'=>$this->money($projection['discountVnd']),'shipping_fee'=>$this->money($projection['shippingFeeVnd']),'total'=>$this->money($projection['totalVnd']),'history'=>[]];
 }
 public function cancel(Request $r,string $id):array{
  $data=$r->validate(['request_key'=>'required|uuid','expected_version'=>'required|string|regex:/^[1-9][0-9]{0,18}$/D']);$row=$this->ownedRow($r,$id);abort_unless($row,404);
  $row=DB::transaction(function()use($row,$data){$locked=DB::table('store_checkout_requests')->where('origin_order_id',$row->origin_order_id)->lockForUpdate()->first();$sameVersion=$locked->cancel_key&&$locked->cancel_version===$data['expected_version'];if($sameVersion&&$locked->cancel_key===$data['request_key'])return $locked;$current=$this->resource($locked);if($current['status']==='CANCELLED')return $locked;
   // Khách mở lại trang thì khóa mới; cùng phiên bản đơn thì dùng lại khóa đã gửi Store để không hủy hai lần.
   abort_unless($current['can_cancel']&&$current['version']===$data['expected_version'],409,'Đơn không còn được hủy.');DB::table('store_checkout_requests')->where('origin_order_id',$row->origin_order_id)->update(['cancel_key'=>$data['request_key'],'store_cancel_key'=>$sameVersion?$locked->store_cancel_key:(string)Str::uuid(),'cancel_version'=>$data['expected_version'],'updated_at'=>now()]);return DB::table('store_checkout_requests')->where('origin_order_id',$row->origin_order_id)->first();});
  try{$current=$this->client->getOrder($id);if(($current['webStatus']??null)!=='CANCELLED'){$this->client->cancelOrder($id,['expectedVersion'=>$row->cancel_version,'reason'=>'CUSTOMER_CANCELLED'],$row->store_cancel_key);$current=$this->client->getOrder($id);}DB::transaction(function()use($current){StoreProjection::applyOrder($current);},3);}catch(StoreRequestException $e){if(in_array($e->problemCode,['ORDER_VERSION_CHANGED','ORDER_CANCEL_BLOCKED'],true))abort(409,'Đơn đã thay đổi, vui lòng liên hệ shop.');$this->unavailable();}return $this->resource($row);
 }
}
