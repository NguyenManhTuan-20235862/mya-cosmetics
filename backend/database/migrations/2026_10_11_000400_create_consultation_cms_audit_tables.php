<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->uuid('variant_id')->nullable()->index();
            $table->string('name', 150);
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->text('message');
            $table->string('source', 30)->default('website');
            $table->string('status', 20)->default('new');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('handled_at')->nullable();
            $table->text('internal_note')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
            $table->index(['assigned_to', 'status']);
            $table->index('user_id');
            $table->index('product_id');
            $table->index('phone');
        });
        DB::statement("ALTER TABLE contact_messages ADD CONSTRAINT contacts_reachable_check CHECK (NULLIF(btrim(phone), '') IS NOT NULL OR NULLIF(btrim(email), '') IS NOT NULL), ADD CONSTRAINT contacts_content_check CHECK (btrim(name) <> '' AND btrim(message) <> ''), ADD CONSTRAINT contacts_status_check CHECK (status IN ('new', 'in_progress', 'resolved', 'closed')), ADD CONSTRAINT contacts_variant_check CHECK (variant_id IS NULL OR product_id IS NOT NULL), ADD CONSTRAINT contacts_variant_product_fk FOREIGN KEY (variant_id, product_id) REFERENCES product_variants (id, product_id) ON DELETE SET NULL (variant_id)");

        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200)->nullable();
            $table->string('image_path', 1024);
            $table->text('link_url')->nullable();
            $table->string('position', 40)->default('home_hero');
            $table->integer('sort_order')->default(0);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index(['position', 'is_active', 'sort_order']);
        });
        DB::statement('ALTER TABLE banners ADD CONSTRAINT banners_values_check CHECK (sort_order >= 0 AND (starts_at IS NULL OR ends_at IS NULL OR ends_at >= starts_at))');

        Schema::create('posts', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->string('title', 280);
            $table->string('slug', 280)->unique();
            $table->text('excerpt')->nullable();
            $table->text('content');
            $table->string('thumbnail_path', 1024)->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_published')->default(false);
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->index(['is_published', 'published_at']);
            $table->index('author_id');
        });
        DB::statement('ALTER TABLE posts ADD CONSTRAINT posts_published_check CHECK (NOT is_published OR published_at IS NOT NULL)');

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);
            $table->string('entity', 60);
            $table->string('entity_id', 80);
            $table->jsonb('changes')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['entity', 'entity_id']);
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'posts', 'banners', 'contact_messages'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
