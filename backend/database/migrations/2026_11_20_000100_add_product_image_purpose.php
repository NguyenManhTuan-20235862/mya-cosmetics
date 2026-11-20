<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('product_images', function (Blueprint $table) {
            $table->string('purpose', 16)->default('gallery');
        });
        DB::statement("ALTER TABLE product_images ADD CONSTRAINT product_images_purpose_check CHECK (purpose IN ('gallery','usage') AND (purpose <> 'usage' OR variant_id IS NULL))");
        DB::statement("CREATE UNIQUE INDEX product_images_one_usage ON product_images (product_id) WHERE purpose = 'usage'");
    }

    public function down(): void
    {
        // Preserve uploaded images as gallery entries when rolling back the schema.
        DB::statement('DROP INDEX product_images_one_usage');
        DB::statement('ALTER TABLE product_images DROP CONSTRAINT product_images_purpose_check');
        Schema::table('product_images', fn (Blueprint $table) => $table->dropColumn('purpose'));
    }
};
