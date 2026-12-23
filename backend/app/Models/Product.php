<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Product extends Model
{
    use \App\Models\Concerns\StoreOwnedModel;
    public function storeWebContentFields(): array { return ['slug', 'short_desc', 'description', 'how_to_use', 'ingredients_raw', 'attributes', 'skin_types', 'is_featured', 'origin_country', 'cosmetic_reg_no']; }
    use HasUuids;
    protected $fillable = ['brand_id', 'category_id', 'name', 'slug', 'short_desc', 'description', 'how_to_use', 'ingredients_raw', 'attributes', 'skin_types', 'origin_country', 'cosmetic_reg_no', 'is_active', 'is_featured'];
    protected function casts(): array
    {
        return ['attributes' => \App\Casts\JsonObject::class, 'skin_types' => \App\Casts\PostgresTextArray::class, 'is_active' => 'boolean', 'is_featured' => 'boolean'];
    }
    /** Shared publication rules; null brand/category remain valid. Stock is checked separately. */
    public function scopeAvailableForSale(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('brand_id')->orWhereHas('brand', fn ($brand) => $brand->where('is_active', true)))
            ->where(fn ($q) => $q->whereNull('category_id')->orWhereHas('category', fn ($category) => $category->visibleOnStorefront()));
    }
    public function brand(): BelongsTo { return $this->belongsTo(Brand::class); }
    public function category(): BelongsTo { return $this->belongsTo(Category::class); }
    public function variants(): HasMany { return $this->hasMany(ProductVariant::class)->orderBy('sku'); }
    public function images(): HasMany { return $this->hasMany(ProductImage::class)->withAttributes(['purpose' => 'gallery'])->orderBy('sort_order')->orderBy('id'); }
    public function usageImages(): HasMany { return $this->hasMany(ProductImage::class)->withAttributes(['purpose' => 'usage'])->orderBy('id'); }
    public function orderItems(): HasMany { return $this->hasMany(OrderItem::class); }
    public function reviews(): HasMany { return $this->hasMany(Review::class); }
    public function reviewStats(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(ProductReviewStat::class, 'product_id'); }
    public function wishlistUsers(): \Illuminate\Database\Eloquent\Relations\BelongsToMany {
        return $this->belongsToMany(User::class, 'wishlists')->using(Wishlist::class)->withPivot('created_at');
    }
}

