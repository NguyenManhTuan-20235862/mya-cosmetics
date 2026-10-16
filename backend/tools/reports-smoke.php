<?php
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php'; $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('local')) { throw new RuntimeException('Local only.'); }
use App\Models as M;
use App\Services\{InventoryService,OrderService,OrderStatusService,ReportService,ReportExportService};
use Illuminate\Support\Facades\{Cache,DB,Hash};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
function reportCheck(bool $ok,string $why):void { if(!$ok) { throw new RuntimeException($why); } }
function reportReject(callable $fn):void {try{$fn();}catch(ValidationException|\Symfony\Component\HttpKernel\Exception\HttpException){return;}throw new RuntimeException('Unsafe report request accepted.');}
$ids=[];$suffix=bin2hex(random_bytes(5));DB::beginTransaction();
try {
    $admin=M\User::where('role','admin')->where('is_active',true)->firstOrFail();
    // Password change is contained in the outer transaction and rolled back.
    $testPassword=bin2hex(random_bytes(16));
    $admin->forceFill(['password'=>Hash::make($testPassword)])->save();
    $staff=(new M\User())->forceFill(['name'=>'Report staff','email'=>"report-staff-$suffix@example.test",'password'=>Hash::make(bin2hex(random_bytes(16))),'role'=>'staff','is_active'=>true]);$staff->save();
    $buyer=(new M\User())->forceFill(['name'=>'Report buyer','email'=>"report-buyer-$suffix@example.test",'password'=>Hash::make(bin2hex(random_bytes(16))),'role'=>'customer','is_active'=>true]);$buyer->save();
    $product=M\Product::create(['name'=>'Report product','slug'=>"report-$suffix",'is_active'=>true]);
    $sku=$product->variants()->create(['sku'=>"R-$suffix",'name'=>'Standard','price'=>100000,'cost_price'=>12345,'is_active'=>true]);
    $inventory=app(InventoryService::class);
    $inventory->receive(['variant_id'=>$sku->id,'batch_code'=>"A-$suffix",'expiry_date'=>now()->addYear()->toDateString()],1,$admin->id);
    $inventory->receive(['variant_id'=>$sku->id,'batch_code'=>"B-$suffix",'expiry_date'=>now()->addYears(2)->toDateString()],2,$admin->id);
    $orders=app(OrderService::class);$states=app(OrderStatusService::class);
    $input=['idempotency_key'=>(string)Str::uuid(),'receiver_name'=>'=2+3','receiver_phone'=>'0900000001','receiver_email'=>'buyer@example.test','province'=>'Test','ward'=>'Test','street'=>'Test','shipping_fee'=>10000,'user_id'=>$buyer->id,'items'=>[['variant_id'=>$sku->id,'quantity'=>2]]];
    $order=$orders->create($admin,$input);
    foreach (['confirmed','packing','shipping','delivered'] as $next) { $order=$states->transition($admin,$order->id,$order->status,$next); }
    reportCheck($order->items()->count()===2,'Expected FEFO split across batches.');
    $other=$orders->create($admin,array_replace($input,['idempotency_key'=>(string)Str::uuid(),'items'=>[['variant_id'=>$sku->id,'quantity'=>1]]]));
    foreach (['confirmed','packing','shipping','delivered'] as $next) { $other=$states->transition($admin,$other->id,$other->status,$next); }
    $states->transition($admin,$other->id,'delivered','returned',['received_all'=>true,'reason'=>'Returned by customer']);
    // Exports must only count this run's SKU; local DB may already contain real/demo orders.
    $from=now('Asia/Ho_Chi_Minh')->subDay()->toDateString();$to=now('Asia/Ho_Chi_Minh')->addDay()->toDateString();$filters=compact('from','to')+['sku'=>$sku->sku];
    $report=app(ReportService::class)->dashboard($admin,$filters);
    reportCheck((int)$report['finance']['count']===1 && (int)$report['finance']['total']===210000,'Delivered net/order total wrong.');
    reportCheck((int)$report['top'][0]->quantity===2 && (int)$report['returns']===1,'FEFO top or returned history wrong.');
    reportCheck(array_sum(array_column($report['delivery_trend']['points'],'value'))===210000,'Delivered chart does not match report total.');
    $flow=$report['order_flow']['points'];
    reportCheck(array_sum(array_column($flow,'new'))>=2 && array_sum(array_column($flow,'returned'))>=1,'Order history chart missed transitions.');
    reportCheck($report['stock_chart']['expired']+$report['stock_chart']['expiring']===$report['expiry'],'Expiry chart does not match alert total.');
    $staffReport=app(ReportService::class)->dashboard($staff,$filters);
    reportCheck(!isset($staffReport['finance']) && !isset($staffReport['top']) && !isset($staffReport['daily']) && !isset($staffReport['delivery_trend']),'Staff financial DTO leaked.');
    reportCheck(isset($staffReport['order_flow'],$staffReport['stock_chart']),'Staff operational charts missing.');
    $service=app(ReportExportService::class);
    reportReject(fn()=>$service->request($staff,'orders',$filters));
    reportReject(fn()=>$service->request($admin,'contacts',$filters,'short','wrong'));
    reportReject(fn()=>$service->request($admin,'contacts',$filters,'Operational customer fulfilment','wrong'));
    reportCheck(ReportExportService::cell('  =SUM(1,1)')==="'  =SUM(1,1)" && ReportExportService::cell(-3)===-3,'CSV formula escaping broke numbers or string.');
    $id=$service->request($admin,'contacts',$filters,'Operational customer fulfilment',$testPassword);
    $ids[]=$id;$service->build($id);
    $meta=$service->metadata($admin,$id);
    reportCheck($meta['state']==='ready' && (int)$meta['rows']===2,'Contact export did not complete.');
    reportReject(fn()=>$service->metadata($staff,$id));
    $stream=$service->disk()->readStream($meta['path']);$csv=stream_get_contents($stream);fclose($stream);
    reportCheck(str_contains($csv,"'=2+3") && str_contains($csv,'0900000001') && !str_contains($csv,'12345'),'Contact CSV unsafe or leaked cost.');
    $staffId=$service->request($staff,'inventory',$filters);$ids[]=$staffId;$service->build($staffId);
    $staffMeta=$service->metadata($staff,$staffId);
    $stream=$service->disk()->readStream($staffMeta['path']);$inventoryCsv=stream_get_contents($stream);fclose($stream);
    reportCheck(str_contains($inventoryCsv,$sku->sku) && !str_contains($inventoryCsv,'12345'),'Staff inventory CSV wrong or cost leaked.');
    $panel=\Filament\Facades\Filament::getPanel('admin');\Filament\Facades\Filament::setCurrentPanel($panel);\Filament\Facades\Filament::bootCurrentPanel();
    $dashboard=Livewire::actingAs($admin)->test(\App\Filament\Pages\Dashboard::class);
    reportCheck(str_contains($dashboard->html(),'Giá trị đơn đã giao') && str_contains($dashboard->html(),'Diễn biến đơn hàng') && str_contains($dashboard->html(),'SKU tồn thấp nhất'),'Admin dashboard charts did not render.');
    $future=now('Asia/Ho_Chi_Minh')->addDays(10)->toDateString();
    $dashboard->set('from',$future)->set('to',$future)->call('apply');
    reportCheck(str_contains($dashboard->html(),'Chưa có đơn đã giao trong kỳ.'),'Dashboard date filter did not apply.');
    reportCheck(!str_contains(Livewire::actingAs($staff)->test(\App\Filament\Pages\Dashboard::class)->html(),'Giá trị đơn đã giao'),'Staff dashboard rendered finance.');
    reportCheck(str_contains(Livewire::actingAs($admin)->test(\App\Filament\Pages\Reports::class)->html(),'Đơn đã giao'),'Admin reports page did not render.');
    reportCheck(!str_contains(Livewire::actingAs($staff)->test(\App\Filament\Pages\Reports::class)->html(),'Đơn hàng kèm thông tin người nhận'),'Staff reports page rendered PII export option.');
    $staffPage=Livewire::actingAs($staff)->test(\App\Filament\Pages\Reports::class)->call('createExport');
    $queuedId=$staffPage->instance()->exports[0]??null;
    reportCheck((bool)$queuedId && $service->metadata($staff,$queuedId)['state']==='queued','Staff CSV request form did not queue.');
    $ids[]=$queuedId;
    $request=\Illuminate\Http\Request::create('/admin/report-downloads/'.$staffId);
    $request->setUserResolver(fn()=>$staff);
    $response=app(\App\Http\Controllers\ReportDownloadController::class)($request,$staffId);
    reportCheck($response->headers->get('Content-Type')==='text/csv; charset=UTF-8','Private download response wrong.');
    reportReject(fn()=>app(\App\Http\Controllers\ReportDownloadController::class)($request,$id));
    $ready=$service->metadata($admin,$id);
    Cache::put('report-export:'.$id,array_replace($ready,['expires'=>now()->subSecond()->timestamp]),10);
    reportReject(fn()=>$service->metadata($admin,$id));
    echo "Reports smoke PASS: live delivered value, FEFO quantity, returned exclusion, Filament role views, CSV escaping, private download and expiry.\n";
} finally {
    foreach($ids as $id) { try { app(ReportExportService::class)->disk()->delete('exports/'.$id.'.csv'); } catch(\Throwable) {} Cache::forget('report-export:'.$id); }
    DB::rollBack();
}
