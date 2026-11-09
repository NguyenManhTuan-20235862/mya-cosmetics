<?php
require __DIR__.'/../vendor/autoload.php';$app=require __DIR__.'/../bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('local'))throw new RuntimeException('Local only.');
use App\Models as M;
use App\Services\{PublicCatalog,PublicContentCache,StorefrontOrderLines,StorefrontImage};
use App\Http\Controllers\PublicCatalogController;
use Illuminate\Support\Facades\{DB,Storage,Http};
use Illuminate\Http\Request;
function perfCheck(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$suffix=bin2hex(random_bytes(8));$product=null;$post=null;$object=null;$temporary=null;$queries=0;$metrics=[];
DB::listen(function()use(&$queries){++$queries;});
try{
    // Own disposable fixture only; commit is necessary to exercise afterCommit invalidation.
    $product=M\Product::create(['name'=>'Performance Son Đỏ '.$suffix,'slug'=>'performance-'.$suffix,'is_active'=>true,'description'=>str_repeat('Public description. ',500)]);
    $variant=$product->variants()->create(['name'=>'Đỏ','sku'=>'PERF-'.$suffix,'price'=>123000,'is_active'=>true]);
    $controller=app(PublicCatalogController::class);$catalog=app(PublicCatalog::class);
    $read=fn()=>json_decode($controller->detail($catalog,$product->slug)->getContent(),true)['data'];
    $queries=0;$first=$read();$metrics['detail_cold_queries']=$queries;$queries=0;$second=$read();$metrics['detail_warm_queries']=$queries;
    perfCheck($queries===0 && $first===$second,'Warm catalog cache queried DB.');
    DB::beginTransaction();$variant->update(['price'=>125000]);perfCheck($read()['variants'][0]['price']===125000,'Transactional read uses cache.');DB::rollBack();
    perfCheck($read()['variants'][0]['price']===123000,'Rollback polluted public cache.');
    DB::transaction(fn()=> $variant->refresh()->update(['price'=>130000]));perfCheck($read()['variants'][0]['price']===130000,'Committed edit did not invalidate cache.');
    $admin=M\User::where('role','admin')->where('is_active',true)->firstOrFail();
    $batch=app(\App\Services\InventoryService::class)->receive(['variant_id'=>$variant->id,'batch_code'=>'PERF-'.$suffix,'expiry_date'=>now()->addYear()->toDateString()],5,$admin->id);
    perfCheck($read()['variants'][0]['stock_status']!=='out','Receive did not invalidate stock cache.');
    app(\App\Services\InventoryService::class)->move($batch,-5,'export','Performance fixture',$admin->id);
    perfCheck($read()['variants'][0]['stock_status']==='out','Export did not invalidate stock cache.');
    $post=M\Post::create(['title'=>'Performance fixture','slug'=>'performance-'.$suffix,'content'=>'Public fixture','is_published'=>true,'author_id'=>$admin->id]);
    $content=app(\App\Http\Controllers\StorefrontPostController::class);$content->postDetail($post->slug);$post->update(['is_published'=>false]);
    try{$content->postDetail($post->slug);throw new RuntimeException('Unpublished post still cached.');}catch(\Illuminate\Database\Eloquent\ModelNotFoundException){}
    $list=$catalog->products(['q'=>'son do '.$suffix,'sort'=>'price-asc']);perfCheck(count($list['data'])===1,'Indexed accent search/sort failed.');
    perfCheck(!isset($list['data'][0]['description']) && !isset($list['data'][0]['variants'][0]['gallery']),'List contains detail payload.');
    $metrics['card_bytes']=strlen(json_encode($list['data'][0]));$metrics['detail_bytes']=strlen(json_encode($read()));
    $plan=DB::select('EXPLAIN (FORMAT JSON) SELECT id FROM products WHERE search_name LIKE lower(unaccent(?))',['%son do '.$suffix.'%']);
    perfCheck(DB::table('pg_indexes')->where('indexname','products_search_name_gin')->exists(),'Normalized search GIN missing.');$metrics['search_explain']=json_decode($plan[0]->{'QUERY PLAN'},true)[0]['Plan']['Node Type'];

    // DTO eager loading must not add one items/history query for each order.
    DB::beginTransaction();try{
        $admin=M\User::where('role','admin')->where('is_active',true)->firstOrFail();$buyer=(new M\User())->forceFill(['name'=>'Performance customer','email'=>'perf-'.$suffix.'@example.test','password'=>bin2hex(random_bytes(20)),'role'=>'customer','is_active'=>true]);$buyer->save();
        for($i=0;$i<8;$i++)app(\App\Services\OrderService::class)->create($admin,['idempotency_key'=>(string)\Illuminate\Support\Str::uuid(),'user_id'=>$buyer->id,'receiver_name'=>'Fixture','receiver_phone'=>'0900000001','province'=>'Test','ward'=>'Test','street'=>'Test','shipping_fee'=>0,'items'=>[['variant_id'=>$variant->id,'quantity'=>1]]]);
        $queries=0;$orders=$buyer->orders()->with(['items','statusHistory'])->get();foreach($orders as $order)(new \App\Http\Resources\OrderResource($order,app(StorefrontOrderLines::class)))->resolve(Request::create('/api/v1/customer/orders'));$metrics['eight_order_dto_queries']=$queries;perfCheck($queries===3,'Order DTO has N+1 queries.');
    }finally{DB::rollBack();}

    $source=imagecreatetruecolor(3200,1600);$color=imagecolorallocate($source,200,80,100);imagefill($source,0,0,$color);ob_start();imagejpeg($source,null,95);$jpeg=ob_get_clean();imagedestroy($source);
    $image=app(StorefrontImage::class)->optimize($jpeg);$size=getimagesizefromstring($image['bytes']);perfCheck($size[0]===2000 && $size[1]===1000,'Upload not resized.');
    $tiff='II'.pack('vVv',42,8,1).pack('vvVv',274,3,1,6)."\0\0".pack('V',0);$exif="Exif\0\0".$tiff;
    $oriented=substr($jpeg,0,2)."\xff\xe1".pack('n',strlen($exif)+2).$exif.substr($jpeg,2);$rotated=app(StorefrontImage::class)->optimize($oriented);$size=getimagesizefromstring($rotated['bytes']);perfCheck($size[0]===1000 && $size[1]===2000,'EXIF orientation lost.');
    $metrics['original_image_bytes']=strlen($jpeg);$metrics['upload_image_bytes']=strlen($image['bytes']);
    $png=imagecreatetruecolor(2100,100);imagealphablending($png,false);imagesavealpha($png,true);imagefill($png,0,0,imagecolorallocatealpha($png,0,0,0,127));ob_start();imagepng($png);$pngBytes=ob_get_clean();imagedestroy($png);
    $optimizedPng=app(StorefrontImage::class)->optimize($pngBytes);$decoded=imagecreatefromstring($optimizedPng['bytes']);perfCheck((imagecolorat($decoded,0,0)>>24)===127,'Transparent upload lost alpha.');imagedestroy($decoded);
    $temporary=tempnam(sys_get_temp_dir(),'perf-image-');file_put_contents($temporary,$jpeg);
    $object=app(StorefrontImage::class)->store(new \Illuminate\Http\UploadedFile($temporary,'performance.jpg','image/jpeg',null,true),'products');
    $public=Http::timeout(10)->get(rtrim(config('filesystems.disks.s3.endpoint'),'/').'/'.config('filesystems.disks.s3.bucket').'/'.$object);
    perfCheck($public->successful() && str_contains($public->header('Cache-Control'),'immutable'),'Upload pipeline did not store immutable public media.');
    $response=Http::withHeaders(['Accept'=>'image/webp'])->timeout(55)->get('http://frontend:3000/_next/image',['url'=>'/media/'.$object,'w'=>384,'q'=>75]);
    perfCheck($response->successful(),'Next MinIO optimizer failed: '.$response->status());$size=getimagesizefromstring($response->body());perfCheck($size[0]===384 && $size['mime']==='image/webp','Next did not resize/transcode local media.');$metrics['delivered_image_bytes']=strlen($response->body());
    $denied=Http::timeout(55)->get('http://frontend:3000/media/reviews/'.$suffix.'.jpg');perfCheck($denied->status()===404,'Private reviews got a proxy route.');
    echo 'PASS: cache warm/invalidation/rollback, stock/publication invalidation, compact DTO, indexed search, eager orders, image upload/size/EXIF/alpha/MinIO WebP, private media isolation'.PHP_EOL;
    echo json_encode($metrics,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
}finally{
    if(DB::transactionLevel())DB::rollBack();
    if($object)Storage::disk('s3')->delete($object);
    if($temporary && is_file($temporary))unlink($temporary);
    if($post && $post->exists)$post->delete();
    if($product && $product->exists)DB::transaction(function()use($product){
        // Own disposable inventory only; bypass immutable-history model hooks for fixture cleanup.
        $batches=DB::table('inventory_batches')->whereIn('variant_id',$product->variants()->select('id'))->pluck('id');
        DB::table('inventory_movements')->whereIn('batch_id',$batches)->delete();
        DB::table('inventory_batches')->whereIn('id',$batches)->delete();
        $product->delete();
    });
}
