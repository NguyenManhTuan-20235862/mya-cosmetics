<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class ProductVariant extends Model
{
    use \App\Models\Concerns\StoreOwnedModel;
    public function storeWebContentFields(): array { return ['compare_price']; }
    use HasUuids;
    use \App\Models\Concerns\HidesCostAttributes;
    protected $fillable = ['product_id', 'sku', 'barcode', 'name', 'option_values', 'price', 'compare_price', 'cost_price', 'weight_gram', 'is_active'];
    protected function casts(): array
    {
        return ['option_values' => \App\Casts\JsonObject::class, 'price' => 'decimal:0', 'compare_price' => 'decimal:0', 'cost_price' => 'decimal:0', 'weight_gram' => 'integer', 'is_active' => 'boolean'];
    }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function batches(): HasMany { return $this->hasMany(InventoryBatch::class, 'variant_id'); }
    public function images(): HasMany { return $this->hasMany(ProductImage::class, 'variant_id')->withAttributes(['purpose' => 'gallery']); }
    public function cartItems(): HasMany { return $this->hasMany(CartItem::class, 'variant_id'); }
    public function orderItems(): HasMany { return $this->hasMany(OrderItem::class, 'variant_id'); }
}

