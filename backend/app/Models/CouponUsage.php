<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CouponUsage extends Model
{
    protected $fillable = [];
    protected function casts(): array
    {
        return ['used_at' => 'datetime'];
    }
    public $timestamps = false;
    public function coupon(): BelongsTo { return $this->belongsTo(Coupon::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    protected static function booted(): void {
        static::saving(function (self $row) { if ($row->exists) { throw new \LogicException('Lượt coupon chỉ đọc.'); } });
        static::deleting(fn () => throw new \LogicException('Không xóa lượt coupon.'));
    }
}

