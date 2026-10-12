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
            if ($post->author_id && (!$post->exists || $post->isDirty('author_id')) &&
                !User::whereKey($post->author_id)->whereIn('role', ['admin', 'staff'])->where('is_active', true)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['author_id' => 'Tác giả mới phải là admin/staff đang hoạt động.']);
            }
            if ($post->is_published) { $post->published_at ??= now(); }
        });
    }
}

