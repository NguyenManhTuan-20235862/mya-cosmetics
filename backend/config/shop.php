<?php
// Coupon service is active. Points remain disabled until the shop chooses its loyalty policy.
return [
    'coupons_enabled' => true,
    'points_enabled' => false,
    // Storefront anti-abuse limits. Keep max_quantity_per_sku equal to MAX_QUANTITY in frontend/src/lib/cart.ts.
    // Quantities above max_quantity_per_sku are lowered to it (cart, login merge, checkout), not rejected.
    'max_quantity_per_sku' => max(1, (int) env('SHOP_MAX_QTY_PER_SKU', 30)),
    'pending_orders_per_phone' => max(1, (int) env('SHOP_PENDING_ORDERS_PER_PHONE', 3)),
    'guest_checkouts_per_hour' => max(1, (int) env('SHOP_GUEST_CHECKOUTS_PER_HOUR', 120)),
];
