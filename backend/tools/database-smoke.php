<?php

// All fixtures live in a transaction and are rolled back, including on failure.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\App\Services\StoreOwnedWrites::assertLocal('legacy data tool');

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function rejects(string $label, callable $operation, string $sqlState): void
{
    DB::beginTransaction();
    try {
        $operation();
    } catch (QueryException $e) {
        DB::rollBack();
        if (($e->errorInfo[0] ?? null) !== $sqlState) {
            throw new RuntimeException("Unexpected SQLSTATE for {$label}", previous: $e);
        }
        return;
    } catch (Throwable $e) {
        DB::rollBack();
        throw $e;
    }
    DB::rollBack();
    throw new RuntimeException("Constraint did not reject {$label}");
}

DB::beginTransaction();
try {
    $suffix = bin2hex(random_bytes(8));
    $product = DB::table('products')->insertGetId(['name' => 'Schema test', 'slug' => "schema-{$suffix}"]);
    $other = DB::table('products')->insertGetId(['name' => 'Other product', 'slug' => "other-{$suffix}"]);
    $variantData = ['product_id' => $product, 'sku' => "sku-{$suffix}", 'name' => 'Default', 'price' => 100000];
    $variant = DB::table('product_variants')->insertGetId($variantData);
    $batch = DB::table('inventory_batches')->insertGetId(['variant_id' => $variant, 'batch_code' => $suffix, 'quantity' => 10, 'mfg_date' => '2026-01-01', 'expiry_date' => '2028-01-01']);
    DB::table('inventory_movements')->insert(['batch_id' => $batch, 'change_qty' => 10, 'reason' => 'import', 'operation_key' => 'schema:' . $suffix]);
    $image = DB::table('product_images')->insertGetId(['product_id' => $product, 'variant_id' => $variant, 'storage_path' => 'products/test.jpg']);

    rejects('negative price', fn () => DB::table('product_variants')->where('id', $variant)->update(['price' => -1]), '23514');
    rejects('compare price below price', fn () => DB::table('product_variants')->where('id', $variant)->update(['compare_price' => 1]), '23514');
    rejects('negative stock', fn () => DB::table('inventory_batches')->where('id', $batch)->update(['quantity' => -1]), '23514');
    rejects('expiry before manufacture', fn () => DB::table('inventory_batches')->where('id', $batch)->update(['expiry_date' => '2025-01-01']), '23514');
    rejects('wrong image variant', fn () => DB::table('product_images')->where('id', $image)->update(['product_id' => $other]), '23503');
    rejects('incorrect movement direction', fn () => DB::table('inventory_movements')->insert(['batch_id' => $batch, 'change_qty' => 1, 'reason' => 'damaged', 'operation_key' => 'invalid:' . $suffix]), '23514');
    rejects('delete recorded batch', fn () => DB::table('inventory_batches')->where('id', $batch)->delete(), '23503');

    $admin = DB::table('users')->where('email', config('admin.email'))->first();
    if (!$admin || $admin->role !== 'admin' || !$admin->is_active) { throw new RuntimeException('Existing admin was not preserved'); }
    rejects('case-insensitive duplicate email', fn () => DB::table('users')->insert(['name' => 'Test', 'email' => strtoupper($admin->email), 'password' => 'unused']), '23505');
    rejects('invalid role', fn () => DB::table('users')->where('id', $admin->id)->update(['role' => 'invalid']), '23514');

    // Removing a variant preserves generic product images.
    DB::table('inventory_movements')->where('batch_id', $batch)->delete();
    DB::table('inventory_batches')->where('id', $batch)->delete();
    DB::table('product_variants')->where('id', $variant)->delete();
    $remaining = DB::table('product_images')->where('id', $image)->first();
    if (!$remaining || $remaining->variant_id !== null || $remaining->product_id !== $product) { throw new RuntimeException('Variant deletion lost product image'); }
    echo "PASS: valid inserts, 13 rejected invalid writes, variant deletion policy, existing admin preserved\n";
} catch (Throwable $exception) {
    $failure = $exception;
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
} finally {
    DB::rollBack();
}
if (isset($failure)) { exit(1); }
