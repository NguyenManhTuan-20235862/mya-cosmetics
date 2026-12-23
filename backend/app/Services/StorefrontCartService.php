<?php

namespace App\Services;

use App\Models\Cart;
use App\Services\StoreIntegration\StoreClient;
use App\Models\CartItem;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StorefrontCartService
{
    public function __construct(
        private readonly StorefrontSession $session,
        private readonly PublicCatalog $catalog,
    ) {}

    private function cartData(?Cart $c, bool $summary = false): array
    {
        if (! $c) {
            return ['entries' => [], 'products' => [], 'detailed' => ! $summary];
        }
        $items = $c->items()->orderBy('id')->get();

        return ['entries' => $items->map(fn ($i) => ['variantId' => $i->variant_id, 'quantity' => $i->quantity])->all(), 'products' => $summary || $items->isEmpty() ? [] : $this->catalog->hydrate($items->pluck('variant_id')->all()), 'detailed' => ! $summary];
    }

    public function cart(Request $r): array
    {
        $c = $this->session->findCart($r);
        // Carts saved before the per-SKU cap may hold more; lower them so they can still be edited and ordered.
        $c?->items()->where('quantity', '>', self::maximum())->update(['quantity' => self::maximum()]);

        return $this->cartData($c, $r->boolean('summary'));
    }

    public static function maximum(): int
    {
        return (int) config('shop.max_quantity_per_sku');
    }

    public function putCart(Request $r, int $quantity, string $variant): array
    {
        $quantity = min($quantity, self::maximum());

        return DB::transaction(function () use ($r, $variant, $quantity) {
            $c = $this->session->cart($r);
            $c = Cart::whereKey($c->id)->lockForUpdate()->firstOrFail();
            $old = $c->items()->where('variant_id', $variant)->first();
            if (! $old || $quantity > $old->quantity) {
                if (StoreClient::enabled()) {
                    if (!$this->catalog->available()->whereHas('variants',fn($v)=>$v->where('product_variants.id',$variant))->exists()) {
                        throw ValidationException::withMessages(['quantity'=>'Sản phẩm không còn khả dụng.']);
                    }
                    StorefrontCatalogProjection::validateQuantity($variant,$quantity);
                } else {
                    $sku = ProductVariant::whereKey($variant)->where('is_active', true)
                        ->whereHas('product', fn ($product) => $product->availableForSale())
                        ->withSum(['batches' => fn ($batches) => InventoryAlerts::available($batches)], 'quantity')
                        ->first();
                    if (! $sku || (int) $sku->batches_sum_quantity < $quantity) {
                        throw ValidationException::withMessages(['quantity' => 'SKU ngừng bán hoặc không đủ tồn hiện tại.']);
                    }
                }
            }
            if (! $old && $c->items()->count() >= 100) {
                throw ValidationException::withMessages(['cart' => 'Tối đa 100 SKU.']);
            }
            CartItem::updateOrCreate(['cart_id' => $c->id, 'variant_id' => $variant], ['quantity' => $quantity]);
            $c->touch();

            return $this->cartData($c, $r->boolean('summary'));
        }, 3);
    }

    public function deleteCart(Request $r, string $variant): array
    {
        return DB::transaction(function () use ($r, $variant) {
            $c = $this->session->findCart($r, true);
            if (! $c) {
                return $this->cartData(null, $r->boolean('summary'));
            }
            $c->items()->where('variant_id', $variant)->delete();

            return $this->cartData($c, $r->boolean('summary'));
        }, 3);
    }
}
