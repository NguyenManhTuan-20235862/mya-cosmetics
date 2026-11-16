<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Supports the storefront limit on unconfirmed orders per receiver phone.
        DB::statement("CREATE INDEX orders_pending_receiver_phone_idx ON orders (receiver_phone, created_at) WHERE status = 'new'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS orders_pending_receiver_phone_idx');
    }
};
