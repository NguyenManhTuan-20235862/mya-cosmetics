<?php
// Local integration checks. Test rows and uploaded objects are removed afterwards.
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!app()->environment('local'))throw new RuntimeException('Local only.');
use App\Models\{Banner,Category,User};
use App\Services\{PublicBanner,PublicCatalog,PublicContentCache};
use Illuminate\Support\Facades\{DB,Storage,Gate};
function checkBanner(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}

// Optional, temporary rows for visual verification against existing demo images.
if(($argv[1]??'')==='--visual'){
    $source=Banner::whereNotNull('image_path')->firstOrFail();
    $parent=Category::visibleOnStorefront()->whereNull('parent_id')->whereHas('children',fn($q)=>$q->where('is_active',true))->firstOrFail();
    $child=$parent->children()->where('is_active',true)->firstOrFail();
    checkBanner(!Banner::where('is_active',true)->where(fn($q)=>$q->where('position','products')->orWhere(fn($q)=>$q->where('position','category')->whereIn('category_id',[$parent->id,$child->id])))->exists(),'Visual check would replace an existing active banner; use empty placements only.');
    $ids=[];
    foreach([['products',null],['category',$parent->id],['category',$child->id]] as [$position,$id]){
        $b=Banner::create(['title'=>'[BANNER VISUAL CHECK]','position'=>$position,'category_id'=>$id,'image_path'=>$source->image_path,'image_alt'=>'Bộ sưu tập sắc màu Mya','link_url'=>'/products','sort_order'=>0,'is_active'=>true]);$ids[]=$b->id;
    }
    echo json_encode(['ids'=>$ids,'parent'=>$parent->slug,'child'=>$child->slug],JSON_UNESCAPED_UNICODE)."\n";exit;
}
if(($argv[1]??'')==='--cleanup'){
    foreach(explode(',',$argv[2]??'') as $id){if(ctype_digit($id))Banner::whereKey($id)->where('title','[BANNER VISUAL CHECK]')->first()?->delete();}
    echo "Temporary visual banners removed.\n";exit;
}
if(($argv[1]??'')==='--visual-mobile'){
    $banner=Banner::whereKey($argv[2]??null)->where('title','[BANNER VISUAL CHECK]')->firstOrFail();
    $path=\App\Models\ProductImage::whereNotNull('storage_path')->value('storage_path');
    $banner->update(['mobile_image_path'=>$path]);echo "Temporary mobile source: ".$path."\n";exit;
}

