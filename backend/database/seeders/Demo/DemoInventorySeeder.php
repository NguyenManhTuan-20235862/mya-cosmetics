<?php
namespace Database\Seeders\Demo;
use App\Models\{InventoryBatch,ShopSetting};
use App\Services\{InventoryService,SettingsService};
class DemoInventorySeeder extends DemoSeeder
{
    public function run(): void
    {
        $c=$this->context();$inventory=app(InventoryService::class);
        foreach(DemoContext::data('inventory') as $r){
            $variant=$c->ref('sku:'.$r['sku']);$received=$c->anchor->subDays($r['received_days_ago']);
            $c->once($r['key'],InventoryBatch::class,fn()=>$c->at($received,function()use($c,$r,$variant,$received,$inventory){
                $batch=$inventory->receive(['variant_id'=>$variant->id,'batch_code'=>$r['batch_code'],'mfg_date'=>$received->subDays(20)->toDateString(),'expiry_date'=>$c->anchor->addDays($r['expiry_days'])->toDateString(),'received_at'=>$received,'import_price'=>$r['import_price']],$r['quantity'],$c->admin->id,$r['operation_key']);
                foreach($r['movements'] as $m)$inventory->move($batch,$m['change'],$m['reason'],$m['note'],$c->admin->id,$m['key']);
                return $batch->refresh();
            }),['variant_id'=>$variant->id,'batch_code'=>$r['batch_code']]);
        }
        // Initialize only missing settings; do not overwrite the owner's configuration.
        $missing=array_filter(DemoContext::data('settings'),fn($v,$key)=>!ShopSetting::whereKey($key)->exists(),ARRAY_FILTER_USE_BOTH);
        if($missing)app(SettingsService::class)->save($c->admin,array_replace(app(SettingsService::class)->read(),$missing));
    }
}
