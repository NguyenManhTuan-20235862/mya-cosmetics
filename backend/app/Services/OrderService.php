<?php
namespace App\Services;

use App\Models\{Order, OrderItem, OrderStatusHistory, ProductVariant, User};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public const MAX_MONEY = 999999999999;
    public const STATUSES = ['new' => 'Mới', 'confirmed' => 'Đã xác nhận', 'packing' => 'Đang đóng gói',
        'shipping' => 'Đang giao', 'delivered' => 'Đã giao', 'cancelled' => 'Đã hủy', 'returned' => 'Đã nhận hoàn'];

    public function actor(User $actor, bool $adminOnly = false): User
    {
        $fresh = User::findOrFail($actor->id);
        abort_unless($adminOnly ? $fresh->isAdmin() : $fresh->isBackoffice(), 403);
        return $fresh;
    }

    public function invalid(string $message, string $field = 'items'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public function assertNoPromotions(array $input, ?Order $order = null): void
    {
        if (filled($input['coupon_id'] ?? null) || (!config('shop.coupons_enabled') && filled($input['coupon_code'] ?? null)) ||
            (isset($input['points_used']) && (string) $input['points_used'] !== '0') ||
            (isset($input['points']) && (string) $input['points'] !== '0') ||
            ($order && $order->points_used)) {
            $this->invalid('Điểm thưởng chưa bật; chọn coupon bằng mã khi tính năng được bật.', 'status');
        }
    }

    public function contact(array $input): array
    {
        foreach (['receiver_name', 'receiver_phone', 'receiver_email', 'province', 'district', 'ward', 'street'] as $key) {
            if (is_string($input[$key] ?? null)) { $input[$key] = trim($input[$key]); }
        }
        $data = Validator::make($input, [
            'receiver_name' => 'required|string|max:150', 'receiver_phone' => 'required|string|max:20',
            'receiver_email' => 'nullable|email|max:255', 'province' => 'required|string|max:100',
            'district' => 'nullable|string|max:100', 'ward' => 'required|string|max:100', 'street' => 'required|string|max:255',
            'customer_note' => 'nullable|string|max:2000',
        ])->validate();
        return ['receiver_name' => $data['receiver_name'], 'receiver_phone' => $data['receiver_phone'],
            'receiver_email' => $data['receiver_email'] ?? null,
            'shipping_address' => ['province' => $data['province'], 'district' => $data['district'] ?? null,
                'ward' => $data['ward'], 'street' => $data['street']], 'customer_note' => $data['customer_note'] ?? null];
    }

    public function quote(?User $actor, array $input, ?Order $existing = null): array
    {
        StoreOwnedWrites::assertLocal('OrderService.quote');
        $this->assertNoPromotions($input, $existing);
        if (!$actor?->isAdmin() && array_key_exists('discount_amount', $input)) {
            $this->invalid('Chỉ chủ shop được nhập giảm giá tay.', 'discount_amount');
        }
        $data = Validator::make($input, [
            'items' => 'required|array|min:1|max:100', 'items.*.variant_id' => 'required|uuid',
            'items.*.quantity' => 'required|integer|min:1|max:2147483647',
            'shipping_fee' => 'required|integer|min:0|max:' . self::MAX_MONEY,
            'discount_amount' => 'sometimes|nullable|integer|min:0|max:' . self::MAX_MONEY,
        ])->validate();
        $quantities = [];
        foreach ($data['items'] as $row) {
            $quantities[$row['variant_id']] = ($quantities[$row['variant_id']] ?? 0) + (int) $row['quantity'];
            if ($quantities[$row['variant_id']] > 2147483647) { $this->invalid('Số lượng SKU vượt giới hạn.'); }
        }
        ksort($quantities);
        $snapshots = $existing ? $existing->items()->get()->keyBy('variant_id') : collect();
        $rows = []; $subtotal = 0;
        foreach ($quantities as $id => $quantity) {
            $old = $snapshots->get($id);
            if ($old) {
                $snapshot = $old->only(['product_id', 'variant_id', 'product_name', 'variant_name', 'sku', 'image_path', 'unit_price']);
            } else {
                $variant = ProductVariant::with(['product.images', 'images'])->where('is_active', true)
                    ->whereHas('product', fn ($product) => $product->availableForSale())->find($id);
                if (!$variant) {
                    $this->invalid('SKU không tồn tại hoặc đã ngừng bán.');
                }
                $snapshot = ['product_id' => $variant->product_id, 'variant_id' => $variant->id,
                    'product_name' => $variant->product->name, 'variant_name' => $variant->name, 'sku' => $variant->sku,
                    'image_path' => $variant->images->first()?->storage_path ?? $variant->product->images->first()?->storage_path,
                    'unit_price' => $variant->price];
            }
            $price = (int) $snapshot['unit_price'];
            if ($price && $quantity > intdiv(self::MAX_MONEY, $price)) { $this->invalid('Tiền hàng vượt giới hạn.'); }
            $subtotal += $price * $quantity;
            if ($subtotal > self::MAX_MONEY) { $this->invalid('Tổng tiền hàng vượt giới hạn.'); }
            $rows[] = $snapshot + ['quantity' => $quantity];
        }
        $discount = (int) ($data['discount_amount'] ?? 0); $ship = (int) $data['shipping_fee'];
        $coupon = ['coupon_id' => null, 'coupon_code' => null];
        $couponCode = array_key_exists('coupon_code', $input) ? $input['coupon_code'] : $existing?->coupon_code;
        if (filled($couponCode)) {
            Validator::make($input, ['coupon_code' => 'string|max:50', 'user_id' => 'nullable|integer'])->validate();
            if ($discount > 0) { $this->invalid('Không cộng giảm tay với coupon.', 'coupon_code'); }
            $quoted = app(CouponService::class)->quote((string) $couponCode, $existing?->user_id ?? (($input['user_id'] ?? null) ?: null), $subtotal);
            $discount = $quoted['discount_amount']; $coupon = array_intersect_key($quoted, $coupon);
        }
        if ($discount > $subtotal) { $this->invalid('Giảm giá không được vượt tiền hàng.', 'discount_amount'); }
        $total = $subtotal - $discount + $ship;
        if ($total > self::MAX_MONEY) { $this->invalid('Tổng đơn vượt giới hạn.', 'shipping_fee'); }
        return ['rows' => $rows, 'subtotal' => $subtotal, 'discount_amount' => $discount, 'shipping_fee' => $ship, 'total' => $total] + $coupon;
    }

    public function create(User $actor, array $input): Order
    {
        StoreOwnedWrites::assertLocal('OrderService.create');
        $actor = $this->actor($actor);
        Validator::make($input, ['idempotency_key' => 'required|uuid'])->validate();
        return DB::transaction(function () use ($actor, $input) {
            // Internal admin commands only. Serializes identical keys even before the first insert.
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['order:create:' . $input['idempotency_key']]);
            if ($old = Order::where('idempotency_key', $input['idempotency_key'])->first()) { return $old; }
            $contact = $this->contact($input); $quote = $this->quote($actor, $input);
            $userId = $input['user_id'] ?? null;
            if ($userId !== null && $userId !== '') {
                Validator::make(['user_id' => $userId], ['user_id' => 'integer'])->validate();
                if (!User::whereKey($userId)->where('role', 'customer')->where('is_active', true)->exists()) {
                    $this->invalid('Khách hàng không tồn tại hoặc bị khóa.', 'user_id');
                }
            }
            $order = $this->createQuoted($actor,$contact,$quote,$userId ?: null,'final',$input['idempotency_key'],'Tạo đơn nội bộ');
            app(AuditService::class)->record($actor, 'order.created', $order, ['status' => 'new'] + $order->only(['subtotal', 'discount_amount', 'shipping_fee', 'total']));
            return $order->refresh();
        }, 3);
    }

    /** Internal persistence core. Call only after actor/ownership validation, inside a transaction. */
    public function createQuoted(?User $actor,array $contact,array $quote,?int $userId,string $shippingStatus,string $key,string $note): Order
    {
        StoreOwnedWrites::assertLocal('OrderService.createQuoted');
        if (DB::transactionLevel()===0) throw new \LogicException('Order creation requires a transaction.');
        $order=(new Order())->forceFill($contact+collect($quote)->except('rows')->all()+[
            'user_id'=>$userId,'status'=>'new','points_used'=>0,'shipping_fee_status'=>$shippingStatus,
            'idempotency_key'=>$key,'order_code'=>'MYA-'.strtoupper(bin2hex(random_bytes(12))),
        ]);$order->save();
        foreach($quote['rows'] as $row)(new OrderItem())->forceFill($row+['order_id'=>$order->id])->save();
        $this->history($order,$actor,$note);return $order->refresh();
    }

    public function history(Order $order, ?User $actor, ?string $note): void
    {
        StoreOwnedWrites::assertLocal('OrderService.history');
        (new OrderStatusHistory())->forceFill(['order_id' => $order->id, 'status' => $order->status,
            'changed_by' => $actor?->id, 'note' => $note])->save();
    }

    public function locked(string $id, string $expected): Order
    {
        $order = Order::lockForUpdate()->findOrFail($id);
        if ($order->status !== $expected) { $this->invalid('Trạng thái đơn đã thay đổi. Hãy tải lại trước khi thao tác.', 'status'); }
        return $order;
    }

    public function updateContact(User $actor, string $id, array $input): Order
    {
        StoreOwnedWrites::assertLocal('OrderService.updateContact');
        $actor = $this->actor($actor);
        return DB::transaction(function () use ($actor, $id, $input) {
            $order = $this->locked($id, 'new'); $data = $this->contact($input);
            $this->checkRevision($order, $input);
            $order->forceFill($data)->save();
            app(AuditService::class)->record($actor, 'order.contact_updated', $order, ['fields' => array_keys($data)]);
            return $order;
        });
    }

    public function previewAdjustment(User $actor, string $id, array $input): array
    {
        StoreOwnedWrites::assertLocal('OrderService.previewAdjustment');
        $actor = $this->actor($actor, true);
        $order = Order::findOrFail($id);
        if ($order->status !== 'new') { $this->invalid('Chỉ điều chỉnh đơn mới.', 'status'); }
        return collect($this->quote($actor, $input, $order))->except('rows')->all();
    }

    public function adjust(User $actor, string $id, array $input): Order
    {
        StoreOwnedWrites::assertLocal('OrderService.adjust');
        $actor = $this->actor($actor, true);
        return DB::transaction(function () use ($actor, $id, $input) {
            $order = $this->locked($id, 'new');
            $this->checkRevision($order, $input);
            Validator::make($input, ['reason' => 'required|string|max:2000', 'preview_total' => 'required|integer'])->validate();
            $quote = $this->quote($actor, $input, $order);
            if ((string) $quote['total'] !== (string) $input['preview_total']) {
                $this->invalid('Giá SKU mới đã đổi. Hãy xem lại tổng tiền trước khi lưu.', 'preview_total');
            }
            $before = $order->only(['subtotal', 'discount_amount', 'shipping_fee', 'total']);
            $order->items()->delete();
            foreach ($quote['rows'] as $row) { (new OrderItem())->forceFill($row + ['order_id' => $id])->save(); }
            $order->forceFill(collect($quote)->except('rows')->all() + ['shipping_fee_status'=>'final'])->save();
            $this->history($order, $actor, 'Điều chỉnh: ' . $input['reason']);
            $changes = ['fields' => ['items', 'shipping_fee', 'discount_amount', 'total']];
            foreach ($before as $field => $value) { $changes[$field] = ['before' => $value, 'after' => $order->$field]; }
            app(AuditService::class)->record($actor, 'order.adjusted', $order, $changes);
            return $order;
        }, 3);
    }

    public function settleShipping(User $actor, string $id, array $input): Order
    {
        StoreOwnedWrites::assertLocal('OrderService.settleShipping');
        $actor = $this->actor($actor, true);
        Validator::make($input, ['shipping_fee'=>'required|integer|min:0|max:'.self::MAX_MONEY,
            'reason'=>'required|string|max:2000'])->validate();
        return DB::transaction(function () use ($actor,$id,$input) {
            $order=$this->locked($id,'new');
            $this->checkRevision($order,$input);
            $fee=(int)$input['shipping_fee'];
            if($order->shipping_fee_status==='final' && (int)$order->shipping_fee===$fee)return $order;
            $before=$order->only(['shipping_fee','total']);
            $total=(int)$order->subtotal-(int)$order->discount_amount+$fee;
            if($total<0 || $total>self::MAX_MONEY)$this->invalid('Tổng tiền vượt giới hạn. Hãy kiểm tra lại phí giao.','shipping_fee');
            $order->forceFill(['shipping_fee'=>$fee,'shipping_fee_status'=>'final','total'=>$total])->save();
            $this->history($order,$actor,'Chốt phí giao: '.$input['reason']);
            app(AuditService::class)->record($actor,'order.shipping_settled',$order,[
                'fields'=>['shipping_fee','shipping_fee_status','total'],
                'shipping_fee'=>['before'=>$before['shipping_fee'],'after'=>$fee],
                'total'=>['before'=>$before['total'],'after'=>$total]]);
            return $order;
        },3);
    }

    public function note(User $actor, string $id, ?string $note): void
    {
        StoreOwnedWrites::assertLocal('OrderService.note');
        $actor = $this->actor($actor);
        Validator::make(['note' => $note], ['note' => 'nullable|string|max:2000'])->validate();
        DB::transaction(function () use ($actor, $id, $note) {
            $order = Order::lockForUpdate()->findOrFail($id);
            $order->forceFill(['internal_note' => $note])->save();
            app(AuditService::class)->record($actor, 'order.note_updated', $order, ['fields' => ['internal_note']]);
        });
    }

    public function groupedItems(Order $order): array
    {
        return $order->items()->get()->groupBy(fn ($item) => json_encode([$item->variant_id, $item->product_name,
            $item->variant_name, $item->sku, $item->unit_price, $item->image_path]))->map(function ($items) {
            return $items->first()->only(['product_name', 'variant_name', 'sku', 'unit_price', 'image_path']) +
                ['item_id' => $items->first()->id, 'quantity' => $items->sum('quantity'), 'line_total' => $items->sum(fn ($i) => (int) $i->line_total)];
        })->values()->all();
    }

    public function revision(Order $order): string
    {
        return hash('sha256', json_encode([$order->only(['status', 'receiver_name', 'receiver_phone', 'receiver_email',
            'shipping_address', 'customer_note', 'subtotal', 'shipping_fee', 'shipping_fee_status', 'discount_amount', 'coupon_id', 'coupon_code']),
            $order->items()->orderBy('id')->get(['id', 'variant_id', 'quantity', 'unit_price'])->toArray()]));
    }

    private function checkRevision(Order $order, array $input): void
    {
        if (!is_string($input['expected_revision'] ?? null) || !hash_equals($this->revision($order), $input['expected_revision'])) {
            $this->invalid('Đơn đã được người khác sửa. Hãy tải lại trước khi lưu.', 'status');
        }
    }
}
