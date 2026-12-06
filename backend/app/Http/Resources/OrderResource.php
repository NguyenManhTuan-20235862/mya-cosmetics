<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Services\StorefrontOrderLines;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function __construct(Order $order, private readonly StorefrontOrderLines $lines)
    {
        parent::__construct($order);
    }

    public function toArray(Request $request): array
    {
        $order = $this->resource;
        $order->loadMissing(['items', 'statusHistory']);
        $items = $order->items->groupBy(fn ($i) => json_encode([$i->variant_id, $i->product_name, $i->variant_name, $i->sku, $i->unit_price, $i->image_path]))->map(function ($rows) {
            $row = $rows->first()->only(['variant_id', 'product_id', 'product_name', 'variant_name', 'sku', 'unit_price', 'image_path']);
            $row['quantity'] = $rows->sum('quantity');

            return $row;
        })->values()->all();

        return $order->only(['id', 'order_code', 'status', 'receiver_name', 'receiver_phone', 'receiver_email', 'shipping_address', 'customer_note', 'coupon_code', 'shipping_fee_status', 'shipping_method', 'shipping_method_label']) + [
            'created_at' => $order->created_at->toIso8601String(), 'subtotal' => (int) $order->subtotal, 'discount_amount' => (int) $order->discount_amount,
            'shipping_fee' => $order->shipping_fee_status === 'pending' ? null : (int) $order->shipping_fee, 'total' => (int) $order->total, 'items' => $this->lines->format($items),
            'history' => $order->statusHistory->map(fn ($h) => ['status' => $h->status, 'created_at' => $h->created_at->toIso8601String()])->all(),
        ];
    }
}
