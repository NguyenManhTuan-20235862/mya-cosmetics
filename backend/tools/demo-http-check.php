<?php
if (!is_file(__DIR__.'/../database/seeders/Demo/DemoContext.php')) { fwrite(STDERR, "Legacy demo fixtures were removed. Use php artisan db:seed for admin and categories.\n"); exit(1); }
// Public HTTP/media integration only. Does not create carts or modify customer/business records.
require __DIR__.'/../vendor/autoload.php';$app=require __DIR__.'/../bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Database\Seeders\Demo\DemoContext;
use Illuminate\Support\Facades\Http;
DemoContext::guard();
$products=Http::acceptJson()->timeout(30)->get('http://nginx/api/v1/products',['q'=>'demo','per_page'=>12]);
if(!$products->successful() || count($products->json('data'))!==12 || $products->json('meta.total')<30)throw new RuntimeException('Public demo catalog pagination failed.');
$detail=Http::acceptJson()->timeout(30)->get('http://nginx/api/v1/products/demo-product-01');
if(!$detail->successful() || count($detail->json('data.gallery'))!==2)throw new RuntimeException('Demo product detail/gallery failed.');
$home=Http::timeout(55)->get('http://frontend:3000');if(!$home->successful() || !str_contains($home->body(),'[DEMO]'))throw new RuntimeException('Live home did not render demo catalog.');
$page=Http::timeout(55)->get('http://frontend:3000/products/demo-product-01');if(!$page->successful() || !str_contains($page->body(),'detail-gallery'))throw new RuntimeException('Live detail did not render gallery.');
$image=$detail->json('data.gallery.0.url');$path=parse_url($image,PHP_URL_PATH);$bucket=rtrim('/'.config('filesystems.disks.s3.bucket'),'/').'/';
if(!str_starts_with($path,$bucket))throw new RuntimeException('Unexpected local image path.');
$optimized=Http::withHeaders(['Accept'=>'image/webp'])->timeout(55)->get('http://frontend:3000/_next/image',['url'=>'/media/'.substr($path,strlen($bucket)),'w'=>384,'q'=>75]);
$size=$optimized->successful() ? getimagesizefromstring($optimized->body()):false;
if(!$size || $size[0]!==384 || $size['mime']!=='image/webp')throw new RuntimeException('MinIO demo image optimizer failed.');
echo "PASS: live HTTP catalog pagination, detail/gallery, homepage SSR, detail SSR and 384px WebP image.\n";
