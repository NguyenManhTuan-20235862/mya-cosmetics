<?php
namespace App\Services;

use App\Models\{Banner, Category};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

class PublicBanner
{
    private function eligible(): Builder
    {
        return Banner::where('is_active', true);
    }

    public function forPlacement(string $position, ?Category $category = null): ?array
    {
        if (!isset(Banner::POSITIONS[$position])) return null;
        $query = $this->eligible()->where('position', $position);
        if ($position === 'category') {
            if (!$category || !Category::visibleOnStorefront()->whereKey($category->id)->exists()) return null;
            $banner = $query->where('category_id', $category->id)->first();
        } else {
            $banner = $query->whereNull('category_id')->first();
        }
        if (!$banner) return null;
        return [
            'id' => (string)$banner->id,
            'image' => Storage::disk('s3')->url($banner->image_path),
            'mobile_image' => $banner->mobile_image_path ? Storage::disk('s3')->url($banner->mobile_image_path) : null,
            'alt' => $banner->image_alt ?: ($banner->title ?: 'Mya Cosmetics'),
            // Legacy/seeded values also pass through the same safety check.
            'link_url' => filled($banner->link_url) && Banner::validLink($banner->link_url) ? $banner->link_url : null,
        ];
    }
}
