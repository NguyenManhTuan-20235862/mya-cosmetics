<?php
namespace App\Services\StoreIntegration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class StoreSynchronizer
{
    public function __construct(private readonly StoreClient $client) {}

    private static function cursor(mixed $v): string
    {
        if (!is_string($v)||$v===''||strlen($v)>2048) StoreProjection::invalid();
        return $v;
    }

    private static function page(array $p): array
    {
        if (!is_array($p['items']??null)||!array_is_list($p['items'])||count($p['items'])>500
            || !is_bool($p['hasMore']??null)) StoreProjection::invalid();
        if ($p['hasMore'] && count($p['items'])===0) StoreProjection::invalid();
        return $p['items'];
    }

    private function snapshot(): void
    {
        DB::table('store_integration_state')->where('id',1)->update(['last_success_at'=>null]);
        $run=(string) Str::uuid();
        $cursor=null;$watermark=null;$count=0;
        // All staging belongs to the exclusive poll lock. A process crash cannot
        // leave an old partial snapshot visible, and next exclusive run clears it.
        DB::table('store_catalog_snapshot_rows')->delete();
        try {
            do {
                $p=$this->client->catalog($cursor);
                $items=self::page($p);
                $mark=StoreProjection::decimal($p['snapshotWatermark']??null,19);
                if ($watermark!==null&&$mark!==$watermark) StoreProjection::invalid();
                $watermark=$mark;
                $rows=[];
                foreach ($items as $item) {
                    if (!is_array($item)) StoreProjection::invalid();
                    $item=StoreProjection::catalog($item);
                    if (!$item['active']) StoreProjection::invalid();
                    $rows[]=['run_id'=>$run,'store_product_id'=>$item['storeProductId'],'projection'=>StoreProjection::json($item)];
                }
                if ($rows) DB::table('store_catalog_snapshot_rows')->insert($rows);
                $count+=count($rows);
                if ($count>100000) StoreProjection::invalid();
                $next=$p['hasMore']?self::cursor($p['nextCursor']??null):null;
                if ($next!==null&&$cursor===$next) StoreProjection::invalid();
                $cursor=$next;
            } while ($p['hasMore']);

            $eventCursor=self::cursor($p['eventCursor']??null);
            $deltaCursor=self::cursor($p['deltaCursor']??null);

            // Recover known accepted orders; do not invent missing bookings or
            // use a raw sequence as cursor. A missing accepted order is data-loss
            // evidence and blocks freshness until operators investigate.
            $orders=DB::table('store_order_projections')->pluck('origin_order_id')->all();
            if (\Illuminate\Support\Facades\Schema::hasTable('store_checkout_requests')) {
                $orders=array_unique(array_merge($orders,DB::table('store_checkout_requests')->where('state','CONFIRMED')->pluck('origin_order_id')->all()));
            }
            foreach ($orders as $id) {
                try { $order=$this->client->getOrder($id); }
                catch (StoreRequestException $e) {
                    if ($e->status===404) {
                        DB::table('store_order_projections')->where('origin_order_id',$id)->update(['verified'=>false]);
                        throw new StoreRequestException(503,'STORE_ORDER_RECOVERY_MISSING');
                    }
                    throw $e;
                }
                if (($order['originOrderId']??null)!==$id) StoreProjection::invalid();
                $old=DB::table('store_order_projections')->where('origin_order_id',$id)->first();
                if ($old && StoreProjection::compare(StoreProjection::decimal($order['version']??null,19),(string)$old->version)<0) {
                    DB::table('store_order_projections')->where('origin_order_id',$id)->update(['verified'=>false]);
                    throw new StoreRequestException(503,'STORE_ORDER_RECOVERY_REGRESSED');
                }
                StoreProjection::applyOrder($order);
            }
            DB::transaction(function () use ($run,$eventCursor,$deltaCursor,$watermark) {
                foreach (DB::table('store_catalog_snapshot_rows')->where('run_id',$run)->orderBy('store_product_id')->cursor() as $row) {
                    StoreProjection::applyCatalog(json_decode($row->projection,true,512,JSON_THROW_ON_ERROR),true);
                }
                // Absence from complete snapshot is authoritative non-sellable.
                // Keep previous projection/version for history and manifest drift.
                DB::table('store_catalog_projections')->whereNotExists(function ($q) use ($run) {
                    $q->selectRaw('1')->from('store_catalog_snapshot_rows')->where('run_id',$run)
                        ->whereColumn('store_catalog_snapshot_rows.store_product_id','store_catalog_projections.store_product_id');
                })->update(['active'=>false,'stock_status'=>'unknown','sale_price_vnd'=>null]);
                DB::table('store_integration_state')->where('id',1)->update(['event_cursor'=>$eventCursor,'delta_cursor'=>$deltaCursor,
                    'watermark'=>$watermark,'last_success_at'=>null,'last_error'=>null]);
            });
        } finally {
            DB::table('store_catalog_snapshot_rows')->where('run_id',$run)->delete();
        }
    }

