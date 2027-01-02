<?php

namespace App\Services;

use App\Models\Coupon;
use Illuminate\Support\Facades\Schema;

class PublicOffers
{
    public function available(): array
    {
        if (!config('shop.coupons_enabled')) {
            return [];
        }

        $now = now();
        $hasHolds = Schema::hasTable('store_coupon_holds');

        return Coupon::query()
            ->where('is_public', true)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->where(function ($q) use ($hasHolds) {
                $q->whereNull('usage_limit');
                if ($hasHolds) {
                    $q->orWhereRaw('used_count + (select count(*) from store_coupon_holds
                        where coupon_id = coupons.id and state = ?) < usage_limit', ['HELD']);
                } else {
                    $q->orWhereColumn('used_count', '<', 'usage_limit');
                }
            })
            ->orderByRaw('ends_at ASC NULLS LAST')
            ->orderBy('id')
            ->limit(50)
            ->get(['code', 'type', 'value', 'max_discount', 'min_order', 'ends_at', 'per_user_limit'])
            ->toArray();
    }
}
