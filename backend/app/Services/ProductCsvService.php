<?php
namespace App\Services;
use App\Models\{Brand, Category, Product, ProductVariant, User};
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
class ProductCsvService
{
    public const HEADERS = ['product_slug', 'product_name', 'brand_slug', 'category_slug', 'sku', 'variant_name', 'price', 'barcode', 'compare_price', 'cost_price', 'weight_gram'];
    private function actor(User $actor): void { abort_unless(User::find($actor->id)?->isAdmin(), 403); }
    private function fail(string $message): never { throw ValidationException::withMessages(['csv' => $message]); }
    public function preview(User $actor, string $path): string {
        StoreOwnedWrites::assertLocal('ProductCsvService.preview');
        $this->actor($actor);
        if (!is_file($path) || filesize($path) > 2 * 1024 * 1024) { $this->fail('CSV tối đa 2 MB.'); }
        $handle = fopen($path, 'rb'); $groups = []; $seen = []; $number = 1;
        try {
            $header = fgetcsv($handle, 0, ',', '"', '');
            if (!$header) { $this->fail('CSV không có header.'); }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]); $header = array_map('trim', $header);
            $required = ['product_slug', 'product_name', 'sku', 'variant_name', 'price'];
            if (array_diff($required, $header) || array_diff($header, self::HEADERS) || count(array_unique($header)) !== count($header)) {
                $this->fail('Header không đúng mẫu. Không nhận stock, ảnh URL, điểm hoặc cột khác.');
            }
            while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $number++; if ($number > 1001) { $this->fail('Tối đa 1000 dòng dữ liệu.'); }
                if ($cells === [null]) { continue; }
                if (count($cells) !== count($header)) { $this->fail("Dòng $number có số cột không đúng."); }
                foreach ($cells as $value) {
                    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) { $this->fail("Dòng $number không phải UTF-8 hợp lệ."); }
                }
                $row = array_combine($header, array_map('trim', $cells)); $slug = $row['product_slug'];
                $key = 'product:' . $slug;
                $meta = array_intersect_key($row, array_flip(['product_slug', 'product_name', 'brand_slug', 'category_slug']));
                $groups[$key] ??= ['slug' => $slug, 'meta' => $meta, 'lines' => [], 'variants' => [], 'errors' => [], 'status' => 'ready'];
                $groups[$key]['lines'][] = $number;
                if ($groups[$key]['meta'] !== $meta) { $groups[$key]['errors'][] = "Dòng $number: thông tin sản phẩm cùng slug không đồng nhất."; }
                if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) { $groups[$key]['errors'][] = "Dòng $number: slug dùng chữ thường, số và dấu gạch ngang."; }
                $variant = ['sku' => $row['sku'], 'name' => $row['variant_name'], 'price' => $row['price'], 'is_active' => true];
                foreach (['price', 'compare_price', 'cost_price', 'weight_gram'] as $field) {
                    $value = $row[$field] ?? '';
                    if ($value !== '' && !preg_match('/^\d+$/D', $value)) { $groups[$key]['errors'][] = "Dòng $number: $field phải là số nguyên không âm, không dấu phân cách."; }
                    $variant[$field] = $value === '' ? null : $value;
                }
                $variant['barcode'] = filled($row['barcode'] ?? null) ? $row['barcode'] : null;
                $groups[$key]['variants'][] = $variant;
                if (isset($seen[$row['sku']])) {
                    $groups[$key]['errors'][] = "Dòng $number: SKU trùng trong CSV.";
                    $groups[$seen[$row['sku']]]['errors'][] = 'SKU trùng với nhóm khác hoặc dòng khác trong CSV.';
                } else { $seen[$row['sku']] = $key; }
            }
        } finally { fclose($handle); }
        if (!$groups || count($groups) > 200) { $this->fail('Cần dữ liệu; tối đa 200 sản phẩm mỗi file.'); }
        $catalog = app(CatalogService::class);
        foreach ($groups as &$group) {
            $meta = $group['meta']; $product = ['name' => $meta['product_name'], 'slug' => $group['slug'], 'is_active' => true];
            foreach (['brand' => Brand::class, 'category' => Category::class] as $kind => $model) {
                if (filled($meta[$kind . '_slug'] ?? null)) {
                    $record = $model::where('slug', $meta[$kind . '_slug'])->first();
                    if (!$record) { $group['errors'][] = "Không tìm thấy $kind theo slug."; }
                    else { $product[$kind . '_id'] = $record->id; }
                }
            }
            try {
                $product = $catalog->validateProduct($product);
                foreach ($group['variants'] as $variant) { $catalog->validateVariant($variant); }
            } catch (ValidationException $e) { $group['errors'] = array_merge($group['errors'], \Illuminate\Support\Arr::flatten($e->errors())); }
            $group['product'] = $product;
            if ($group['errors']) { $group['status'] = 'error'; }
        }
        unset($group);
        $token = (string) Str::uuid();
        Cache::put('catalog:csv:' . $token, ['actor_id' => $actor->id, 'groups' => $groups, 'confirmed' => false], now()->addMinutes(30));
        return $token;
    }
    public function draft(User $actor, string $token): array {
        $this->actor($actor); abort_unless(Str::isUuid($token), 404);
        $draft = Cache::get('catalog:csv:' . $token);
        abort_unless(is_array($draft) && $draft['actor_id'] === $actor->id, 404); return $draft;
    }
    public function summary(User $actor, string $token): array {
        return collect($this->draft($actor, $token)['groups'])->map(fn ($group) => [
            'slug' => $group['slug'], 'name' => $group['meta']['product_name'], 'lines' => $group['lines'],
            'sku_count' => count($group['variants']), 'status' => $group['status'], 'errors' => $group['errors'],
            'variants' => $group['variants'],
        ])->values()->all();
    }
    public function confirm(User $actor, string $token): void {
        StoreOwnedWrites::assertLocal('ProductCsvService.confirm');
        $this->actor($actor);
        Cache::lock('catalog:csv:lock:' . $token, 120)->block(10, function () use ($actor, $token) {
            $draft = $this->draft($actor, $token);
            if ($draft['confirmed']) { return; }
            foreach ($draft['groups'] as &$group) {
                if ($group['status'] !== 'ready') { continue; }
                try {
                    // Counts audit and product/SKUs share the same transaction.
                    DB::transaction(function () use ($actor, &$group) {
                        $product = app(CatalogService::class)->create($actor, $group['product'], $group['variants']);
                        app(AuditService::class)->record($actor, 'catalog.csv_imported', $product,
                            ['import_counts' => ['rows' => count($group['lines']), 'skus' => count($group['variants'])]]);
                    });
                    $group['status'] = 'imported';
                } catch (ValidationException $e) { $group['status'] = 'error'; $group['errors'] = \Illuminate\Support\Arr::flatten($e->errors()); }
                catch (\Illuminate\Database\QueryException $e) { $group['status'] = 'error'; $group['errors'] = ['Không lưu được nhóm; dữ liệu có thể vừa được tạo hoặc DB không sẵn sàng. Không ghi đè dữ liệu cũ.']; }
                Cache::put('catalog:csv:' . $token, $draft, now()->addMinutes(30));
            }
            unset($group);
            $counts = array_count_values(array_column($draft['groups'], 'status'));
            app(AuditService::class)->record($actor, 'catalog.csv_completed', $actor,
                ['scope' => $token, 'import_counts' => ['imported' => $counts['imported'] ?? 0, 'errors' => $counts['error'] ?? 0]]);
            $draft['confirmed'] = true;
            Cache::put('catalog:csv:' . $token, $draft, now()->addMinutes(30));
        });
    }
    public function errorsCsv(User $actor, string $token): string {
        $draft = $this->draft($actor, $token); $stream = fopen('php://temp', 'w+'); fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, ['row', 'product_slug', 'message'], ',', '"', '');
        foreach ($draft['groups'] as $group) {
            foreach ($group['errors'] as $error) {
                $slug = preg_match('/^[=+@\-\t\r]/', $group['slug']) ? "'" . $group['slug'] : $group['slug'];
                $message = preg_match('/^[=+@\-\t\r]/', $error) ? "'" . $error : $error;
                foreach ($group['lines'] as $line) { fputcsv($stream, [$line, $slug, $message], ',', '"', ''); }
            }
        }
        rewind($stream); $body = stream_get_contents($stream); fclose($stream); return $body;
    }
}
