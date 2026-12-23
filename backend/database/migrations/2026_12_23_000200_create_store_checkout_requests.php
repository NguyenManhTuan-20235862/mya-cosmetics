<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('store_checkout_requests',function(Blueprint $t){$t->uuid('origin_order_id')->primary();$t->string('principal_hash',64);$t->uuid('request_key');$t->uuid('store_request_key')->unique();$t->string('fingerprint',64);$t->string('state',20);$t->unsignedBigInteger('user_id')->nullable()->index();$t->uuid('cart_id')->nullable();$t->jsonb('payload');$t->jsonb('local_snapshot');$t->string('receiver_phone_hash',64)->index();$t->uuid('cancel_key')->nullable();$t->uuid('store_cancel_key')->nullable()->unique();$t->string('cancel_version',19)->nullable();$t->string('rejection_code',80)->nullable();$t->timestampTz('confirmed_at')->nullable();$t->timestampsTz();$t->unique(['principal_hash','request_key']);});
  DB::statement("ALTER TABLE store_checkout_requests ADD CONSTRAINT store_checkout_state CHECK (state IN ('PENDING_RESULT','CONFIRMED','REJECTED')), ADD CONSTRAINT store_checkout_confirmed CHECK ((state='CONFIRMED')=(confirmed_at IS NOT NULL))");
  DB::statement("CREATE UNIQUE INDEX store_checkout_one_pending ON store_checkout_requests(principal_hash) WHERE state='PENDING_RESULT'");
  Schema::create('store_coupon_holds',function(Blueprint $t){$t->uuid('origin_order_id')->primary();$t->foreign('origin_order_id')->references('origin_order_id')->on('store_checkout_requests')->restrictOnDelete();$t->foreignId('coupon_id')->constrained('coupons')->restrictOnDelete();$t->unsignedBigInteger('user_id');$t->string('state',10);$t->timestampsTz();$t->index(['coupon_id','user_id','state']);});
  DB::statement("ALTER TABLE store_coupon_holds ADD CONSTRAINT store_coupon_hold_state CHECK (state IN ('HELD','CONSUMED','RELEASED'))");
 }
 public function down():void {if(DB::table('store_checkout_requests')->exists())throw new RuntimeException('Cannot discard durable web checkout history');Schema::dropIfExists('store_coupon_holds');Schema::dropIfExists('store_checkout_requests');}
};
