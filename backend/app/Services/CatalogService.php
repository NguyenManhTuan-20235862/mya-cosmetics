<?php
namespace App\Services;
use App\Models\{Product, ProductVariant, User};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\{Rule, ValidationException};
class CatalogService
{
    private function actor(User $actor): void { abort_unless(User::find($actor->id)?->isAdmin(), 403); }
    public function validateProduct(array $data, ?Product $product = null): array {
        return Validator::make($data, [
            'name' => 'required|string|max:255', 'slug' => ['required', 'string', 'max:280', Rule::unique('products', 'slug')->ignore($product?->id)],
            'brand_id' => 'nullable|integer|exists:brands,id', 'category_id' => 'nullable|integer|exists:categories,id',
            'short_desc' => 'nullable|string|max:500', 'description' => 'nullable|string', 'how_to_use' => 'nullable|string',
            'ingredients_raw' => 'nullable|string', 'attributes' => 'sometimes|array', 'skin_types' => 'sometimes|array', 'skin_types.*' => 'string|max:80',
            'origin_country' => 'nullable|string|max:80', 'cosmetic_reg_no' => 'nullable|string|max:100',
            'is_active' => 'sometimes|boolean', 'is_featured' => 'sometimes|boolean',
        ])->validate();
    }
    public function validateVariant(array $data, ?ProductVariant $variant = null): array {
        return Validator::make($data, [
            'sku' => ['required', 'string', 'max:80', Rule::unique('product_variants', 'sku')->ignore($variant?->id)],
            'name' => 'required|string|max:150', 'barcode' => 'nullable|string|max:50',
            'price' => 'required|integer|min:0|max:999999999999', 'compare_price' => 'nullable|integer|gte:price|max:999999999999',
            'cost_price' => 'nullable|integer|min:0|max:999999999999', 'weight_gram' => 'nullable|integer|min:0|max:2147483647',
            'option_values' => 'sometimes|array', 'is_active' => 'sometimes|boolean',
        ])->validate();
    }
    public function create(User $actor, array $productData, array $variants): Product {
        StoreOwnedWrites::assertLocal('CatalogService.create');
        $this->actor($actor);
        return DB::transaction(function () use ($productData, $variants) {
            if (!$variants || count($variants) > 1000) { throw ValidationException::withMessages(['variants' => 'Cần ít nhất một SKU, tối đa 1000.']); }
            $data = $this->validateProduct($productData); $rows = [];
            foreach ($variants as $row) { $rows[] = $this->validateVariant($row); }
            if (($data['is_active'] ?? true) && !collect($rows)->contains(fn ($row) => $row['is_active'] ?? true)) {
                throw ValidationException::withMessages(['is_active' => 'Sản phẩm hoạt động phải có SKU hoạt động.']);
            }
            $product = Product::create($data);
            foreach ($rows as $row) { $product->variants()->create($row); }
            return $product;
        }, 3);
    }
    public function update(User $actor, Product $product, array $input): Product {
        $this->actor($actor);
        return DB::transaction(function () use ($product, $input) {
            $locked = Product::lockForUpdate()->findOrFail($product->id);
            if (StoreOwnedWrites::enabled()) {
                // Disabled fields are omitted by the editor; compare any supplied owned fields against the locked row.
                $data = $this->validateProduct(array_replace($locked->only($locked->getFillable()), $input), $locked);
                $locked->fill($data)->save();
                return $locked;
            }
            $data = $this->validateProduct($input, $locked);
            if (($data['is_active'] ?? $locked->is_active) && !$locked->variants()->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['is_active' => 'Cần SKU hoạt động trước khi bật sản phẩm.']);
            }
            $locked->fill($data)->save(); return $locked;
        });
    }
    public function saveVariant(User $actor, Product $product, array $input, ?ProductVariant $variant = null): ProductVariant {
        $this->actor($actor);
        return DB::transaction(function () use ($product, $input, $variant) {
            $owner = Product::lockForUpdate()->findOrFail($product->id);
            $row = $variant ? ProductVariant::where('product_id', $owner->id)->lockForUpdate()->findOrFail($variant->id) : new ProductVariant();
            if (StoreOwnedWrites::enabled()) {
                if (!$row->exists) StoreOwnedWrites::assertLocal('variant creation');
                $data = Validator::make($input, ['compare_price' => 'nullable|integer|min:0|max:999999999999'])->validate();
                // Verify submitted owned fields have not been altered; do not compare web strike-through price against stale legacy price.
                $row->fill(array_intersect_key($input, array_flip($row->getFillable())));
                StoreOwnedWrites::assertFields(array_keys($row->getDirty()), $row->storeWebContentFields());
                $row->fill($data)->save();
                return $row;
            }
            $data = $this->validateVariant($input, $row->exists ? $row : null);
            if ($row->exists && $data['sku'] !== $row->sku && ($row->batches()->exists() || $row->orderItems()->exists())) {
                throw ValidationException::withMessages(['sku' => 'SKU đã phát sinh kho/đơn; không được đổi mã.']);
            }
            $row->fill($data); $row->product_id = $owner->id; $row->save();
            if (!$owner->variants()->where('is_active', true)->exists()) { $owner->update(['is_active' => false]); }
            return $row;
        }, 3);
    }
}
