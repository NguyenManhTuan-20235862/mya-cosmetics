<?php
namespace Database\Seeders\Demo;
use App\Models\{Brand,Category,Product,ProductImage};
use App\Services\CatalogService;
use Illuminate\Support\Arr;
class DemoCatalogSeeder extends DemoSeeder
{
    public function run(): void
    {
        $c=$this->context();
        foreach(DemoContext::data('brands') as $r){
            $c->once($r['key'],Brand::class,fn()=>Brand::create(Arr::except($r,['key','image'])+['logo_path'=>$c->asset('brands',$r['image'])]),['slug'=>$r['slug']]);
        }
        foreach(DemoContext::data('categories') as $r){
            $c->once('category:'.$r['key'],Category::class,fn()=>Category::create(Arr::except($r,['key','parent'])+['parent_id'=>$r['parent'] ? $c->ref('category:'.$r['parent'])->id:null]),['slug'=>$r['slug']]);
        }
        foreach(DemoContext::data('products') as $r){
            $p=$c->once($r['key'],Product::class,fn()=>app(CatalogService::class)->create($c->admin,Arr::except($r,['key','brand','category','image','missing_images','variants'])+['brand_id'=>$c->ref($r['brand'])->id,'category_id'=>$c->ref('category:'.$r['category'])->id],$r['variants']),['slug'=>$r['slug']]);
            foreach($r['variants'] as $v){$c->models['sku:'.$v['sku']]=$p->variants()->where('sku',$v['sku'])->firstOrFail();}
        }
        foreach(DemoContext::data('images') as $r){
            $id=DemoContext::uuid($r['key']);
            $c->once($r['key'],ProductImage::class,fn()=>$c->insert(ProductImage::class,['id'=>$id,'product_id'=>$c->ref($r['product'])->id,'variant_id'=>$r['sku'] ? $c->ref('sku:'.$r['sku'])->id:null,'storage_path'=>$c->asset('products',$r['asset']),'alt_text'=>$r['alt_text'],'sort_order'=>$r['sort_order']]),['id'=>$id]);
        }
    }
}
