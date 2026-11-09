<?php

namespace App\Support;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class PrivateReviewStorage
{
    public static function bucket(): string
    {
        $review = config('filesystems.disks.private_reviews', []);
        $bucket = trim((string) ($review['bucket'] ?? ''));

        if ($bucket === '' || in_array($bucket, [
            trim((string) config('filesystems.disks.s3.bucket')),
            trim((string) config('filesystems.disks.private_exports.bucket')),
        ], true)) {
            throw new RuntimeException('Configure a distinct private AWS_REVIEW_BUCKET for review images.');
        }

        if (app()->environment('production')) {
            $key = trim((string) ($review['key'] ?? ''));
            if ($key === '' || trim((string) ($review['secret'] ?? '')) === '' || in_array($key, [
                trim((string) config('filesystems.disks.s3.key')),
                trim((string) config('filesystems.disks.private_exports.key')),
            ], true)) {
                throw new RuntimeException('Configure dedicated review storage credentials in production.');
            }
        }

        return $bucket;
    }

    public static function disk(): FilesystemAdapter
    {
        self::bucket();

        return Storage::disk('private_reviews');
    }
}
