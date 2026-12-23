<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryMovement extends Model
{
    use \App\Models\Concerns\StoreOwnedModel;
    protected $fillable = [];
    protected function casts(): array
    {
        return ['change_qty' => 'integer', 'created_at' => 'datetime'];
    }
    public const UPDATED_AT = null;
    public function batch(): BelongsTo { return $this->belongsTo(InventoryBatch::class, 'batch_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    protected static function booted(): void
    {
        static::saving(function (self $movement) { if ($movement->exists) { throw new \LogicException('Lịch sử kho không được sửa.'); } });
        static::deleting(fn () => throw new \LogicException('Lịch sử kho không được xóa.'));
    }
}

