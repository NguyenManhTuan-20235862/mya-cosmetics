<?php
namespace App\Filament\Support;

use App\Models\ProductVariant;

class CatalogChoices
{
    public static function query(): \Illuminate\Database\Eloquent\Builder
    {
        return ProductVariant::query()->select(['id','product_id','sku','name','price','is_active'])
            ->with(['product.images'=>fn($q)=>$q->orderBy('sort_order')->orderBy('id')->limit(1)])
            ->withSum(['batches as available_quantity'=>fn($q)=>$q->where('expiry_date','>=',\App\Services\InventoryAlerts::today())],'quantity');
    }
    public static function search(string $search,bool $sellingOnly=false,?string $productId=null): array
    {
        if($productId && !\Illuminate\Support\Str::isUuid($productId))return [];
        return self::query()->when($sellingOnly,fn($q)=>$q->where('is_active',true)->whereHas('product',fn($p)=>$p->where('is_active',true)))
            ->when($productId,fn($q)=>$q->where('product_id',$productId))
            ->where(fn($q)=>$q->where('sku','ilike','%'.$search.'%')->orWhere('name','ilike','%'.$search.'%')
                ->orWhereHas('product',fn($p)=>$p->where('name','ilike','%'.$search.'%')))
            ->orderBy('sku')->limit(30)->get()->mapWithKeys(fn($v)=>[$v->id=>self::label($v)])->all();
    }
    public static function selected(?string $id): ?string {return $id && \Illuminate\Support\Str::isUuid($id) && ($v=self::query()->find($id)) ? self::label($v):null;}
    public static function label(ProductVariant $variant): string
    {
        $path=$variant->product?->images->first()?->storage_path;
        $image=$path ? '<img alt="" width="36" height="36" loading="lazy" style="display:inline-block;object-fit:cover;margin-right:8px" src="'.e(route('admin.media',['path'=>$path])).'">':'';
        return $image.e(($variant->product?->name??'Sản phẩm').' — '.$variant->name).' <small>'.e($variant->sku.' · '.number_format((int)$variant->price).' ₫ · Còn '.(int)$variant->available_quantity).'</small>';
    }
}
