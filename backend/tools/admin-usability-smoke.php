<?php
require __DIR__.'/../vendor/autoload.php';$app=require __DIR__.'/../bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('local')){fwrite(STDERR,"Local only.\n");exit(1);}
set_exception_handler(function(\Throwable $error){fwrite(STDERR,'FAIL: '.$error->getMessage()."\n");exit(1);});
use App\Models as M;
use App\Services\{OrderService,InventoryService,PublicCatalog};
use App\Filament\Support\{CatalogChoices,BannerDestination};
use App\Filament\Resources\{ProductResource,InventoryBatchResource};
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use Illuminate\Support\Facades\{Auth,DB};
use Illuminate\Support\Str;
use Livewire\Livewire;
function uxCheck(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
function uxReject(callable $action):void{try{$action();}catch(\Illuminate\Validation\ValidationException|\Symfony\Component\HttpKernel\Exception\HttpException){return;}throw new RuntimeException('Expected rejection.');}
$panel=\Filament\Facades\Filament::getPanel('admin');\Filament\Facades\Filament::setCurrentPanel($panel);\Filament\Facades\Filament::bootCurrentPanel();
$suffix=bin2hex(random_bytes(6));$uploads=[];
M\Banner::creating(function($banner)use(&$uploads){$uploads[]=$banner->image_path;});
DB::beginTransaction();
try{
    $admin=M\User::where('role','admin')->where('is_active',true)->firstOrFail();Auth::guard('web')->setUser($admin);
    $staff=(new M\User())->forceFill(['name'=>'UX staff','email'=>'ux-'.$suffix.'@example.test','password'=>bin2hex(random_bytes(20)),'role'=>'staff','is_active'=>true]);$staff->save();
    $product=M\Product::create(['name'=>'UX <script> '.$suffix,'slug'=>'ux-'.$suffix,'is_active'=>true]);
    $variant=$product->variants()->create(['name'=>'Đỏ gạch','sku'=>'UX-'.$suffix,'price'=>100000,'is_active'=>true]);
    $stock=app(InventoryService::class);$batch=$stock->receive(['variant_id'=>$variant->id,'batch_code'=>'UX-'.$suffix,'expiry_date'=>now()->addYear()->toDateString()],20,$admin->id);
    $orders=app(OrderService::class);
    $order=$orders->create($admin,['idempotency_key'=>(string)Str::uuid(),'receiver_name'=>'UX test','receiver_phone'=>'0900000001','province'=>'Test','ward'=>'Test','street'=>'Test','shipping_fee'=>0,'items'=>[['variant_id'=>$variant->id,'quantity'=>2]]]);
    $order->forceFill(['shipping_fee_status'=>'pending','shipping_method'=>'inner_city','shipping_method_label'=>'Giao nội thành'])->save();$items=$order->items()->orderBy('id')->get()->toArray();$revision=$orders->revision($order);
    $list=Livewire::actingAs($admin)->test(\App\Filament\Resources\OrderResource\Pages\ManageOrders::class);
    $list->set('tableFilters.pending_shipping.isActive',true);
    uxCheck($list->instance()->getFilteredTableQuery()->whereKey($order->id)->exists(),'Pending shipping filter did not find order.');
    $variant->update(['price'=>200000]);
    $input=['expected_revision'=>$revision,'shipping_fee'=>25000,'reason'=>'Chốt phí giao đã thỏa thuận'];
    uxReject(fn()=>$orders->settleShipping($staff,$order->id,$input));
    $result=$orders->settleShipping($admin,$order->id,$input);
    uxCheck((int)$result->subtotal===200000 && (int)$result->total===225000 && $result->shipping_fee_status==='final' && $result->status==='new','Shipping changed snapshots/status.');
    uxCheck($result->items()->orderBy('id')->get()->toArray()===$items && $batch->fresh()->quantity===20,'Shipping repriced items or changed stock.');
    uxReject(fn()=>$orders->settleShipping($admin,$order->id,$input));
    $history=$result->statusHistory()->count();$input['expected_revision']=$orders->revision($result);
    $orders->settleShipping($admin,$order->id,$input);uxCheck($result->statusHistory()->count()===$history,'Repeated fee created duplicate history.');
    $orders->settleShipping($admin,$order->id,array_replace($input,['shipping_fee'=>0]));
    uxCheck((int)$order->fresh()->total===200000 && $order->fresh()->shipping_fee_status==='final','Free shipping not explicit final.');
    config(['shop.coupons_enabled'=>true]);
    $buyer=(new M\User())->forceFill(['name'=>'UX buyer','email'=>'ux-buyer-'.$suffix.'@example.test','password'=>bin2hex(random_bytes(20)),'role'=>'customer','is_active'=>true]);$buyer->save();
    $coupon=app(\App\Services\CouponService::class)->save($admin,['code'=>'UX-'.$suffix,'type'=>'percent','value'=>10,'min_order'=>0,'usage_limit'=>1,'per_user_limit'=>1,'is_active'=>true]);
    $discounted=$orders->create($admin,['idempotency_key'=>(string)Str::uuid(),'receiver_name'=>'UX buyer','receiver_phone'=>'0900000001','province'=>'Test','ward'=>'Test','street'=>'Test','shipping_fee'=>0,'user_id'=>$buyer->id,'coupon_code'=>$coupon->code,'items'=>[['variant_id'=>$variant->id,'quantity'=>1]]]);
    $orders->settleShipping($admin,$discounted->id,['expected_revision'=>$orders->revision($discounted),'shipping_fee'=>15000,'reason'=>'Coupon snapshot test']);
    $discounted->refresh();
    uxCheck((int)$discounted->discount_amount===20000 && (int)$discounted->total===195000 && $coupon->fresh()->used_count===0 && !$discounted->couponUsage()->exists(),'Shipping changed discount or consumed coupon.');
    $movement=['reason'=>'export','quantity'=>5,'note'=>'Xuất ngoài đơn thử','operation_key'=>'ux:'.$suffix];
    $stock->moveUnits($batch,$movement,$staff->id);$stock->moveUnits($batch,$movement,$staff->id);uxCheck($batch->fresh()->quantity===15,'Positive quantity/replay failed.');
    uxReject(fn()=>$stock->moveUnits($batch,array_replace($movement,['quantity'=>999,'operation_key'=>'ux:over:'.$suffix]),$admin->id));
    uxReject(fn()=>$stock->moveUnits($batch,array_replace($movement,['quantity'=>-5]),$admin->id));
    uxReject(fn()=>$stock->moveUnits($batch,array_replace($movement,['reason'=>'adjust','direction'=>'increase']),$staff->id));
    $stock->moveUnits($batch,['reason'=>'adjust','direction'=>'increase','quantity'=>2,'note'=>'Điều chỉnh kiểm thử','operation_key'=>'ux:adjust:'.$suffix],$admin->id);
    uxCheck($batch->fresh()->quantity===17,'Adjustment direction incorrect.');
    $choices=CatalogChoices::search($suffix,true);uxCheck(isset($choices[$variant->id]) && str_contains($choices[$variant->id],'Đỏ gạch') && !str_contains($choices[$variant->id],'<script>'),'Picker search/escaping failed.');
    uxCheck(BannerDestination::resolve('product',$product->id,null)==='/products/'.$product->slug,'Banner target failed.');
    uxReject(fn()=>BannerDestination::resolve('product','not-a-uuid',null));uxReject(fn()=>BannerDestination::resolve('custom',null,'javascript:alert(1)'));
    uxCheck(BannerDestination::resolve('none',null,'/products')===null,'Image-only banner retained link.');
    $banners=Livewire::actingAs($admin)->test(\App\Filament\Resources\BannerResource\Pages\ManageBanner::class);
    $banners->call('mountAction','create')->set('mountedActions.0.data.title','UX banner '.$suffix)
        ->set('mountedActions.0.data.image_path',[\Illuminate\Http\UploadedFile::fake()->image('ux-'.$suffix.'.png',8,8)])
        ->set('mountedActions.0.data.link_kind','product')->set('mountedActions.0.data.link_target',$product->id)
        ->set('mountedActions.0.data.is_active',false)->call('callMountedAction');
    uxCheck($banners->instance()->getErrorBag()->isEmpty(),'Banner product selector validation failed.');
    $banner=M\Banner::where('title','UX banner '.$suffix)->firstOrFail();
    uxCheck($banner->link_url==='/products/'.$product->slug,'Banner selector did not save URL.');
    $banners->call('mountAction','edit',[],['table'=>true,'recordKey'=>$banner->id]);
    uxCheck(($banners->instance()->mountedActions[0]['data']['link_kind']??null)==='custom','Existing banner link was not preserved as custom.');
    $banners->set('mountedActions.0.data.link_kind','none')->call('callMountedAction');
    uxCheck($banners->instance()->getErrorBag()->isEmpty() && $banner->fresh()->link_url===null,'Image-only banner did not clear URL.');
    $record=ProductResource::getEloquentQuery()->findOrFail($product->id);uxCheck(ProductResource::storefrontStatus($record)==='Hiển thị · còn hàng','Checklist stock status wrong.');
    $brand=M\Brand::create(['name'=>'UX brand','slug'=>'ux-brand-'.$suffix,'is_active'=>false]);$product->update(['brand_id'=>$brand->id]);
    $record=ProductResource::getEloquentQuery()->findOrFail($product->id);uxCheck(ProductResource::storefrontStatus($record)==='Thương hiệu đã tắt' && !app(PublicCatalog::class)->available()->whereKey($product->id)->exists(),'Checklist does not match public catalog.');
    $detail=Livewire::actingAs($admin)->test(ViewOrder::class,['record'=>$order->id]);uxCheck(str_contains($detail->html(),'Việc cần làm tiếp theo'),'Order guidance missing.');
    uxCheck(str_contains($detail->html(),'Giao nội thành'),'Order detail did not show the customer shipping method.');
    $detail->call('mountAction','settleShipping')->set('mountedActions.0.data.shipping_fee',15000)
        ->set('mountedActions.0.data.reason','Chốt phí qua form kiểm thử')->call('callMountedAction');
    uxCheck($detail->instance()->getErrorBag()->isEmpty() && (int)$order->fresh()->total===215000,'Shipping form failed or repriced items.');
    $dashboard=Livewire::actingAs($admin)->test(\App\Filament\Pages\Dashboard::class)->call('dateRange','week');
    uxCheck($dashboard->instance()->applied['from']===now('Asia/Ho_Chi_Minh')->subDays(6)->toDateString(),'Dashboard date shortcut failed.');
    $reports=Livewire::actingAs($admin)->test(\App\Filament\Pages\Reports::class)->call('dateRange','today');
    uxCheck($reports->instance()->data['from']===now('Asia/Ho_Chi_Minh')->toDateString() && $reports->instance()->data['to']===$reports->instance()->data['from'],'Report date shortcut failed.');
    $editor=Livewire::actingAs($admin)->test(\App\Filament\Resources\ProductResource\Pages\EditProduct::class,['record'=>$product->id]);uxCheck(str_contains($editor->html(),'Hoàn tất sản phẩm'),'Product guidance missing.');
    $editor->call('mountAction','images')->call('callMountedAction');uxCheck($editor->instance()->activeRelationManager==='1','Image shortcut did not open correct tab.');
    $inventory=Livewire::actingAs($admin)->test(\App\Filament\Resources\InventoryBatchResource\Pages\ManageInventoryBatch::class);
    $inventory->call('mountAction','move',[],['table'=>true,'recordKey'=>$batch->id]);
    $inventory->set('mountedActions.0.data.reason','damaged')->set('mountedActions.0.data.quantity',2)->set('mountedActions.0.data.note','Hàng hỏng kiểm thử')->set('mountedActions.0.data.operation_key','ux:ui:'.$suffix)->call('callMountedAction');
    uxCheck($inventory->instance()->getErrorBag()->isEmpty(),'Stock form validation failed.');
    uxCheck($batch->fresh()->quantity===15,'Stock form did not use positive quantity adapter.');
    $staffDetail=Livewire::actingAs($staff)->test(ViewOrder::class,['record'=>$order->id]);$staffDetail->call('mountAction','settleShipping');uxCheck(empty($staffDetail->instance()->mountedActions),'Staff mounted shipping action.');
    echo "PASS: shipping snapshots/revision/free/replay/permissions, positive stock/overdraw/replay, picker escaping, public checklist, banner URL validation, real Filament order/product/stock forms; fixtures rolled back.\n";
}finally{DB::rollBack();Auth::forgetGuards();foreach($uploads as $path){if($path)\Illuminate\Support\Facades\Storage::disk('s3')->delete($path);}}
