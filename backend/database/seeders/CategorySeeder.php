<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new \RuntimeException('Category fixtures only run locally.');
        }
        $rows = json_decode(file_get_contents(__DIR__.'/data/categories.json'), true, 512, JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($rows) {
            foreach ($rows as $row) {
                $parent = $row['parent'] === null ? null : Category::where('slug', $row['parent'])->firstOrFail();
                Category::firstOrCreate(['slug' => $row['slug']], [
                    'name' => $row['name'],
                    'parent_id' => $parent?->id,
                    'sort_order' => $row['sort_order'],
                    'is_active' => $row['is_active'],
                ]);
            }
        });
    }
}
