<?php
namespace App\Services;
use App\Models\{InventoryBatch, ProductVariant};
use Illuminate\Database\Eloquent\Builder;
class InventoryAlerts
{
    public static function today(): string { return now('Asia/Ho_Chi_Minh')->toDateString(); }
    public static function available(Builder $query): Builder {
        return $query->where('expiry_date', '>=', self::today())->where('quantity', '>', 0);
    }
    public static function variants(): Builder {
        return ProductVariant::select(['product_variants.id', 'product_id', 'sku', 'name', 'price', 'is_active'])
            ->where('is_active', true)->whereHas('product', fn ($query) => $query->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('brand_id')->orWhereHas('brand', fn ($b) => $b->where('is_active', true)))
                ->where(fn ($q) => $q->whereNull('category_id')->orWhereHas('category', fn ($c) => $c->where('is_active', true))))
            ->with('product:id,name')->withSum(['batches as sellable_stock' => fn ($query) => self::available($query)], 'quantity');
    }
    public static function batches(): Builder {
        return InventoryBatch::select(['inventory_batches.id', 'variant_id', 'batch_code', 'quantity', 'expiry_date'])
            ->with(['variant:id,product_id,sku', 'variant.product:id,name'])->where('quantity', '>', 0)
            ->where('expiry_date', '<=', now('Asia/Ho_Chi_Minh')->addDays(app(SettingsService::class)->read()['expiry_warning_days'])->toDateString());
    }
}
