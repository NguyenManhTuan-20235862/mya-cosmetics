<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrderStatusHistory extends Model
{
    use \App\Models\Concerns\StoreOwnedModel;
    protected $fillable = [];
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
    protected $table = 'order_status_history';
    public const UPDATED_AT = null;
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function changedBy(): BelongsTo { return $this->belongsTo(User::class, 'changed_by'); }
    protected static function booted(): void
    {
        static::saving(function (self $history) { if ($history->exists) { throw new \LogicException('Lịch sử đơn không được sửa.'); } });
        static::deleting(fn () => throw new \LogicException('Lịch sử đơn không được xóa.'));
    }
}

