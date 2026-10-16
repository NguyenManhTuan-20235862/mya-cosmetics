<?php
namespace Database\Seeders\Demo;
use App\Models\Coupon;
use App\Services\CouponService;
use Illuminate\Support\Arr;
class DemoCouponSeeder extends DemoSeeder
{
    public function run(): void
    {
        $c=$this->context();
        foreach(DemoContext::data('coupons') as $r)$c->once('coupon:'.$r['code'],Coupon::class,fn()=>app(CouponService::class)->save($c->admin,Arr::except($r,['start_days','end_days'])+['starts_at'=>$c->anchor->addDays($r['start_days']),'ends_at'=>$c->anchor->addDays($r['end_days'])]),['code'=>$r['code']]);
    }
}
