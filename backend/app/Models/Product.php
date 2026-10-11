<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Product extends Model
{
    use HasUuids;
    protected $fillable = ['brand_id', 'category_id', 'name', 'slug', 'short_desc', 'description', 'how_to_use', 'ingredients_raw', 'attributes', 'skin_types', 'origin_country', 'cosmetic_reg_no', 'is_active', 'is_featured'];
    protected function casts(): array
    {
        return ['attributes' => \App\Casts\JsonObject::class, 'skin_types' => \App\Casts\PostgresTextArray::class, 'is_active' => 'boolean', 'is_featured' => 'boolean'];
    }
    public function brand(): BelongsTo { return $this->belongsTo(Brand::class); }
    public function category(): BelongsTo { return $this->belongsTo(Category::class); }
    public function variants(): HasMany { return $this->hasMany(ProductVariant::class)->orderBy('sku'); }
    public function images(): HasMany { return $this->hasMany(ProductImage::class)->orderBy('sort_order')->orderBy('id'); }
    public function contactMessages(): HasMany { return $this->hasMany(ContactMessage::class); }
    public function orderItems(): HasMany { return $this->hasMany(OrderItem::class); }
    public function reviews(): HasMany { return $this->hasMany(Review::class); }
    public function reviewStats(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(ProductReviewStat::class, 'product_id'); }
    public function wishlistUsers(): \Illuminate\Database\Eloquent\Relations\BelongsToMany {
        return $this->belongsToMany(User::class, 'wishlists')->using(Wishlist::class)->withPivot('created_at');
    }
}

