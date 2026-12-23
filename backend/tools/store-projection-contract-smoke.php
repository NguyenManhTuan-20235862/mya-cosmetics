<?php
// Pure synthetic contract checks; no Laravel boot, env, database or HTTP.
require __DIR__.'/../app/Services/StoreIntegration/StoreRequestException.php';
require __DIR__.'/../app/Services/StoreIntegration/StoreProjection.php';
use App\Services\StoreIntegration\{StoreProjection, StoreRequestException};
function verify(bool $ok): void { if (!$ok) throw new RuntimeException('Projection contract assertion failed'); }
verify(StoreProjection::decimal('999999999999999999')==='999999999999999999');
verify(StoreProjection::compare('9007199254740993','9007199254740992')>0);
foreach ([1,'01','1.00','-1','1000000000000000000'] as $invalid) {
    try { StoreProjection::decimal($invalid); throw new RuntimeException('Invalid money accepted'); }
    catch (StoreRequestException $e) { verify($e->problemCode==='STORE_PROJECTION_INVALID'); }
}
$p=['storeProductId'=>'00000000-0000-4000-8000-000000000001','sku'=>'DEMO','version'=>'2','active'=>true,'name'=>'Fixture',
    'baseUnitName'=>'Unit','salePriceVnd'=>'9007199254740993','stockStatus'=>'low','categoryId'=>null,'categoryName'=>null,'brandId'=>null,'brandName'=>null,'images'=>[],
    'availableBase'=>99,'cost'=>12];
$out=StoreProjection::catalog($p);
verify($out['salePriceVnd']==='9007199254740993');
verify(!isset($out['cost'],$out['availableBase']));
verify(StoreProjection::catalogHash($out)===StoreProjection::catalogHash(array_reverse($out,true)));
$hash=StoreProjection::totalsHash(['subtotalVnd'=>'120000','discountVnd'=>'10000','shippingFeeVnd'=>'0','prepaidVnd'=>'0','totalVnd'=>'110000']);
verify($hash===hash('sha256','{"subtotalVnd":"120000","discountVnd":"10000","shippingFeeVnd":"0","prepaidVnd":"0","totalVnd":"110000"}'));
echo "Store projection pure contract checks passed\n";
