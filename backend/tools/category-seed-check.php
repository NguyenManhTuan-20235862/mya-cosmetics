<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\App\Services\StoreOwnedWrites::assertLocal('legacy data tool');

use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\DB;

if (! app()->environment('local')) {
    throw new RuntimeException('Local only.');
}

// PostgreSQL resolves this connection's temporary table before public.categories.
DB::beginTransaction();
try {
    DB::statement('CREATE TEMPORARY TABLE categories (LIKE public.categories INCLUDING ALL) ON COMMIT DROP');
    $seeder = new CategorySeeder;
    $seeder->run();
    $expected = json_decode(file_get_contents(database_path('seeders/data/categories.json')), true, 512, JSON_THROW_ON_ERROR);
    if (DB::table('categories')->count() !== count($expected)) {
        throw new RuntimeException('Category count mismatch.');
    }
    foreach ($expected as $row) {
        $category = DB::table('categories')->where('slug', $row['slug'])->first();
        $parent = $category->parent_id ? DB::table('categories')->find($category->parent_id) : null;
        if ($category->name !== $row['name'] || $parent?->slug !== $row['parent']) {
            throw new RuntimeException('Category content or parent mismatch.');
        }
    }
    DB::table('categories')->where('slug', $expected[0]['slug'])->update(['name' => 'Edited category']);
    $rows = DB::table('categories')->orderBy('id')->get()->toJson();
    $seeder->run();
    if (DB::table('categories')->orderBy('id')->get()->toJson() !== $rows) {
        throw new RuntimeException('Repeat seeding changed existing categories.');
    }
    echo "PASS: empty category seed, parent links and preservation of edits on repeat; temporary data rolled back.\n";
} finally {
    DB::rollBack();
}
