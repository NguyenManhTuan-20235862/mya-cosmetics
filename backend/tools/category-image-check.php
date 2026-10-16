<?php

use App\Models\Category;
use App\Services\PublicCatalog;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Storage;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (!app()->environment('local')) {
    throw new RuntimeException('Local only.');
}

$rows = json_decode(file_get_contents(database_path('seeders/CategoryImages/images.json')), true, 512, JSON_THROW_ON_ERROR);
$paths = [];
$parents = 0;
$children = 0;
foreach ($rows as $row) {
    $category = Category::visibleOnStorefront()->where('slug', $row['category_slug'])->firstOrFail();
    if (!$category->image_path || !Storage::disk('s3')->exists($category->image_path)) {
        throw new RuntimeException('Missing category image: '.$category->name);
    }
    $payload = app(PublicCatalog::class)->category($category);
    if (!str_contains($payload['image']['url'], $category->image_path) || !$payload['image']['alt_text']) {
        throw new RuntimeException('Missing API category image: '.$category->name);
    }
    if (in_array($category->image_path, $paths, true)) {
        throw new RuntimeException('Two categories share the same image.');
    }
    $paths[] = $category->image_path;
    $category->parent_id === null ? $parents++ : $children++;
    echo $category->name.' => '.$category->image_path."\n";
}
echo "PASS: {$parents} parent + {$children} child category images exist, are unique and mapped to the API.\n";
