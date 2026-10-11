<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Address extends Model
{
    use HasUuids;
    protected $fillable = ['user_id', 'label', 'receiver_name', 'phone', 'province', 'district', 'ward', 'street', 'is_default'];
    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}

