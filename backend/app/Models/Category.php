<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $fillable = ['parent_id', 'name', 'slug', 'sort_order', 'is_active'];
    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }
    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_id'); }
    public function children(): HasMany { return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order'); }
    public function products(): HasMany { return $this->hasMany(Product::class); }
    public function pathLabel(): string {
        $names = []; $seen = []; $node = $this;
        while ($node && !isset($seen[$node->id])) {
            $seen[$node->id] = true; array_unshift($names, $node->name); $node = $node->parent;
        }
        return implode(' › ', $names);
    }

    protected static function booted(): void
    {
        static::saving(function (self $category) {
            $seen = $category->exists ? [(string) $category->id] : [];
            $id = $category->parent_id;
            while ($id !== null) {
                if (in_array((string) $id, $seen, true)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['parent_id' => 'Danh mục cha tạo thành vòng lặp.']);
                }
                $seen[] = (string) $id;
                $id = self::query()->whereKey($id)->value('parent_id');
            }
        });
    }
}

