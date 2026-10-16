<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\User;
use App\Services\AuditService;
use App\Services\StorefrontImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Add local category thumbnails once, preserving subsequent admin changes. */
class CategoryImageSeeder extends Seeder
{
    public const VERSION = 'category-images-v1';

    public function run(): void
    {
        if (!app()->environment('local') || parse_url(config('filesystems.disks.s3.endpoint'), PHP_URL_HOST) !== 'minio') {
            throw new \RuntimeException('Category image examples require local Docker/MinIO.');
        }

        $directory = database_path('seeders/CategoryImages');
        $rows = json_decode(file_get_contents($directory.'/images.json'), true, 512, JSON_THROW_ON_ERROR);
        $categories = Category::visibleOnStorefront()->get()->keyBy('slug');
        $prepared = [];

        // Validate the complete manifest before uploading or updating any category.
        foreach ($rows as $row) {
            if (!isset($categories[$row['category_slug']])) {
                throw new \RuntimeException('Missing/hidden category: '.$row['category_slug']);
            }
            $file = $row['image'];
            if (!preg_match('/^[a-z0-9-]+\.png$/D', $file) || !is_file($directory.'/assets/'.$file)) {
                throw new \RuntimeException('Missing/invalid category image: '.$file);
            }
            $prepared[$file] ??= app(StorefrontImage::class)->optimize(file_get_contents($directory.'/assets/'.$file));
        }

        $actor = User::where('role', 'admin')->where('is_active', true)->firstOrFail();
        $disk = Storage::disk('s3');
        $added = 0;
        $kept = 0;

        DB::transaction(function () use ($rows, $categories, $prepared, $actor, $disk, &$added, &$kept) {
            foreach ($rows as $row) {
                $category = Category::whereKey($categories[$row['category_slug']]->id)->lockForUpdate()->firstOrFail();
                $scope = self::VERSION.':'.$category->slug;
                $seeded = AuditLog::where('action', 'category-image.seed.created')
                    ->where('entity', $category->getTable())->where('entity_id', (string) $category->id)
                    ->where('changes->scope', $scope)->exists();

                // Also preserve a deliberate image removal after an earlier seed.
                if ($category->image_path || $seeded) {
                    $kept++;
                    $this->command?->line('Kept category image: '.$category->name);
                    continue;
                }

                $file = $row['image'];
                $image = $prepared[$file];
                $path = 'categories/'.self::VERSION.'/'.pathinfo($file, PATHINFO_FILENAME)
                    .'-'.substr(hash('sha256', $image['bytes']), 0, 16).'.'.$image['extension'];
                if (!$disk->exists($path) && !$disk->put($path, $image['bytes'], [
                    'visibility' => 'private', 'ContentType' => $image['mime'],
                    'CacheControl' => 'public,max-age=31536000,immutable',
                ])) {
                    throw new \RuntimeException('Cannot upload category image: '.$file);
                }

                $category->update(['image_path' => $path, 'image_alt' => $row['alt']]);
                app(AuditService::class)->record($actor, 'category-image.seed.created', $category, ['scope' => $scope]);
                $added++;
                $this->command?->line('Added category image: '.$category->name);
            }
        });

        $this->command?->info("Category images: {$added} added; {$kept} existing images preserved.");
    }
}
