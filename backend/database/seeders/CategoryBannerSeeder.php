<?php
namespace Database\Seeders;

use App\Models\{AuditLog,Banner,Category,User};
use App\Services\{AuditService,StorefrontImage};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\{DB,Storage};

/** Local, create-only illustrated category banners; reruns preserve admin edits. */
class CategoryBannerSeeder extends Seeder
{
    public const VERSION='category-banners-v1';
    public function run(): void
    {
        if(!app()->environment('local') || parse_url(config('filesystems.disks.s3.endpoint'),PHP_URL_HOST)!=='minio')throw new \RuntimeException('Category banner examples require local Docker/MinIO.');
        $directory=database_path('seeders/CategoryBanners');
        $rows=json_decode(file_get_contents($directory.'/banners.json'),true,512,JSON_THROW_ON_ERROR);
        $categories=Category::visibleOnStorefront()->get()->keyBy('slug');
        $prepared=[];
        foreach($rows as $row){
            if(!isset($categories[$row['category_slug']]))throw new \RuntimeException('Missing/hidden category: '.$row['category_slug']);
            foreach(array_filter([$row['image'],$row['mobile_image']??null]) as $file){
                if(!preg_match('/^[a-z0-9-]+\.png$/D',$file) || !is_file($directory.'/assets/'.$file))throw new \RuntimeException('Missing/invalid banner asset: '.$file);
                $prepared[$file]??=app(StorefrontImage::class)->optimize(file_get_contents($directory.'/assets/'.$file));
            }
        }
        $actor=User::where('role','admin')->where('is_active',true)->firstOrFail();
        $disk=Storage::disk('s3');$created=0;$kept=0;
        DB::transaction(function()use($rows,$categories,$prepared,$actor,$disk,&$created,&$kept){
            DB::statement('LOCK TABLE banners IN SHARE ROW EXCLUSIVE MODE');
            foreach($rows as $row){
                $category=$categories[$row['category_slug']];$scope=self::VERSION.':'.$row['category_slug'];
                $registry=AuditLog::where('action','category-banner.seed.created')->where('changes->scope',$scope)->latest('id')->first();
                if(($registry && Banner::whereKey($registry->entity_id)->exists()) || Banner::where('position','category')->where('category_id',$category->id)->where('is_active',true)->exists()){
                    $kept++;$this->command?->line('Kept existing banner: '.$category->name);continue;
                }
                $upload=function(string $file)use($prepared,$disk):string{
                    $image=$prepared[$file];$path='banners/'.self::VERSION.'/'.pathinfo($file,PATHINFO_FILENAME).'-'.substr(hash('sha256',$image['bytes']),0,16).'.'.$image['extension'];
                    if(!$disk->exists($path) && !$disk->put($path,$image['bytes'],['visibility'=>'private','ContentType'=>$image['mime'],'CacheControl'=>'public,max-age=31536000,immutable']))throw new \RuntimeException('Cannot upload '.$file);
                    return $path;
                };
                $banner=Banner::create(['title'=>$row['title'],'position'=>'category','category_id'=>$category->id,
                    'image_path'=>$upload($row['image']),'mobile_image_path'=>empty($row['mobile_image'])?null:$upload($row['mobile_image']),
                    'image_alt'=>$row['alt'],'link_url'=>null,'is_active'=>true]);
                app(AuditService::class)->record($actor,'category-banner.seed.created',$banner,['scope'=>$scope]);
                $created++;$this->command?->line('Created banner: '.$category->name);
            }
        });
        $this->command?->info("Category banners: {$created} created; {$kept} existing banners preserved.");
    }
}
