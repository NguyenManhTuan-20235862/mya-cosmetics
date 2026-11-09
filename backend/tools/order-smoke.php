<?php
// Real services/Livewire/HTTP, isolated SQL fixtures. No extra testing dependency.
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('app.env') !== 'local') { throw new RuntimeException('Local only.'); }

use App\Models as M;
use App\Services\{OrderService, OrderStatusService, InventoryService};
use App\Filament\Resources\OrderResource\Pages\{ManageOrders, ViewOrder};
use Illuminate\Support\Facades\{Auth, DB, Gate};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function orderCheck(bool $ok, string $label): void { if (!$ok) { throw new RuntimeException($label); } }
function orderReject(callable $op): void {
    try { $op(); } catch (ValidationException) { return; }
    throw new RuntimeException('Invalid order command accepted.');
}
function orderForbidden(callable $op): void {
    try { $op(); } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
        orderCheck($e->getStatusCode() === 403, 'Wrong policy rejection.'); return;
    }
    throw new RuntimeException('Forbidden order command accepted.');
}
$panel = \Filament\Facades\Filament::getPanel('admin');
\Filament\Facades\Filament::setCurrentPanel($panel); \Filament\Facades\Filament::bootCurrentPanel();
$suffix = bin2hex(random_bytes(5));
DB::beginTransaction();
try {
    $admin = M\User::where('role', 'admin')->where('is_active', true)->firstOrFail();
    $staff = (new M\User())->forceFill(['name' => 'Staff orders', 'email' => "order-staff-$suffix@example.test", 'password' => bin2hex(random_bytes(16)), 'role' => 'staff', 'is_active' => true]); $staff->save();
    $customer = (new M\User())->forceFill(['name' => 'Customer', 'email' => "order-customer-$suffix@example.test", 'password' => bin2hex(random_bytes(16)), 'role' => 'customer', 'is_active' => true]); $customer->save();
    $staff->saveAppAuthenticationSecret(\Filament\Auth\MultiFactor\App\AppAuthentication::make()->generateSecret());
    Livewire::actingAs($staff);
    $product = M\Product::create(['name' => 'Mỹ phẩm thử', 'slug' => "orders-$suffix", 'is_active' => true]);
    $variant = $product->variants()->create(['sku' => "O-$suffix", 'name' => '30ml', 'price' => 100000, 'cost_price' => 37111, 'is_active' => true]);
    $second = $product->variants()->create(['sku' => "O2-$suffix", 'name' => '50ml', 'price' => 200000, 'is_active' => true]);
    $inventory = app(InventoryService::class); $service = app(OrderService::class); $status = app(OrderStatusService::class);
    $earlyExpiry = now('Asia/Ho_Chi_Minh')->addYear()->toDateString();
    $lateExpiry = now('Asia/Ho_Chi_Minh')->addYears(2)->toDateString();
    $early = $inventory->receive(['variant_id' => $variant->id, 'batch_code' => "EARLY-$suffix", 'expiry_date' => $earlyExpiry], 2, $staff->id, "test:$suffix:early");
    $late = $inventory->receive(['variant_id' => $variant->id, 'batch_code' => "LATE-$suffix", 'expiry_date' => $lateExpiry], 5, $staff->id, "test:$suffix:late");
    $expired = $inventory->receive(['variant_id' => $variant->id, 'batch_code' => "EXPIRED-$suffix", 'expiry_date' => '2020-01-01'], 20, $staff->id);
    $again = $inventory->receive(['variant_id' => $variant->id, 'batch_code' => "EARLY-$suffix", 'expiry_date' => $earlyExpiry], 2, $staff->id, "test:$suffix:early");
    orderCheck($again->id === $early->id && $early->movements()->count() === 1, 'Receipt retry duplicates ledger.');
    orderForbidden(fn () => $inventory->move($early, 1, 'adjust', 'No staff adjust', $staff->id));
    orderReject(fn () => $inventory->move($early, 1, 'return', 'No free returns', $staff->id));
    $input = ['idempotency_key' => (string) Str::uuid(), 'receiver_name' => 'Khách thử', 'receiver_phone' => '0901123456',
        'province' => 'TP.HCM', 'ward' => 'Phường thử', 'street' => 'Đường thử', 'shipping_fee' => 20000,
        'items' => [['variant_id' => $variant->id, 'quantity' => 4]]];
    orderReject(fn () => $service->create($staff, array_replace($input, ['discount_amount' => 0])));
    orderReject(fn () => $service->create($staff, array_replace($input, ['coupon_code' => 'TEST'])));
    orderReject(fn () => $service->create($staff, array_replace($input, ['points_used' => 1])));
    orderForbidden(fn () => $service->create($customer, $input));
    $page = Livewire::test(ManageOrders::class);
    $page->call('mountAction', 'create')->set('mountedActions.0.data', $input)->call('callMountedAction');
    orderCheck($page->instance()->getErrorBag()->isEmpty(), 'Create form: ' . json_encode($page->instance()->getErrorBag()->toArray()));
    $order = M\Order::where('idempotency_key', $input['idempotency_key'])->firstOrFail();
    orderCheck((int) $order->total === 420000 && $early->refresh()->quantity === 2 && $order->items()->whereNotNull('batch_id')->count() === 0, 'New order reserves stock or trusts price.');
    orderCheck($service->create($staff, $input)->id === $order->id && $order->statusHistory()->count() === 1, 'Create retry duplicated order/history.');
    $list = Livewire::test(ManageOrders::class);
    orderCheck(!str_contains($list->html(), '0901123456'), 'List leaks phone.');
    $view = Livewire::test(ViewOrder::class, ['record' => $order->id]);
    orderCheck(str_contains($view->html(), '0901123456') && !str_contains($view->html(), '37111'), 'Detail access/cost projection wrong.');
    $view->call('$refresh');
    orderCheck(M\AuditLog::where('entity_id', $order->id)->where('action', 'order.contact_viewed')->count() === 1, 'Access audit duplicated by hydrate.');
    $view->call('mountAction', 'confirmed')->call('callMountedAction');
    orderCheck($view->instance()->getErrorBag()->isEmpty(), 'Confirm form: ' . json_encode($view->instance()->getErrorBag()->toArray()));
    orderCheck($order->refresh()->status === 'confirmed' && $early->refresh()->quantity === 0 && $late->refresh()->quantity === 3 && $expired->refresh()->quantity === 20, 'FEFO selection incorrect.');
    orderCheck($order->items()->count() === 2 && count($service->groupedItems($order)) === 1, 'Allocation/grouping incorrect.');
    orderReject(fn () => $status->transition($staff, $order->id, 'new', 'confirmed'));
    orderReject(fn () => $service->updateContact($staff, $order->id, $input));
    orderCheck($order->inventoryMovements()->where('reason', 'sale')->sum('change_qty') === -4 && $order->statusHistory()->count() === 2, 'Repeated confirmation changed ledger/history.');
    echo "PASS: Livewire create/detail/confirm, policies, PII audit, retry keys, FEFO and grouped lines\n";

    $short = $service->create($staff, array_replace($input, ['idempotency_key' => (string) Str::uuid(), 'items' => [
        ['variant_id' => $variant->id, 'quantity' => 1], ['variant_id' => $second->id, 'quantity' => 1]]]));
    orderReject(fn () => $status->transition($staff, $short->id, 'new', 'confirmed'));
    orderCheck($short->refresh()->status === 'new' && $short->inventoryMovements()->count() === 0 && $late->refresh()->quantity === 3 && $short->items()->whereNotNull('batch_id')->count() === 0, 'Shortage not atomic.');
    $status->transition($staff, $short->id, 'new', 'cancelled', ['reason' => 'Thiếu hàng']);
    orderCheck($short->inventoryMovements()->count() === 0, 'New cancellation changes stock.');
    orderReject(fn () => $status->transition($staff, $order->id, 'confirmed', 'delivered'));
    $status->transition($staff, $order->id, 'confirmed', 'packing');
    $status->transition($staff, $order->id, 'packing', 'shipping', ['carrier' => 'Shop', 'tracking_code' => 'TEST']);
    orderReject(fn () => $status->transition($staff, $order->id, 'shipping', 'cancelled', ['reason' => 'Sai luồng']));
    $status->transition($staff, $order->id, 'shipping', 'delivered');
    orderReject(fn () => $status->transition($staff, $order->id, 'delivered', 'returned', ['reason' => 'Chưa nhận hàng']));
    // Returned expiry and opened items must not become sellable stock.
    $early->forceFill(['expiry_date' => '2020-01-01'])->save();
    $status->transition($staff, $order->id, 'delivered', 'returned', ['reason' => 'Khách hoàn đủ', 'received_all' => true,
        'damaged' => [['batch_id' => $late->id, 'quantity' => 1]]]);
    orderCheck($early->refresh()->quantity === 0 && $late->refresh()->quantity === 4, 'Expired/damaged returns became sellable.');
    orderReject(fn () => $status->transition($staff, $order->id, 'delivered', 'returned', ['reason' => 'Lặp', 'received_all' => true]));
    orderCheck($order->inventoryMovements()->where('reason', 'return')->sum('change_qty') === 4 && $order->inventoryMovements()->where('reason', 'damaged')->sum('change_qty') === -3, 'Return ledger mismatch.');
    foreach ([$early, $late, $expired] as $batch) { orderCheck($batch->refresh()->quantity === (int) $batch->movements()->sum('change_qty'), 'Stock conservation failure.'); }
    echo "PASS: shortage rollback, transitions, full return, expired/opened damage and stock conservation\n";

    $draft = $service->create($staff, array_replace($input, ['idempotency_key' => (string) Str::uuid(), 'user_id' => $customer->id]));
    $contactEditor = Livewire::test(ViewOrder::class, ['record' => $draft->id]);
    $contactEditor->call('mountAction', 'contact')->set('mountedActions.0.data.receiver_name', 'Người nhận mới')->call('callMountedAction');
    orderCheck($contactEditor->instance()->getErrorBag()->isEmpty() && $draft->refresh()->receiver_name === 'Người nhận mới', 'Contact form failed.');
    orderForbidden(fn () => $service->adjust($staff, $draft->id, []));
    $variant->update(['price' => 500000]);
    $adjust = ['items' => [['variant_id' => $variant->id, 'quantity' => 2]], 'shipping_fee' => 15000, 'discount_amount' => 10000, 'reason' => 'Khách đổi số lượng',
        'expected_revision' => $service->revision($draft)];
    $preview = $service->previewAdjustment($admin, $draft->id, $adjust);
    orderCheck($preview['total'] === 205000, 'Existing snapshot repriced.');
    orderReject(fn () => $service->adjust($admin, $draft->id, $adjust + ['preview_total' => 1]));
    Livewire::actingAs($admin);
    $editor = Livewire::test(ViewOrder::class, ['record' => $draft->id]);
    $editor->call('mountAction', 'adjust')->set('mountedActions.0.data', $adjust)
        ->call('mountAction', 'previewAdjustment', [], ['schemaComponent' => 'mountedActionSchema0.adjust-preview']);
    orderCheck((int) ($editor->instance()->mountedActions[0]['data']['preview_total'] ?? -1) === $preview['total'], 'Adjustment preview button failed.');
    $editor->call('callMountedAction');
    orderCheck($editor->instance()->getErrorBag()->isEmpty(), 'Adjustment form: ' . json_encode($editor->instance()->getErrorBag()->toArray()));
    orderCheck((int) $draft->refresh()->total === 205000 && (int) $draft->items()->first()->unit_price === 100000, 'Adjustment snapshot/total wrong.');
    orderReject(fn () => $service->adjust($admin, $draft->id, $adjust + ['preview_total' => $preview['total']]));
    $status->transition($staff, $draft->id, 'new', 'confirmed');
    $status->transition($staff, $draft->id, 'confirmed', 'cancelled', ['reason' => 'Khách đổi ý']);
    orderCheck($late->refresh()->quantity === 4, 'Confirmed cancellation failed to restore stock.');
    orderCheck(M\CouponUsage::whereIn('order_id', [$order->id, $short->id, $draft->id])->count() === 0 && M\LoyaltyTransaction::whereIn('order_id', [$order->id, $short->id, $draft->id])->count() === 0, 'Disabled promotion emitted ledger.');
    Livewire::actingAs($staff);
    $request = \Illuminate\Http\Request::create(route('admin.orders.print', $order));
    $kernel = app(\Illuminate\Contracts\Http\Kernel::class);
    $response = $kernel->handle($request);
    orderCheck($response->getStatusCode() === 200 && str_contains($response->getContent(), '0901123456') && !str_contains($response->getContent(), '37111') && !str_contains($response->getContent(), 'Ghi chú nội bộ'), 'Print permission/PII/cost failure.');
    $kernel->terminate($request, $response);
    Livewire::actingAs($customer);
    orderCheck(!Gate::allows('view', $order) && !Gate::allows('create', M\Order::class), 'Customer can use admin order API.');
    Livewire::actingAs($staff);
    $good = $service->create($staff, array_replace($input, ['idempotency_key' => (string) Str::uuid(), 'items' => [['variant_id' => $variant->id, 'quantity' => 1]]]));
    $bad = $service->create($staff, array_replace($input, ['idempotency_key' => (string) Str::uuid(), 'items' => [['variant_id' => $variant->id, 'quantity' => 20]]]));
    $bulk = Livewire::test(ManageOrders::class);
    $bulk->set('selectedTableRecords', [$good->id, $bad->id])->call('mountAction', 'bulk_confirmed', [], ['table' => true, 'bulk' => true])->call('callMountedAction');
    orderCheck($good->refresh()->status === 'confirmed' && $bad->refresh()->status === 'new' && $bad->inventoryMovements()->count() === 0, 'Bulk action lacks independent order transactions.');
    echo "PASS: contact form, bulk confirmation per-order rollback and staff operations\n";
    echo "PASS: snapshot adjustment, confirmed cancellation, no unsolicited promotion ledgers, authenticated print\n";
} catch (Throwable $e) {
    $failure = $e; fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n");
} finally { DB::rollBack(); Auth::forgetGuards(); }
if (isset($failure)) { exit(1); }
echo "PASS: all order fixtures rolled back\n";
