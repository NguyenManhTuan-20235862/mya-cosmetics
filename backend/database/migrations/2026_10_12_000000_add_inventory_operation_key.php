<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE inventory_movements ADD COLUMN operation_key VARCHAR(160)');
        DB::statement("UPDATE inventory_movements SET operation_key = 'legacy:inventory:' || id");
        DB::statement('ALTER TABLE inventory_movements ALTER COLUMN operation_key SET NOT NULL, ADD CONSTRAINT inventory_operation_unique UNIQUE (operation_key)');
    }
    public function down(): void
    {
        DB::statement('ALTER TABLE inventory_movements DROP COLUMN operation_key');
    }
};
