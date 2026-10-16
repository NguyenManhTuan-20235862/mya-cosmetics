<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Cache, DB, Schema};
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        // Preserve what is currently displayed. Expired/future banners stay off
        // after their schedules are removed, rather than unexpectedly reappearing.
        $hidden = DB::table('banners')->where('is_active', true)
            ->where(fn($q) => $q->where('starts_at', '>', now())->orWhere('ends_at', '<', now()))
            ->update(['is_active'=>false]);
        $duplicates = DB::affectingStatement("WITH ranked AS (
            SELECT id, row_number() OVER (PARTITION BY position, category_id ORDER BY sort_order, id) AS rank
            FROM banners WHERE is_active
        ) UPDATE banners SET is_active = false FROM ranked WHERE banners.id = ranked.id AND ranked.rank > 1");
        DB::statement('ALTER TABLE banners DROP CONSTRAINT banners_values_check');
        Schema::table('banners', fn(Blueprint $table) => $table->dropColumn(['starts_at','ends_at','inherit_to_children']));
        DB::statement('ALTER TABLE banners ADD CONSTRAINT banners_values_check CHECK (sort_order >= 0)');
        DB::statement("CREATE UNIQUE INDEX banners_one_active_category ON banners (category_id) WHERE is_active AND position = 'category'");
        DB::statement('CREATE UNIQUE INDEX banners_one_active_position ON banners (position) WHERE is_active AND category_id IS NULL');
        DB::afterCommit(fn() => Cache::put('public:version:catalog', (string)Str::uuid(), 86400));
        echo "Banner migration: {$hidden} scheduled-outside-window banner(s) kept off; {$duplicates} duplicate active banner(s) turned off.\n";
    }

    public function down(): void
    {
        DB::statement('DROP INDEX banners_one_active_category');
        DB::statement('DROP INDEX banners_one_active_position');
        DB::statement('ALTER TABLE banners DROP CONSTRAINT banners_values_check');
        Schema::table('banners', function(Blueprint $table) {
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->boolean('inherit_to_children')->default(false);
        });
        DB::statement('ALTER TABLE banners ADD CONSTRAINT banners_values_check CHECK (sort_order >= 0 AND (starts_at IS NULL OR ends_at IS NULL OR ends_at >= starts_at))');
        DB::afterCommit(fn() => Cache::put('public:version:catalog', (string)Str::uuid(), 86400));
    }
};
