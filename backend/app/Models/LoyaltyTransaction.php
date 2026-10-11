<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LoyaltyTransaction extends Model
{
    protected $fillable = [];
    protected function casts(): array
    {
        return ['points' => 'integer', 'created_at' => 'datetime'];
    }
    public const UPDATED_AT = null;
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    protected static function booted(): void
    {
        static::saving(function (self $entry) { if ($entry->exists) { throw new \LogicException('Lịch sử điểm không được sửa.'); } });
        static::deleting(fn () => throw new \LogicException('Lịch sử điểm không được xóa.'));
    }
}

