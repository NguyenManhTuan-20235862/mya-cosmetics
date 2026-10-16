<?php
require __DIR__.'/../vendor/autoload.php';$app=require __DIR__.'/../bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('local') || parse_url(config('filesystems.disks.s3.endpoint'),PHP_URL_HOST)!=='minio')throw new RuntimeException('Local MinIO only.');
use Illuminate\Support\Facades\{Http,Storage};
$id=bin2hex(random_bytes(16));$written=[];
try{
    foreach(['products'=>200,'banners'=>200,'posts'=>200,'categories'=>200,'reviews'=>403] as $prefix=>$expected){
        $path=$prefix.'/storefront-probe-'.$id.'.txt';$disk=Storage::disk('s3');if($disk->exists($path))throw new RuntimeException('Probe collision');
        $disk->put($path,'temporary storefront probe');$written[]=[$disk,$path];
        $response=Http::timeout(10)->get(rtrim(config('filesystems.disks.s3.endpoint'),'/').'/'.config('filesystems.disks.s3.bucket').'/'.$path);
        if($response->status()!==$expected)throw new RuntimeException('Unexpected anonymous status for '.$prefix.': '.$response->status());
    }
    $disk=Storage::disk('private_exports');$path='exports/storefront-probe-'.$id.'.txt';$disk->put($path,'temporary private export probe');$written[]=[$disk,$path];
    $response=Http::timeout(10)->get(rtrim(config('filesystems.disks.private_exports.endpoint'),'/').'/'.config('filesystems.disks.private_exports.bucket').'/'.$path);
    if($response->status()!==403)throw new RuntimeException('Anonymous exports access is enabled.');
    echo "PASS: anonymous reads for products/banners/posts/categories only; reviews and CSV denied; probes removed\n";
}finally{foreach($written as [$disk,$path])$disk->delete($path);}
