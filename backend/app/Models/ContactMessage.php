<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContactMessage extends Model
{
    protected $fillable = ['user_id', 'product_id', 'variant_id', 'name', 'phone', 'email', 'message', 'source', 'status', 'assigned_to', 'handled_at', 'internal_note'];
    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
    protected static function booted(): void
    {
        static::saving(function (self $message) {
            if (in_array($message->status, ['resolved', 'closed'], true)) {
                $message->handled_at ??= now();
            } else { $message->handled_at = null; }
        });
    }
}

