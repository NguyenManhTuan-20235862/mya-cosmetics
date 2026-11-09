<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PublicCheckout
{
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
            'receiver_phone' => ['required', 'string', 'regex:/^(0[35789][0-9]{8}|\+84[35789][0-9]{8})$/D'],
            'receiver_email' => 'nullable|email|max:255',
            'province' => 'required|string|max:100',
            'district' => 'nullable|string|max:100',
            'ward' => 'required|string|max:100',
            'street' => 'required|string|max:255',
            'customer_note' => 'nullable|string|max:2000',
        ])->validate();
        foreach (['receiver_name', 'receiver_phone', 'receiver_email', 'province', 'district', 'ward', 'street', 'customer_note', 'coupon_code'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = trim($data[$key]);
            }
        }
        usort($data['items'], fn ($a, $b) => strcmp($a['variant_id'], $b['variant_id']));
        foreach ($data['items'] as &$item) {
            $item['quantity'] = (int) $item['quantity'];
        }
        unset($item);
        $u = app(StorefrontSession::class)->customer($r);
        if (! empty($data['coupon_code']) && ! $u) {
            app(OrderService::class)->invalid('Khách vãng lai chưa được sử dụng coupon.', 'coupon_code');
        }

        return $data;
    }

    public function quoteData(Request $r, array $data): array
    {
        $service = app(OrderService::class);
        $u = app(StorefrontSession::class)->customer($r);
        $quote = $service->quote($u, $data + ['shipping_fee' => 0, 'user_id' => $u?->id]);
        foreach ($quote['rows'] as $row) {
            $stock = ProductVariant::findOrFail($row['variant_id'])->batches()->where('expiry_date', '>=', InventoryAlerts::today())->where('quantity', '>', 0)->sum('quantity');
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
        $principal = app(StorefrontSession::class)->principal($r);
        Cache::put('checkout:quote:'.$id, ['principal' => $principal, 'input' => $this->hash($data), 'snapshot' => $this->hash($quote)], now()->addMinutes(10));

        return [
            'quote_id' => $id,
            'expires_at' => now()->addMinutes(10)->toIso8601String(),
            'shipping_fee' => null,
            'shipping_fee_status' => 'pending',
            'subtotal' => $quote['subtotal'],
            'discount_amount' => $quote['discount_amount'],
            'total' => $quote['total'],
            'items' => $this->rows($quote['rows']),
        ];
    }

    public function create(Request $r): Order
    {
        Validator::make($r->all(), ['request_key' => 'required|uuid', 'quote_id' => 'required|uuid'])->validate();
        $data = $this->input($r);
        $principal = app(StorefrontSession::class)->principal($r);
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
            $cart = app(StorefrontSession::class)->cart($r);
            $cart = \App\Models\Cart::whereKey($cart->id)->lockForUpdate()->firstOrFail();
            foreach ($data['items'] as $item) {
                abort_unless($cart->items()->where('variant_id', $item['variant_id'])->where('quantity', '>=', $item['quantity'])->exists(), 409, 'Giỏ đã thay đổi. Hãy tải lại và kiểm tra đơn.');
            }
            ProductVariant::whereIn('id', array_column($data['items'], 'variant_id'))->orderBy('id')->lockForUpdate()->get();
            $quote = $this->quoteData($r, $data);
            abort_unless(hash_equals($saved['snapshot'], $this->hash($quote)), 409, 'Giá hoặc coupon đã đổi. Hãy tính lại đơn.');
            $u = app(StorefrontSession::class)->customer($r);
            $service = app(OrderService::class);
            $order = $service->createQuoted($u, $service->contact($data), $quote, $u?->id, 'pending', (string) Str::uuid(), 'Đặt hàng trên website');
            app(AuditService::class)->record($u, 'order.website_created', $order, ['status' => 'new', 'subtotal' => $order->subtotal, 'total' => $order->total]);
            DB::table('checkout_requests')->insert(['principal_hash' => $principal, 'request_key' => $key, 'fingerprint' => $fingerprint, 'order_id' => $order->id, 'created_at' => now(), 'updated_at' => now()]);
            if (! $u) {
                DB::table('guest_order_access')->insert(['order_id' => $order->id, 'secret_hash' => hash('sha256', app(StorefrontSession::class)->secret($r)), 'expires_at' => now()->addDays(30)]);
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

            return $order->refresh();
        }, 3);
    }

    public function owned(Request $r, string $id): Order
    {
        $u = app(StorefrontSession::class)->customer($r);
        $query = Order::whereKey($id);
        if ($u) {
            $query->where('user_id', $u->id);
        } else {
            $query->whereNull('user_id')->whereExists(fn ($q) => $q->selectRaw('1')->from('guest_order_access')->whereColumn('guest_order_access.order_id', 'orders.id')->where('secret_hash', hash('sha256', app(StorefrontSession::class)->secret($r)))->where('expires_at', '>', now()));
        }

        return $query->firstOrFail();
    }

    public function rows(array $rows): array
    {
        return array_map(fn ($row) => [
            'variant_id' => $row['variant_id'] ?? null,
            'product_id' => $row['product_id'] ?? null,
            'product_name' => $row['product_name'],
            'variant_name' => $row['variant_name'],
            'sku' => $row['sku'],
            'quantity' => (int) $row['quantity'],
            'unit_price' => (int) $row['unit_price'],
            'line_total' => (int) $row['unit_price'] * (int) $row['quantity'],
            'image' => app(PublicCatalog::class)->image($row['image_path'] ?? null),
        ], $rows);
    }

    public function dto(Order $order): array
    {
        $order->loadMissing(['items', 'statusHistory']);
        $items = $order->items->groupBy(fn ($i) => json_encode([$i->variant_id, $i->product_name, $i->variant_name, $i->sku, $i->unit_price, $i->image_path]))->map(function ($rows) {
            $row = $rows->first()->only(['variant_id', 'product_id', 'product_name', 'variant_name', 'sku', 'unit_price', 'image_path']);
            $row['quantity'] = $rows->sum('quantity');

            return $row;
        })->values()->all();

        return $order->only(['id', 'order_code', 'status', 'receiver_name', 'receiver_phone', 'receiver_email', 'shipping_address', 'customer_note', 'coupon_code', 'shipping_fee_status']) + [
            'created_at' => $order->created_at->toIso8601String(), 'subtotal' => (int) $order->subtotal, 'discount_amount' => (int) $order->discount_amount,
            'shipping_fee' => $order->shipping_fee_status === 'pending' ? null : (int) $order->shipping_fee, 'total' => (int) $order->total, 'items' => $this->rows($items),
            'history' => $order->statusHistory->map(fn ($h) => ['status' => $h->status, 'created_at' => $h->created_at->toIso8601String()])->all(),
        ];
    }
}
