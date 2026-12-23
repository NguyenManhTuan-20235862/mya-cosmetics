<?php
namespace App\Services\StoreIntegration;

use Illuminate\Support\Facades\DB;

final class StoreProjection
{
    public static function fresh(): bool
    {
        if (!StoreClient::enabled()) return false;
        $state = DB::table('store_integration_state')->where('id',1)->first();
        return $state && $state->last_success_at && !$state->last_error
            && strtotime($state->last_success_at) >= time() - (int) config('store-integration.stale_seconds',60);
    }

    public static function invalid(): never { throw new StoreRequestException(503, 'STORE_PROJECTION_INVALID'); }
    public static function decimal(mixed $v, int $digits = 18): string
    {
        if (!is_string($v) || !preg_match('/^(0|[1-9][0-9]{0,'.($digits-1).'})$/D', $v)) self::invalid();
        return $v;
    }
    public static function compare(string $a,string $b): int
    {
        return strlen($a) <=> strlen($b) ?: strcmp($a,$b);
    }
    public static function uuid(mixed $v): string
    {
        if (!is_string($v) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',$v)) self::invalid();
        return $v;
    }
    private static function text(mixed $v, int $max=200): string
    {
        if (!is_string($v) || $v==='' || mb_strlen($v)>$max) self::invalid();
        return $v;
    }
    public static function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_LINE_TERMINATORS|JSON_THROW_ON_ERROR);
    }
    public static function catalogHash(array $projection): string
    {
        ksort($projection,SORT_STRING);
        return hash('sha256',self::json($projection));
    }
    public static function totalsHash(array $projection): string
    {
        $totals=[];
        foreach (['subtotalVnd','discountVnd','shippingFeeVnd','prepaidVnd','totalVnd'] as $key) $totals[$key]=self::decimal($projection[$key]??null);
        return hash('sha256',self::json($totals));
    }
    public static function catalog(array $p): array
    {
        $base=['storeProductId'=>self::uuid($p['storeProductId']??null),'sku'=>self::text($p['sku']??null),'version'=>self::decimal($p['version']??null,19)];
        if (($p['active']??null)===false) {
            $deleted=self::text($p['deletedAt']??null);
            if (strtotime($deleted)===false) self::invalid();
            return $base+['active'=>false,'deletedAt'=>$deleted];
        }
        if (($p['active']??null)!==true || !in_array($p['stockStatus']??null,['in','low','out','unknown'],true)
            || !is_array($p['images']??null) || !array_is_list($p['images']) || count($p['images'])>5) self::invalid();
        $out=$base+['active'=>true,'name'=>self::text($p['name']??null),'baseUnitName'=>self::text($p['baseUnitName']??null),
            'salePriceVnd'=>self::decimal($p['salePriceVnd']??null),'stockStatus'=>$p['stockStatus']];
        foreach (['category','brand'] as $kind) {
            $out[$kind.'Id']=isset($p[$kind.'Id'])?self::uuid($p[$kind.'Id']):null;
            $out[$kind.'Name']=isset($p[$kind.'Name'])?self::text($p[$kind.'Name']):null;
        }
        foreach ($p['images'] as $image) {
            if (!is_string($image)||!filter_var($image,FILTER_VALIDATE_URL)||parse_url($image,PHP_URL_SCHEME)!=='https') self::invalid();
        }
        return $out+['images'=>$p['images']];
    }
    public static function applyCatalog(array $projection, bool $snapshot=false): void
    {
        $p=self::catalog($projection);
        $id=$p['storeProductId'];
        $old=DB::table('store_catalog_projections')->where('store_product_id',$id)->lockForUpdate()->first();
        if ($old) {
            $cmp=self::compare($p['version'],(string)$old->version);
            if ($cmp<0) { if ($snapshot) self::invalid(); return; }
            // A full snapshot can re-prove an absent previously quarantined row. Equal
            // version of genuine projections must match; never accept conflicting replay.
            if ($cmp===0) {
                $saved=json_decode($old->projection,true,512,JSON_THROW_ON_ERROR);
                if (self::catalogHash($saved)!==self::catalogHash($p)) self::invalid();
                // Snapshot absence quarantined this previously active projection. An
                // old event replay must not reopen it; only a new version or full
                // authoritative snapshot may prove sellability again.
                if (!$old->active && $p['active'] && !$snapshot) return;
            }
        }
        DB::table('store_catalog_projections')->updateOrInsert(['store_product_id'=>$id],[
            'sku'=>$p['sku'],'name'=>$p['name']??null,'base_unit_name'=>$p['baseUnitName']??null,
            'category_id'=>$p['categoryId']??null,'category_name'=>$p['categoryName']??null,
            'brand_id'=>$p['brandId']??null,'brand_name'=>$p['brandName']??null,
            'sale_price_vnd'=>$p['salePriceVnd']??null,'stock_status'=>$p['stockStatus']??'unknown',
            'active'=>$p['active'],'version'=>$p['version'],'projection'=>self::json($p),'refreshed_at'=>now(),
        ]);
    }

    public static function order(array $p): array
    {
        $id=$p['originOrderId']??null;
        if (!is_string($id)||!preg_match('/^[A-Za-z0-9._:-]{1,80}$/D',$id)
            || !in_array($p['webStatus']??null,['PENDING_CONFIRMATION','PREPARING','SHIPPING','DELIVERED','CANCELLED','RETURNED'],true)
            || !is_bool($p['canCancel']??null)||!is_bool($p['couponRestorable']??null)) self::invalid();
        $out=['originOrderId'=>$id,'storeBookingId'=>self::uuid($p['storeBookingId']??null),'bookingCode'=>self::text($p['bookingCode']??null),
            'webStatus'=>$p['webStatus'],'version'=>self::decimal($p['version']??null,19),'canCancel'=>$p['canCancel'],
            'couponRestorable'=>$p['couponRestorable'],'invoiceId'=>isset($p['invoiceId'])?self::uuid($p['invoiceId']):null,
            'shipmentId'=>isset($p['shipmentId'])?self::uuid($p['shipmentId']):null];
        foreach (['subtotalVnd','discountVnd','shippingFeeVnd','prepaidVnd','totalVnd'] as $key) $out[$key]=self::decimal($p[$key]??null);
        return $out;
    }
    public static function applyOrder(array $projection): void
    {
        $p=self::order($projection);
        DB::transaction(function () use ($p) {
            $id=$p['originOrderId'];
            DB::select('select pg_advisory_xact_lock(hashtextextended(?,0))',['store-projection-order:'.$id]);
            $old=DB::table('store_order_projections')->where('origin_order_id',$id)->lockForUpdate()->first();
            if ($old) {
                $cmp=self::compare($p['version'],(string)$old->version);
                if ($cmp<0) return;
                $prev=json_decode($old->projection,true,512,JSON_THROW_ON_ERROR);
                if ($prev['storeBookingId']!==$p['storeBookingId']) self::invalid();
                if ($cmp===0 && self::catalogHash($prev)!==self::catalogHash($p)) self::invalid();
            }
            DB::table('store_order_projections')->updateOrInsert(['origin_order_id'=>$id],[
                'web_status'=>$p['webStatus'],'version'=>$p['version'],'projection'=>self::json($p),'refreshed_at'=>now(),'verified'=>true,
            ]);
            if (class_exists(StoreCouponLifecycle::class)) StoreCouponLifecycle::applyProjection($p);
        });
    }

    public static function applyEvent(array $event): void
    {
        $id=self::uuid($event['eventId']??null);
        $sequence=self::decimal($event['sequence']??null,19);
        $version=self::decimal($event['version']??null,19);
        $aggregate=self::uuid($event['aggregateId']??null);
        $type=$event['type']??null;
        if (($event['schemaVersion']??null)!==1 || !is_array($event['projection']??null)) self::invalid();
        $p=match($type) {
            'catalog.changed','catalog.tombstone'=>self::catalog($event['projection']),
            'order.changed'=>self::order($event['projection']),
            default=>self::invalid(),
        };
        if ($p['version']!==$version || ($p['storeProductId']??$p['storeBookingId']??null)!==$aggregate
            || ($type==='catalog.changed' && !$p['active']) || ($type==='catalog.tombstone' && $p['active'])) self::invalid();
        $reason=self::text($event['reason']??null,80);
        $occurredAt=self::text($event['occurredAt']??null,80);
        if (strtotime($occurredAt)===false) self::invalid();
        $hash=self::catalogHash(['eventId'=>$id,'sequence'=>$sequence,'aggregateId'=>$aggregate,'version'=>$version,'type'=>$type,'reason'=>$reason,'occurredAt'=>$occurredAt,'projectionHash'=>self::catalogHash($p)]);
        $old=DB::table('store_event_inbox')->where('event_id',$id)->first();
        if ($old) { if ($old->fingerprint!==$hash) self::invalid(); return; }
        if ($type==='order.changed') self::applyOrder($p); else self::applyCatalog($p);
        DB::table('store_event_inbox')->insert(['event_id'=>$id,'sequence'=>$sequence,'aggregate_id'=>$aggregate,'event_type'=>$type,
            'version'=>$version,'fingerprint'=>$hash,'received_at'=>now()]);
    }
}
