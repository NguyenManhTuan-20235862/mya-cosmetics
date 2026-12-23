<?php

namespace App\Services;

use App\Models\{Category, Product, ProductImage, User};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\{DB, Storage, Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule, ValidationException};

class ProductCreationService
{
    /** Creates the complete editor command once, including its optional initial stock. */
    public function create(User $actor, string $id, array $input): Product
    {
        StoreOwnedWrites::assertLocal('ProductCreationService.create');
        abort_unless(User::find($actor->id)?->isAdmin(), 403);
        Validator::make(['id' => $id], ['id' => 'required|uuid'])->validate();
        $uploaded = [];

        try {
            return DB::transaction(function () use ($actor, $id, $input, &$uploaded) {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['product-create:'.$id]);
                // Never apply a second payload to the same editor command after it committed.
                if (Product::whereKey($id)->exists()) {
                    throw ValidationException::withMessages(['name' => 'Sản phẩm đã được lưu. Mở danh sách sản phẩm để tiếp tục chỉnh sửa.']);
                }

                $data = $this->validate($input);
                $images = array_values($data['images']);
                $variants = $data['variants'];
                $publish = $data['is_active'];
                $productData = Arr::except($data, ['images', 'variants', 'usage_image', 'usage_image_alt']);
                $productData['is_active'] = false;
                $product = new Product($productData);
                $product->id = $id;
                $product->save();

                $stored = [];
                foreach ($images as $index => $image) {
                    $path = app(StorefrontImage::class)->store($image, 'products');
                    $uploaded[] = $path;
                    $stored[$image->getFilename()] = $path;
                    $product->images()->create([
                        'storage_path' => $path, 'sort_order' => $index,
                        'alt_text' => Str::limit($product->name.' — ảnh '.($index + 1), 255, ''),
                    ]);
                }

                foreach ($data['usage_image'] as $image) {
                    $path = app(StorefrontImage::class)->store($image, 'products');
                    $uploaded[] = $path;
                    $product->usageImages()->create(['storage_path' => $path, 'sort_order' => 0,
                        'alt_text' => $data['usage_image_alt'] ?: Str::limit($product->name.' khi sử dụng', 255, '')]);
                }

                foreach ($variants as $index => $row) {
                    $details = $row['details'];
                    $variant = app(CatalogService::class)->saveVariant($actor, $product,
                        Arr::except($row, ['details', 'image_ref']) + Arr::only($details, ['barcode', 'cost_price', 'weight_gram', 'option_values']));
                    if (filled($row['image_ref'] ?? null)) {
                        $variant->images()->create([
                            'product_id' => $product->id, 'storage_path' => $stored[$row['image_ref']],
                            'sort_order' => 0, 'alt_text' => Str::limit($product->name.' — '.$variant->name, 255, ''),
                        ]);
                    }
                    if ($details['receive_stock']) {
                        app(InventoryService::class)->receive([
                            'variant_id' => $variant->id,
                            'batch_code' => $details['batch_code'],
                            'mfg_date' => $details['mfg_date'] ?? null,
                            'expiry_date' => $details['expiry_date'],
                            'import_price' => $details['import_price'] ?? null,
                            'received_at' => now(),
                        ], (int) $details['quantity'], $actor->id, 'product-create:'.$id.':'.$index);
                    }
                }

                if ($publish) {
                    app(CatalogService::class)->update($actor, $product, array_replace($productData, ['is_active' => true]));
                }

                return $product->refresh();
            });
        } catch (\Throwable $error) {
            // Database rollback does not remove objects. Only clean objects from this command.
            foreach ($uploaded as $path) {
                if (!ProductImage::where('storage_path', $path)->exists()) {
                    try {
                        Storage::disk('s3')->delete($path);
                    } catch (\Throwable $cleanupError) {
                        report($cleanupError);
                    }
                }
            }
            throw $error;
        }
    }

    private function validate(array $input): array
    {
        $base = Validator::make($input, [
            'is_active' => 'required|boolean', 'images' => 'sometimes|array|max:20',
            'images.*' => 'required|image|mimes:jpg,jpeg,png,webp,gif,avif|max:5120',
            'variants' => 'sometimes|array|max:50', 'variants.*' => 'array', 'variants.*.details' => 'sometimes|array',
            'usage_image' => 'sometimes|array|max:1',
            'usage_image.*' => 'required|image|mimes:jpg,jpeg,png,webp,gif,avif|max:5120',
            'usage_image_alt' => 'nullable|string|max:255',
        ])->validate();
        $publish = (bool) $base['is_active'];
        $productData = Arr::only($input, (new Product())->getFillable());
        $productData['slug'] = filled($input['slug'] ?? null) ? $input['slug'] : Str::slug($input['name'] ?? '');
        $productData = app(CatalogService::class)->validateProduct($productData);
        Validator::make($productData, [
            'slug' => ['required', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'brand_id' => [$publish ? 'required' : 'nullable', Rule::exists('brands', 'id')->where('is_active', true)],
            'category_id' => [$publish ? 'required' : 'nullable', Rule::in(Category::visibleOnStorefront()->pluck('id')->all())],
        ], [], ['brand_id' => 'thương hiệu', 'category_id' => 'danh mục'])->validate();
        $images = array_values($base['images'] ?? []);
        $references = array_map(fn (UploadedFile $file) => $file->getFilename(), $images);
        $variants = [];
        foreach (array_values($input['variants'] ?? []) as $index => $row) {
            $details = $row['details'] ?? [];
            // The untouched starter row is optional for a title-only draft.
            if (!$publish && blank($row['sku'] ?? null) && !isset($row['price']) && blank($row['compare_price'] ?? null)
                && in_array($row['name'] ?? '', ['', 'Mặc định'], true) && blank($row['image_ref'] ?? null)
                && !array_filter(Arr::except($details, ['receive_stock', 'option_values']))
                && empty($details['receive_stock']) && empty($details['option_values'])) {
                continue;
            }
            $row['sku'] = filled($row['sku'] ?? null) ? trim($row['sku']) : Str::upper(Str::limit($productData['slug'], 65, '').'-'.sprintf('%02d', $index + 1));
            try {
                $variant = app(CatalogService::class)->validateVariant(Arr::except($row, ['details', 'image_ref']));
                $extra = Validator::make(['image_ref' => $row['image_ref'] ?? null, 'details' => $details], [
                    'image_ref' => ['nullable', Rule::in($references)],
                    'details' => 'array', 'details.receive_stock' => 'sometimes|boolean',
                    'details.barcode' => 'nullable|string|max:50', 'details.cost_price' => 'nullable|integer|min:0|max:999999999999',
                    'details.weight_gram' => 'nullable|integer|min:0|max:2147483647', 'details.option_values' => 'sometimes|array',
                    'details.batch_code' => 'required_if:details.receive_stock,true|nullable|string|max:80',
                    'details.quantity' => 'required_if:details.receive_stock,true|nullable|integer|min:1|max:2147483647',
                    'details.expiry_date' => 'required_if:details.receive_stock,true|nullable|date',
                    'details.mfg_date' => 'nullable|date|before_or_equal:details.expiry_date',
                    'details.import_price' => 'nullable|integer|min:0|max:999999999999',
                ], [], [
                    'image_ref' => 'ảnh phiên bản', 'details.receive_stock' => 'nhập kho lần đầu',
                    'details.barcode' => 'mã vạch', 'details.cost_price' => 'giá vốn', 'details.weight_gram' => 'khối lượng',
                    'details.option_values' => 'thuộc tính phiên bản', 'details.batch_code' => 'mã lô',
                    'details.quantity' => 'số lượng nhập', 'details.expiry_date' => 'hạn sử dụng',
                    'details.mfg_date' => 'ngày sản xuất', 'details.import_price' => 'giá nhập',
                ])->validate();
                // Keep editor positions so errors still point to the right row after a blank draft row is skipped.
                $variants[$index] = $variant + $extra + ['details' => []];
                $variants[$index]['details']['receive_stock'] ??= false;
            } catch (ValidationException $error) {
                throw ValidationException::withMessages(collect($error->errors())
                    ->mapWithKeys(fn ($messages, $field) => ['variants.'.$index.'.'.$field => $messages])->all());
            }
        }
        Validator::make(['images' => $images, 'variants' => $variants], [
            'images' => $publish ? 'required|array|min:1' : 'array',
            'variants' => $publish ? 'required|array|min:1' : 'array',
            'variants.*.sku' => 'distinct:ignore_case',
        ], [], ['images' => 'ảnh sản phẩm', 'variants' => 'phiên bản'])->validate();
        if ($publish && !collect($variants)->contains(fn ($row) => $row['is_active'] ?? true)) {
            throw ValidationException::withMessages(['variants' => 'Cần ít nhất một phiên bản được phép bán.']);
        }

        return $productData + ['images' => $images, 'variants' => $variants,
            'usage_image' => array_values($base['usage_image'] ?? []), 'usage_image_alt' => $base['usage_image_alt'] ?? null];
    }
}
