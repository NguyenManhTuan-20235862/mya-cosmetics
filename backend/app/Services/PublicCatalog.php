<?php
namespace App\Services;
use App\Models\{Product, Category, Brand};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB, Storage};
use App\Services\StoreIntegration\StoreClient;
use App\Services\StoreIntegration\StoreProjection;
class PublicCatalog {
    private const SKIN_LABEL = "regexp_replace(skin_tag.value, '^[[:space:]]+|[[:space:]]+$', '', 'g')";
    private const SKIN_KEY = 'lower('.self::SKIN_LABEL.')';

    public function available(): Builder {
        if(StoreClient::enabled())return Product::query()
            ->where(fn($q)=>$q->whereNull('brand_id')->orWhereHas('brand',fn($b)=>$b->where('is_active',true)))
            ->where(fn($q)=>$q->whereNull('category_id')->orWhereHas('category',fn($c)=>$c->visibleOnStorefront()))
            ->whereHas('variants',fn($v)=>StorefrontCatalogProjection::scope($v));
        return Product::availableForSale()->whereHas('variants',fn($v)=>$v->where('is_active',true));
    }
    public function variantLoad($v,bool $detail=true,bool $alreadyScoped=false) {
        if(StoreClient::enabled()){
            if(!$alreadyScoped)StorefrontCatalogProjection::scope($v);
            return $v->select(['product_variants.id','product_variants.product_id','product_variants.option_values','product_variants.compare_price','sc.sku','sc.name','sc.sale_price_vnd as price','sc.active as is_active','sc.stock_status as store_stock_status','sc.store_product_id','sc.category_id as store_category_id','sc.category_name as store_category_name','sc.brand_id as store_brand_id','sc.brand_name as store_brand_name','sc.base_unit_name as store_base_unit_name'])
                ->with(['images'=>fn($i)=>$detail ? $i->orderBy('sort_order')->orderBy('id') : $i->orderBy('sort_order')->orderBy('id')->limit(1)]);
        }
        return $v->select(['id','product_id','sku','name','option_values','price','compare_price','is_active'])
            ->with(['images'=>fn($i)=>$detail ? $i->orderBy('sort_order')->orderBy('id') : $i->orderBy('sort_order')->orderBy('id')->limit(1)])
            ->withSum(['batches'=>fn($b)=>$b->where('expiry_date','>=',InventoryAlerts::today())->where('quantity','>',0)],'quantity');
    }
    public function load(Builder $q,bool $detail=true): Builder {
        if(!$detail)$q->select(['products.id','brand_id','category_id','name','slug','short_desc','is_active','is_featured','created_at','attributes']);
        if ($detail) $q->with('usageImages');
        return $q->with(['category:id,name,slug,parent_id,is_active,image_path,image_alt','brand:id,name,is_active',
            'images'=>fn($i)=>$detail ? $i : $i->whereNull('variant_id')->limit(1),'reviewStats',
            'variants'=>fn($v)=>$this->variantLoad(StoreClient::enabled()?$v:$v->where('is_active',true),$detail)]);
    }
    public function image(?string $path,?string $alt=null): array { return ['url'=>$path ? Storage::disk('s3')->url($path) : '/images/product-placeholder.svg','alt_text'=>$alt ?: 'Ảnh sản phẩm chưa được cung cấp']; }
    public function category(Category $c): array { return ['id'=>(string)$c->id,'slug'=>$c->slug,'name'=>$c->name,'parent_id'=>$c->parent_id===null ? null : (string)$c->parent_id,'is_active'=>true,'image_index'=>null,'image'=>$this->image($c->image_path,$c->image_alt ?: $c->name)]; }
    public function categories(): array { return Category::visibleOnStorefront()->orderBy('sort_order')->orderBy('id')->get()->map(fn($c)=>$this->category($c))->all(); }
    public function brands(): array { return Brand::where('is_active',true)->orderBy('name')->get()->map(fn($b)=>['id'=>(string)$b->id,'name'=>$b->name])->all(); }
    private function pairs($value): array {return collect((array)$value)->filter(fn($v)=>is_string($v)||is_numeric($v))->map(fn($v)=>(string)$v)->all();}
    private function badges(Product $product): array
    {
        $badges = [];
        $days = (int) config('shop.catalog_new_badge_days', 30);
        $now = now();
        if ($days > 0 && $product->created_at?->betweenIncluded($now->copy()->subDays($days), $now)) {
            $badges[] = 'new';
        }
        $attributes = $product->attributes;
        foreach (['limited_edition', 'online_only'] as $badge) {
            if (($attributes[$badge] ?? null) === true) {
                $badges[] = $badge;
            }
        }

        return $badges;
    }
    public function product(Product $p,bool $detail=true,?int $threshold=null): array {
        $gallery=$p->images->whereNull('variant_id')->map(fn($i)=>$this->image($i->storage_path,$i->alt_text))->values()->all();
        $integrated=StoreClient::enabled();$fresh=$integrated&&StoreProjection::fresh();
        $threshold ??= $integrated?0:app(SettingsService::class)->read()['low_stock_threshold'];
        $result=['id'=>$p->id,'slug'=>$p->slug,'name'=>$p->name,'short_desc'=>$p->short_desc ?? '',
            'category'=>$p->category ? $this->category($p->category) : null,'brand'=>$p->brand ? ['id'=>(string)$p->brand->id,'name'=>$p->brand->name] : null,
            'is_active'=>true,'is_featured'=>(bool)$p->is_featured,'badges'=>$this->badges($p),'description'=>$p->description ?? '', 'how_to_use'=>$p->how_to_use ?? '',
            'ingredients_raw'=>$p->ingredients_raw ?? '', 'attributes'=>$this->pairs($p->attributes),'origin_country'=>$p->origin_country,'gallery'=>$gallery,
            'rating_count'=>$p->reviewStats?->rating_count ?? 0,'rating_avg'=>(float)($p->reviewStats?->rating_avg ?? 0),
            'variants'=>$p->variants->map(function($v) use($gallery, $threshold,$integrated,$fresh){$stock = $integrated?null:(int) ($v->batches_sum_quantity ?? 0); $images=$v->images->sortBy('sort_order')->map(fn($i)=>$this->image($i->storage_path,$i->alt_text))->values()->all(); return [
                'id'=>$v->id,'sku'=>$v->sku,'name'=>$v->name,'option_values'=>$this->pairs($v->option_values),'price'=>(int)$v->price,'compare_price'=>$integrated?StorefrontCatalogProjection::safePrice($v->compare_price):($v->compare_price===null ? null : (int)$v->compare_price),
                'stock_status'=>$integrated?($fresh&&in_array($v->store_stock_status,['in','low','out'],true)?$v->store_stock_status:null):($stock === 0 ? 'out' : ($stock <= $threshold ? 'low' : 'in')),'is_active'=>true,
                ...($integrated?['store_product_id'=>(string)$v->store_product_id,'store_category_id'=>$v->store_category_id,'store_category_name'=>$v->store_category_name,'store_brand_id'=>$v->store_brand_id,'store_brand_name'=>$v->store_brand_name,'store_base_unit_name'=>$v->store_base_unit_name,'price_stale'=>!$fresh]:[]),'image'=>$images[0] ?? $gallery[0] ?? $this->image(null),'gallery'=>$images ?: $gallery];})->values()->all()];
        if($detail){$usage=$p->usageImages->first();$result['usage_image']=$usage ? $this->image($usage->storage_path,$usage->alt_text) : null;}
        if(!$detail){foreach(['description','how_to_use','ingredients_raw','attributes','origin_country','gallery'] as $key)unset($result[$key]);foreach($result['variants'] as &$variant)unset($variant['gallery']);unset($variant);}
        return $result;
    }
    private function searchPattern(string $term): ?string
    {
        $term = trim($term);

        return $term === '' ? null : '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
    }

