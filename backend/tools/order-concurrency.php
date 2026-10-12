<?php
// Dedicated temporary database only; invoked by scripts/verify-database.ps1.
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $error) { fwrite(STDERR, $error->getMessage() . "\n"); exit(1); });
use App\Models\{Order, Product, User};
use App\Services\{InventoryService, OrderService, OrderStatusService};
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

if (!preg_match('/^mya_schema_check_[a-f0-9]{32}$/D', DB::connection()->getDatabaseName())) {
    throw new RuntimeException('Use the temporary DB verification script.');
}
DB::statement("SET lock_timeout = '180s'");
config(['shop.coupons_enabled' => true]);
if (($argv[1] ?? '') === 'worker') {
    DB::select("SELECT set_config('application_name', ?, false)", [$argv[4]]);
    $actor = User::findOrFail($argv[2]); Auth::setUser($actor);
    try { app(OrderStatusService::class)->transition($actor, $argv[3], 'new', 'confirmed'); echo "COMMITTED\n"; }
    catch (ValidationException) { echo "REJECTED\n"; }
    catch (Throwable $error) { fwrite(STDERR, $error->getMessage() . "\n"); exit(1); }
    exit(0);
}
$actor = User::where('role', 'admin')->where('is_active', true)->firstOrFail(); Auth::setUser($actor);
$product = Product::create(['name' => 'Concurrent orders', 'slug' => 'concurrent-orders', 'is_active' => true]);
$variant = $product->variants()->create(['sku' => 'CONCURRENT-ORDERS', 'name' => 'Default', 'price' => 100000, 'is_active' => true]);
$batch = app(InventoryService::class)->receive(['variant_id' => $variant->id, 'batch_code' => 'RACE', 'expiry_date' => now()->addYear()->toDateString()], 5, $actor->id);
$orders = [];
$couponRace = ($argv[1] ?? '') === 'coupon-race';
$orderQty = $couponRace ? 1 : 5;
if ($couponRace) {
    $coupon = app(\App\Services\CouponService::class)->save($actor, ['code' => 'RACE-LAST-COUPON', 'type' => 'fixed', 'value' => 10000,
        'min_order' => 0, 'usage_limit' => 1, 'per_user_limit' => 1, 'is_active' => true]);
}
foreach ([1, 2] as $n) {
    $promotion = [];
    if ($couponRace) {
        $buyer = (new User())->forceFill(['name' => 'Race customer', 'email' => "race-$n@example.test", 'password' => bin2hex(random_bytes(16)), 'role' => 'customer', 'is_active' => true]); $buyer->save();
        $promotion = ['user_id' => $buyer->id, 'coupon_code' => $coupon->code];
    }
    $orders[] = app(OrderService::class)->create($actor, ['idempotency_key' => (string) Str::uuid(),
        'receiver_name' => 'Test', 'receiver_phone' => '0000000000', 'province' => 'Test', 'ward' => 'Test', 'street' => 'Test',
        'shipping_fee' => 0, 'items' => [['variant_id' => $variant->id, 'quantity' => $orderQty]]] + $promotion);
}
$workers = []; $prefix = 'order_race_' . bin2hex(random_bytes(5));
DB::beginTransaction();
try {
    DB::table('inventory_batches')->where('id', $batch->id)->lockForUpdate()->first();
    foreach ($orders as $i => $order) {
        $process = proc_open([PHP_BINARY, __FILE__, 'worker', (string) $actor->id, $order->id, "$prefix-$i"],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) { throw new RuntimeException('Cannot start concurrency worker.'); }
        fclose($pipes[0]); $workers[] = [$process, $pipes];
    }
    $deadline = microtime(true) + 150;
    do {
        $waiting = DB::scalar("SELECT count(*) FROM pg_stat_activity WHERE application_name LIKE ? AND wait_event_type = 'Lock'", [$prefix . '%']);
        if ((int) $waiting === 2) { break; }
        DB::select('SELECT pg_stat_clear_snapshot()');
        usleep(200000);
    } while (microtime(true) < $deadline);
    if ((int) $waiting !== 2) { throw new RuntimeException('Both order commands did not overlap at the lock.'); }
    DB::commit();
    $results = [];
    foreach ($workers as [$process, $pipes]) {
        $out = trim(stream_get_contents($pipes[1])); $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        if (proc_close($process) !== 0) { throw new RuntimeException('Concurrency worker failed: ' . $err); }
        $results[] = $out;
    }
    sort($results);
    if ($results !== ['COMMITTED', 'REJECTED'] || $batch->refresh()->quantity !== 5 - $orderQty ||
        Order::whereIn('id', array_map(fn ($o) => $o->id, $orders))->where('status', 'confirmed')->count() !== 1 ||
        (int) $batch->movements()->where('reason', 'sale')->sum('change_qty') !== -$orderQty) {
        throw new RuntimeException('Concurrent confirmation oversold or duplicated stock.');
    }
    if ($couponRace && ($coupon->refresh()->used_count !== 1 || $coupon->usages()->count() !== 1)) { throw new RuntimeException('Last coupon slot consumed twice.'); }
    echo "PASS: two overlapping confirmations, exactly one commits; no overselling or partial failed order\n";
} catch (Throwable $error) {
    $failure = $error; fwrite(STDERR, $error->getMessage() . "\n");
} finally {
    if (DB::transactionLevel()) { DB::rollBack(); }
    foreach ($workers as [$process, $pipes]) {
        if (is_resource($process)) { proc_terminate($process); }
        foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
        if (is_resource($process)) { proc_close($process); }
    }
}
if (isset($failure)) { exit(1); }
