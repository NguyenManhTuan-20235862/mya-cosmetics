<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends Model
{
    use \App\Models\Concerns\StoreOwnedModel;
    public function storeWebContentFields(): array { return ['slug', 'description', 'logo_path']; }
    protected $fillable = ['name', 'slug', 'logo_path', 'country', 'description', 'is_active'];
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
    public function products(): HasMany { return $this->hasMany(Product::class); }
}

