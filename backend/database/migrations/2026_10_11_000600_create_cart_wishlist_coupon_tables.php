<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            // SHA-256 of an opaque guest-cart token; never store the raw token.
            $table->string('session_id', 64)->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE carts ADD CONSTRAINT carts_owner_check CHECK ((user_id IS NOT NULL) <> (session_id IS NOT NULL)), ADD CONSTRAINT carts_session_check CHECK (session_id IS NULL OR session_id ~ '^[a-f0-9]{64}$')");
        DB::statement('CREATE UNIQUE INDEX carts_one_user_idx ON carts (user_id) WHERE user_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX carts_one_guest_idx ON carts (session_id) WHERE session_id IS NOT NULL');

        Schema::create('cart_items', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->integer('quantity');
            $table->timestampsTz();
            $table->unique(['cart_id','variant_id']);
            $table->index('variant_id');
        });
        DB::statement('ALTER TABLE cart_items ADD CONSTRAINT cart_items_qty_check CHECK (quantity > 0)');

        Schema::create('wishlists', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->primary(['user_id','product_id']);
            $table->index('product_id');
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('type', 10);
            $table->decimal('value', 12, 2);
            $table->decimal('max_discount', 12, 0)->nullable();
            $table->decimal('min_order', 12, 0)->default(0);
            $table->integer('usage_limit')->nullable();
            $table->integer('per_user_limit')->default(1);
            $table->integer('used_count')->default(0);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index(['is_active','ends_at']);
        });
        DB::statement('ALTER TABLE coupons ALTER COLUMN code TYPE citext');
        DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_values_check CHECK (btrim(code) <> '' AND type IN ('percent','fixed') AND value > 0 AND (type <> 'percent' OR value <= 100) AND (type <> 'fixed' OR value = trunc(value)) AND min_order >= 0 AND (max_discount IS NULL OR max_discount >= 0) AND (usage_limit IS NULL OR usage_limit > 0) AND per_user_limit > 0 AND used_count >= 0 AND (usage_limit IS NULL OR used_count <= usage_limit)), ADD CONSTRAINT coupons_dates_check CHECK (starts_at IS NULL OR ends_at IS NULL OR ends_at >= starts_at)");
    }

    public function down(): void
    {
        foreach (['coupons','wishlists','cart_items','carts'] as $table) { Schema::dropIfExists($table); }
    }
};

