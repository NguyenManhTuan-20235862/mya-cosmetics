<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Order extends Model
{
    use \App\Models\Concerns\StoreOwnedModel;
    use HasUuids;
    protected $fillable = [];
    protected function casts(): array
    {
        return ['shipping_address' => \App\Casts\JsonObject::class, 'subtotal' => 'decimal:0', 'discount_amount' => 'decimal:0', 'shipping_fee' => 'decimal:0', 'points_used' => 'integer', 'total' => 'decimal:0', 'shipped_at' => 'datetime', 'delivered_at' => 'datetime'];
    }
    protected $hidden = ['idempotency_key', 'internal_note'];
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function coupon(): BelongsTo { return $this->belongsTo(Coupon::class); }
    public function items(): HasMany { return $this->hasMany(OrderItem::class); }
    public function statusHistory(): HasMany { return $this->hasMany(OrderStatusHistory::class)->orderBy('created_at')->orderBy('id'); }
    public function couponUsage(): HasOne { return $this->hasOne(CouponUsage::class); }
    public function inventoryMovements(): HasMany { return $this->hasMany(InventoryMovement::class); }
    public function loyaltyTransactions(): HasMany { return $this->hasMany(LoyaltyTransaction::class); }
    public function reviews(): HasMany { return $this->hasMany(Review::class); }
}

