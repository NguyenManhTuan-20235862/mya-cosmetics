<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up(): void {
        Schema::table('orders',fn(Blueprint $t)=>$t->string('shipping_fee_status',10)->default('final'));
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_shipping_status_check CHECK (shipping_fee_status IN ('pending','final'))");
        Schema::create('checkout_requests',function(Blueprint $t){$t->id();$t->string('principal_hash',64);$t->uuid('request_key');$t->string('fingerprint',64);$t->uuid('order_id')->nullable();$t->foreign('order_id')->references('id')->on('orders')->restrictOnDelete();$t->timestamps();$t->unique(['principal_hash','request_key']);});
        Schema::create('guest_order_access',function(Blueprint $t){$t->id();$t->uuid('order_id');$t->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();$t->string('secret_hash',64);$t->timestampTz('expires_at');$t->unique(['order_id','secret_hash']);});
        Schema::create('contact_requests',function(Blueprint $t){$t->id();$t->string('principal_hash',64);$t->uuid('request_key');$t->string('fingerprint',64);$t->unsignedBigInteger('contact_id');$t->timestamps();$t->unique(['principal_hash','request_key']);});
    }
    public function down(): void {Schema::dropIfExists('contact_requests');Schema::dropIfExists('guest_order_access');Schema::dropIfExists('checkout_requests');Schema::table('orders',fn(Blueprint $t)=>$t->dropColumn('shipping_fee_status'));}
};
