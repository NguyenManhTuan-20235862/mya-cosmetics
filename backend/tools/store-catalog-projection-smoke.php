<?php
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\Product;
use App\Services\PublicCatalog;
use App\Services\StorefrontCatalogProjection;
use App\Services\StoreIntegration\StoreProjection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
if(!app()->environment('local','testing')||getenv('ORIGIN_FIXTURE')!=='1'||!preg_match('/^mya_158_[a-f0-9]{10}_test$/D',(string)DB::connection()->getDatabaseName()))throw new RuntimeException('Only isolated Origin fixture.');
function assertion(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$old=config('store-integration.enabled');$suffix=bin2hex(random_bytes(6));DB::beginTransaction();
try {
 config(['store-integration.enabled'=>false]);
 $p=Product::create(['name'=>'Web '.$suffix,'slug'=>'origin-catalog-'.$suffix,'is_active'=>true]);
 $v=$p->variants()->create(['sku'=>'LOCAL-'.$suffix,'name'=>'Local variant','price'=>100000,'compare_price'=>300000,'is_active'=>true]);
 $unmapped=$p->variants()->create(['sku'=>'UNMAPPED-'.$suffix,'name'=>'Unmapped SKU','price'=>1,'is_active'=>true]);
 $legacy=app(PublicCatalog::class)->detail($p->slug);
 assertion(count($legacy['variants'])===2,'Flag-off legacy variants hidden');
 $id=(string)Str::uuid();$category=(string)Str::uuid();$brand=(string)Str::uuid();
 DB::table('store_variant_mappings')->insert(['origin_variant_id'=>$v->id,'store_product_id'=>$id]);
 config(['store-integration.enabled'=>true]);
 $projection=['storeProductId'=>$id,'sku'=>'STORE-'.$suffix,'name'=>'Canonical '.$suffix,'baseUnitName'=>'Hộp','categoryId'=>$category,'categoryName'=>'Store category','brandId'=>$brand,'brandName'=>'Store brand','salePriceVnd'=>'210000','stockStatus'=>'low','active'=>true,'version'=>'1','images'=>[]];
 StoreProjection::applyCatalog($projection);DB::table('store_integration_state')->where('id',1)->update(['last_success_at'=>now(),'last_error'=>null]);
 $service=app(PublicCatalog::class);$detail=$service->detail($p->slug);$variant=$detail['variants'][0];
 assertion(count($detail['variants'])===1&&$variant['id']===$v->id&&$variant['sku']===$projection['sku']&&$variant['price']===210000&&$variant['stock_status']==='low','Wrong canonical detail or unmapped SKU exposed');
 assertion($variant['store_category_id']===$category&&$variant['store_brand_id']===$brand&&$variant['store_base_unit_name']==='Hộp','Canonical metadata missing');
 assertion(!isset($variant['sellable_stock'])&&!isset($variant['cost_price'])&&!isset($variant['availableBase']),'Private fields leaked');
 $results=$service->products(['q'=>'Canonical '.$suffix,'min'=>200000,'max'=>220000,'stock'=>'in','sale'=>'1','sort'=>'price-asc']);
 assertion(count($results['data'])===1&&$results['data'][0]['variants'][0]['id']===$v->id,'Canonical search/price/stock/sort filter failed');
 assertion(count($service->products(['q'=>$suffix,'max'=>150000])['data'])===0,'Local price fallback in filter');
 assertion(count($service->hydrate([$v->id])[0]['variants'])===1,'Hydration leaked unmapped SKU');
 DB::table('store_integration_state')->where('id',1)->update(['last_success_at'=>now()->subMinutes(5)]);
 $stale=$service->detail($p->slug)['variants'][0];assertion($stale['stock_status']===null&&$stale['price_stale']===true&&$stale['price']===210000,'Stale projection became sellable or local price');
 assertion(count($service->products(['q'=>$suffix,'stock'=>'in'])['data'])===0,'Stale item matched in-stock filter');
 DB::table('store_integration_state')->where('id',1)->update(['last_success_at'=>now()]);
 StoreProjection::applyCatalog(array_replace($projection,['sku'=>'RENAMED-'.$suffix,'version'=>'2']));
 assertion($service->hydrate([$v->id])[0]['variants'][0]['sku']==='RENAMED-'.$suffix,'Rename lost identity');
 StoreProjection::applyCatalog(array_replace($projection,['version'=>'3','salePriceVnd'=>'999999999999999999']));
 assertion($service->hydrate([$v->id])===[],'Unsafe legacy decimal was not fail closed');
 assertion(StorefrontCatalogProjection::safePrice('999999999999999999')===null,'Unsafe price accepted');
 StoreProjection::applyCatalog(['storeProductId'=>$id,'sku'=>'RENAMED-'.$suffix,'active'=>false,'version'=>'4','deletedAt'=>now()->toISOString()]);
 assertion($service->hydrate([$v->id])===[]&&$service->products(['q'=>$suffix])['data']===[],'Tombstone leaked legacy data');
 assertion(DB::table('store_variant_mappings')->where('origin_variant_id',$v->id)->value('store_product_id')===$id,'Tombstone lost mapping');
 echo "Origin Store catalog focused smoke passed\n";
}finally{DB::rollBack();config(['store-integration.enabled'=>$old]);}
