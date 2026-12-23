<?php
// Default: read-only database profile. --scale writes ONLY to the disposable performance DB.
$started=microtime(true);
require __DIR__.'/../vendor/autoload.php';
$autoloadMs=(microtime(true)-$started)*1000;
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\App\Services\StoreOwnedWrites::assertLocal('legacy data tool');
use App\Models as M;
use App\Services\{InventoryService,OrderService,OrderStatusService,PublicCatalog,ReportService,ReportExportService};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

set_exception_handler(function(Throwable $error){$message=$error instanceof Illuminate\Database\QueryException ? strtok($error->getPrevious()?->getMessage() ?? 'Database profile failed.',"\n") : $error->getMessage();fwrite(STDERR,get_class($error).': '.$message.PHP_EOL);exit(1);});
$scale=in_array('--scale',$argv,true);$worker=($argv[1] ?? '')==='--cart-worker';
if(($scale || $worker) && (!app()->environment('local') || !preg_match('/^mya_performance_[a-f0-9]{12}$/D',DB::connection()->getDatabaseName())))throw new RuntimeException('Fixtures require scripts/verify-performance.ps1 and its disposable database.');
DB::statement("SET statement_timeout = '30s'");
if($worker){
    DB::select("SELECT set_config('application_name', ?, false)",[$argv[3]]);
    $sessionId=getenv('PERFORMANCE_CART_SESSION');
    $request=Illuminate\Http\Request::create('/api/v1/cart','PUT',['quantity'=>1],$sessionId ? [] : ['mya_guest'=>getenv('PERFORMANCE_CART_SECRET')]);
    if($sessionId){$session=app('session')->driver();$session->setId($sessionId);$request->setLaravelSession($session);}
    $request->setUserResolver(fn()=>null);
    app(App\Services\StorefrontCartService::class)->putCart($request,1,$argv[2]);
    echo "ADDED\n";exit(0);
}
$count=0;$sqlMs=0;$slowest=null;
DB::listen(function($query)use(&$count,&$sqlMs,&$slowest){++$count;$sqlMs+=$query->time;if(!$slowest || $query->time>$slowest->time)$slowest=$query;});
echo json_encode(['autoload_ms'=>round($autoloadMs,1),'bootstrap_total_ms'=>round((microtime(true)-$started)*1000,1),'mode'=>$scale ? 'isolated-fixtures' : 'database-read-only']).PHP_EOL;
$catalog=app(PublicCatalog::class);
$measure=function(string $label,callable $read,bool $explain=false)use(&$count,&$sqlMs,&$slowest){
    $count=0;$sqlMs=0;$slowest=null;$start=microtime(true);$result=$read();
    $row=['case'=>$label,'ms'=>round((microtime(true)-$start)*1000,2),'queries'=>$count,'sql_ms'=>round($sqlMs,2),'peak_mb'=>round(memory_get_peak_usage(true)/1048576,1)];
    if($explain && $slowest && str_starts_with(strtolower(ltrim($slowest->sql)),'select')){
        $plan=DB::select('EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '.$slowest->sql,$slowest->bindings);
        $plan=json_decode($plan[0]->{'QUERY PLAN'},true)[0];
        $row['slowest_query_plan']=['node'=>$plan['Plan']['Node Type'],'execution_ms'=>$plan['Execution Time'],'shared_hit_blocks'=>$plan['Plan']['Shared Hit Blocks'] ?? null];
    }
    echo json_encode($row).PHP_EOL;return $result;
};
if($scale){
    $brand=M\Brand::create(['name'=>'Performance Brand','slug'=>'performance-brand','is_active'=>true]);
    $category=M\Category::create(['name'=>'Performance Makeup','slug'=>'performance-makeup','is_active'=>true]);
    $admin=M\User::where('role','admin')->firstOrFail();
    $created=0;$at=now()->toDateTimeString();$expiry=now()->addYears(2)->toDateString();
    foreach([1000,10000] as $target){
        while($created<$target){
            $products=$variants=$batches=$movements=[];
            for($end=min($target,$created+250);$created<$end;$created++){
                $productId=(string)Str::uuid();
                $products[]=['id'=>$productId,'name'=>'Son benchmark '.$created,'slug'=>'benchmark-'.$created,'brand_id'=>$brand->id,'category_id'=>$category->id,'is_active'=>true,'short_desc'=>'Synthetic performance fixture','created_at'=>$at,'updated_at'=>$at];
                for($option=0;$option<3;$option++){
                    $variantId=(string)Str::uuid();$batchId=(string)Str::uuid();
                    $variants[]=['id'=>$variantId,'product_id'=>$productId,'sku'=>'BENCH-'.$created.'-'.$option,'name'=>'Shade '.$option,'price'=>100000+$option*10000,'is_active'=>true,'created_at'=>$at,'updated_at'=>$at];
                    $batches[]=['id'=>$batchId,'variant_id'=>$variantId,'batch_code'=>'BENCH','quantity'=>100,'expiry_date'=>$expiry,'import_price'=>50000,'received_at'=>$at,'created_at'=>$at,'updated_at'=>$at];
                    $movements[]=['batch_id'=>$batchId,'change_qty'=>100,'reason'=>'import','operation_key'=>'benchmark:'.$batchId,'created_by'=>$admin->id,'created_at'=>$at];
                }
            }
            DB::transaction(function()use($products,$variants,$batches,$movements){DB::table('products')->insert($products);DB::table('product_variants')->insert($variants);DB::table('inventory_batches')->insert($batches);DB::table('inventory_movements')->insert($movements);});
        }
        DB::statement('ANALYZE products, product_variants, inventory_batches, inventory_movements');
        DB::statement('SET default_transaction_read_only = on');
        $measure('catalog_'.$target,fn()=>$catalog->products(['per_page'=>12]),true);
        $measure('search_'.$target,fn()=>$catalog->products(['q'=>'benchmark 99','per_page'=>12]),true);
        $measure('category_price_stock_'.$target,fn()=>$catalog->products(['category'=>$category->slug,'sort'=>'price-asc','stock'=>'in','per_page'=>12]),true);
        DB::statement('SET default_transaction_read_only = off');
    }
    // Small representative order backlog through real services; no customer PII or payment.
    $product=M\Product::create(['name'=>'Performance public product','slug'=>'performance-public','brand_id'=>$brand->id,'category_id'=>$category->id,'is_active'=>true]);
    $variant=$product->variants()->create(['sku'=>'PERFORMANCE-PUBLIC','name'=>'Default','price'=>100000,'is_active'=>true]);
    app(InventoryService::class)->receive(['variant_id'=>$variant->id,'batch_code'=>'PUBLIC','expiry_date'=>$expiry],1000,$admin->id);
    $orderCount=0;$reportDay=now('Asia/Ho_Chi_Minh');$filters=['from'=>$reportDay->copy()->startOfMonth()->toDateString(),'to'=>$reportDay->toDateString()];
    foreach([300,1500] as $target){
        for(;$orderCount<$target;$orderCount++){
            $order=app(OrderService::class)->create($admin,['idempotency_key'=>(string)Str::uuid(),'receiver_name'=>'Synthetic fixture','receiver_phone'=>'0900000001','province'=>'Test','ward'=>'Test','street'=>'Test','shipping_fee'=>0,'items'=>[['variant_id'=>$variant->id,'quantity'=>1]]]);
            if($orderCount<5)foreach(['confirmed','packing','shipping','delivered'] as $next)app(OrderStatusService::class)->transition($admin,$order->id,$order->refresh()->status,$next);
        }
        $export=app(ReportExportService::class);$exportId=$export->request($admin,'orders',$filters);
        try{
            $memoryBefore=memory_get_usage(true);memory_reset_peak_usage();$start=microtime(true);
            $export->build($exportId);$meta=$export->metadata($admin,$exportId);
            if($meta['state']!=='ready' || (int)$meta['rows']!==$target)throw new RuntimeException('Scaled CSV export rows: '.($meta['rows'] ?? 0).'; expected '.$target.'.');
            echo json_encode(['case'=>'csv_'.$target,'rows'=>$meta['rows'],'ms'=>round((microtime(true)-$start)*1000,1),'peak_growth_mb'=>round(max(0,memory_get_peak_usage(true)-$memoryBefore)/1048576,1)]).PHP_EOL;
        }finally{$export->disk()->delete('exports/'.$exportId.'.csv');Illuminate\Support\Facades\Cache::forget('report-export:'.$exportId);}
    }
    // Both first writes must overlap before either can create the guest cart.
    foreach(['existing-cookie','first-write-without-guest-cookie'] as $identityCase){
    $sessionId=$identityCase==='existing-cookie' ? null : bin2hex(random_bytes(20));
    $secret=$sessionId ? hash_hmac('sha256','storefront-guest:'.$sessionId,config('app.key')) : bin2hex(random_bytes(32));
    $hash=hash('sha256',$secret);$workers=[];$prefix='perf_cart_'.bin2hex(random_bytes(5));
    putenv('PERFORMANCE_CART_SECRET='.$secret);
    if($sessionId)putenv('PERFORMANCE_CART_SESSION='.$sessionId);
    DB::beginTransaction();
    try{
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['cart:'.$hash]);
        foreach(M\ProductVariant::orderBy('id')->limit(2)->pluck('id') as $index=>$id){
            $process=proc_open([PHP_BINARY,__FILE__,'--cart-worker',$id,$prefix.'_'.$index],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            if(!is_resource($process))throw new RuntimeException('Cannot start cart worker.');
            fclose($pipes[0]);$workers[]=[$process,$pipes];
        }
        $deadline=microtime(true)+20;
        do{$waiting=(int)DB::scalar("SELECT count(*) FROM pg_stat_activity WHERE application_name LIKE ? AND wait_event_type='Lock'",[$prefix.'%']);if($waiting===2)break;DB::select('SELECT pg_stat_clear_snapshot()');usleep(100000);}while(microtime(true)<$deadline);
        if($waiting!==2)throw new RuntimeException('First cart writes did not overlap at the lock.');
        DB::commit();
        foreach($workers as [$process,$pipes]){
            $out=trim(stream_get_contents($pipes[1]));$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            if(proc_close($process)!==0 || $out!=='ADDED')throw new RuntimeException('Concurrent cart write failed: '.$error);
        }
        $carts=M\Cart::where('session_id',$hash)->get();
        if($carts->count()!==1 || $carts->first()->items()->count()!==2)throw new RuntimeException('Concurrent first writes created duplicate carts or lost an item.');
        echo "PASS: two overlapping writes create one cart and preserve both items ($identityCase).\n";
    }finally{
        if(DB::transactionLevel())DB::rollBack();
        foreach($workers as [$process,$pipes]){if(is_resource($process))proc_terminate($process);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);if(is_resource($process))proc_close($process);}
        putenv('PERFORMANCE_CART_SECRET');
        putenv('PERFORMANCE_CART_SESSION');
        $cartIds=M\Cart::where('session_id',$hash)->pluck('id');DB::table('cart_items')->whereIn('cart_id',$cartIds)->delete();DB::table('carts')->whereIn('id',$cartIds)->delete();
    }
    }
    app(App\Services\PublicContentCache::class)->invalidate('catalog');
}
DB::statement('SET default_transaction_read_only = on');
$measure('catalog_1_uncached',fn()=>$catalog->products(['per_page'=>1]));
$measure('catalog_12_uncached',fn()=>$catalog->products(['per_page'=>12]));
$slug=$catalog->available()->orderBy('id')->value('slug');
if($slug){
    $controller=app(App\Http\Controllers\PublicCatalogController::class);
    $measure('detail_first',fn()=>$controller->detail($catalog,$slug));
    $measure('detail_warm',fn()=>$controller->detail($catalog,$slug));
}
$admin=M\User::where('role','admin')->where('is_active',true)->first();
if($admin)$measure('admin_dashboard',fn()=>app(ReportService::class)->dashboard($admin,['from'=>now('Asia/Ho_Chi_Minh')->startOfMonth()->toDateString(),'to'=>now('Asia/Ho_Chi_Minh')->toDateString()]));
echo json_encode(['counts'=>['products'=>M\Product::count(),'variants'=>M\ProductVariant::count(),'batches'=>M\InventoryBatch::count(),'orders'=>M\Order::count()]]).PHP_EOL;
