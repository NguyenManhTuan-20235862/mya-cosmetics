<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('store_variant_mappings', function (Blueprint $t) {
            $t->uuid('origin_variant_id')->primary();
            $t->foreign('origin_variant_id')->references('id')->on('product_variants')->restrictOnDelete();
            $t->uuid('store_product_id')->unique();
            $t->timestampTz('verified_at')->useCurrent();
        });
        Schema::create('store_catalog_projections', function (Blueprint $t) {
            $t->uuid('store_product_id')->primary();
            $t->string('sku', 200);
            $t->string('name', 200)->nullable();
            $t->string('base_unit_name', 200)->nullable();
            $t->uuid('category_id')->nullable();
            $t->string('category_name', 200)->nullable();
            $t->uuid('brand_id')->nullable();
            $t->string('brand_name', 200)->nullable();
            $t->decimal('sale_price_vnd', 18, 0)->nullable();
            $t->string('stock_status', 10);
            $t->boolean('active');
            $t->decimal('version', 19, 0);
            $t->jsonb('projection');
            $t->timestampTz('refreshed_at');
            $t->index(['active','stock_status']);
            $t->index('sale_price_vnd');
        });
        Schema::create('store_order_projections', function (Blueprint $t) {
            $t->string('origin_order_id', 80)->primary();
            $t->string('web_status', 32);
            $t->decimal('version', 19, 0);
            $t->jsonb('projection');
            $t->timestampTz('refreshed_at');
            $t->boolean('verified')->default(true);
        });
        Schema::create('store_event_inbox', function (Blueprint $t) {
            $t->uuid('event_id')->primary();
            $t->decimal('sequence', 19, 0)->unique();
            $t->uuid('aggregate_id');
            $t->string('event_type', 32);
            $t->decimal('version', 19, 0);
            $t->string('fingerprint', 64);
            $t->timestampTz('received_at');
        });
        Schema::create('store_integration_state', function (Blueprint $t) {
            $t->unsignedSmallInteger('id')->primary();
            $t->text('event_cursor')->nullable();
            $t->text('delta_cursor')->nullable();
            $t->decimal('watermark', 19, 0)->nullable();
            $t->timestampTz('last_success_at')->nullable();
            $t->timestampTz('retry_after')->nullable();
            $t->string('last_error', 80)->nullable();
        });
        DB::table('store_integration_state')->insert(['id'=>1]);
        Schema::create('store_catalog_snapshot_rows', function (Blueprint $t) {
            $t->uuid('run_id');
            $t->uuid('store_product_id');
            $t->jsonb('projection');
            $t->primary(['run_id','store_product_id']);
        });
        Schema::create('store_reconciliation_runs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->date('run_day')->unique();
            $t->timestampTz('captured_at');
            $t->decimal('snapshot_watermark', 19, 0);
            $t->unsignedInteger('item_count');
            $t->unsignedInteger('drift_count');
            $t->jsonb('differences');
        });
        DB::statement("alter table store_catalog_projections add constraint store_catalog_stock_check check (stock_status in ('in','low','out','unknown') and version>=0 and (sale_price_vnd is null or sale_price_vnd>=0))");
        DB::statement("alter table store_order_projections add constraint store_order_status_check check (web_status in ('PENDING_CONFIRMATION','PREPARING','SHIPPING','DELIVERED','CANCELLED','RETURNED') and version>=0)");
        DB::statement("create function store_reconciliation_immutable() returns trigger language plpgsql as \$\$ begin raise exception 'Immutable reconciliation run'; end; \$\$");
        DB::statement("create trigger store_reconciliation_immutable before update or delete on store_reconciliation_runs for each row execute function store_reconciliation_immutable()");
    }
    public function down(): void
    {
        DB::statement('lock table store_reconciliation_runs,store_catalog_snapshot_rows,store_integration_state,store_event_inbox,store_order_projections,store_catalog_projections,store_variant_mappings in access exclusive mode');
        foreach (['store_reconciliation_runs','store_catalog_snapshot_rows','store_event_inbox','store_order_projections','store_catalog_projections','store_variant_mappings'] as $table) {
            if (DB::table($table)->exists()) throw new RuntimeException('Cannot discard retained Store integration evidence');
        }
        if (DB::table('store_integration_state')->whereNotNull('event_cursor')->orWhereNotNull('last_success_at')->exists()) {
            throw new RuntimeException('Cannot discard durable integration cursor');
        }
        foreach (['store_reconciliation_runs','store_catalog_snapshot_rows','store_integration_state','store_event_inbox','store_order_projections','store_catalog_projections','store_variant_mappings'] as $table) Schema::dropIfExists($table);
        DB::statement('drop function if exists store_reconciliation_immutable()');
    }
};
