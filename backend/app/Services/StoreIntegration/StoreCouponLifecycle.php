<?php
namespace App\Services\StoreIntegration;
use App\Models\Coupon;
use Illuminate\Support\Facades\DB;
class StoreCouponLifecycle {
 public static function consume(string $id):void {
  $hold=DB::table('store_coupon_holds')->where('origin_order_id',$id)->lockForUpdate()->first();if(!$hold||$hold->state!=='HELD')return;
  Coupon::whereKey($hold->coupon_id)->lockForUpdate()->firstOrFail();Coupon::whereKey($hold->coupon_id)->increment('used_count');DB::table('store_coupon_holds')->where('origin_order_id',$id)->update(['state'=>'CONSUMED','updated_at'=>now()]);
 }
 public static function reject(string $id):void {DB::table('store_coupon_holds')->where('origin_order_id',$id)->where('state','HELD')->update(['state'=>'RELEASED','updated_at'=>now()]);}
 public static function applyProjection(array $projection):void {
  if(($projection['webStatus']??null)!=='CANCELLED'||($projection['couponRestorable']??null)!==true)return;
  $id=$projection['originOrderId']??null;if(!is_string($id))return;
  $hold=DB::table('store_coupon_holds')->where('origin_order_id',$id)->lockForUpdate()->first();if(!$hold||$hold->state!=='CONSUMED')return;
  $coupon=Coupon::whereKey($hold->coupon_id)->lockForUpdate()->firstOrFail();if($coupon->used_count<1)throw new \LogicException('Coupon counter reconciliation required');
  Coupon::whereKey($hold->coupon_id)->decrement('used_count');DB::table('store_coupon_holds')->where('origin_order_id',$id)->update(['state'=>'RELEASED','updated_at'=>now()]);
 }
}
