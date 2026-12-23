<?php
require __DIR__.'/../vendor/autoload.php';$app=require __DIR__.'/../bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\App\Services\StoreOwnedWrites::assertLocal('legacy data tool');
if(!app()->environment('local'))throw new RuntimeException('Local only.');
use App\Models\{Category,Product,User};
use Illuminate\Support\Facades\{DB,Storage,Gate};
function categoryCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$uploaded=null;$formImages=[];
Category::creating(function($record)use(&$formImages){if($record->image_path)$formImages[]=$record->image_path;});
DB::beginTransaction();
try{
    $suffix=bin2hex(random_bytes(6));
    $parent=Category::create(['name'=>'Category parent probe','slug'=>'parent-'.$suffix,'is_active'=>true]);
    $child=Category::create(['name'=>'Category child probe','slug'=>'child-'.$suffix,'parent_id'=>$parent->id,'is_active'=>true]);
    $catalog=app(\App\Services\PublicCatalog::class);
    $product=Product::create(['name'=>'Category product probe','slug'=>'category-product-'.$suffix,'category_id'=>$child->id,'is_active'=>true]);
    $product->variants()->create(['sku'=>'CATEGORY-'.$suffix,'name'=>'Default','price'=>100000,'is_active'=>true]);
    categoryCheck(collect($catalog->products(['category'=>$parent->slug])['data'])->contains('id',$product->id),'Parent filter omitted child products.');
    try{Category::create(['name'=>'Invalid grandchild','slug'=>'grandchild-'.$suffix,'parent_id'=>$child->id]);throw new RuntimeException('Grandchild accepted.');}catch(\Illuminate\Validation\ValidationException){}
    try{$parent->parent_id=$child->id;$parent->save();throw new RuntimeException('Parent with children moved.');}catch(\Illuminate\Validation\ValidationException){$parent->refresh();}
    try{$parent->delete();throw new RuntimeException('Parent deletion accepted.');}catch(\Illuminate\Validation\ValidationException){}
    DB::statement('SAVEPOINT category_depth');
    try{DB::table('categories')->insert(['name'=>'Raw grandchild','slug'=>'raw-'.$suffix,'parent_id'=>$child->id]);throw new RuntimeException('Raw SQL grandchild accepted.');}
    catch(\Illuminate\Database\QueryException $e){categoryCheck($e->getCode()==='23514','Unexpected DB depth error.');}
    finally{DB::statement('ROLLBACK TO SAVEPOINT category_depth');}
    DB::statement('SAVEPOINT category_delete');
    try{DB::table('categories')->where('id',$parent->id)->delete();throw new RuntimeException('Raw parent delete accepted.');}
    catch(\Illuminate\Database\QueryException $e){categoryCheck($e->getCode()==='23503','Unexpected DB delete error.');}
    finally{DB::statement('ROLLBACK TO SAVEPOINT category_delete');}
    $parent->update(['is_active'=>false]);
    categoryCheck(!collect($catalog->categories())->contains('id',(string)$child->id),'Inactive parent leaked child navigation.');
    categoryCheck(!$catalog->available()->whereKey($product->id)->exists(),'Inactive parent leaked child product.');
    $parent->update(['is_active'=>true]);
    $image=imagecreatetruecolor(8,8);ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);
    $file=\Illuminate\Http\UploadedFile::fake()->createWithContent('category.png',$bytes);
    $uploaded=app(\App\Services\StorefrontImage::class)->store($file,'categories');
    $proxy=\Illuminate\Support\Facades\Http::timeout(45)->get('http://frontend:3000/media/'.$uploaded);
    categoryCheck($proxy->successful() && str_starts_with($proxy->header('Content-Type'),'image/'),'Frontend category image proxy failed.');
    $child->update(['image_path'=>$uploaded,'image_alt'=>'Category image probe']);
    $payload=$catalog->category($child);
    categoryCheck(Storage::disk('s3')->exists($uploaded) && str_contains($payload['image']['url'],$uploaded) && $payload['image']['alt_text']==='Category image probe','Image upload/API mapping failed.');
    $child->update(['image_alt'=>null]);categoryCheck($catalog->category($child)['image']['alt_text']===$child->name,'Image alt fallback failed.');
    categoryCheck($catalog->category($parent)['image']['url']==='/images/product-placeholder.svg','Missing image fallback failed.');
    $panel=\Filament\Facades\Filament::getPanel('admin');\Filament\Facades\Filament::setCurrentPanel($panel);\Filament\Facades\Filament::bootCurrentPanel();
    \Livewire\Livewire::actingAs(User::where('role','admin')->where('is_active',true)->firstOrFail());
    $ui=\Livewire\Livewire::test(\App\Filament\Resources\CategoryResource\Pages\ManageCategory::class);
    categoryCheck($ui->instance()->activeTab==='parents','Default parent tab failed.');
    $ui->call('showChildren',$parent->id);
    categoryCheck($ui->instance()->activeTab==='children' && (string)$ui->instance()->tableFilters['parent_id']['value']===(string)$parent->id,'Child tab parent filter failed.');
    $rows=$ui->instance()->getTableRecords()->items();categoryCheck(count($rows)===1 && $rows[0]->id===$child->id,'Child table included wrong branch.');
    $ui->call('mountAction','create')->set('mountedActions.0.data',[
        'name'=>'Form child probe','slug'=>'form-child-'.$suffix,'parent_id'=>$parent->id,'sort_order'=>0,'is_active'=>true,
    ])->call('callMountedAction');
    categoryCheck($ui->instance()->getErrorBag()->isEmpty(),'Child create form validation: '.json_encode($ui->instance()->getErrorBag()->toArray()));
    categoryCheck(Category::where('slug','form-child-'.$suffix)->where('parent_id',$parent->id)->exists(),'Child form failed to save parent.');
    $ui->set('activeTab','parents');categoryCheck(empty($ui->instance()->tableFilters['parent_id']['value']),'Switching back kept child filter.');
    $ui->call('mountAction','create')->set('mountedActions.0.data',[
        'name'=>'Form parent probe','slug'=>'form-parent-'.$suffix,'sort_order'=>0,'is_active'=>true,
    ])->set('mountedActions.0.data.image_path',[\Illuminate\Http\UploadedFile::fake()->image('parent.png',8,8)])->call('callMountedAction');
    categoryCheck($ui->instance()->getErrorBag()->isEmpty() && Category::where('slug','form-parent-'.$suffix)->whereNull('parent_id')->exists(),'Parent form failed.');
    $created=Category::where('slug','form-parent-'.$suffix)->firstOrFail();
    categoryCheck($created->image_path && Storage::disk('s3')->exists($created->image_path),'Filament image upload did not save.');
    $staff=User::where('role','staff')->where('is_active',true)->firstOrFail();
    categoryCheck(Gate::forUser($staff)->allows('view',$child) && !Gate::forUser($staff)->allows('update',$child),'Staff catalog permissions changed.');
    echo "PASS: two-level model/DB constraints, deletion restriction, parent filtering, inactive branch hidden, S3 upload/frontend proxy/API/alt/placeholder, Filament tabs/filter/forms, staff read-only. Fixtures rolled back.\n";
}finally{DB::rollBack();foreach(array_filter([$uploaded,...$formImages]) as $path)Storage::disk('s3')->delete($path);}
