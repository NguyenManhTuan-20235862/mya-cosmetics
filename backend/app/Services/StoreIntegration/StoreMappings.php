<?php
namespace App\Services\StoreIntegration;

use DomainException;
use Illuminate\Support\Facades\{DB, Log};
use Illuminate\Support\Str;

/** Ghép hàng Store với biến thể web. Luôn do người chỉ định; không tự ghép theo SKU hay tên. */
final class StoreMappings
{
    /** @return list<array{string,string,?string,string}> */
    public function unmapped(): array
    {
        return DB::table('store_catalog_projections as p')->where('p.active', true)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('store_variant_mappings as m')->whereColumn('m.store_product_id', 'p.store_product_id'))
            ->leftJoin('product_variants as v', 'v.sku', '=', 'p.sku')->orderBy('p.sku')
            ->get(['p.store_product_id', 'p.sku', 'p.name', 'v.id as variant_id'])
            ->map(fn ($row) => [$row->store_product_id, $row->sku, $row->name, $row->variant_id ?? ''])->all();
    }

    public function map(string $storeProduct, string $variant): string
    {
        if (!Str::isUuid($variant)) throw new DomainException('Nhập mã biến thể web, hoặc dùng --create để tạo sản phẩm mới.');
        return DB::transaction(function () use ($storeProduct, $variant) {
            $this->product($storeProduct);
            if (!DB::table('product_variants')->where('id', $variant)->lockForUpdate()->exists()) throw new DomainException('Không tìm thấy biến thể web.');
            if (DB::table('store_variant_mappings')->where('origin_variant_id', $variant)->exists()) throw new DomainException('Biến thể web đã ghép với hàng khác.');
            return $this->save($storeProduct, $variant);
        });
    }

    /** Tạo sản phẩm web từ dữ liệu Store. Ảnh, mô tả và nhóm trên web do Admin bổ sung sau. */
    public function create(string $storeProduct): string
    {
        return DB::transaction(function () use ($storeProduct) {
            $row = $this->product($storeProduct);
            if (mb_strlen($row->sku) > 80) throw new DomainException('SKU dài quá 80 ký tự, web không lưu được.');
            if (DB::table('product_variants')->where('sku', $row->sku)->exists()) throw new DomainException('Web đã có biến thể cùng SKU. Kiểm tra rồi ghép với biến thể đó.');
            // Ghi thẳng bảng vì guard chặn tạo sản phẩm qua model khi Store là nguồn catalog.
            $product = (string) Str::uuid();
            $variant = (string) Str::uuid();
            $slug = Str::limit(Str::slug($row->name), 240, '');
            DB::table('products')->insert(['id' => $product, 'name' => $row->name, 'slug' => trim($slug.'-'.substr($product, 0, 8), '-'),
                'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('product_variants')->insert(['id' => $variant, 'product_id' => $product, 'sku' => $row->sku,
                'name' => mb_substr((string) $row->base_unit_name, 0, 150), 'price' => $row->sale_price_vnd, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            return $this->save($storeProduct, $variant);
        });
    }

    private function product(string $id): object
    {
        $row = Str::isUuid($id) ? DB::table('store_catalog_projections')->where('store_product_id', $id)->where('active', true)->lockForUpdate()->first() : null;
        if (!$row) throw new DomainException('Store không có hàng đang bán với mã này. Chạy store:poll rồi xem lại store:unmapped.');
        if (DB::table('store_variant_mappings')->where('store_product_id', $id)->exists()) throw new DomainException('Hàng Store đã được ghép.');
        return $row;
    }

    private function save(string $storeProduct, string $variant): string
    {
        DB::table('store_variant_mappings')->insert(['origin_variant_id' => $variant, 'store_product_id' => $storeProduct, 'verified_at' => now()]);
        Log::info('Store product mapped', ['store_product' => $storeProduct, 'variant' => $variant]);
        return $variant;
    }
}
