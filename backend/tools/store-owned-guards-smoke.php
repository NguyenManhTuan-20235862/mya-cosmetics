<?php
// Real Laravel services, Eloquent and Filament authorization; isolated DB only.
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models as M;
use App\Services\{InventoryService,OrderService,OrderStatusService,CatalogService,ProductCsvService,StoreOwnedWrites};
use App\Filament\Resources\{OrderResource,InventoryBatchResource,ProductResource,BrandResource,CategoryResource};
use App\Filament\Resources\OrderResource\Pages\ManageOrders;
use App\Filament\Resources\InventoryBatchResource\Pages\ManageInventoryBatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

if(config('app.env')!=='local'||!str_ends_with(DB::connection()->getDatabaseName(),'_test')) throw new RuntimeException('Isolated local _test database required.');
function checkGuard(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function rejectedGuard(callable $op):void{
 try{$op();}catch(HttpException $e){checkGuard($e->getStatusCode()===409&&str_contains($e->getMessage(),'STORE_OWNED_WRITE_BLOCKED'),'Wrong blocked response');return;}
 throw new RuntimeException('Store-owned write unexpectedly accepted');
}
$prior=config('store-integration.enabled',false);
$suffix=bin2hex(random_bytes(6));$denied=0;$exit=0;
DB::beginTransaction();
try{
 config(['store-integration.enabled'=>false]);
 $admin=(new M\User())->forceFill(['name'=>'Fixture guard admin','email'=>"guard-$suffix@example.test",'password'=>bin2hex(random_bytes(16)),'role'=>'admin','is_active'=>true]);$admin->save();
 $brand=M\Brand::create(['name'=>'Fixture brand','slug'=>"brand-$suffix",'is_active'=>true]);
 $category=M\Category::create(['name'=>'Fixture category','slug'=>"cat-$suffix",'is_active'=>true]);
 $product=M\Product::create(['name'=>'Fixture product','slug'=>"product-$suffix",'brand_id'=>$brand->id,'category_id'=>$category->id,'is_active'=>true]);
 $variant=$product->variants()->create(['sku'=>"GUARD-$suffix",'name'=>'Fixture variant','price'=>100000,'is_active'=>true]);
 $inventory=app(InventoryService::class);$orders=app(OrderService::class);$status=app(OrderStatusService::class);
 $batch=$inventory->receive(['variant_id'=>$variant->id,'batch_code'=>"GUARD-$suffix",'expiry_date'=>now()->addYear()->toDateString()],5,$admin->id);
 $input=['idempotency_key'=>(string)Str::uuid(),'receiver_name'=>'Fixture recipient','receiver_phone'=>'0901123456','province'=>'Fixture province','ward'=>'Fixture ward','street'=>'Fixture street','shipping_fee'=>20000,'items'=>[['variant_id'=>$variant->id,'quantity'=>1]]];
 $order=$orders->create($admin,$input);
 checkGuard($batch->quantity===5&&$order->status==='new','Legacy flag-off flow failed');
 $before=[M\InventoryBatch::count(),M\InventoryMovement::count(),M\Order::count(),M\OrderItem::count(),M\OrderStatusHistory::count(),M\Product::count(),M\ProductVariant::count(),M\Brand::count(),M\Category::count()];
 config(['store-integration.enabled'=>true]);
 checkGuard(StoreOwnedWrites::enabled(),'Flag not enabled');
 $ops=[
  fn()=>$inventory->receive(['variant_id'=>$variant->id,'batch_code'=>'blocked','expiry_date'=>now()->addYear()->toDateString()],1,$admin->id),
  fn()=>$inventory->move($batch,1,'adjust','Fixture',$admin->id),
  fn()=>$inventory->moveUnits($batch,['quantity'=>1],$admin->id),
  fn()=>$inventory->updateMetadata($batch,['batch_code'=>'blocked'],$admin->id),
  fn()=>$inventory->orderMovement($batch,-1,'sale',$order,$admin,'blocked'),
  fn()=>$orders->create($admin,$input),fn()=>$status->transition($admin,$order->id,'new','confirmed'),
  fn()=>$orders->note($admin,$order->id,'blocked'),fn()=>$orders->updateContact($admin,$order->id,$input),
  fn()=>$orders->adjust($admin,$order->id,$input),fn()=>$orders->settleShipping($admin,$order->id,['shipping_fee'=>1]),
  fn()=>$orders->createQuoted($admin,[],[],null,'final','blocked',''),
  fn()=>$batch->forceFill(['quantity'=>99])->saveQuietly(),
  fn()=>M\InventoryBatch::whereKey($batch->id)->update(['quantity'=>99]),
  fn()=>M\InventoryBatch::whereKey($batch->id)->increment('quantity'),
  fn()=>M\InventoryBatch::whereKey($batch->id)->delete(),
  fn()=>(new M\InventoryMovement())->forceFill(['batch_id'=>$batch->id,'change_qty'=>99])->saveQuietly(),
  fn()=>M\InventoryMovement::where('batch_id',$batch->id)->update(['change_qty'=>99]),
  fn()=>$order->forceFill(['status'=>'confirmed'])->saveQuietly(),
  fn()=>M\Order::whereKey($order->id)->update(['status'=>'confirmed']),
  fn()=>M\OrderItem::where('order_id',$order->id)->delete(),
  fn()=>M\OrderStatusHistory::where('order_id',$order->id)->delete(),
  fn()=>M\Product::create(['name'=>'blocked','slug'=>'blocked']),
  fn()=>$product->forceFill(['name'=>'blocked'])->saveQuietly(),
  fn()=>M\Product::whereKey($product->id)->update(['is_active'=>false]),
  fn()=>$variant->forceFill(['price'=>999])->saveQuietly(),
  fn()=>M\ProductVariant::query()->insert(['sku'=>'BLOCKED']),
  fn()=>$brand->forceFill(['name'=>'blocked'])->save(),
  fn()=>$category->forceFill(['parent_id'=>999])->save(),
  fn()=>M\Brand::create(['name'=>'blocked','slug'=>'blocked']),
  fn()=>M\Category::whereKey($category->id)->delete(),
  fn()=>app(CatalogService::class)->create($admin,[],[]),
  fn()=>app(ProductCsvService::class)->confirm($admin,'blocked')
 ];
 foreach($ops as $op){rejectedGuard($op);$denied++;}
 $product->refresh();$variant->refresh();$brand->refresh();$category->refresh();
 app(CatalogService::class)->update($admin,$product,['description'=>'Allowed website description']);
 app(CatalogService::class)->saveVariant($admin,$product,['compare_price'=>150000],$variant);
 $brand->update(['description'=>'Allowed brand content']);$category->update(['image_alt'=>'Allowed alt']);
 checkGuard($product->fresh()->description==='Allowed website description'&&(int)$variant->fresh()->compare_price===150000,'Website content denied');
 checkGuard($product->fresh()->name==='Fixture product'&&(int)$variant->fresh()->price===100000&&$order->fresh()->status==='new'&&$batch->fresh()->quantity===5,'Legacy history changed');
 $after=[M\InventoryBatch::count(),M\InventoryMovement::count(),M\Order::count(),M\OrderItem::count(),M\OrderStatusHistory::count(),M\Product::count(),M\ProductVariant::count(),M\Brand::count(),M\Category::count()];
 checkGuard($before===$after,'Legacy write altered row counts');
 $panel=\Filament\Facades\Filament::getPanel('admin');\Filament\Facades\Filament::setCurrentPanel($panel);\Filament\Facades\Filament::bootCurrentPanel();
 $admin->saveAppAuthenticationSecret(\Filament\Auth\MultiFactor\App\AppAuthentication::make()->generateSecret());
 Auth::login($admin);
 checkGuard(!OrderResource::canCreate()&&!InventoryBatchResource::canCreate()&&!InventoryBatchResource::canEdit($batch)&&!ProductResource::canCreate()&&!BrandResource::canCreate()&&!CategoryResource::canCreate()&&ProductResource::canEdit($product),'Wrong Filament authorization');
 $mappedId='mapped-guard-'.$suffix;$unverifiedId='unverified-guard-'.$suffix;
 foreach([$mappedId=>true,$unverifiedId=>false] as $id=>$verified) DB::table('store_order_projections')->insert(['origin_order_id'=>$id,'web_status'=>'DELIVERED','version'=>'7','projection'=>json_encode(['bookingCode'=>'FIXTURE-BK','storeBookingId'=>(string)Str::uuid(),'totalVnd'=>'123000','receiver'=>'PRIVATE_FIXTURE_DO_NOT_SHOW']), 'refreshed_at'=>now(),'verified'=>$verified]);
 // Runtime packages only: directly exercise Filament's resource/page authorization and registered action lists.
 $page=new ManageOrders();$stockPage=new ManageInventoryBatch();
 $mapped=collect($page->mappedStoreOrders())->keyBy('id');
 checkGuard($mapped[$mappedId]['total_vnd']==='123000'&&$mapped[$mappedId]['status']==='DELIVERED'&&$mapped[$unverifiedId]['total_vnd']===null&&$mapped[$unverifiedId]['status']===null&&!str_contains(json_encode($mapped),'PRIVATE_FIXTURE_DO_NOT_SHOW'),'Mapped order read-only projection incorrect');
 checkGuard((new ReflectionMethod($page,'getHeaderActions'))->invoke($page)===[]&&(new ReflectionMethod($stockPage,'getHeaderActions'))->invoke($stockPage)===[],'Legacy Filament write actions remain');
 config(['store-integration.enabled'=>false]);
 $inventory->move($batch->fresh(),1,'adjust','Legacy still enabled off',$admin->id);
 $status->transition($admin,$order->id,'new','confirmed');
 checkGuard($order->fresh()->status==='confirmed'&&$batch->fresh()->quantity===5,'Legacy flag-off transition failed');
 echo json_encode(['ok'=>true,'denied'=>$denied,'legacyOff'=>true,'webContent'=>true,'historyUnchanged'=>true,'filament'=>true],JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){
 $exit=1;fwrite(STDERR,get_class($e).': '.$e->getMessage().PHP_EOL);
}finally{
 DB::rollBack();config(['store-integration.enabled'=>$prior]);
}
exit($exit);
