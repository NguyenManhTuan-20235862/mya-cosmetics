<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Banner extends Model
{
    protected $fillable = ['title', 'image_path', 'link_url', 'position', 'sort_order', 'starts_at', 'ends_at', 'is_active'];
    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean'];
    }
    
}

