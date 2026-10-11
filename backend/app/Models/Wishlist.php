<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Composite key belongs to a pivot, not a standalone incrementing model.
class Wishlist extends Pivot
{
    protected $table = 'wishlists';
    public $incrementing = false;
    public $timestamps = false;
    protected $fillable = ['user_id','product_id'];
    public function getUpdatedAtColumn() { return null; }
    protected function casts(): array { return ['created_at' => 'datetime']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
}

