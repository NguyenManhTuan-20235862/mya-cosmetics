<?php

namespace App\Services;

use App\Services\StoreIntegration\StoreClient;
use App\Services\StoreIntegration\StoreProjection;
use App\Services\StoreIntegration\StoreRequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Read Store-owned fields only through explicitly mapped UUIDs. Origin content stays local. */
class StorefrontCatalogProjection
{
    // Reserve integer precision for the maximum 100-line cart and all accepted line quantities.
    public static function maximumPrice(): int
    {
        return min(999999999999, intdiv(intdiv(9007199254740991, 100), max(30, (int) config('shop.max_quantity_per_sku', 30))));
    }

    public static function safePrice(mixed $value): ?int
    {
        if (!is_string($value)&&!is_int($value)) return null;
        $decimal = (string) $value;
        if (! preg_match('/^(0|[1-9][0-9]{0,17})$/D', $decimal)) return null;
        $max = (string) self::maximumPrice();
        if (strlen($decimal)>strlen($max)||(strlen($decimal)===strlen($max)&&strcmp($decimal,$max)>0)) return null;
        return (int) $decimal;
    }

    public static function scope($query)
    {
        return $query->join('store_variant_mappings as svm','svm.origin_variant_id','=','product_variants.id')
            ->join('store_catalog_projections as sc','sc.store_product_id','=','svm.store_product_id')
            ->where('sc.active',true)->whereBetween('sc.sale_price_vnd',[0,self::maximumPrice()])
            ->reorder('sc.sku');
    }

    public static function validateQuantity(string $variant, int $quantity): void
    {
        $item=DB::table('store_variant_mappings as svm')->join('store_catalog_projections as sc','sc.store_product_id','=','svm.store_product_id')
            ->where('svm.origin_variant_id',$variant)->where('sc.active',true)->select('sc.store_product_id','sc.sku','sc.sale_price_vnd','sc.stock_status')->first();
        $price=$item?self::safePrice($item->sale_price_vnd):null;
        $deny=static fn()=>ValidationException::withMessages(['quantity'=>'Không xác minh được giá hoặc tồn kho hiện tại. Vui lòng thử lại.']);
        if (!$item||$price===null||!StoreProjection::fresh()||!in_array($item->stock_status,['in','low'],true)) throw $deny();
        // The network read is not a stock hold. Store repeats it atomically at order creation.
        try {
            $result=app(StoreClient::class)->validateCheckout([['storeProductId'=>(string)$item->store_product_id,'sku'=>$item->sku,'quantity'=>$quantity,'expectedUnitPriceVnd'=>(string)$price]]);
        } catch (StoreRequestException) {
            throw $deny();
        }
        $line=$result['lines'][0]??null;
        if (!is_array($line)||count($result['lines'])!==1||($line['storeProductId']??null)!==(string)$item->store_product_id||($line['requestedQuantity']??null)!==$quantity||($line['eligible']??null)!==true||($line['priceVnd']??null)!==(string)$price||!in_array($line['stockStatus']??null,['in','low'],true)) throw $deny();
    }
}
