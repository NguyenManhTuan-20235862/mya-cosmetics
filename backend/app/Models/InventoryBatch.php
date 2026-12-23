<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class InventoryBatch extends Model
{
    use \App\Models\Concerns\StoreOwnedModel;
    use HasUuids;
    use \App\Models\Concerns\HidesCostAttributes;
    protected $fillable = ['variant_id', 'batch_code', 'mfg_date', 'expiry_date', 'import_price', 'received_at'];
    protected function casts(): array
    {
        return ['quantity' => 'integer', 'mfg_date' => 'date', 'expiry_date' => 'date', 'import_price' => 'decimal:0', 'received_at' => 'datetime'];
    }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
    public function movements(): HasMany { return $this->hasMany(InventoryMovement::class, 'batch_id'); }
}

