<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('slug', 160)->unique();
            $table->string('logo_path', 1024)->nullable();
            $table->string('country', 80)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name', 150);
            $table->string('slug', 160)->unique();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index(['parent_id', 'sort_order']);
        });
        DB::statement('ALTER TABLE categories ADD CONSTRAINT categories_sort_check CHECK (sort_order >= 0), ADD CONSTRAINT categories_parent_check CHECK (parent_id IS NULL OR parent_id <> id)');

        Schema::create('products', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignId('brand_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug', 280)->unique();
            $table->string('short_desc', 500)->nullable();
            $table->text('description')->nullable();
            $table->text('how_to_use')->nullable();
            $table->text('ingredients_raw')->nullable();
            $table->jsonb('attributes')->default('{}');
            $table->string('origin_country', 80)->nullable();
            $table->string('cosmetic_reg_no', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->timestampsTz();
            $table->index('brand_id');
            $table->index('category_id');
            $table->index(['is_active', 'is_featured']);
        });
        DB::statement("ALTER TABLE products ADD COLUMN skin_types TEXT[] NOT NULL DEFAULT '{}', ADD CONSTRAINT products_attributes_check CHECK (jsonb_typeof(attributes) = 'object')");
        DB::statement('CREATE INDEX products_name_trgm_idx ON products USING GIN (name gin_trgm_ops)');
        DB::statement('CREATE INDEX products_attributes_idx ON products USING GIN (attributes)');
        DB::statement('CREATE INDEX products_skin_types_idx ON products USING GIN (skin_types)');

        Schema::create('product_variants', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 80)->unique();
            $table->string('barcode', 50)->nullable()->index();
            $table->string('name', 150);
            $table->jsonb('option_values')->default('{}');
            $table->decimal('price', 12, 0);
            $table->decimal('compare_price', 12, 0)->nullable();
            $table->decimal('cost_price', 12, 0)->nullable();
            $table->integer('weight_gram')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index('product_id');
            $table->unique(['id', 'product_id'], 'variants_id_product_unique');
        });
        DB::statement("ALTER TABLE product_variants ADD CONSTRAINT variants_values_check CHECK (price >= 0 AND (compare_price IS NULL OR compare_price >= price) AND (cost_price IS NULL OR cost_price >= 0) AND (weight_gram IS NULL OR weight_gram >= 0)), ADD CONSTRAINT variants_options_check CHECK (jsonb_typeof(option_values) = 'object')");

        Schema::create('product_images', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->uuid('variant_id')->nullable()->index();
            $table->string('storage_path', 1024);
            $table->string('alt_text')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
            $table->index(['product_id', 'sort_order']);
        });
        DB::statement('ALTER TABLE product_images ADD CONSTRAINT images_sort_check CHECK (sort_order >= 0), ADD CONSTRAINT images_variant_product_fk FOREIGN KEY (variant_id, product_id) REFERENCES product_variants (id, product_id) ON DELETE SET NULL (variant_id)');
    }

    public function down(): void
    {
        foreach (['product_images', 'product_variants', 'products', 'categories', 'brands'] as $table) {
            Schema::dropIfExists($table);
        }
        // pg_trgm may be shared with other schemas; do not drop the extension.
    }
};
