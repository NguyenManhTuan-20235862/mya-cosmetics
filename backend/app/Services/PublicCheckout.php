<?php

namespace App\Services;

use App\Jobs\SendNewWebsiteOrderEmail;
use App\Models\Order;
use App\Models\InventoryBatch;
use App\Models\ProductVariant;
use App\Rules\VietnameseMobileNumber;
use App\Support\ShippingMethod;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PublicCheckout
{
    private const GUEST_CEILING_KEY = 'guest-checkout-global';

    public function __construct(
        private readonly StorefrontSession $session,
        private readonly OrderService $orders,
        private readonly AuditService $audit,
        private readonly StorefrontOrderLines $lines,
    ) {}

    public function input(Request $r): array
    {
        $payload = $r->all();
        if (is_array($payload['items'] ?? null)) {
            foreach ($payload['items'] as &$row) {
                if (is_array($row) && is_string($row['variant_id'] ?? null)) {
                    $row['variant_id'] = strtolower(trim($row['variant_id']));
                }
            }
        }
        unset($row);
        $data = Validator::make($payload, [
            'items' => 'required|array|min:1|max:100',
            'items.*.variant_id' => 'required|uuid|distinct',
            'items.*.quantity' => 'required|integer|min:1|max:999',
            'coupon_code' => 'nullable|string|max:50',
            'receiver_name' => 'required|string|max:150',
            'receiver_phone' => ['required', 'string', new VietnameseMobileNumber],
            'receiver_email' => 'nullable|email|max:255',
            'province' => 'required|string|max:100',
            'district' => 'nullable|string|max:100',
            'ward' => 'required|string|max:100',
            'street' => 'required|string|max:255',
            'customer_note' => 'nullable|string|max:2000',
            'shipping_method' => ['sometimes', 'required', Rule::enum(ShippingMethod::class)],
        ], [
            'shipping_method.required' => 'Vui lòng chọn phương thức giao hàng.',
            'shipping_method.enum' => 'Phương thức giao hàng không hợp lệ.',
        ])->validate();
        foreach (['receiver_name', 'receiver_phone', 'receiver_email', 'province', 'district', 'ward', 'street', 'customer_note', 'coupon_code'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = trim($data[$key]);
            }
        }
        usort($data['items'], fn ($a, $b) => strcmp($a['variant_id'], $b['variant_id']));
        foreach ($data['items'] as &$item) {
            // Above the per-SKU cap is lowered to the cap, matching the cart.
            $item['quantity'] = min((int) $item['quantity'], StorefrontCartService::maximum());
        }
        unset($item);
        $u = $this->session->customer($r);
        if (! empty($data['coupon_code']) && ! $u) {
            $this->orders->invalid('Khách vãng lai chưa được sử dụng coupon.', 'coupon_code');
        }
        if (! empty($data['coupon_code']) && config('shop.coupons_require_verified_email') && ! $u->hasVerifiedEmail()) {
            $this->orders->invalid('Hãy xác minh email tài khoản trước khi dùng mã giảm giá.', 'coupon_code');
        }

        return $data;
    }

    public function quoteData(Request $r, array $data): array
    {
        $service = $this->orders;
        $u = $this->session->customer($r);
        $quote = $service->quote($u, $data + ['shipping_fee' => 0, 'user_id' => $u?->id]);
        $stocks = InventoryAlerts::available(InventoryBatch::query())
            ->whereIn('variant_id', array_column($quote['rows'], 'variant_id'))
            ->groupBy('variant_id')->selectRaw('variant_id, SUM(quantity) AS stock')->pluck('stock', 'variant_id');
        foreach ($quote['rows'] as $row) {
            $stock = (int) ($stocks[$row['variant_id']] ?? 0);
            if ($stock < $row['quantity']) {
                $service->invalid('Không đủ hàng còn hạn cho SKU '.$row['sku'].'.', 'items');
            }
        }

        return $quote;
    }

    private function hash(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function quote(Request $r): array
    {
        $data = $this->input($r);
        $quote = $this->quoteData($r, $data);
        $id = (string) Str::uuid();
        $principal = $this->session->principal($r);
        Cache::put('checkout:quote:'.$id, ['principal' => $principal, 'input' => $this->hash($data), 'snapshot' => $this->hash($quote)], now()->addMinutes(10));

        return [
            'quote_id' => $id,
            'expires_at' => now()->addMinutes(10)->toIso8601String(),
            'shipping_fee' => null,
            'shipping_fee_status' => 'pending',
            'shipping_method' => $data['shipping_method'] ?? null,
            'shipping_method_label' => ShippingMethod::tryFrom($data['shipping_method'] ?? '')?->label(),
            'subtotal' => $quote['subtotal'],
            'discount_amount' => $quote['discount_amount'],
            'total' => $quote['total'],
            'items' => $this->lines->format($quote['rows']),
        ];
    }

    public function create(Request $r): Order
    {
        Validator::make($r->all(), ['request_key' => 'required|uuid', 'quote_id' => 'required|uuid'])->validate();
        $data = $this->input($r);
        $principal = $this->session->principal($r);
        $fingerprint = $this->hash($data);
        $key = $r->input('request_key');

        return DB::transaction(function () use ($r, $data, $principal, $fingerprint, $key) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['checkout:'.$principal.':'.$key]);
            $old = DB::table('checkout_requests')->where('principal_hash', $principal)->where('request_key', $key)->first();
            if ($old) {
                abort_unless(hash_equals($old->fingerprint, $fingerprint), 409, 'Key đã dùng cho nội dung khác.');

                return Order::findOrFail($old->order_id);
            }
            $saved = Cache::get('checkout:quote:'.$r->input('quote_id'));
            abort_unless($saved && hash_equals($saved['principal'], $principal) && hash_equals($saved['input'], $fingerprint), 409, 'Bản tính tiền đã hết hạn hoặc thông tin đã đổi. Hãy kiểm tra lại đơn.');
            $guest = ! $this->session->customer($r);
            if ($guest && RateLimiter::tooManyAttempts(self::GUEST_CEILING_KEY, (int) config('shop.guest_checkouts_per_hour'))) {
                throw new ThrottleRequestsException;
            }
            $this->assertPhoneHasCapacity($data['receiver_phone']);
            $cart = $this->session->cart($r);
            $cart = \App\Models\Cart::whereKey($cart->id)->lockForUpdate()->firstOrFail();
            foreach ($data['items'] as $item) {
                abort_unless($cart->items()->where('variant_id', $item['variant_id'])->where('quantity', '>=', $item['quantity'])->exists(), 409, 'Giỏ đã thay đổi. Hãy tải lại và kiểm tra đơn.');
            }
            ProductVariant::whereIn('id', array_column($data['items'], 'variant_id'))->orderBy('id')->lockForUpdate()->get();
            $quote = $this->quoteData($r, $data);
            abort_unless(hash_equals($saved['snapshot'], $this->hash($quote)), 409, 'Giá hoặc coupon đã đổi. Hãy tính lại đơn.');
            $u = $this->session->customer($r);
            $service = $this->orders;
            $contact = $service->contact($data);
            if (isset($data['shipping_method'])) {
                $method = ShippingMethod::from($data['shipping_method']);
                $contact['shipping_method'] = $method->value;
                $contact['shipping_method_label'] = $method->label();
            }
            $order = $service->createQuoted($u, $contact, $quote, $u?->id, 'pending', (string) Str::uuid(), 'Đặt hàng trên website');
            $this->audit->record($u, 'order.website_created', $order, ['status' => 'new', 'subtotal' => $order->subtotal, 'total' => $order->total]);
            DB::table('checkout_requests')->insert(['principal_hash' => $principal, 'request_key' => $key, 'fingerprint' => $fingerprint, 'order_id' => $order->id, 'created_at' => now(), 'updated_at' => now()]);
            if (! $u) {
                DB::table('guest_order_access')->insert(['order_id' => $order->id, 'secret_hash' => hash('sha256', $this->session->secret($r)), 'expires_at' => now()->addDays(7)]);
            }
            foreach ($data['items'] as $item) {
                $row = $cart->items()->where('variant_id', $item['variant_id'])->firstOrFail();
                $left = $row->quantity - $item['quantity'];
                if ($left) {
                    $row->update(['quantity' => $left]);
                } else {
                    $row->delete();
                }
            }
            $cart->touch();
            if ($guest) {
                // Only orders that commit count toward the shop-wide guest ceiling.
                DB::afterCommit(static fn () => RateLimiter::hit(self::GUEST_CEILING_KEY, 3600));
            }
            if (config('order-notifications.shop_email')) {
                $orderId = (string) $order->id;
                DB::afterCommit(static function () use ($orderId): void {
                    try {
                        app(Dispatcher::class)->dispatch(new SendNewWebsiteOrderEmail($orderId));
                    } catch (\Throwable $error) {
                        report($error);
                    }
                });
            }

            return $order->refresh();
        }, 3);
    }

    /** Bounds unconfirmed website orders per receiver phone; called inside the checkout transaction. */
    private function assertPhoneHasCapacity(string $phone): void
    {
        // +84xxxxxxxxx and 0xxxxxxxxx are the same subscriber.
        $local = preg_replace('/^\+84/', '0', $phone);
        $variants = [$local, '+84'.substr($local, 1)];
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['checkout-phone:'.$local]);
        $pending = Order::whereIn('receiver_phone', $variants)
            ->where('status', 'new')
            ->where('created_at', '>=', now()->subDay())
            ->count();
        if ($pending >= (int) config('shop.pending_orders_per_phone')) {
            $this->orders->invalid('Số điện thoại này đã có nhiều đơn đang chờ shop xác nhận. Shop sẽ liên hệ lại; nếu cần gấp, hãy gửi yêu cầu tư vấn.', 'receiver_phone');
        }
    }

    public function result(Request $request, string $key): Order
    {
        $checkout = DB::table('checkout_requests')
            ->where('principal_hash', $this->session->principal($request))
            ->where('request_key', $key)
            ->first();
        abort_unless($checkout, 404);

        return $this->owned($request, $checkout->order_id);
    }

    public function owned(Request $r, string $id): Order
    {
        $u = $this->session->customer($r);
        $query = Order::whereKey($id);
        if ($u) {
            $query->where('user_id', $u->id);
        } else {
            $query->whereNull('user_id')->whereExists(fn ($q) => $q->selectRaw('1')->from('guest_order_access')->whereColumn('guest_order_access.order_id', 'orders.id')->where('secret_hash', hash('sha256', $this->session->secret($r)))->where('expires_at', '>', now()));
        }

        return $query->firstOrFail();
    }
}
