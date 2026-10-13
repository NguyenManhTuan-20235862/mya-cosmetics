<?php
namespace App\Services;

use App\Models\{InventoryBatch, InventoryMovement, Order, OrderItem, ProductVariant, User};
use Illuminate\Support\Facades\{DB, Validator};

class OrderStatusService
{
    public const NEXT = ['new' => ['confirmed', 'cancelled'], 'confirmed' => ['packing', 'cancelled'],
        'packing' => ['shipping', 'cancelled'], 'shipping' => ['delivered', 'returned'], 'delivered' => ['returned'],
        'cancelled' => [], 'returned' => []];

    public function transition(User $actor, string $id, string $expectedStatus, string $next, array $input = []): Order
    {
        $service = app(OrderService::class); $actor = $service->actor($actor);
        return DB::transaction(function () use ($service, $actor, $id, $expectedStatus, $next, $input) {
            $order = $service->locked($id, $expectedStatus);
            if (!in_array($next, self::NEXT[$order->status] ?? [], true)) { $service->invalid('Không được chuyển trạng thái theo cách này.', 'status'); }
            $service->assertNoPromotions([], $order);
            Validator::make($input, ['reason' => in_array($next, ['cancelled', 'returned']) ? 'required|string|max:2000' : 'nullable|string|max:2000',
                'carrier' => 'nullable|string|max:50', 'tracking_code' => 'nullable|string|max:80',
                'received_all' => $next === 'returned' ? 'required|accepted' : 'nullable|boolean',
                'damaged' => 'nullable|array', 'damaged.*.batch_id' => 'required|uuid',
                'damaged.*.quantity' => 'required|integer|min:0|max:2147483647'])->validate();
            if ($next === 'confirmed') {
                if ($order->shipping_fee_status !== 'final') $service->invalid('Phí giao hàng chưa chốt. Chủ shop cần dùng Điều chỉnh đơn để chốt phí trước khi xác nhận.', 'shipping_fee');
                app(CouponService::class)->consume($order); $this->allocate($order, $actor);
            }
            if (($next === 'cancelled' && $expectedStatus !== 'new') || $next === 'returned') {
                $this->restore($order, $actor, $next, $input['damaged'] ?? []);
            }
            $data = ['status' => $next];
            if ($next === 'shipping') { $data += ['shipped_at' => now(), 'carrier' => $input['carrier'] ?? null, 'tracking_code' => $input['tracking_code'] ?? null]; }
            if ($next === 'delivered') { $data['delivered_at'] = now(); }
            if ($next === 'cancelled') { $data['cancel_reason'] = $input['reason']; }
            $order->forceFill($data)->save();
            $service->history($order, $actor, $input['reason'] ?? null);
            app(AuditService::class)->record($actor, 'order.status_changed', $order, ['status' => ['before' => $expectedStatus, 'after' => $next]]);
            return $order->refresh();
        }, 3);
    }

    private function allocate(Order $order, User $actor): void
    {
        $items = $order->items()->orderBy('variant_id')->orderBy('id')->get();
        $ids = $items->pluck('variant_id')->unique()->sort()->values()->all();
        // Uniform locking order; FEFO sorting is applied only after locking.
        $variants = ProductVariant::with(['product.brand', 'product.category'])->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $batches = InventoryBatch::whereIn('variant_id', $ids)->orderBy('id')->lockForUpdate()->get();
        $inventory = app(InventoryService::class);
        foreach ($items as $item) {
            $variant = $variants->get($item->variant_id);
            if (!$variant || !$variant->is_active || !$variant->product->is_active ||
                ($variant->product->brand && !$variant->product->brand->is_active) ||
                ($variant->product->category && !$variant->product->category->is_active)) {
                app(OrderService::class)->invalid('SKU đã ngừng bán; không thể xác nhận.');
            }
            if ($item->batch_id) { app(OrderService::class)->invalid('Đơn mới đã có phân bổ lô; cần đối soát.'); }
            $available = $batches->where('variant_id', $item->variant_id)->filter(fn ($b) => $b->expiry_date->toDateString() >= now('Asia/Ho_Chi_Minh')->toDateString() && $b->quantity > 0)
                ->sortBy(fn ($b) => $b->expiry_date->format('Y-m-d') . '|' . $b->received_at->format('Y-m-d H:i:s.u') . '|' . $b->id);
            if ($available->sum('quantity') < $item->quantity) { app(OrderService::class)->invalid('Không đủ hàng còn hạn cho SKU ' . $item->sku . '. Đơn vẫn ở trạng thái mới.'); }
            $remaining = $item->quantity; $first = true;
            foreach ($available as $batch) {
                if ($remaining === 0) { break; }
                $take = min($remaining, $batch->quantity);
                $row = $first ? $item : (new OrderItem())->forceFill($item->only(['order_id', 'product_id', 'variant_id', 'product_name', 'variant_name', 'sku', 'image_path', 'unit_price']));
                $row->forceFill(['batch_id' => $batch->id, 'quantity' => $take])->save();
                $inventory->orderMovement($batch, -$take, 'sale', $order, $actor, "order:$order->id:sale:$batch->id");
                $batch->quantity -= $take; $remaining -= $take; $first = false;
            }
        }
        if ((int) $order->items()->sum('line_total') !== (int) $order->subtotal) { app(OrderService::class)->invalid('Tiền hàng không khớp; cần đối soát.'); }
    }

    private function restore(Order $order, User $actor, string $command, array $damaged): void
    {
        $items = $order->items()->get();
        if ($items->isEmpty() || $items->contains(fn ($i) => !$i->batch_id)) { app(OrderService::class)->invalid('Phân bổ lô bị thiếu; cần đối soát.'); }
        $quantities = $items->groupBy('batch_id')->map(fn ($rows) => $rows->sum('quantity'));
        $damage = [];
        foreach ($damaged as $row) {
            if (!$quantities->has($row['batch_id']) || isset($damage[$row['batch_id']])) { app(OrderService::class)->invalid('Lô hàng hỏng không thuộc đơn hoặc bị lặp.', 'damaged'); }
            $damage[$row['batch_id']] = (int) $row['quantity'];
            if ($damage[$row['batch_id']] > $quantities[$row['batch_id']]) { app(OrderService::class)->invalid('Số hàng hỏng vượt số nhận hoàn.', 'damaged'); }
        }
        $batches = InventoryBatch::whereIn('id', $quantities->keys())->orderBy('id')->lockForUpdate()->get();
        foreach ($batches as $batch) {
            $quantity = (int) $quantities[$batch->id];
            $ledger = InventoryMovement::where('order_id', $order->id)->where('batch_id', $batch->id)
                ->whereIn('reason', ['sale', 'return'])->sum('change_qty');
            if ((int) $ledger !== -$quantity) { app(OrderService::class)->invalid('Lịch sử kho không khớp số cần hoàn; cần đối soát.'); }
            $inventory = app(InventoryService::class);
            $inventory->orderMovement($batch, $quantity, 'return', $order, $actor, "order:$order->id:$command:return:$batch->id");
            $bad = $damage[$batch->id] ?? 0;
            if ($batch->expiry_date->toDateString() < now('Asia/Ho_Chi_Minh')->toDateString()) { $bad = $quantity; }
            if ($bad > 0) { $inventory->orderMovement($batch, -$bad, 'damaged', $order, $actor, "order:$order->id:$command:damaged:$batch->id"); }
        }
    }
}
