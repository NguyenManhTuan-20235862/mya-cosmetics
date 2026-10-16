<?php
require __DIR__.'/../vendor/autoload.php';$app=require __DIR__.'/../bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('local'))throw new RuntimeException('Local only.');
use App\Models\{Banner,Category};
use Illuminate\Support\Facades\Storage;
if(in_array('--inventory',$argv,true)){
    echo json_encode(Category::with(['parent'])->orderBy('id')->get()->map(fn($c)=>['id'=>$c->id,'name'=>$c->name,'slug'=>$c->slug,'active'=>$c->is_active,'parent_id'=>$c->parent_id,'active_banners'=>Banner::where('position','category')->where('category_id',$c->id)->where('is_active',true)->count()]),JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";exit;
}
$rows=json_decode(file_get_contents(database_path('seeders/CategoryBanners/banners.json')),true,512,JSON_THROW_ON_ERROR);$paths=[];$parents=0;$children=0;
foreach($rows as $row){
    $category=Category::visibleOnStorefront()->where('slug',$row['category_slug'])->firstOrFail();
    $banners=Banner::where('position','category')->where('category_id',$category->id)->where('is_active',true)->get();
    if($banners->count()!==1)throw new RuntimeException('Expected one active banner: '.$category->name);
    $b=$banners->first();$payload=app(\App\Services\PublicBanner::class)->forPlacement('category',$category);
    if(!$payload || $payload['id']!==(string)$b->id || !Storage::disk('s3')->exists($b->image_path))throw new RuntimeException('Missing banner payload/image: '.$category->name);
    if($b->mobile_image_path && !Storage::disk('s3')->exists($b->mobile_image_path))throw new RuntimeException('Missing mobile image: '.$category->name);
    if(in_array($b->image_path,$paths,true))throw new RuntimeException('Two categories share the same banner image.');
    $paths[]=$b->image_path;$category->parent_id===null ? $parents++ : $children++;
    echo $category->name.' => '.$b->id.' ('.Storage::disk('s3')->size($b->image_path)." bytes)\n";
}
echo "PASS: {$parents} parent + {$children} child categories; unique active banner images, S3 objects and API mappings.\n";