    private function variantFilter(array $f, ?string $like, bool $integrated): \Closure
    {
        $fresh = $integrated && StoreProjection::fresh();

        return function ($v) use ($f, $like, $integrated, $fresh) {
            if($integrated){
                StorefrontCatalogProjection::scope($v);
                if($like!==null)$v->where(fn($s)=>$s->whereRaw('lower(unaccent(sc.sku)) LIKE lower(unaccent(?))',[$like])->orWhereRaw('lower(unaccent(sc.name)) LIKE lower(unaccent(?))',[$like])->orWhereHas('product',fn($p)=>$p->whereRaw('search_name LIKE lower(unaccent(?))',[$like]))->orWhereRaw('lower(unaccent(sc.brand_name)) LIKE lower(unaccent(?))',[$like]));
                if(isset($f['min']))$v->where('sc.sale_price_vnd','>=',$f['min']);if(isset($f['max']))$v->where('sc.sale_price_vnd','<=',$f['max']);
                if(($f['sale']??'')==='1')$v->whereColumn('product_variants.compare_price','>','sc.sale_price_vnd')->where('product_variants.compare_price','<=',StorefrontCatalogProjection::maximumPrice());
                if(in_array($f['stock']??'',['in','out'],true)){if(!$fresh)$v->whereRaw('1=0');else $v->whereIn('sc.stock_status',$f['stock']==='in'?['in','low']:['out']);}
                return;
            }
            $v->where('is_active',true);
            if($like!==null)$v->where(fn($s)=>$s->whereRaw('search_sku LIKE lower(unaccent(?))',[$like])->orWhereRaw('search_name LIKE lower(unaccent(?))',[$like])->orWhereHas('product',fn($p)=>$p->whereRaw('search_name LIKE lower(unaccent(?))',[$like])->orWhereHas('brand',fn($b)=>$b->whereRaw('search_name LIKE lower(unaccent(?))',[$like]))));
            if(isset($f['min']))$v->where('price','>=',$f['min']);if(isset($f['max']))$v->where('price','<=',$f['max']);if(($f['sale'] ?? '')==='1')$v->whereColumn('compare_price','>','price');
            if(in_array($f['stock'] ?? '',['in','out'],true))$v->whereHas('batches',fn($b)=>$b->where('expiry_date','>=',InventoryAlerts::today())->where('quantity','>',0),$f['stock']==='in' ? '>=' : '<',1);
        };
    }

