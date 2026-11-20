<?php
namespace App\Services;
use App\Models\{Product, Category, Brand};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
class PublicCatalog {
    public function available(): Builder {
        return Product::availableForSale()
            ->whereHas('variants',fn($v)=>$v->where('is_active',true));
    }
    public function variantLoad($v,bool $detail=true) {
        return $v->select(['id','product_id','sku','name','option_values','price','compare_price','is_active'])
            ->with(['images'=>fn($i)=>$detail ? $i->orderBy('sort_order')->orderBy('id') : $i->orderBy('sort_order')->orderBy('id')->limit(1)])
            ->withSum(['batches'=>fn($b)=>$b->where('expiry_date','>=',InventoryAlerts::today())->where('quantity','>',0)],'quantity');
    }
    public function load(Builder $q,bool $detail=true): Builder {
        if(!$detail)$q->select(['products.id','brand_id','category_id','name','slug','short_desc','is_active','is_featured']);
        if ($detail) $q->with('usageImages');
        return $q->with(['category:id,name,slug,parent_id,is_active,image_path,image_alt','brand:id,name,is_active',
            'images'=>fn($i)=>$detail ? $i : $i->whereNull('variant_id')->limit(1),'reviewStats',
            'variants'=>fn($v)=>$this->variantLoad($v->where('is_active',true),$detail)]);
    }
    public function image(?string $path,?string $alt=null): array { return ['url'=>$path ? Storage::disk('s3')->url($path) : '/images/product-placeholder.svg','alt_text'=>$alt ?: 'Ảnh sản phẩm chưa được cung cấp']; }
    public function category(Category $c): array { return ['id'=>(string)$c->id,'slug'=>$c->slug,'name'=>$c->name,'parent_id'=>$c->parent_id===null ? null : (string)$c->parent_id,'is_active'=>true,'image_index'=>null,'image'=>$this->image($c->image_path,$c->image_alt ?: $c->name)]; }
    public function categories(): array { return Category::visibleOnStorefront()->orderBy('sort_order')->orderBy('id')->get()->map(fn($c)=>$this->category($c))->all(); }
    public function brands(): array { return Brand::where('is_active',true)->orderBy('name')->get()->map(fn($b)=>['id'=>(string)$b->id,'name'=>$b->name])->all(); }
    private function pairs($value): array {return collect((array)$value)->filter(fn($v)=>is_string($v)||is_numeric($v))->map(fn($v)=>(string)$v)->all();}
    public function product(Product $p,bool $detail=true,?int $threshold=null): array {
        $gallery=$p->images->whereNull('variant_id')->map(fn($i)=>$this->image($i->storage_path,$i->alt_text))->values()->all();
        $threshold ??= app(SettingsService::class)->read()['low_stock_threshold'];
        $result=['id'=>$p->id,'slug'=>$p->slug,'name'=>$p->name,'short_desc'=>$p->short_desc ?? '',
            'category'=>$p->category ? $this->category($p->category) : null,'brand'=>$p->brand ? ['id'=>(string)$p->brand->id,'name'=>$p->brand->name] : null,
            'is_active'=>true,'is_featured'=>(bool)$p->is_featured,'description'=>$p->description ?? '', 'how_to_use'=>$p->how_to_use ?? '',
            'ingredients_raw'=>$p->ingredients_raw ?? '', 'attributes'=>$this->pairs($p->attributes),'origin_country'=>$p->origin_country,'gallery'=>$gallery,
            'rating_count'=>$p->reviewStats?->rating_count ?? 0,'rating_avg'=>(float)($p->reviewStats?->rating_avg ?? 0),
            'variants'=>$p->variants->map(function($v) use($gallery, $threshold){$stock = (int) ($v->batches_sum_quantity ?? 0); $images=$v->images->sortBy('sort_order')->map(fn($i)=>$this->image($i->storage_path,$i->alt_text))->values()->all(); return [
                'id'=>$v->id,'sku'=>$v->sku,'name'=>$v->name,'option_values'=>$this->pairs($v->option_values),'price'=>(int)$v->price,'compare_price'=>$v->compare_price===null ? null : (int)$v->compare_price,
                'stock_status'=>$stock === 0 ? 'out' : ($stock <= $threshold ? 'low' : 'in'),'is_active'=>true,'image'=>$images[0] ?? $gallery[0] ?? $this->image(null),'gallery'=>$images ?: $gallery];})->values()->all()];
        if($detail){$usage=$p->usageImages->first();$result['usage_image']=$usage ? $this->image($usage->storage_path,$usage->alt_text) : null;}
        if(!$detail){foreach(['description','how_to_use','ingredients_raw','attributes','origin_country','gallery'] as $key)unset($result[$key]);foreach($result['variants'] as &$variant)unset($variant['gallery']);unset($variant);}
        return $result;
    }
    public function products(array $f): array {
        $q=$this->available(); $term=trim($f['q'] ?? ''); $root=null;
        if(isset($f['category'])) { $root=Category::visibleOnStorefront()->where('slug',$f['category'])->firstOrFail();$ids=[$root->id];
            do{$next=Category::where('is_active',true)->whereIn('parent_id',$ids)->pluck('id')->all();$all=array_values(array_unique([...$ids,...$next]));$changed=count($all)!==count($ids);$ids=$all;}while($changed);$q->whereIn('category_id',$ids); }
        if(!empty($f['brand']))$q->whereIn('brand_id',explode(',',$f['brand']));
        $match=function($v)use($f,$term){$v->where('is_active',true);
            if($term!==''){$like='%'.str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$term).'%';$v->where(fn($s)=>$s->whereRaw('search_sku LIKE lower(unaccent(?))',[$like])->orWhereRaw('search_name LIKE lower(unaccent(?))',[$like])->orWhereHas('product',fn($p)=>$p->whereRaw('search_name LIKE lower(unaccent(?))',[$like])->orWhereHas('brand',fn($b)=>$b->whereRaw('search_name LIKE lower(unaccent(?))',[$like]))));}
            if(isset($f['min']))$v->where('price','>=',$f['min']);if(isset($f['max']))$v->where('price','<=',$f['max']);if(($f['sale'] ?? '')==='1')$v->whereColumn('compare_price','>','price');
            if(in_array($f['stock'] ?? '',['in','out'],true))$v->whereHas('batches',fn($b)=>$b->where('expiry_date','>=',InventoryAlerts::today())->where('quantity','>',0),$f['stock']==='in' ? '>=' : '<',1);};
        $q->whereHas('variants',$match);
        if(in_array($f['sort'] ?? '',['price-asc','price-desc'],true))$q->orderBy('variants_min_price',$f['sort']==='price-asc' ? 'asc' : 'desc');else $q->orderByDesc('is_featured');
        $this->load($q,false)->with(['variants'=>function($v)use($match){$match($v);$this->variantLoad($v,false);}]);
        $q->withMin(['variants'=>$match],'price');
        $threshold=app(SettingsService::class)->read()['low_stock_threshold'];
        $page=$q->orderBy('id')->paginate((int)($f['per_page'] ?? 12),['*'],'page',(int)($f['page'] ?? 1));return ['data'=>$page->getCollection()->map(fn($p)=>$this->product($p,false,$threshold))->all(),'meta'=>['page'=>$page->currentPage(),'per_page'=>$page->perPage(),'total'=>$page->total(),'last_page'=>$page->lastPage()], 'banner'=>app(PublicBanner::class)->forPlacement($root ? 'category' : 'products',$root)];
    }
    public function detail(string $slug): array { return $this->product($this->load($this->available()->where('slug',$slug))->firstOrFail()); }
    public function hydrate(array $ids): array {
        $threshold=app(SettingsService::class)->read()['low_stock_threshold'];
        return $this->load($this->available()->whereHas('variants',fn($v)=>$v->whereIn('id',$ids)),false)->get()->map(fn($p)=>$this->product($p,false,$threshold))->all();
    }
    public function navigation(): array {return ['source'=>'live','categories'=>$this->categories(),'products'=>[],'low_stock_threshold'=>app(SettingsService::class)->read()['low_stock_threshold'],'hero'=>['image'=>'/images/product-placeholder.svg','alt'=>'Mya Cosmetics']];}
    public function storefront(): array {
        $hero=app(PublicBanner::class)->forPlacement('home_hero');
        $threshold=app(SettingsService::class)->read()['low_stock_threshold'];
        return ['source'=>'live','categories'=>$this->categories(),'products'=>$this->load($this->available(),false)->orderByDesc('is_featured')->orderBy('id')->limit(12)->get()->map(fn($p)=>$this->product($p,false,$threshold))->all(),
            'low_stock_threshold'=>$threshold,'hero'=>$hero ?? ['image'=>'/images/product-placeholder.svg','alt'=>'Mya Cosmetics']];
    }
}
