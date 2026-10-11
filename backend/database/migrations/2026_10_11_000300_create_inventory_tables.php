<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('inventory_batches', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->string('batch_code', 80);
            $table->integer('quantity')->default(0);
            $table->date('mfg_date')->nullable();
            $table->date('expiry_date');
            $table->decimal('import_price', 12, 0)->nullable();
            $table->timestampTz('received_at')->useCurrent();
            $table->timestampsTz();
            $table->unique(['variant_id', 'batch_code']);
            $table->index(['variant_id', 'expiry_date']);
        });
        DB::statement('ALTER TABLE inventory_batches ADD CONSTRAINT batches_values_check CHECK (quantity >= 0 AND (import_price IS NULL OR import_price >= 0) AND (mfg_date IS NULL OR expiry_date >= mfg_date))');

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('batch_id')->constrained('inventory_batches')->restrictOnDelete();
            $table->integer('change_qty');
            $table->string('reason', 30);
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['batch_id', 'created_at']);
            $table->index('created_by');
        });
        DB::statement("ALTER TABLE inventory_movements ADD CONSTRAINT movements_reason_check CHECK (reason IN ('import', 'export', 'return', 'damaged', 'adjust')), ADD CONSTRAINT movements_qty_check CHECK (change_qty <> 0 AND (reason NOT IN ('import', 'return') OR change_qty > 0) AND (reason NOT IN ('export', 'damaged') OR change_qty < 0))");
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('inventory_batches');
    }
};
