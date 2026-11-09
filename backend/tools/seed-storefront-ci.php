<?php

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
    $product = Product::create(['name' => 'Sản phẩm kiểm thử CI', 'slug' => 'ci-e2e-product', 'is_active' => true]);
    $variant = $product->variants()->create(['name' => 'Mặc định', 'sku' => 'CI-E2E-01', 'price' => 100000, 'is_active' => true]);
    app(InventoryService::class)->receive([
        'variant_id' => $variant->id, 'batch_code' => 'CI-E2E-01',
        'expiry_date' => now('Asia/Ho_Chi_Minh')->addYear()->toDateString(),
    ], 10, $admin->id);
});
