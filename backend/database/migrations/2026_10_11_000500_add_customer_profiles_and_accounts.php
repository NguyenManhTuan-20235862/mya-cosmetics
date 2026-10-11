<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('gender', 10)->nullable();
            $table->date('birthday')->nullable();
            $table->string('skin_type', 30)->nullable();
            $table->integer('loyalty_points')->default(0);
        });
        DB::statement("ALTER TABLE users ADD COLUMN skin_concerns TEXT[] NOT NULL DEFAULT '{}', ADD CONSTRAINT users_gender_check CHECK (gender IS NULL OR gender IN ('female','male','other')), ADD CONSTRAINT users_points_check CHECK (loyalty_points >= 0)");

        Schema::create('user_oauth_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('provider_id', 150);
            $table->timestampsTz();
            $table->unique(['provider', 'provider_id']);
            $table->unique(['user_id', 'provider']);
        });
        DB::statement("ALTER TABLE user_oauth_accounts ADD CONSTRAINT oauth_provider_check CHECK (provider IN ('google','facebook') AND btrim(provider_id) <> '')");

        Schema::create('addresses', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label', 50)->nullable();
            $table->string('receiver_name', 150);
            $table->string('phone', 20);
            $table->string('province', 100);
            $table->string('district', 100)->nullable();
            $table->string('ward', 100);
            $table->string('street', 255);
            $table->boolean('is_default')->default(false);
            $table->timestampsTz();
            $table->index('user_id');
        });
        DB::statement('CREATE UNIQUE INDEX addresses_one_default_idx ON addresses (user_id) WHERE is_default');
        DB::statement("ALTER TABLE addresses ADD CONSTRAINT addresses_content_check CHECK (btrim(receiver_name) <> '' AND btrim(phone) <> '' AND btrim(province) <> '' AND btrim(ward) <> '' AND btrim(street) <> '' AND (district IS NULL OR btrim(district) <> ''))");
    }

    public function down(): void
    {
        Schema::dropIfExists('addresses');
        Schema::dropIfExists('user_oauth_accounts');
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_gender_check, DROP CONSTRAINT users_points_check');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['gender','birthday','skin_type','skin_concerns','loyalty_points']));
    }
};

