<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\ReviewImageController;
use App\Models\{Review, User};
use App\Support\PrivateReviewStorage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\{Auth, Http, Storage};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

if (!app()->environment('local') || parse_url(config('filesystems.disks.s3.endpoint'), PHP_URL_HOST) !== 'minio') {
    throw new RuntimeException('Local MinIO only.');
}

function mediaCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function expectMediaRejection(callable $read, int $status): void
{
    try {
        $read();
    } catch (AuthorizationException) {
        mediaCheck($status === 403, 'Unexpected authorization rejection.');
        return;
    } catch (HttpExceptionInterface $error) {
        mediaCheck($error->getStatusCode() === $status, 'Unexpected review media HTTP status.');
        return;
    }
    throw new RuntimeException('Review media unexpectedly allowed.');
}

$id = bin2hex(random_bytes(16));
$written = [];
$put = function ($disk, string $path, string $bytes, array $options = []) use (&$written): void {
    mediaCheck(!$disk->exists($path), 'Probe collision.');
    $written[] = [$disk, $path];
    mediaCheck($disk->put($path, $bytes, $options), 'Probe write failed.');
};
$anonymous = function (string $disk, string $path): int {
    $config = config('filesystems.disks.'.$disk);

    return Http::timeout(10)->get(rtrim($config['endpoint'], '/').'/'.$config['bucket'].'/'.$path)->status();
};
$originalConfig = config('filesystems.disks.private_reviews');
$originalEnvironment = app()->environment();
$sessionDriver = config('session.driver');
config(['session.driver' => 'array']);

try {
    $catalog = Storage::disk('s3');
    foreach (['products' => 200, 'banners' => 200, 'posts' => 403, 'categories' => 200, 'reviews' => 403] as $prefix => $expected) {
        $path = $prefix.'/storefront-probe-'.$id.'.txt';
        $put($catalog, $path, 'temporary storefront probe');
        mediaCheck($anonymous('s3', $path) === $expected, 'Unexpected anonymous access for '.$prefix.'.');
    }

    $exportPath = 'exports/storefront-probe-'.$id.'.txt';
    $put(Storage::disk('private_exports'), $exportPath, 'temporary private export probe');
    mediaCheck($anonymous('private_exports', $exportPath) === 403, 'Anonymous exports access is enabled.');

    $private = PrivateReviewStorage::disk();
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j9e0AAAAASUVORK5CYII=', true);
    $path = 'reviews/storefront-probe-'.$id.'.png';
    $legacyOnly = 'reviews/legacy-only-'.$id.'.png';
    $wrongMime = 'reviews/wrong-mime-'.$id.'.png';
    $put($private, $path, $png, ['ContentType' => 'image/png']);
    $put($catalog, $legacyOnly, $png, ['ContentType' => 'image/png']);
    $put($private, $wrongMime, 'not an image', ['ContentType' => 'text/plain']);
    mediaCheck($anonymous('private_reviews', $path) === 403, 'Anonymous review bucket access is enabled.');

    // Customer review photos use the same private bucket: re-encoded, never anonymously readable, removable.
    $photos = app(\App\Services\StorefrontImage::class);
    $stored = $photos->storeReview(\Illuminate\Http\UploadedFile::fake()->image('probe.jpg', 640, 480));
    $written[] = [$private, $stored];
    mediaCheck(preg_match('#^reviews/[0-9a-f-]{36}\.jpg$#D', $stored) === 1 && $private->exists($stored), 'Review photo was not stored in the private bucket.');
    mediaCheck($anonymous('private_reviews', $stored) === 403, 'Stored review photo is anonymously readable.');
    mediaCheck(str_starts_with((string) $private->get($stored), "\xFF\xD8"), 'Stored review photo was not re-encoded as JPEG.');
    $photos->deleteReview([$stored]);
    mediaCheck(!$private->exists($stored), 'Review photo cleanup failed.');

    // Exercise the real controller and policy with in-memory users; no DB fixtures or sessions are saved.
    $review = (new Review())->forceFill(['image_paths' => [$path, $legacyOnly, $wrongMime, 'products/other.png']]);
    $read = fn (int $index) => app(ReviewImageController::class)($review, $index);
    Auth::forgetGuards();
    expectMediaRejection(fn () => $read(0), 403);
    foreach (['customer' => true, 'staff' => false, 'admin' => false] as $role => $active) {
        Auth::guard('web')->setUser((new User())->forceFill(['role' => $role, 'is_active' => $active]));
        expectMediaRejection(fn () => $read(0), 403);
    }
    foreach (['admin', 'staff'] as $role) {
        Auth::guard('web')->setUser((new User())->forceFill(['role' => $role, 'is_active' => true]));
        $response = $read(0);
        mediaCheck($response->getStatusCode() === 200 && $response->headers->get('Content-Type') === 'image/png', 'Backoffice image could not be read.');
        $cache = (string) $response->headers->get('Cache-Control');
        mediaCheck(str_contains($cache, 'private') && str_contains($cache, 'no-store') && $response->headers->get('X-Content-Type-Options') === 'nosniff', 'Private image headers missing.');
        ob_start();
        try {
            $response->sendContent();
            mediaCheck(ob_get_contents() === $png, 'Image bytes do not match the private object.');
        } finally {
            ob_end_clean();
        }
    }
    foreach ([1, 2, 3, 4] as $index) {
        expectMediaRejection(fn () => $read($index), 404);
    }

    $expectInvalid = function (array $override) use ($originalConfig): void {
        config(['filesystems.disks.private_reviews' => array_replace($originalConfig, $override)]);
        try {
            PrivateReviewStorage::bucket();
        } catch (RuntimeException) {
            return;
        }
        throw new RuntimeException('Unsafe review storage configuration accepted.');
    };
    foreach (['', config('filesystems.disks.s3.bucket'), config('filesystems.disks.private_exports.bucket')] as $bucket) {
        $expectInvalid(['bucket' => $bucket]);
    }
    app()->instance('env', 'production');
    foreach ([null, config('filesystems.disks.s3.key'), config('filesystems.disks.private_exports.key')] as $key) {
        $expectInvalid(['key' => $key]);
    }
    $expectInvalid(['key' => 'fixture-dedicated-review-key', 'secret' => null]);
    config(['filesystems.disks.private_reviews' => array_replace($originalConfig, ['key' => 'fixture-dedicated-review-key', 'secret' => 'fixture-placeholder'])]);
    mediaCheck(PrivateReviewStorage::bucket() === $originalConfig['bucket'], 'Distinct production configuration rejected.');
} finally {
    app()->instance('env', $originalEnvironment);
    config(['filesystems.disks.private_reviews' => $originalConfig, 'session.driver' => $sessionDriver]);
    Auth::forgetGuards();
    $cleanupFailed = false;
    foreach ($written as [$disk, $path]) {
        try {
            $cleanupFailed = !$disk->delete($path) || $cleanupFailed;
        } catch (Throwable) {
            $cleanupFailed = true;
        }
    }
    mediaCheck(!$cleanupFailed, 'Could not remove all media probes.');
}

echo "PASS: catalog access, private reviews/CSV, review policy, no-store, no public fallback, production config guards and fixture cleanup\n";
