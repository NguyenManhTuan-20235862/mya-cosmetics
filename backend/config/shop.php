<?php
// Coupon service is active. Points remain disabled until the shop chooses its loyalty policy.
return [
    'coupons_enabled' => true,
    'points_enabled' => false,
    // Storefront customers must confirm their email before applying a coupon, so one person
    // cannot farm first-order coupons with throwaway addresses. Set false only for testing.
    'coupons_require_verified_email' => (bool) env('SHOP_COUPONS_REQUIRE_VERIFIED_EMAIL', true),
];
