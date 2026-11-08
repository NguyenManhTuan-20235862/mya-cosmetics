<?php
require __DIR__ . '/../vendor/autoload.php';
$app = require __DIR__ . '/../bootstrap/app.php'; $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('local')) { throw new RuntimeException('Local only.'); }
use App\Models as M;
use App\Services\{CatalogService, ProductCsvService, SettingsService, InventoryAlerts, InventoryService};
use App\Filament\Pages\{ShopSettings, StockAlerts, ExpiryAlerts, ImportProducts};
use Illuminate\Support\Facades\{DB, Cache, Auth};
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
function catalogCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function catalogDeny(callable $op, int $code = 403): void {
    try { $op(); } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { catalogCheck($e->getStatusCode() === $code, 'Wrong denial status.'); return; }
    throw new RuntimeException('Forbidden catalog access accepted.');
}
$panel = \Filament\Facades\Filament::getPanel('admin'); \Filament\Facades\Filament::setCurrentPanel($panel); \Filament\Facades\Filament::bootCurrentPanel();
$suffix = bin2hex(random_bytes(5)); $tokens = []; $paths = []; Cache::forget('shop:inventory-settings:v1'); DB::beginTransaction();
try {
    $admin = M\User::where('role', 'admin')->where('is_active', true)->firstOrFail();
    $staff = (new M\User())->forceFill(['name' => 'Catalog staff', 'email' => "catalog-$suffix@example.test", 'password' => bin2hex(random_bytes(16)), 'role' => 'staff', 'is_active' => true]); $staff->save();
    Livewire::actingAs($admin);
    $settings = Livewire::test(ShopSettings::class)->set('data.low_stock_threshold', 2)->set('data.expiry_warning_days', 10)->call('save');
    catalogCheck($settings->instance()->getErrorBag()->isEmpty() && M\ShopSetting::findOrFail('low_stock_threshold')->value === 2, 'Settings form failure.');
    Cache::forget('shop:inventory-settings:v1');
    catalogCheck(app(SettingsService::class)->read()['low_stock_threshold'] === 2, 'Settings read failure.');
    try { app(SettingsService::class)->save($admin, ['low_stock_threshold' => 2, 'expiry_warning_days' => 10, 'coupons_enabled' => true]); throw new RuntimeException('Unknown setting accepted.'); } catch (ValidationException) {}
    $catalog = app(CatalogService::class);
    $product = $catalog->create($admin, ['name' => 'Catalog test', 'slug' => "catalog-$suffix", 'is_active' => true], [['sku' => "CS-$suffix", 'name' => 'Default', 'price' => 100000, 'cost_price' => 37111]]);
    $sku = $product->variants()->first();
    app(InventoryService::class)->receive(['variant_id' => $sku->id, 'batch_code' => "GOOD-$suffix", 'expiry_date' => now()->addDays(5)->toDateString()], 2, $admin->id);
    app(InventoryService::class)->receive(['variant_id' => $sku->id, 'batch_code' => "OLD-$suffix", 'expiry_date' => '2020-01-01'], 100, $admin->id);
    $available = InventoryAlerts::variants()->whereKey($sku->id)->firstOrFail();
    catalogCheck((int) $available->sellable_stock === 2 && InventoryAlerts::batches()->where('variant_id', $sku->id)->count() === 2, 'Expired stock counted as sellable or alerts missing.');
    Livewire::actingAs($staff);
    catalogCheck(StockAlerts::canAccess() && !ShopSettings::canAccess() && !ImportProducts::canAccess(), 'Page staff permissions.');
    $alerts = Livewire::test(ExpiryAlerts::class);
    catalogCheck(str_contains($alerts->html(), "OLD-$suffix") && !str_contains($alerts->html(), '37111'), 'Stock alerts leak cost or omit expiry.');
    catalogCheck(!str_contains(Livewire::test(StockAlerts::class)->html(), '37111'), 'Stock overview leaks cost.');
    $view = Livewire::test(\App\Filament\Resources\ProductResource\Pages\ViewProduct::class, ['record' => $product->id]);
    catalogCheck(!str_contains($view->html(), '37111'), 'Product view leaks cost.');
    $manager = Livewire::test(\App\Filament\Resources\ProductResource\RelationManagers\VariantsRelationManager::class,
        ['ownerRecord' => $product, 'pageClass' => \App\Filament\Resources\ProductResource\Pages\ViewProduct::class]);
    $manager->call('mountAction', 'edit', [], ['table' => true, 'recordKey' => $sku->id]);
    catalogCheck(empty($manager->instance()->mountedActions), 'Staff mounted SKU edit.');
    catalogDeny(fn () => app(SettingsService::class)->save($staff, SettingsService::DEFAULTS));
    catalogDeny(fn () => $catalog->saveVariant($staff, $product, ['sku' => 'x', 'name' => 'x', 'price' => 1]));
    Livewire::actingAs($admin);
    try { $catalog->saveVariant($admin, $product, ['sku' => 'CHANGED', 'name' => 'Default', 'price' => 100000], $sku); throw new RuntimeException('Historical SKU renamed.'); } catch (ValidationException) {}
    $catalog->saveVariant($admin, $product, ['sku' => $sku->sku, 'name' => 'Default', 'price' => 100000, 'is_active' => false], $sku);
    catalogCheck(!$product->refresh()->is_active, 'Last active SKU did not disable product.');
    echo "PASS: settings UI/whitelist, staff read-only product/SKU, stock/expiry alerts and catalog invariants\n";

    $header = implode(',', ProductCsvService::HEADERS) . "\n";
    $text = $header . "csv-$suffix,CSV product,,,CSV1-$suffix,30ml,120000,,,,\n" .
        "csv-$suffix,CSV product,,,CSV2-$suffix,50ml,180000,,,,\n" .
        "bad-$suffix,Bad product,unknown-brand,,BAD-$suffix,Default,100000,,,,\n";
    $page = Livewire::test(ImportProducts::class)->set('csv', \Illuminate\Http\UploadedFile::fake()->createWithContent('catalog.csv', $text))->call('preview');
    catalogCheck($page->instance()->getErrorBag()->isEmpty(), 'CSV upload/preview errors: ' . json_encode($page->instance()->getErrorBag()->toArray()));
    $token = $page->instance()->draftToken; $tokens[] = $token;
    catalogCheck(!M\Product::where('slug', "csv-$suffix")->exists(), 'Preview wrote catalog.');
    $page->call('confirm');
    $created = M\Product::where('slug', "csv-$suffix")->firstOrFail();
    catalogCheck($created->variants()->count() === 2 && !M\Product::where('slug', "bad-$suffix")->exists(), 'CSV groups not atomic.');
    $page->call('confirm'); catalogCheck($created->variants()->count() === 2, 'CSV retry duplicated SKU.');
    $csv = app(ProductCsvService::class);
    catalogCheck(str_contains($csv->errorsCsv($admin, $token), 'unknown') || str_contains($csv->errorsCsv($admin, $token), 'brand'), 'Errors CSV missing errors.');
    catalogDeny(fn () => $csv->draft($staff, $token));
    $other = (new M\User())->forceFill(['name' => 'Other admin', 'email' => "catalog-other-$suffix@example.test",
        'password' => bin2hex(random_bytes(16)), 'role' => 'admin', 'is_active' => true]); $other->save();
    catalogDeny(fn () => $csv->draft($other, $token), 404);
    $path = tempnam(sys_get_temp_dir(), 'csv-check-'); $paths[] = $path;
    file_put_contents($path, $header . "race-$suffix,Race product,,,RACE-$suffix,Default,1,,,,\n");
    $raceToken = $csv->preview($admin, $path); $tokens[] = $raceToken;
    $catalog->create($admin, ['name' => 'Existing race', 'slug' => "race-$suffix"], [['sku' => "EXIST-$suffix", 'name' => 'Default', 'price' => 2]]);
    $csv->confirm($admin, $raceToken);
    catalogCheck($csv->summary($admin, $raceToken)[0]['status'] === 'error' && !M\ProductVariant::where('sku', "RACE-$suffix")->exists(), 'Preview race overwrote or partly inserted.');
    file_put_contents($path, $header . "=unsafe,Unsafe,,,A-$suffix,Default,1,,,,\n");
    $formulaToken = $csv->preview($admin, $path); $tokens[] = $formulaToken;
    catalogCheck(str_contains($csv->errorsCsv($admin, $formulaToken), "'=unsafe"), 'CSV formula injection not neutralized.');
    echo "PASS: real CSV upload/preview/confirm, multiple SKUs, partial group errors, retry, race revalidation, private errors and formula safety\n";
} catch (Throwable $error) { $failure = $error; fwrite(STDERR, get_class($error) . ': ' . $error->getMessage() . "\n" . $error->getTraceAsString() . "\n"); }
finally {
    DB::rollBack(); Auth::forgetGuards(); Cache::forget('shop:inventory-settings:v1');
    foreach ($tokens as $token) { Cache::forget('catalog:csv:' . $token); }
    foreach ($paths as $path) { if (is_file($path)) { unlink($path); } }
}
if (isset($failure)) { exit(1); } echo "PASS: catalog/settings fixtures rolled back and preview cache cleaned\n";
