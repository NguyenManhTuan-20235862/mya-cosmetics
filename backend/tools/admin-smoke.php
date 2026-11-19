<?php

// Uses the Livewire test harness already included with Filament; no extra package.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\User;
use App\Services\InventoryService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function check(bool $result, string $label): void {
    if (!$result) { throw new RuntimeException($label); }
}
function valid($component, string $label): void {
    check($component->instance()->getErrorBag()->isEmpty(), $label . ': ' . json_encode($component->instance()->getErrorBag()->toArray()));
}

$panel = Filament::getPanel('admin');
Filament::setCurrentPanel($panel);
Filament::bootCurrentPanel();
$admin = User::where('role', 'admin')->where('is_active', true)->firstOrFail();
Livewire::actingAs($admin);
$suffix = bin2hex(random_bytes(6));
$localStorageRoot = null;
if (app()->environment('local') && getenv('MYA_PRODUCT_CREATION_TEST') === '1') {
    $localStorageRoot = storage_path('framework/testing/admin-create-'.$suffix);
    config(['filesystems.disks.s3' => ['driver' => 'local', 'root' => $localStorageRoot, 'throw' => true]]);
    Storage::forgetDisk('s3');
}
$imagePaths = [];
\App\Models\ProductImage::creating(function ($image) use (&$imagePaths) { $imagePaths[] = $image->storage_path; });
\App\Models\Banner::creating(function ($banner) use (&$imagePaths) { $imagePaths[] = $banner->image_path; });
DB::beginTransaction();
try {
    foreach ($panel->getResources() as $resource) {
        check($resource::canViewAny(), "$resource admin access");
        check(!$resource::canDeleteAny(), "$resource bulk deletion");
        $page = $resource::getPages()['index']->getPage();
        $component = Livewire::test($page);
        check(str_contains($component->html(), 'wire:snapshot'), "$resource render");
    }
    echo "PASS: all resource lists render for admin\n";

    $brands = Livewire::test(\App\Filament\Resources\BrandResource\Pages\ManageBrand::class);
    $brands->call('mountAction', 'create')->set('mountedActions.0.data', [
        'name' => "Test $suffix", 'slug' => "test-$suffix", 'country' => 'VN', 'description' => 'Test', 'is_active' => true,
    ])->call('callMountedAction');
    valid($brands, 'brand create');
    $brand = Brand::where('slug', "test-$suffix")->firstOrFail();

    $create = Livewire::test(\App\Filament\Resources\ProductResource\Pages\CreateProduct::class);
    $data = ['name' => 'Test product', 'slug' => "product-$suffix", 'brand_id' => $brand->id,
        'attributes' => [], 'skin_types' => ['Da dầu', 'comma,quote"slash\\', 'NULL'],
        'is_active' => 0, 'is_featured' => false,
        'variants' => [['sku' => "SKU-$suffix", 'name' => '100ml', 'price' => 100000, 'compare_price' => 150000,
            'details' => ['option_values' => [], 'receive_stock' => false], 'is_active' => true]]];
    $create->set('data', $data)->call('create', false);
    valid($create, 'product create');
    $product = Product::where('slug', "product-$suffix")->firstOrFail();
    check($product->variants()->count() === 1, 'First SKU was not created');
    check($product->skin_types === $data['skin_types'], 'TEXT[] round trip failed');
    check($product->attributes === [], 'Empty object round trip failed');
    $variant = $product->variants()->firstOrFail();
    check($variant->option_values === [], 'Empty variant object round trip failed');

    $edit = Livewire::test(\App\Filament\Resources\ProductResource\Pages\EditProduct::class, ['record' => $product->id]);
    $edit->set('data.name', 'Updated product')->call('save');
    valid($edit, 'product edit');
    check($product->refresh()->name === 'Updated product', 'Product edit not saved');

    $variants = Livewire::test(\App\Filament\Resources\ProductResource\RelationManagers\VariantsRelationManager::class, [
        'ownerRecord' => $product, 'pageClass' => \App\Filament\Resources\ProductResource\Pages\EditProduct::class,
    ]);
    $variants->call('mountAction', 'edit', [], ['table' => true, 'recordKey' => $variant->id])->set('mountedActions.0.data.price', -1)->call('callMountedAction');
    check(!$variants->instance()->getErrorBag()->isEmpty(), 'Negative price was accepted by form');
    check((int) $variant->refresh()->price === 100000, 'Invalid price was saved');
    echo "PASS: brand CRUD, product + initial SKU, product edit, price validation, JSON objects and TEXT[]\n";

    $images = Livewire::test(\App\Filament\Resources\ProductResource\RelationManagers\ImagesRelationManager::class, [
        'ownerRecord' => $product, 'pageClass' => \App\Filament\Resources\ProductResource\Pages\EditProduct::class,
    ]);
    $images->call('mountAction', 'create', [], ['table' => true])->set('mountedActions.0.data.variant_id', $variant->id)
        ->set('mountedActions.0.data.alt_text', 'Test image')->set('mountedActions.0.data.sort_order', 0)
        ->set('mountedActions.0.data.storage_path', [\Illuminate\Http\UploadedFile::fake()->image("test-$suffix.png", 8, 8)])
        ->call('callMountedAction');
    valid($images, 'image upload');
    $image = $product->images()->firstOrFail();
    check(Storage::disk('s3')->exists($image->storage_path), 'Uploaded object missing');
    $controller = new \App\Http\Controllers\AdminMediaController();
    $mediaRequest = \Illuminate\Http\Request::create('/admin/media', 'GET', ['path' => $image->storage_path]);
    $mediaRequest->setUserResolver(fn () => $admin);
    $response = $controller($mediaRequest);
    check($response->getStatusCode() === 200 && $response->headers->get('Content-Type') === 'image/png', 'Media response failed');
    ob_start(); $response->sendContent(); $bytes = ob_get_clean();
    check($bytes === Storage::disk('s3')->get($image->storage_path), 'Media stream mismatch');
    $mediaStaff = clone $admin; $mediaStaff->role = 'staff';
    $mediaRequest->setUserResolver(fn () => $mediaStaff);
    $staffResponse = $controller($mediaRequest);
    check($staffResponse->getStatusCode() === 200, 'Staff catalog image access denied');
    ob_start(); $staffResponse->sendContent(); ob_end_clean();
    $privateMedia = \Illuminate\Http\Request::create('/admin/media', 'GET', ['path' => 'posts/private.png']);
    $privateMedia->setUserResolver(fn () => $mediaStaff);
    try { $controller($privateMedia); throw new RuntimeException('Staff opened private content media'); }
    catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { check($e->getStatusCode() === 403, 'Private media status'); }
    $mediaRequest->setUserResolver(fn () => null);
    try { $controller($mediaRequest); throw new RuntimeException('Guest media access'); }
    catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { check($e->getStatusCode() === 403, 'Guest media status'); }

    $other = Product::create(['name' => 'Other', 'slug' => "other-$suffix"]);
    $otherVariant = $other->variants()->create(['sku' => "OTHER-$suffix", 'name' => 'Other', 'price' => 1]);
    $images->call('mountAction', 'edit', [], ['table' => true, 'recordKey' => $image->id])->set('mountedActions.0.data.variant_id', $otherVariant->id)
        ->call('callMountedAction');
    check(!$images->instance()->getErrorBag()->isEmpty() && $image->refresh()->variant_id === $variant->id, 'Wrong product image SKU accepted');

    $posts = Livewire::test(\App\Filament\Resources\PostResource\Pages\ManagePost::class);
    $posts->call('mountAction', 'create')->set('mountedActions.0.data', [
        'title' => 'Test post', 'slug' => "post-$suffix", 'content' => 'Plain text content',
        'author_id' => $admin->id, 'is_published' => true,
    ])->call('callMountedAction');
    valid($posts, 'post create');
    check(\App\Models\Post::where('slug', "post-$suffix")->firstOrFail()->published_at !== null, 'Post publish date missing');

    $banners = Livewire::test(\App\Filament\Resources\BannerResource\Pages\ManageBanner::class);
    $banners->call('mountAction', 'create')->set('mountedActions.0.data.title', 'Test banner')
        ->set('mountedActions.0.data.image_path', [\Illuminate\Http\UploadedFile::fake()->image("banner-$suffix.png", 8, 8)])
        ->call('callMountedAction');
    valid($banners, 'banner create');
    check(\App\Models\Banner::where('title', 'Test banner')->exists(), 'Banner missing');
    echo "PASS: real image upload to private S3, authenticated media stream, cross-product SKU validation, post and banner forms\n";

    $batches = Livewire::test(\App\Filament\Resources\InventoryBatchResource\Pages\ManageInventoryBatch::class);
    $batches->call('mountAction', 'create')->set('mountedActions.0.data', [
        'variant_id' => $variant->id, 'batch_code' => $suffix, 'initial_quantity' => 10,
        'operation_key' => 'smoke:' . \Illuminate\Support\Str::uuid(),
        'mfg_date' => '2026-01-01', 'expiry_date' => '2028-01-01', 'received_at' => '2026-10-11 10:00:00',
    ])->call('callMountedAction');
    valid($batches, 'batch create');
    $batch = InventoryBatch::where('batch_code', $suffix)->firstOrFail();
    check($batch->quantity === 10 && $batch->movements()->sum('change_qty') === 10, 'Initial receipt ledger mismatch');
    $batches->call('mountAction', 'move', [], ['table' => true, 'recordKey' => $batch->id])->set('mountedActions.0.data', [
        'reason' => 'export', 'quantity' => 3, 'note' => 'Smoke export',
        'operation_key' => 'smoke:' . \Illuminate\Support\Str::uuid(),
    ])->call('callMountedAction');
    valid($batches, 'stock move');
    check($batch->refresh()->quantity === 7 && $batch->movements()->sum('change_qty') === 7, 'Stock ledger mismatch');
    $batches->call('mountAction', 'edit', [], ['table' => true, 'recordKey' => $batch->id])
        ->set('mountedActions.0.data.import_price', 30000)->call('callMountedAction');
    valid($batches, 'recorded batch price edit');
    check((int) $batch->refresh()->import_price === 30000 && $batch->quantity === 7, 'Metadata edit changed stock.');
    try {
        app(InventoryService::class)->updateMetadata($batch, ['expiry_date' => '2030-01-01'], $admin->id);
        throw new RuntimeException('Recorded expiry altered without reconciliation.');
    } catch (ValidationException) {}
    $batches->call('mountAction', 'move', [], ['table' => true, 'recordKey' => $batch->id])->set('mountedActions.0.data', [
        'reason' => 'export', 'quantity' => 8, 'note' => 'Invalid export',
        'operation_key' => 'smoke:' . \Illuminate\Support\Str::uuid(),
    ])->call('callMountedAction');
    check($batches->instance()->getErrorBag()->has('mountedActions.0.data.quantity'), 'Stock error not visible on form');
    $count = $batch->movements()->count();
    try {
        app(InventoryService::class)->move($batch, -8, 'export', 'Invalid', $admin->id);
        throw new RuntimeException('Insufficient stock accepted');
    } catch (ValidationException) {}
    check($batch->refresh()->quantity === 7 && $batch->movements()->count() === $count, 'Failed stock move was not atomic');
    try {
        app(InventoryService::class)->move($batch, 1, 'damaged', 'Invalid', $admin->id);
        throw new RuntimeException('Wrong movement direction accepted');
    } catch (ValidationException) {}
    try { $batch->movements()->first()->forceFill(['note' => 'Changed'])->save(); throw new RuntimeException('Ledger changed'); }
    catch (LogicException) {}
    echo "PASS: receipt and export via Filament, stock and ledger stay consistent, invalid moves roll back\n";

    $message = ContactMessage::create(['name' => 'Customer', 'email' => 'customer@example.test', 'message' => 'Please advise',
        'product_id' => $product->id, 'variant_id' => $variant->id, 'status' => 'new']);
    $contacts = Livewire::test(\App\Filament\Resources\ContactMessageResource\Pages\ManageContactMessage::class);
    $contacts->call('mountAction', 'edit', [], ['table' => true, 'recordKey' => $message->id])->set('mountedActions.0.data.status', 'resolved')
        ->set('mountedActions.0.data.assigned_to', $admin->id)->set('mountedActions.0.data.name', 'Tampered')
        ->call('callMountedAction');
    valid($contacts, 'consultation edit');
    check($message->refresh()->name === 'Customer' && $message->status === 'resolved' && $message->handled_at !== null, 'Consultation processing failed');
    check(AuditLog::where('entity_id', $product->id)->where('action', 'updated')->exists(), 'Missing admin audit');
    $log = AuditLog::where('entity', 'contact_messages')->where('entity_id', (string) $message->id)->firstOrFail();
    check(!array_key_exists('name', $log->changes) && !array_key_exists('email', $log->changes) && !array_key_exists('message', $log->changes), 'Audit leaked contact data');

    $a = Category::create(['name' => 'A', 'slug' => "a-$suffix", 'sort_order' => 0, 'is_active' => true]);
    $b = Category::create(['name' => 'B', 'slug' => "b-$suffix", 'parent_id' => $a->id, 'sort_order' => 0, 'is_active' => true]);
    $categories = Livewire::test(\App\Filament\Resources\CategoryResource\Pages\ManageCategory::class);
    $categories->call('mountAction', 'edit', [], ['table' => true, 'recordKey' => $a->id])->set('mountedActions.0.data.parent_id', $b->id)->call('callMountedAction');
    check($a->fresh()->parent_id === null && $b->fresh()->parent_id === $a->id, 'Hidden parent field changed protected category tree');
    try { $a->update(['parent_id' => $b->id]); throw new RuntimeException('Category cycle accepted'); }
    catch (ValidationException) {}
    foreach (['staff', 'customer'] as $role) {
        $ordinary = clone $admin; $ordinary->role = $role;
        Livewire::actingAs($ordinary);
        foreach ($panel->getResources() as $resource) {
            $readable = $role === 'staff' && in_array($resource, [
                \App\Filament\Resources\BrandResource::class, \App\Filament\Resources\CategoryResource::class,
                \App\Filament\Resources\ProductResource::class, \App\Filament\Resources\InventoryBatchResource::class,
                \App\Filament\Resources\InventoryMovementResource::class,
                \App\Filament\Resources\OrderResource::class,
                \App\Filament\Resources\ReviewResource::class, \App\Filament\Resources\ContactMessageResource::class,
            ], true);
            $creatable = $role === 'staff' && in_array($resource, [\App\Filament\Resources\OrderResource::class, \App\Filament\Resources\InventoryBatchResource::class], true);
            check($resource::canViewAny() === $readable && $resource::canCreate() === $creatable, "$role resource access");
        }
    }
    $inactive = clone $admin; $inactive->is_active = false;
    Livewire::actingAs($inactive);
    check(!\App\Filament\Resources\ProductResource::canViewAny(), 'Inactive admin access');
    echo "PASS: consultation processing, immutable customer details, audit redaction, category cycles, selective staff read access\n";
} catch (Throwable $exception) {
    $failure = $exception;
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n" . $exception->getTraceAsString() . "\n");
} finally {
    DB::rollBack();
    if ($imagePaths !== []) { Storage::disk('s3')->delete($imagePaths); }
    if ($localStorageRoot !== null) { \Illuminate\Support\Facades\File::deleteDirectory($localStorageRoot); }
    auth()->forgetGuards();
}
if (isset($failure)) { exit(1); }
