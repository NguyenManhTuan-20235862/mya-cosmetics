<?php

// Run on an isolated local DB. All fixtures roll back; files use a unique local disk.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Filament\Resources\ProductResource\Pages\{CreateProduct, EditProduct};
use App\Models\{Brand, Category, InventoryBatch, InventoryMovement, Product, User};
use App\Services\{InventoryService, ProductCreationService};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Auth, DB, File, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

if (!app()->environment('local') || getenv('MYA_PRODUCT_CREATION_TEST') !== '1') {
    throw new RuntimeException('Use MYA_PRODUCT_CREATION_TEST=1 on an isolated local database.');
}

function creationCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = bin2hex(random_bytes(6));
$root = storage_path('framework/testing/product-create-'.$suffix);
config(['filesystems.disks.s3' => ['driver' => 'local', 'root' => $root, 'throw' => true]]);
Storage::forgetDisk('s3');
$inventory = app(InventoryService::class);
$panel = \Filament\Facades\Filament::getPanel('admin');
\Filament\Facades\Filament::setCurrentPanel($panel);
\Filament\Facades\Filament::bootCurrentPanel();
DB::beginTransaction();
try {
    $admin = (new User())->forceFill(['name' => 'Product creation check', 'email' => "product-admin-$suffix@example.test",
        'password' => Str::random(32), 'role' => 'admin', 'is_active' => true]);
    $admin->save();
    $staff = (new User())->forceFill(['name' => 'Product staff check', 'email' => "product-staff-$suffix@example.test",
        'password' => Str::random(32), 'role' => 'staff', 'is_active' => true]);
    $staff->save();
    $brand = Brand::create(['name' => 'Creation '.$suffix, 'slug' => 'creation-'.$suffix]);
    $category = Category::create(['name' => 'Creation '.$suffix, 'slug' => 'creation-'.$suffix]);
    Livewire::actingAs($admin);
    $service = app(ProductCreationService::class);
    $draft = $service->create($admin, (string) Str::uuid(), ['name' => 'Bản nháp '.$suffix, 'is_active' => false,
        'variants' => [['name' => 'Mặc định', 'details' => ['receive_stock' => false]]]]);
    creationCheck(!$draft->is_active && $draft->variants()->count() === 0, 'Title-only draft failed.');
    try {
        $service->create($admin, (string) Str::uuid(), ['name' => 'Duplicate draft '.$suffix, 'is_active' => false,
            'variants' => [['name' => 'Mặc định'], ['name' => 'A', 'sku' => 'DRAFT-'.$suffix, 'price' => 1], ['name' => 'B', 'sku' => 'DRAFT-'.$suffix, 'price' => 2]]]);
        throw new RuntimeException('Duplicate draft SKU accepted.');
    } catch (ValidationException $error) {
        creationCheck(isset($error->errors()['variants.1.sku']) && isset($error->errors()['variants.2.sku'])
            && !isset($error->errors()['variants.0.sku']), 'Draft SKU errors point to a skipped row.');
    }

    $image = UploadedFile::fake()->image('cover.png', 80, 80);
    $input = ['name' => 'Complete '.$suffix, 'slug' => 'complete-'.$suffix, 'is_active' => true,
        'brand_id' => $brand->id, 'category_id' => $category->id, 'images' => [$image],
        'usage_image' => [UploadedFile::fake()->image('usage.png', 80, 80)], 'usage_image_alt' => 'Màu đỏ khi sử dụng',
        'description' => 'Nội dung mô tả', 'how_to_use' => 'Cách dùng', 'ingredients_raw' => 'Thành phần',
        'variants' => [
            ['name' => 'Đỏ', 'price' => 120000, 'compare_price' => 150000, 'image_ref' => $image->getFilename(), 'details' => [
                'receive_stock' => true, 'batch_code' => 'BATCH-'.$suffix, 'quantity' => 7,
                'expiry_date' => now()->addYear()->toDateString(), 'mfg_date' => now()->subMonth()->toDateString(), 'import_price' => 50000,
            ]],
            ['name' => 'Hồng', 'price' => 130000, 'details' => ['receive_stock' => false]],
        ],
    ];
    $id = (string) Str::uuid();
    $product = $service->create($admin, $id, $input);
    creationCheck($product->is_active && $product->variants()->count() === 2, 'Product and SKU creation failed.');
    creationCheck($product->images()->count() === 2, 'Shared and variant image associations failed.');
    creationCheck($product->usageImages()->count() === 1, 'Usage image was not separated from gallery.');
    $public = app(\App\Services\PublicCatalog::class)->detail($product->slug);
    creationCheck($public['usage_image']['alt_text'] === 'Màu đỏ khi sử dụng' && count($public['gallery']) === 1, 'Public usage image contract failed.');
    $usageEditor = Livewire::test(\App\Filament\Resources\ProductResource\RelationManagers\UsageImagesRelationManager::class, [
        'ownerRecord' => $product, 'pageClass' => \App\Filament\Resources\ProductResource\Pages\EditProduct::class,
    ]);
    $usageEditor->call('mountAction', 'edit', [], ['table' => true, 'recordKey' => $product->usageImages()->sole()->id])
        ->set('mountedActions.0.data.alt_text', 'Màu đỏ — ảnh trên da')->call('callMountedAction');
    creationCheck($usageEditor->instance()->getErrorBag()->isEmpty() && $product->usageImages()->sole()->alt_text === 'Màu đỏ — ảnh trên da', 'Usage image admin editing failed.');
    try {
        DB::transaction(fn () => $product->usageImages()->create(['storage_path' => 'products/not-created.png', 'sort_order' => 0]));
        throw new RuntimeException('Second usage image accepted.');
    } catch (\Illuminate\Database\QueryException $error) {
        creationCheck($error->getCode() === '23505', 'Unexpected database constraint failure.');
    }
    $batch = InventoryBatch::whereHas('variant', fn ($query) => $query->where('product_id', $product->id))->sole();
    creationCheck($batch->quantity === 7 && (int) InventoryMovement::where('batch_id', $batch->id)->sum('change_qty') === 7, 'Initial stock bypassed the ledger.');
    $longNameProduct = $service->create($admin, (string) Str::uuid(), array_replace($input, [
        'name' => str_repeat('Á', 255), 'slug' => 'long-name-'.$suffix,
        'variants' => [['name' => str_repeat('Đ', 150), 'price' => 1, 'image_ref' => $image->getFilename()]],
    ]));
    creationCheck($longNameProduct->images->every(fn ($image) => Str::length($image->alt_text) <= 255), 'Generated alt text exceeds the database limit.');
    foreach ([$input, array_replace($input, ['name' => 'Changed payload'])] as $retry) {
        try {
            $service->create($admin, $id, $retry);
            throw new RuntimeException('A committed editor command was accepted again.');
        } catch (ValidationException) {
            creationCheck($product->variants()->count() === 2 && $product->refresh()->name === $input['name'], 'Retry changed the saved product.');
        }
    }

    foreach ([
        ['images' => []],
        ['brand_id' => null],
        ['variants' => [['sku' => 'DUP-'.$suffix, 'name' => 'A', 'price' => 1], ['sku' => 'DUP-'.$suffix, 'name' => 'B', 'price' => 2]]],
        ['variants' => [['name' => 'A', 'price' => 1, 'details' => ['receive_stock' => true, 'quantity' => 2]]]],
        ['images' => ['products/existing-file.png']],
        ['usage_image' => ['products/existing-file.png']],
    ] as $index => $changes) {
        try {
            $service->create($admin, (string) Str::uuid(), array_replace($input, ['slug' => "invalid-$index-$suffix"], $changes));
            throw new RuntimeException('Invalid creation accepted.');
        } catch (ValidationException) {
            creationCheck(!Product::where('slug', "invalid-$index-$suffix")->exists(), 'Validation left a partial product.');
        }
    }
    try {
        $service->create($staff, (string) Str::uuid(), $input);
        throw new RuntimeException('Staff created a product.');
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
        creationCheck($error->getStatusCode() === 403, 'Wrong staff denial.');
    }

    $filesBefore = Storage::disk('s3')->allFiles();
    app()->instance(InventoryService::class, new class extends InventoryService {
        public function receive(array $data, int $quantity, ?int $actorId, ?string $operationKey = null): InventoryBatch
        {
            throw new RuntimeException('Simulated initial stock failure.');
        }
    });
    $failedId = (string) Str::uuid();
    try {
        $service->create($admin, $failedId, array_replace($input, ['slug' => 'failed-'.$suffix]));
        throw new LogicException('Expected stock failure.');
    } catch (RuntimeException $error) {
        creationCheck($error->getMessage() === 'Simulated initial stock failure.', 'Unexpected failure.');
    }
    creationCheck(!Product::find($failedId) && Storage::disk('s3')->allFiles() === $filesBefore, 'Failure left a record or uploaded object.');
    app()->instance(InventoryService::class, $inventory);

    $page = Livewire::test(CreateProduct::class);
    creationCheck($page->instance()->getErrorBag()->isEmpty(), 'Creation form did not mount.');
    foreach (['Ảnh sản phẩm', 'Phiên bản, giá và tồn kho', 'Điểm nổi bật', 'Hiệu ứng', 'Độ che phủ', 'Dung tích', 'Lưu nháp', 'Lưu và xuất bản'] as $label) {
        creationCheck(str_contains($page->html(), $label), 'Missing form section: '.$label);
    }
    $page->set('data.name', 'UI draft '.$suffix)->set('data.is_active', false)->call('saveDraft');
    creationCheck($page->instance()->getErrorBag()->isEmpty(), 'Livewire draft validation failed: '.json_encode($page->instance()->getErrorBag()->toArray(), JSON_UNESCAPED_UNICODE));
    creationCheck(Product::where('name', 'UI draft '.$suffix)->where('is_active', false)->exists(), 'Livewire draft submission failed.');
    $publishPage = Livewire::test(CreateProduct::class);
    $rowKey = array_key_first($publishPage->instance()->data['variants']);
    $publishPage->call('mountAction', 'details', ['item' => $rowKey], ['schemaComponent' => 'form.variants'])
        ->set('mountedActions.0.data', ['receive_stock' => true, 'batch_code' => 'UI-'.$suffix, 'quantity' => 3,
            'expiry_date' => now()->addYear()->toDateString(), 'option_values' => ['color' => '#aa2233']])
        ->call('callMountedAction');
    creationCheck($publishPage->instance()->getErrorBag()->isEmpty(), 'Initial stock modal failed.');
    creationCheck($publishPage->instance()->data['variants'][$rowKey]['details']['quantity'] == 3, 'Initial stock modal lost its input.');
    $publishPage->call('mountAction', 'duplicate', ['item' => $rowKey], ['schemaComponent' => 'form.variants']);
    $copyKey = array_key_last($publishPage->instance()->data['variants']);
    creationCheck($copyKey !== $rowKey && !$publishPage->instance()->data['variants'][$copyKey]['details']['receive_stock']
        && blank($publishPage->instance()->data['variants'][$copyKey]['sku']), 'Duplicate retained a stock command or SKU.');
    $publishPage->call('mountAction', 'applyPrices', [], ['schemaComponent' => 'form'])
        ->set('mountedActions.0.data', ['price' => 125000, 'compare_price' => 150000])->call('callMountedAction');
    creationCheck($publishPage->instance()->data['variants'][$rowKey]['price'] == 125000
        && $publishPage->instance()->data['variants'][$copyKey]['price'] == 125000, 'Bulk price action failed.');
    $publishPage->set('data.name', 'UI publish '.$suffix)->set('data.brand_id', $brand->id)->set('data.category_id', $category->id)
        ->set('data.variants.'.$rowKey.'.name', 'Phiên bản đầu tiên')
        ->set('data.variants.'.$rowKey.'.price', 125000)
        ->set('data.product_highlights', ['finish' => 'Lì', 'coverage' => 'Trung bình', 'volume' => '30 ml'])
        ->set('data.product_highlights.limited_edition', true)
        ->set('data.product_highlights.online_only', true)
        ->set('data.attributes', [['key' => 'collection', 'value' => 'Thử nghiệm']])
        ->set('data.images', [UploadedFile::fake()->image('ui-cover.png', 80, 80)])
        ->call('create');
    creationCheck($publishPage->instance()->getErrorBag()->isEmpty(), 'Livewire publication failed: '.json_encode($publishPage->instance()->getErrorBag()->toArray(), JSON_UNESCAPED_UNICODE));
    $published = Product::where('name', 'UI publish '.$suffix)->sole();
    creationCheck($published->is_active && $published->images()->count() === 1 && $published->variants()->count() === 2, 'Livewire file upload did not persist.');
    creationCheck(InventoryBatch::whereHas('variant', fn ($query) => $query->where('product_id', $published->id))->sum('quantity') === 3, 'Livewire stock modal did not persist or clone doubled stock.');

    creationCheck($published->attributes == [
        'finish' => 'Lì', 'coverage' => 'Trung bình', 'volume' => '30 ml', 'collection' => 'Thử nghiệm',
        'limited_edition' => true, 'online_only' => true,
    ],
        'Creation did not merge the dedicated highlights with the additional attributes.');
    creationCheck($published->attributes['limited_edition'] === true && $published->attributes['online_only'] === true,
        'Creation did not store the badge toggles as booleans.');

    $published->update(['attributes' => array_replace($published->attributes, ['volume' => 30])]);
    $editor = Livewire::test(EditProduct::class, ['record' => $published->id]);
    $editData = $editor->instance()->data;
    creationCheck($editData['product_highlights'] == [
        'finish' => 'Lì', 'coverage' => 'Trung bình', 'volume' => '30', 'limited_edition' => true, 'online_only' => true,
    ]
        && $editData['attributes'] === [['key' => 'collection', 'value' => 'Thử nghiệm']], 'Edit did not separate existing highlight values from other attributes.');
    foreach (['finish', 'limited_edition', 'online_only'] as $reservedKey) {
        $editor->set('data.attributes', [['key' => $reservedKey, 'value' => 'Trùng'], ['key' => 'collection', 'value' => 'Thử nghiệm']])->call('save');
        creationCheck($editor->instance()->getErrorBag()->has('data.attributes')
            && $published->fresh()->attributes[$reservedKey] === $published->attributes[$reservedKey],
            'An extra attribute used a reserved key or overwrote the dedicated value.');
    }
    $editor->set('data.attributes', [['key' => 'collection', 'value' => 'Thử nghiệm']])->set('data.product_highlights.finish', ' Tự nhiên ')
        ->set('data.product_highlights.coverage', '')->set('data.product_highlights.online_only', false)->call('save');
    creationCheck($editor->instance()->getErrorBag()->isEmpty(), 'The highlight edit did not save.');
    $expectedAttributes = ['finish' => 'Tự nhiên', 'volume' => 30, 'collection' => 'Thử nghiệm', 'limited_edition' => true];
    creationCheck($published->fresh()->attributes == $expectedAttributes && $published->fresh()->attributes['volume'] === 30,
        'Editing or clearing a highlight changed unrelated data or an unchanged legacy value.');
    creationCheck(app(\App\Services\PublicCatalog::class)->detail($published->slug)['attributes']
        == ['finish' => 'Tự nhiên', 'volume' => '30', 'collection' => 'Thử nghiệm'], 'The existing storefront payload lost edited attributes.');

    $storeEnabled = config('store-integration.enabled');
    config(['store-integration.enabled' => true]);
    try {
        $published->refresh();
        $beforeStoreEdit = $published->getRawOriginal();
        $storeEditor = Livewire::test(EditProduct::class, ['record' => $published->id]);
        $storeEditor->set('data.product_highlights.limited_edition', false)
            ->set('data.product_highlights.online_only', true)->call('save');
        creationCheck($storeEditor->instance()->getErrorBag()->isEmpty(), 'Editing badge toggles is blocked with Store enabled.');
        $published->refresh();
        creationCheck($published->attributes['online_only'] === true && !array_key_exists('limited_edition', $published->attributes),
            'The Store-enabled editor did not toggle the badge keys.');
        $otherFields = array_diff_key($beforeStoreEdit, ['attributes' => true, 'updated_at' => true]);
        creationCheck(array_intersect_key($published->getRawOriginal(), $otherFields) === $otherFields,
            'Editing badge toggles under Store changed other product fields.');
    } finally {
        config(['store-integration.enabled' => $storeEnabled]);
    }
    echo "PASS: complete product, images, SKUs, stock ledger, title-only draft, retry, validation, permissions, rollback cleanup and Livewire form.\n";
} catch (Throwable $error) {
    $failure = $error;
    fwrite(STDERR, get_class($error).': '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
} finally {
    DB::rollBack();
    Auth::forgetGuards();
    app()->instance(InventoryService::class, $inventory);
    File::deleteDirectory($root);
}
exit(isset($failure) ? 1 : 0);
