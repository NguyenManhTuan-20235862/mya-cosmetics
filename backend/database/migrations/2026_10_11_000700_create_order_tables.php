<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->string('order_code', 30)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('coupon_code', 50)->nullable();
            $table->string('status', 20)->default('new');
            $table->string('receiver_name', 150);
            $table->string('receiver_phone', 20);
            $table->string('receiver_email')->nullable();
            $table->jsonb('shipping_address');
            $table->text('customer_note')->nullable();
            $table->decimal('subtotal', 12, 0);
            $table->decimal('discount_amount', 12, 0)->default(0);
            $table->decimal('shipping_fee', 12, 0)->default(0);
            $table->integer('points_used')->default(0);
            $table->decimal('total', 12, 0);
            // Client retry protection. Generated once per checkout attempt, not per request.
            $table->uuid('idempotency_key')->unique();
            $table->string('carrier', 50)->nullable();
            $table->string('tracking_code', 80)->nullable();
            $table->timestampTz('shipped_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->text('internal_note')->nullable();
            $table->timestampsTz();
            $table->index(['user_id','created_at']);
            $table->index(['status','created_at']);
            $table->index('receiver_phone');
            $table->index('coupon_id');
            $table->unique(['id','user_id'], 'orders_id_user_unique');
            $table->unique(['id','coupon_id'], 'orders_id_coupon_unique');
        });
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (status IN ('new','confirmed','packing','shipping','delivered','cancelled','returned')), ADD CONSTRAINT orders_content_check CHECK (btrim(order_code) <> '' AND btrim(receiver_name) <> '' AND btrim(receiver_phone) <> '' AND (coupon_id IS NULL OR NULLIF(btrim(coupon_code),'') IS NOT NULL)), ADD CONSTRAINT orders_money_check CHECK (subtotal >= 0 AND discount_amount >= 0 AND discount_amount <= subtotal AND shipping_fee >= 0 AND points_used >= 0 AND total = subtotal - discount_amount + shipping_fee AND total >= 0)");
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_shipping_dates_check CHECK (shipped_at IS NULL OR delivered_at IS NULL OR delivered_at >= shipped_at)');
        DB::statement(<<<'SQL'
ALTER TABLE orders ADD CONSTRAINT orders_address_check CHECK (
    jsonb_typeof(shipping_address) = 'object'
    AND jsonb_exists_all(shipping_address, ARRAY['province','ward','street'])
    AND jsonb_typeof(shipping_address->'province') = 'string' AND btrim(shipping_address->>'province') <> ''
    AND jsonb_typeof(shipping_address->'ward') = 'string' AND btrim(shipping_address->>'ward') <> ''
    AND jsonb_typeof(shipping_address->'street') = 'string' AND btrim(shipping_address->>'street') <> ''
    AND (NOT jsonb_exists(shipping_address, 'district') OR shipping_address->'district' = 'null'::jsonb
         OR (jsonb_typeof(shipping_address->'district') = 'string' AND btrim(shipping_address->>'district') <> ''))
)
SQL);
        Schema::create('order_items', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('order_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_id')->constrained()->restrictOnDelete();
            $table->uuid('variant_id')->index();
            $table->uuid('batch_id')->nullable()->index();
            $table->string('product_name');
            $table->string('variant_name', 150);
            $table->string('sku', 80);
            $table->string('image_path', 1024)->nullable();
            $table->decimal('unit_price', 12, 0);
            $table->integer('quantity');
            $table->decimal('line_total', 12, 0)->storedAs('unit_price * quantity');
            $table->timestampsTz();
            $table->index('order_id');
            $table->index('product_id');
            $table->unique(['id','order_id','product_id'], 'order_items_purchase_unique');
        });
        DB::statement('ALTER TABLE inventory_batches ADD CONSTRAINT batches_id_variant_unique UNIQUE (id,variant_id)');
        DB::statement("ALTER TABLE order_items ADD CONSTRAINT order_items_values_check CHECK (unit_price >= 0 AND quantity > 0 AND btrim(product_name) <> '' AND btrim(variant_name) <> '' AND btrim(sku) <> ''), ADD CONSTRAINT order_items_variant_product_fk FOREIGN KEY (variant_id,product_id) REFERENCES product_variants(id,product_id) ON DELETE RESTRICT, ADD CONSTRAINT order_items_batch_variant_fk FOREIGN KEY (batch_id,variant_id) REFERENCES inventory_batches(id,variant_id) ON DELETE RESTRICT");

        Schema::create('order_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('order_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            $table->text('note')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['order_id','created_at']);
            $table->index('changed_by');
        });
        DB::statement("ALTER TABLE order_status_history ADD CONSTRAINT order_history_status_check CHECK (status IN ('new','confirmed','packing','shipping','delivered','cancelled','returned'))");

        Schema::create('coupon_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('order_id')->constrained()->restrictOnDelete();
            $table->unique('order_id');
            $table->timestampTz('used_at')->useCurrent();
            $table->index(['coupon_id','user_id']);
            $table->index('user_id');
        });
        DB::statement('ALTER TABLE coupon_usages ADD CONSTRAINT coupon_usage_order_coupon_fk FOREIGN KEY (order_id,coupon_id) REFERENCES orders(id,coupon_id) ON DELETE RESTRICT, ADD CONSTRAINT coupon_usage_order_user_fk FOREIGN KEY (order_id,user_id) REFERENCES orders(id,user_id) DEFERRABLE INITIALLY DEFERRED');

        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->foreignUuid('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->index('order_id');
        });
        DB::statement('ALTER TABLE inventory_movements DROP CONSTRAINT movements_reason_check, DROP CONSTRAINT movements_qty_check');
        DB::statement("ALTER TABLE inventory_movements ADD CONSTRAINT movements_reason_check CHECK (reason IN ('import','export','sale','return','damaged','adjust')), ADD CONSTRAINT movements_qty_check CHECK (change_qty <> 0 AND (reason NOT IN ('import','return') OR change_qty > 0) AND (reason NOT IN ('export','sale','damaged') OR change_qty < 0)), ADD CONSTRAINT movements_sale_order_check CHECK (reason <> 'sale' OR order_id IS NOT NULL)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE inventory_movements DROP CONSTRAINT movements_sale_order_check, DROP CONSTRAINT movements_reason_check, DROP CONSTRAINT movements_qty_check');
        DB::table('inventory_movements')->where('reason', 'sale')->update(['reason' => 'export']);
        DB::statement("ALTER TABLE inventory_movements ADD CONSTRAINT movements_reason_check CHECK (reason IN ('import','export','return','damaged','adjust')), ADD CONSTRAINT movements_qty_check CHECK (change_qty <> 0 AND (reason NOT IN ('import','return') OR change_qty > 0) AND (reason NOT IN ('export','damaged') OR change_qty < 0))");
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropForeign(['order_id']);
            $table->dropIndex(['order_id']);
            $table->dropColumn('order_id');
        });
        foreach (['coupon_usages','order_status_history','order_items','orders'] as $table) { Schema::dropIfExists($table); }
        DB::statement('ALTER TABLE inventory_batches DROP CONSTRAINT batches_id_variant_unique');
    }
};

