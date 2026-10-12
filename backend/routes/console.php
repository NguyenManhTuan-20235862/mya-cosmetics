<?php
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
Artisan::command('storage:initialize', function () {
    if (!app()->environment('local') || parse_url(config('filesystems.disks.s3.endpoint'), PHP_URL_HOST) !== 'minio') {
        throw new RuntimeException('This command initializes local MinIO only.');
    }
    $client = Storage::disk('s3')->getClient();
    $bucket = config('filesystems.disks.s3.bucket');
    if (!$client->doesBucketExistV2($bucket)) { $client->createBucket(['Bucket' => $bucket]); }
    $exports = config('filesystems.disks.private_exports.bucket');
    if ($exports === $bucket) { throw new RuntimeException('Export bucket must differ from catalog image bucket.'); }
    if (!$client->doesBucketExistV2($exports)) { $client->createBucket(['Bucket' => $exports]); }
    $this->info('Local image and private export buckets are ready.');
})->purpose('Initialize the local MinIO bucket');
