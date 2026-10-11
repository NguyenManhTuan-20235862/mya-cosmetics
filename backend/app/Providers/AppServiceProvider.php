<?php
namespace App\Providers;
use Illuminate\Support\ServiceProvider;
class AppServiceProvider extends ServiceProvider {
    public function register(): void {}
    public function boot(): void {
        foreach ([\App\Models\Brand::class, \App\Models\Category::class, \App\Models\Product::class,
            \App\Models\ProductVariant::class, \App\Models\ProductImage::class, \App\Models\InventoryBatch::class,
            \App\Models\InventoryMovement::class, \App\Models\ContactMessage::class, \App\Models\Banner::class, \App\Models\Post::class] as $model) {
            $model::observe(\App\Observers\AdminAuditObserver::class);
        }
    }
}