$paths=[];DB::beginTransaction();
try{
    $suffix=bin2hex(random_bytes(5));
    $parent=Category::create(['name'=>'Banner parent','slug'=>'banner-parent-'.$suffix,'is_active'=>true]);
    $child=Category::create(['name'=>'Banner child','slug'=>'banner-child-'.$suffix,'parent_id'=>$parent->id,'is_active'=>true]);
    $service=app(PublicBanner::class);$catalog=app(PublicCatalog::class);
    $make=fn(array $extra=[])=>Banner::create(array_replace(['title'=>'Banner probe','position'=>'category','category_id'=>$parent->id,'image_path'=>'banners/test-desktop.jpg','sort_order'=>0,'is_active'=>true],$extra));
    checkBanner($service->forPlacement('category',$child)===null,'Empty placement did not return null.');
    $first=$make();$replacement=$make();
    checkBanner(!$first->fresh()->is_active && $service->forPlacement('category',$parent)['id']===(string)$replacement->id,'New banner did not replace old banner.');
    $first->update(['is_active'=>true]);checkBanner(!$replacement->fresh()->is_active,'Reactivating an old banner did not switch off its replacement.');
    checkBanner($service->forPlacement('category',$parent)['mobile_image']===null,'Desktop fallback changed.');
    checkBanner(isset($catalog->storefront()['hero']['image']),'Existing home hero contract changed.');
    checkBanner($service->forPlacement('category',$child)===null,'Parent banner leaked into child placement.');
    $own=$make(['category_id'=>$child->id,'sort_order'=>100,'mobile_image_path'=>'banners/mobile.jpg','image_alt'=>'Mobile probe','link_url'=>'/products?test=1']);
    $payload=$service->forPlacement('category',$child);
    checkBanner($payload['id']===(string)$own->id && str_contains($payload['mobile_image'],'banners/mobile.jpg') && $payload['alt']==='Mobile probe' && $payload['link_url']==='/products?test=1','Own/mobile/link payload failed.');
    checkBanner($catalog->products(['category'=>$child->slug])['banner']['id']===(string)$own->id,'Products API did not include selected banner.');
    $own->update(['is_active'=>false]);checkBanner($service->forPlacement('category',$child)===null,'Disabled child inherited parent banner.');
    $own->update(['is_active'=>true]);checkBanner($first->fresh()->is_active,'Switching child banner affected parent.');
    DB::statement('SAVEPOINT banner_unique');
    try{DB::table('banners')->insert(['position'=>'category','category_id'=>$parent->id,'image_path'=>'banners/duplicate.jpg','is_active'=>true]);throw new RuntimeException('Raw duplicate active banner accepted.');}
    catch(\Illuminate\Database\QueryException $e){checkBanner($e->getCode()==='23505','Unexpected uniqueness error.');}
    finally{DB::statement('ROLLBACK TO SAVEPOINT banner_unique');}
    try{$make(['image_path'=>null]);throw new RuntimeException('Invalid banner save accepted.');}
    catch(\Illuminate\Database\QueryException){checkBanner($first->fresh()->is_active,'Failed activation switched off previous banner.');}
    $parent->update(['is_active'=>false]);checkBanner($service->forPlacement('category',$child)===null,'Inactive branch banner leaked.');$parent->update(['is_active'=>true]);
    foreach(['/products','/categories/son-moi?q=1','https://example.com/path',null] as $url)checkBanner(Banner::validLink($url),'Safe link rejected.');
    foreach(['javascript:alert(1)','//example.com','/\\example.com',"/foo\nbar",'https://user:pass@example.com'] as $url)checkBanner(!Banner::validLink($url),'Unsafe link accepted: '.$url);
    $own->update(['position'=>'products']);checkBanner($own->category_id===null && $service->forPlacement('category',$child)===null,'Placement change kept category.');
    $panel=\Filament\Facades\Filament::getPanel('admin');\Filament\Facades\Filament::setCurrentPanel($panel);\Filament\Facades\Filament::bootCurrentPanel();
    \Livewire\Livewire::actingAs(User::where('role','admin')->where('is_active',true)->firstOrFail());
    Banner::created(function($record)use(&$paths){if(str_starts_with($record->title??'','Form banner probe'))$paths=array_filter([$record->image_path,$record->mobile_image_path]);});
    $ui=\Livewire\Livewire::test(\App\Filament\Resources\BannerResource\Pages\ManageBanner::class);
    $ui->call('mountAction','create')->set('mountedActions.0.data',[
        'title'=>'Form banner probe '.$suffix,'position'=>'category','category_id'=>$parent->id,'is_active'=>true,'link_url'=>'/products','image_alt'=>'Form image',
    ])->set('mountedActions.0.data.image_path',[\Illuminate\Http\UploadedFile::fake()->image('desktop.png',8,8)])
      ->set('mountedActions.0.data.mobile_image_path',[\Illuminate\Http\UploadedFile::fake()->image('mobile.png',8,8)])->call('callMountedAction');
    checkBanner($ui->instance()->getErrorBag()->isEmpty(),'Banner form validation: '.json_encode($ui->instance()->getErrorBag()->toArray()));
    $created=Banner::where('title','Form banner probe '.$suffix)->firstOrFail();
    checkBanner($created->category_id===$parent->id && !$first->fresh()->is_active && count($paths)===2 && Storage::disk('s3')->exists($created->mobile_image_path),'Filament upload/target failed.');
    checkBanner(\App\Models\AuditLog::where('entity','banners')->where('entity_id',(string)$first->id)->where('action','updated')->whereJsonContains('changes->is_active',false)->exists(),'Automatic switch was not audited.');
    $html=$ui->html();checkBanner(!str_contains($html,'Cho phép dùng ở danh mục con') && !str_contains($html,'Lịch hiển thị'),'Removed banner controls still rendered.');
    $ui->call('mountAction','create')->set('mountedActions.0.data',[
        'title'=>'Invalid target','position'=>'category','category_id'=>null,'is_active'=>true,'link_url'=>'javascript:alert(1)',
    ])->call('callMountedAction');
    $keys=implode(',',array_keys($ui->instance()->getErrorBag()->toArray()));
    checkBanner(str_contains($keys,'category_id') && str_contains($keys,'link_url'),'Required category / URL validation missing.');
    $staff=User::where('role','staff')->where('is_active',true)->firstOrFail();checkBanner(!Gate::forUser($staff)->allows('create',Banner::class),'Staff banner permissions widened.');
    $filtered=\Livewire\Livewire::withQueryParams(['filters'=>['position'=>['value'=>'category'],'category_id'=>['value'=>(string)$child->id]]])->test(\App\Filament\Resources\BannerResource\Pages\ManageBanner::class);
    $filtered->call('mountAction','create');
    checkBanner(($filtered->instance()->mountedActions[0]['data']['position']??null)==='category' && (string)($filtered->instance()->mountedActions[0]['data']['category_id']??'')===(string)$child->id,'Category shortcut did not preselect target.');
    $categoryUi=\Livewire\Livewire::test(\App\Filament\Resources\CategoryResource\Pages\ManageCategory::class);
    $categoryUi->call('mountAction','edit',[],['table'=>true,'recordKey'=>(string)$parent->id]);
    $footer=$categoryUi->instance()->getMountedAction()?->getExtraModalFooterActions() ?? [];
    checkBanner(isset($footer['categoryBanners']) && $footer['categoryBanners']->getLabel()==='Quản lý banner của danh mục này','Category edit banner link missing.');
    parse_str(parse_url($footer['categoryBanners']->getUrl(),PHP_URL_QUERY),$linkQuery);
    checkBanner(($linkQuery['filters']['category_id']['value']??null)===(string)$parent->id,'Category link used wrong target.');
    echo "PASS: independent categories, active replacement/reactivation, failed-save rollback, DB uniqueness, API/mobile/link, uploads/validation/audit, category shortcut/defaults, staff permissions. DB rolled back.\n";
}finally{DB::rollBack();foreach($paths as $path)Storage::disk('s3')->delete($path);}
$cache=app(PublicContentCache::class);$old=$cache->remember('catalog',['banner_probe'=>$suffix],fn()=>'old');
DB::transaction(fn()=>$cache->invalidate('catalog'));
checkBanner($old==='old' && $cache->remember('catalog',['banner_probe'=>$suffix],fn()=>'new')==='new','Cache invalidation failed.');
echo "PASS: public cache invalidation.\n";
