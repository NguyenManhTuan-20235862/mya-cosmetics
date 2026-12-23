<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Review extends Model
{
    use HasUuids;
    protected $fillable = ['content', 'image_paths'];
    protected function casts(): array
    {
        return ['rating' => 'integer', 'is_approved' => 'boolean', 'image_paths' => \App\Casts\PostgresTextArray::class];
    }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    /** @return array{order_code: ?string, sku: ?string} đơn cũ của web hoặc đơn do Store xử lý */
    public function purchase(): array
    {
        if ($this->store_order_id === null) return ['order_code' => $this->order?->order_code, 'sku' => $this->orderItem?->sku];
        $snapshot = json_decode((string) \Illuminate\Support\Facades\DB::table('store_checkout_requests')->where('origin_order_id', $this->store_order_id)->value('local_snapshot'), true) ?? [];
        $item = collect($snapshot['items'] ?? [])->firstWhere('product_id', $this->product_id);

        return ['order_code' => $snapshot['order_code'] ?? null, 'sku' => $item['sku'] ?? null];
    }
    public function orderItem(): BelongsTo { return $this->belongsTo(OrderItem::class); }
}

