<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Coupon extends Model
{
    protected $fillable = ['code', 'type', 'value', 'max_discount', 'min_order', 'usage_limit', 'per_user_limit', 'starts_at', 'ends_at', 'is_active', 'is_public'];
    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'max_discount' => 'decimal:0', 'min_order' => 'decimal:0', 'usage_limit' => 'integer', 'per_user_limit' => 'integer', 'used_count' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean', 'is_public' => 'boolean'];
    }
    public function orders(): HasMany { return $this->hasMany(Order::class); }
    public function usages(): HasMany { return $this->hasMany(CouponUsage::class); }
}

