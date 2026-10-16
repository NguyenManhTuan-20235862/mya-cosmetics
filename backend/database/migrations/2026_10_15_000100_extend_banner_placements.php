<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('mobile_image_path', 1024)->nullable();
            $table->string('image_alt', 255)->nullable();
            $table->boolean('inherit_to_children')->default(false);
            $table->index(['category_id', 'is_active', 'sort_order', 'id']);
        });
        // Existing home banners and legacy position values remain unchanged.
        DB::statement("ALTER TABLE banners ADD CONSTRAINT banners_category_placement_check CHECK ((position = 'category' AND category_id IS NOT NULL) OR (position <> 'category' AND category_id IS NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE banners DROP CONSTRAINT banners_category_placement_check');
        Schema::table('banners', function (Blueprint $table) {
            $table->dropForeign(['category_id']);
            $table->dropIndex(['category_id', 'is_active', 'sort_order', 'id']);
            $table->dropColumn(['category_id', 'mobile_image_path', 'image_alt', 'inherit_to_children']);
        });
    }
};
