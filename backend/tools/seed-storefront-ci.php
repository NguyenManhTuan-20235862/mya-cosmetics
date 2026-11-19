<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (getenv('MYA_E2E_ISOLATED') !== '1' || !$app->environment('local')
    || DB::connection()->getDatabaseName() !== 'mya_ci') {
    fwrite(STDERR, "Storefront fixtures require the disposable CI database.\n");
    exit(1);
}

$password = (string) getenv('MYA_E2E_PASSWORD');
if (strlen($password) < 12) {
    fwrite(STDERR, "Missing generated test password.\n");
    exit(1);
}

DB::transaction(function () use ($password): void {
    $admin = User::where('role', 'admin')->where('is_active', true)->firstOrFail();
    User::create(['name' => 'Khách kiểm thử CI', 'email' => 'storefront-ci@example.test', 'password' => $password]);
    // db:seed already creates the category tree; reuse those rows instead of colliding on the slug.
    $parent = Category::firstOrCreate(['slug' => 'demo-son-moi'], ['name' => 'Son môi', 'is_active' => true]);
    $category = Category::firstOrCreate(['slug' => 'demo-son-li'], [
        'name' => 'Son lì', 'parent_id' => $parent->id, 'is_active' => true,
    ]);
    $product = Product::create([
        'name' => 'Sản phẩm kiểm thử CI', 'slug' => 'ci-e2e-product', 'category_id' => $category->id, 'is_active' => true,
    ]);
    $variant = $product->variants()->create(['name' => 'Mặc định', 'sku' => 'CI-E2E-01', 'price' => 100000, 'is_active' => true]);
    app(InventoryService::class)->receive([
        'variant_id' => $variant->id, 'batch_code' => 'CI-E2E-01',
        'expiry_date' => now('Asia/Ho_Chi_Minh')->addYear()->toDateString(),
    ], 10, $admin->id);
    $red = $product->variants()->create(['name' => 'Đỏ gạch', 'sku' => 'CI-E2E-RED', 'price' => 119000, 'is_active' => true]);
    app(InventoryService::class)->receive([
        'variant_id' => $red->id, 'batch_code' => 'CI-E2E-RED',
        'expiry_date' => now('Asia/Ho_Chi_Minh')->addYear()->toDateString(),
    ], 2, $admin->id);
    $product->variants()->create(['name' => 'Cam đào', 'sku' => 'CI-E2E-OUT', 'price' => 129000, 'is_active' => true]);

    // The catalog browser tests need a second page and distinct prices in both listings.
    for ($index = 1; $index <= 12; $index++) {
        $item = Product::create([
            'name' => 'Sản phẩm phân trang CI '.$index,
            'slug' => 'ci-catalog-'.$index,
            'category_id' => $category->id,
            'is_active' => true,
        ]);
        $item->variants()->create([
            'name' => 'Mặc định',
            'sku' => 'CI-CATALOG-'.$index,
            'price' => 100000 + $index * 10000,
            'is_active' => true,
        ]);
    }
});
