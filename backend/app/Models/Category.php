<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use \App\Models\Concerns\StoreOwnedModel;
    public function storeWebContentFields(): array { return ['slug', 'sort_order', 'image_path', 'image_alt']; }
    protected $fillable = ['parent_id', 'name', 'slug', 'sort_order', 'is_active', 'image_path', 'image_alt'];
    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }
    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_id'); }
    public function children(): HasMany { return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order'); }
    public function scopeVisibleOnStorefront($query) {
        return $query->where('is_active',true)->where(fn($q)=>$q->whereNull('parent_id')->orWhereHas('parent',fn($p)=>$p->whereNull('parent_id')->where('is_active',true)));
    }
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
            if ($category->parent_id !== null) {
                $parent = self::find($category->parent_id);
                if (!$parent || $parent->parent_id !== null || ($category->exists && $category->children()->exists())) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['parent_id'=>'Chỉ chọn danh mục cha cấp đầu. Danh mục đang có con không thể chuyển thành con.']);
                }
            }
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
        static::deleting(function(self $category){
            if($category->children()->exists())throw \Illuminate\Validation\ValidationException::withMessages(['category'=>'Không thể xóa danh mục cha còn danh mục con.']);
        });
    }
}

