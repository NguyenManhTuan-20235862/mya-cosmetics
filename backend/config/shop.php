<?php
// Coupon service is active. Points remain disabled until the shop chooses its loyalty policy.
return [
    'coupons_enabled' => true,
    'points_enabled' => false,
    'catalog_new_badge_days' => max(0, (int) env('SHOP_CATALOG_NEW_BADGE_DAYS', 30)),
    'catalog_budgets' => [200000, 500000, 1000000],
    // Storefront anti-abuse limits. Keep max_quantity_per_sku equal to MAX_QUANTITY in frontend/src/lib/cart.ts.
    // Quantities above max_quantity_per_sku are lowered to it (cart, login merge, checkout), not rejected.
    'max_quantity_per_sku' => max(1, (int) env('SHOP_MAX_QTY_PER_SKU', 30)),
    'pending_orders_per_phone' => max(1, (int) env('SHOP_PENDING_ORDERS_PER_PHONE', 3)),
    'guest_checkouts_per_hour' => max(1, (int) env('SHOP_GUEST_CHECKOUTS_PER_HOUR', 120)),
    // Storefront customers must confirm their email before applying a coupon, so one person
    // cannot farm first-order coupons with throwaway addresses. Set false only for testing.
    'coupons_require_verified_email' => (bool) env('SHOP_COUPONS_REQUIRE_VERIFIED_EMAIL', true),
];
