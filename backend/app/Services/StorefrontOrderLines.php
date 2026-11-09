<?php

namespace App\Services;

class StorefrontOrderLines
{
    public function __construct(private readonly PublicCatalog $catalog) {}

    public function format(array $rows): array
    {
        return array_map(fn ($row) => [
            'variant_id' => $row['variant_id'] ?? null,
            'product_id' => $row['product_id'] ?? null,
            'product_name' => $row['product_name'],
            'variant_name' => $row['variant_name'],
            'sku' => $row['sku'],
            'quantity' => (int) $row['quantity'],
            'unit_price' => (int) $row['unit_price'],
            'line_total' => (int) $row['unit_price'] * (int) $row['quantity'],
            'image' => $this->catalog->image($row['image_path'] ?? null),
        ], $rows);
    }
}