    public function products(array $f): array {
        $integrated=StoreClient::enabled();$q=$this->available();$root=null;
        if(isset($f['category'])) { $root=Category::visibleOnStorefront()->where('slug',$f['category'])->firstOrFail();$ids=[$root->id];
            do{$next=Category::where('is_active',true)->whereIn('parent_id',$ids)->pluck('id')->all();$all=array_values(array_unique([...$ids,...$next]));$changed=count($all)!==count($ids);$ids=$all;}while($changed);$q->whereIn('category_id',$ids); }
        if(!empty($f['brand']))$q->whereIn('brand_id',explode(',',$f['brand']));
        if (!empty($f['skin'])) {
            $q->whereExists(DB::query()->fromRaw('unnest(products.skin_types) AS skin_tag(value)')
                ->selectRaw('1')->whereIn(DB::raw(self::SKIN_KEY), $f['skin']));
        }
        $match=$this->variantFilter($f,$this->searchPattern($f['q'] ?? ''),$integrated);
        $q->whereHas('variants',$match);
        match ($f['sort'] ?? 'default') {
            'price-asc' => $q->orderBy('variants_min_price'),
            'price-desc' => $q->orderByDesc('variants_min_price'),
            'newest' => $q->orderByRaw('created_at desc nulls last'),
            default => $q->orderByDesc('is_featured'),
        };
        $this->load($q,false)->with(['variants'=>function($v)use($match){$match($v);$this->variantLoad($v,false,true);}]);
        $q->withMin(['variants as variants_min_price'=>$match],$integrated?'sc.sale_price_vnd':'price');
        $threshold=StoreClient::enabled()?0:app(SettingsService::class)->read()['low_stock_threshold'];
        $page=$q->orderBy('id')->paginate((int)($f['per_page'] ?? 12),['*'],'page',(int)($f['page'] ?? 1));return ['data'=>$page->getCollection()->filter(fn($p)=>$p->variants->isNotEmpty())->map(fn($p)=>$this->product($p,false,$threshold))->values()->all(),'meta'=>['page'=>$page->currentPage(),'per_page'=>$page->perPage(),'total'=>$page->total(),'last_page'=>$page->lastPage()], 'banner'=>app(PublicBanner::class)->forPlacement($root ? 'category' : 'products',$root)];
    }
    public function suggest(string $term): array
    {
        $like = $this->searchPattern($term);
        if ($like === null) {
            return [];
        }

        $brands = Brand::where('is_active', true)->whereRaw('search_name LIKE lower(unaccent(?))', [$like])
            ->orderBy('name')->orderBy('id')->limit(2)->get(['name', 'slug'])
            ->map(fn ($brand) => ['type' => 'brand', 'name' => $brand->name, 'slug' => $brand->slug]);
        $categories = Category::visibleOnStorefront()->whereRaw('lower(unaccent(name)) LIKE lower(unaccent(?))', [$like])
            ->orderBy('name')->orderBy('id')->limit(2)->get(['name', 'slug'])
            ->map(fn ($category) => ['type' => 'category', 'name' => $category->name, 'slug' => $category->slug]);

        $integrated = StoreClient::enabled();
        $match = $this->variantFilter(['stock' => 'in'], $like, $integrated);
        $products = $this->available()->whereHas('variants', $match)
            ->with([
                'brand:id,name',
                'images' => fn ($images) => $images->whereNull('variant_id')->limit(1),
                'variants' => function ($variants) use ($match) {
                    $match($variants);
                    $this->variantLoad($variants, false, true);
                },
            ])
            ->orderByDesc('is_featured')->orderBy('id')
            ->limit(min(5, 8 - $brands->count() - $categories->count()))
            ->get(['id', 'brand_id', 'name', 'slug'])
            ->filter(fn ($product) => $product->variants->isNotEmpty())
            ->map(function ($product) use ($integrated) {
                $variant = $product->variants->sortBy('price', SORT_NUMERIC)->first();
                $price = (int) $variant->price;
                $compare = $integrated
                    ? StorefrontCatalogProjection::safePrice($variant->compare_price)
                    : (int) $variant->compare_price;
                $image = $variant->images->first() ?? $product->images->first();

                return [
                    'type' => 'product',
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'image' => $this->image($image?->storage_path, $image?->alt_text),
                    'brand' => $product->brand ? ['id' => (string) $product->brand->id, 'name' => $product->brand->name] : null,
                    'price' => $price,
                    'price_max' => (int) $product->variants->max('price'),
                    'compare_price' => $compare > $price ? $compare : null,
                ];
            });

        return [...$products->values(), ...$brands, ...$categories];
    }
    public function detail(string $slug): array { $p=$this->load($this->available()->where('slug',$slug))->firstOrFail();abort_if($p->variants->isEmpty(),404);return $this->product($p); }
    public function hydrate(array $ids): array {
        $threshold=StoreClient::enabled()?0:app(SettingsService::class)->read()['low_stock_threshold'];
        return $this->load($this->available()->whereHas('variants',fn($v)=>$v->whereIn('product_variants.id',$ids)),false)->get()->filter(fn($p)=>$p->variants->isNotEmpty())->map(fn($p)=>$this->product($p,false,$threshold))->values()->all();
    }
    private function sellableSkinTags(): Builder
    {
        $match = $this->variantFilter(['stock' => 'in'], null, StoreClient::enabled());

        return $this->available()->whereHas('variants', $match)
            ->crossJoin(DB::raw('LATERAL unnest(products.skin_types) AS skin_tag(value)'))
            ->whereRaw(self::SKIN_LABEL." <> ''");
    }

