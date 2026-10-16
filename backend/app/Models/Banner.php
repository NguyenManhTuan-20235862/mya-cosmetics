<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;

class Banner extends Model
{
    public const POSITIONS = ['home_hero' => 'Trang chủ', 'products' => 'Tất cả sản phẩm', 'category' => 'Một danh mục cụ thể'];
    protected $attributes = ['position'=>'home_hero', 'is_active'=>true];
    protected $fillable = ['title', 'image_path', 'mobile_image_path', 'image_alt', 'link_url', 'position', 'category_id', 'sort_order', 'is_active'];
    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }
    public function category(): BelongsTo { return $this->belongsTo(Category::class); }

    public static function validLink(?string $link): bool
    {
        if (blank($link)) return true;
        if (preg_match('/[\s\\\\\x00-\x1f\x7f]/u', $link)) return false;
        if (str_starts_with($link, '/')) return !str_starts_with($link, '//');
        $parts = parse_url($link);
        return $parts !== false && in_array(strtolower($parts['scheme'] ?? ''), ['http','https'], true)
            && !isset($parts['user']) && !isset($parts['pass']) && filter_var($link, FILTER_VALIDATE_URL) !== false;
    }

    public function save(array $options = [])
    {
        // Banner writes are infrequent. Serialize them so switching the active
        // image, its audit records and cache invalidation commit together.
        return DB::transaction(function() use($options) {
            DB::statement('LOCK TABLE banners IN SHARE ROW EXCLUSIVE MODE');
            if ($this->exists) {
                $stored = DB::table($this->getTable())->where('id',$this->getKey())->first(['position','category_id','is_active']);
                if (!$stored) throw (new \Illuminate\Database\Eloquent\ModelNotFoundException)->setModel(self::class,[$this->getKey()]);
                // Another save may have automatically disabled this instance.
                // Compare the requested target/state to the actual stored state.
                foreach (['position','category_id','is_active'] as $field) $this->original[$field]=$stored->$field;
            }
            return parent::save($options);
        });
    }

    protected static function booted(): void
    {
        static::saving(function (self $banner) {
            if ((!$banner->exists || $banner->isDirty('link_url')) && !self::validLink($banner->link_url)) throw ValidationException::withMessages(['link_url'=>'Nhập đường dẫn nội bộ bắt đầu bằng / hoặc URL http/https hợp lệ.']);
            if ($banner->position !== 'category') {
                $banner->category_id = null;
            } else {
                $category = Category::find($banner->category_id);
                if (!$category) throw ValidationException::withMessages(['category_id'=>'Vui lòng chọn danh mục áp dụng.']);
            }
            if ($banner->is_active) {
                self::where('position',$banner->position)->where('category_id',$banner->category_id)
                    ->where('is_active',true)->when($banner->exists,fn($q)=>$q->whereKeyNot($banner->id))
                    ->get()->each(fn(self $other)=>$other->update(['is_active'=>false]));
            }
        });
    }
}

