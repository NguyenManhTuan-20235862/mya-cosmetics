<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('shipping_method', 24)->nullable();
            $table->string('shipping_method_label', 80)->nullable();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE orders ADD CONSTRAINT orders_shipping_method_check CHECK (
                (shipping_method IS NULL AND shipping_method_label IS NULL)
                OR (
                    shipping_method IS NOT NULL
                    AND shipping_method IN ('express', 'inner_city', 'province')
                    AND shipping_method_label IS NOT NULL
                )
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_shipping_method_check');

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['shipping_method', 'shipping_method_label']);
        });
    }
};
