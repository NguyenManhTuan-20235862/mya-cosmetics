<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ProductReviewStat extends Model
{
    protected $fillable = [];
    protected function casts(): array
    {
        return ['rating_avg' => 'decimal:2', 'rating_count' => 'integer'];
    }
    protected $table = 'product_review_stats';
    protected $primaryKey = 'product_id';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    protected static function booted(): void
    {
        static::saving(fn () => throw new \LogicException('Thống kê đánh giá chỉ đọc.'));
        static::deleting(fn () => throw new \LogicException('Thống kê đánh giá chỉ đọc.'));
    }
}

