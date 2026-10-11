<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Post extends Model
{
    use HasUuids;
    protected $fillable = ['title', 'slug', 'excerpt', 'content', 'thumbnail_path', 'author_id', 'is_published', 'published_at'];
    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'published_at' => 'datetime'];
    }
    public function author(): BelongsTo { return $this->belongsTo(User::class, 'author_id'); }
    protected static function booted(): void
    {
        static::saving(function (self $post) {
            if ($post->is_published) { $post->published_at ??= now(); }
        });
    }
}