    public function matchSkinTypes(array $values): array
    {
        $placeholders = implode(', ', array_fill(0, count($values), '?'));

        return DB::query()->fromRaw("unnest(ARRAY[$placeholders]::text[]) AS skin_tag(value)", $values)
            ->whereIn(DB::raw(self::SKIN_KEY), $this->sellableSkinTags()->selectRaw(self::SKIN_KEY))
            ->selectRaw(self::SKIN_KEY.' AS normalized')
            ->orderBy('normalized')->pluck('normalized')->all();
    }

    public function navigation(): array
    {
        $skinTypes = $this->sellableSkinTags()
            ->selectRaw(self::SKIN_KEY.' AS normalized, min('.self::SKIN_LABEL.' COLLATE "C") AS label')
            ->groupBy('normalized')->orderBy('normalized')->pluck('label')->all();

        return [
            'source' => 'live',
            'categories' => $this->categories(),
            'products' => [],
            'budgets' => config('shop.catalog_budgets', [200000, 500000, 1000000]),
            'skin_types' => $skinTypes,
            'low_stock_threshold' => StoreClient::enabled() ? null : app(SettingsService::class)->read()['low_stock_threshold'],
            'hero' => ['image' => '/images/product-placeholder.svg', 'alt' => 'Mya Cosmetics'],
        ];
    }
    public function storefront(): array {
        $hero=app(PublicBanner::class)->forPlacement('home_hero');
        $threshold=StoreClient::enabled()?0:app(SettingsService::class)->read()['low_stock_threshold'];
        return ['source'=>'live','categories'=>$this->categories(),'products'=>$this->load($this->available(),false)->orderByDesc('is_featured')->orderBy('id')->limit(12)->get()->filter(fn($p)=>$p->variants->isNotEmpty())->map(fn($p)=>$this->product($p,false,$threshold))->values()->all(),
            'low_stock_threshold'=>StoreClient::enabled()?null:$threshold,'hero'=>$hero ?? ['image'=>'/images/product-placeholder.svg','alt'=>'Mya Cosmetics']];
    }
}
