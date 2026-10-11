<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS citext');
        DB::statement('ALTER TABLE users ALTER COLUMN email TYPE citext');
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('customer')->index();
            $table->boolean('is_active')->default(true);
            $table->string('phone', 20)->nullable()->unique();
            $table->string('avatar_path', 1024)->nullable();
            $table->timestampTz('last_login_at')->nullable();
        });
        DB::table('users')->where('is_admin', true)->update(['role' => 'admin']);
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('customer', 'staff', 'admin'))");
        // Role is the single source of truth. Existing admins are migrated above.
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_admin'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('is_admin')->default(false));
        DB::table('users')->where('role', 'admin')->update(['is_admin' => true]);
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
        DB::statement('ALTER TABLE users ALTER COLUMN email TYPE varchar(255)');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['role', 'is_active', 'phone', 'avatar_path', 'last_login_at']));
    }
};