    public function poll(): bool
    {
        if (!StoreClient::enabled()) return false;
        $lock=DB::selectOne("select pg_try_advisory_lock(hashtextextended('origin-store-poll',0)) locked");
        if (!$lock->locked) return false;
        try {
            $state=DB::table('store_integration_state')->where('id',1)->first();
            if ($state->retry_after && strtotime($state->retry_after)>time()) return false;
            if (!$state->event_cursor) $this->snapshot();
            for ($page=0;$page<201;$page++) {
                $state=DB::table('store_integration_state')->where('id',1)->first();
                try { $p=$this->client->events($state->event_cursor); }
                catch (StoreRequestException $e) {
                    if ($e->status!==410 || $page!==0) throw $e;
                    $this->snapshot();
                    continue;
                }
                $items=self::page($p);
                $next=self::cursor($p['nextCursor']??null);
                $high=StoreProjection::decimal($p['highWatermark']??null,19);
                if (StoreProjection::compare($high,(string)$state->watermark)<0) StoreProjection::invalid();
                DB::transaction(function () use ($items,$next,$high,$p,$state) {
                    $last=(string)$state->watermark;
                    foreach ($items as $item) {
                        if (!is_array($item)) StoreProjection::invalid();
                        $sequence=StoreProjection::decimal($item['sequence']??null,19);
                        if (StoreProjection::compare($sequence,$high)>0) StoreProjection::invalid();
                        if (StoreProjection::compare($sequence,$last)<=0 && !DB::table('store_event_inbox')->where('event_id',$item['eventId']??null)->exists()) StoreProjection::invalid();
                        // Sequence may skip events of other clients; cursor is authoritative.
                        StoreProjection::applyEvent($item);
                        if (StoreProjection::compare($sequence,$last)>0) $last=$sequence;
                    }
                    DB::table('store_integration_state')->where('id',1)->update([
                        'event_cursor'=>$next,'watermark'=>$p['hasMore']?$last:$high,
                        'last_success_at'=>$p['hasMore']?null:now(),'retry_after'=>null,'last_error'=>null,
                    ]);
                });
                if (!$p['hasMore']) return true;
            }
            throw new StoreRequestException(503,'STORE_EVENT_BACKLOG');
        } catch (\Throwable $e) {
            $code=$e instanceof StoreRequestException?$e->problemCode:'STORE_SYNC_FAILED';
            $retry=$e instanceof StoreRequestException?$e->retryAfter:null;
            DB::table('store_integration_state')->where('id',1)->update(['last_error'=>$code,'last_success_at'=>null,
                'retry_after'=>now()->addSeconds(max($retry??0,20+random_int(0,10)))]);
            Log::warning('Store synchronization unavailable',['code'=>$code]);
            return false;
        } finally {
            DB::selectOne("select pg_advisory_unlock(hashtextextended('origin-store-poll',0))");
        }
    }

    public function reconcile(bool $onDemand = false): bool
    {
        if (!StoreClient::enabled()) return false;
        $lock=DB::selectOne("select pg_try_advisory_lock(hashtextextended('origin-store-poll',0)) locked");
        if (!$lock->locked) return false;
        try {
            $day=now('Asia/Ho_Chi_Minh')->subHours(2)->toDateString();
            if (!$onDemand && DB::table('store_reconciliation_runs')->where('run_day',$day)->exists()) return true;
            if (!StoreProjection::fresh()) throw new StoreRequestException(503,'STORE_RECONCILIATION_NOT_COMPARABLE');
            $localWatermark=(string) DB::table('store_integration_state')->where('id',1)->value('watermark');
            $cursor=null;$watermark=null;$seen=[];$differences=[];$count=0;
            do {
                $p=$this->client->reconciliation($cursor);
                $mark=StoreProjection::decimal($p['snapshotWatermark']??null,19);
                if ($watermark!==null&&$watermark!==$mark) StoreProjection::invalid();
                if ($mark!==$localWatermark) throw new StoreRequestException(503,'STORE_RECONCILIATION_NOT_COMPARABLE');
                $watermark=$mark;
                foreach (self::page($p) as $item) {
                    if (!is_array($item)) StoreProjection::invalid();
                    $kind=$item['kind']??null;
                    $id=$kind==='catalog'?StoreProjection::uuid($item['storeProductId']??null):($item['originOrderId']??null);
                    if (!is_string($id)||!in_array($kind,['catalog','order'],true)) StoreProjection::invalid();
                    $key=$kind.':'.$id;
                    if (isset($seen[$key])) StoreProjection::invalid();
                    $seen[$key]=true;
                    $count++;
                    if ($count>100000) StoreProjection::invalid();
                    $version=StoreProjection::decimal($item['version']??null,19);
                    if ($kind==='catalog') {
                        $local=DB::table('store_catalog_projections')->where('store_product_id',$id)->first();
                        $hash=$item['hash']??null;
                        if ($local && (string)$local->version!==$version) throw new StoreRequestException(503,'STORE_RECONCILIATION_NOT_COMPARABLE');
                        if (!$local) $reason='MISSING_LOCAL';
                        elseif ((bool)$local->active !== ($item['active']??null) || (string)$local->version!==$version
                            || ($local->sale_price_vnd===null?null:(string)$local->sale_price_vnd)!==($item['salePriceVnd']??null)
                            || $local->stock_status!==($item['stockStatus']??null)
                            || StoreProjection::catalogHash(json_decode($local->projection,true,512,JSON_THROW_ON_ERROR))!==$hash) $reason='PROJECTION_DIFFERS';
                        elseif (!DB::table('store_variant_mappings')->where('store_product_id',$id)->exists() && $local->active) $reason='UNMAPPED_ACTIVE';
                        else $reason=null;
                    } else {
                        $local=DB::table('store_order_projections')->where('origin_order_id',$id)->first();
                        if ($local && (string)$local->version!==$version) throw new StoreRequestException(503,'STORE_RECONCILIATION_NOT_COMPARABLE');
                        if (!$local) $reason='MISSING_LOCAL';
                        elseif (!$local->verified||(string)$local->version!==$version||$local->web_status!==($item['webStatus']??null)
                            || StoreProjection::totalsHash(json_decode($local->projection,true,512,JSON_THROW_ON_ERROR))!==($item['totalsHash']??null)) $reason='PROJECTION_DIFFERS';
                        else $reason=null;
                    }
                    if ($reason) $differences[]=['kind'=>$kind,'id'=>$id,'reason'=>$reason,'storeVersion'=>$version,'localVersion'=>$local?(string)$local->version:null];
                }
                $next=$p['hasMore']?self::cursor($p['nextCursor']??null):null;
                if ($next!==null&&$next===$cursor) StoreProjection::invalid();
                $cursor=$next;
            } while ($p['hasMore']);
            foreach (DB::table('store_catalog_projections')->where('active',true)->select('store_product_id')->cursor() as $row) {
                if (!isset($seen['catalog:'.$row->store_product_id])) $differences[]=['kind'=>'catalog','id'=>$row->store_product_id,'reason'=>'MISSING_STORE'];
            }
            foreach (DB::table('store_order_projections')->select('origin_order_id')->cursor() as $row) {
                if (!isset($seen['order:'.$row->origin_order_id])) $differences[]=['kind'=>'order','id'=>$row->origin_order_id,'reason'=>'MISSING_STORE'];
            }
            if (!StoreProjection::fresh() || (string) DB::table('store_integration_state')->where('id',1)->value('watermark')!==$localWatermark) throw new StoreRequestException(503,'STORE_RECONCILIATION_NOT_COMPARABLE');
            DB::table('store_reconciliation_runs')->insert(['id'=>(string)Str::uuid(),'run_day'=>$onDemand?null:$day,'kind'=>$onDemand?'ON_DEMAND':'NIGHTLY','captured_at'=>now(),'snapshot_watermark'=>$watermark,
                'item_count'=>$count,'drift_count'=>count($differences),'differences'=>StoreProjection::json($differences)]);
            if ($differences) Log::warning('Store reconciliation drift',['count'=>count($differences),'day'=>$day]);
            return true;
        } catch (\Throwable $e) {
            Log::warning('Store reconciliation unavailable',['code'=>$e instanceof StoreRequestException?$e->problemCode:'STORE_RECONCILIATION_FAILED']);
            return false;
        } finally {
            DB::selectOne("select pg_advisory_unlock(hashtextextended('origin-store-poll',0))");
        }
    }
}
