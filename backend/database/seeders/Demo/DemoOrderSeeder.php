<?php
namespace Database\Seeders\Demo;
use App\Models\Order;
use App\Services\{OrderService,OrderStatusService};
use Illuminate\Support\{Arr,Facades\DB};

class DemoOrderSeeder extends DemoSeeder
{
    public function run(): void
    {
        $c=$this->context();$orders=DemoContext::data('orders');
        usort($orders,fn($a,$b)=>$b['days_ago']<=>$a['days_ago']);
        foreach($orders as $r){
            $key=DemoContext::uuid($r['key']);$created=$c->anchor->subDays($r['days_ago']);
            $c->once($r['key'],Order::class,function()use($c,$r,$key,$created){
                $input=Arr::only($r,['receiver_name','receiver_phone','receiver_email','province','district','ward','street','customer_note']);
                $input+=['idempotency_key'=>$key,'user_id'=>$r['customer'] ? $c->ref($r['customer'])->id:null,
                    'coupon_code'=>$r['coupon'],'shipping_fee'=>$r['shipping_pending'] ? 0:$r['shipping_fee'],
                    'items'=>array_map(fn($i)=>['variant_id'=>$c->ref('sku:'.$i['sku'])->id,'quantity'=>$i['quantity']],$r['items'])];
                $order=$c->at($created,fn()=>app(OrderService::class)->create($c->admin,$input));
                if($r['shipping_pending'])$order->forceFill(['shipping_fee_status'=>'pending'])->save(); // Initial demo state only; money already calculated by the service.
                $path=match($r['status']){
                    'new'=>[], 'confirmed'=>['confirmed'], 'packing'=>['confirmed','packing'],
                    'shipping'=>['confirmed','packing','shipping'], 'delivered'=>['confirmed','packing','shipping','delivered'],
                    'returned'=>['confirmed','packing','shipping','delivered','returned'],
                    'cancelled'=>$r['cancel_after_confirm'] ? ['confirmed','cancelled']:['cancelled'],
                    default=>throw new \RuntimeException('Unsupported demo status'),
                };
                foreach($path as $i=>$next){
                    $extra=['reason'=>'Tình huống demo, không giao hàng thực.','received_all'=>true,'carrier'=>'DemoDelivery','tracking_code'=>'DEMO-'.strtoupper($r['key'])];
                    $order=$c->at($created->addDays($i+1),fn()=>app(OrderStatusService::class)->transition($c->admin,$order->id,$order->status,$next,$extra));
                }
                $c->at($order->updated_at->toImmutable(),fn()=>app(OrderService::class)->note($c->admin,$order->id,'[DEMO] '.$r['key'].' — dữ liệu hư cấu; không liên hệ/giao hàng.'));
                if(!$r['customer']){
                    $number=((int)substr($r['key'],6))%2+1;
                    DB::table('guest_order_access')->insert(['order_id'=>$order->id,'secret_hash'=>hash('sha256',$c->guest($number)),'expires_at'=>$c->anchor->addDays(30)]);
                }
                return $order->refresh();
            },['idempotency_key'=>$key]);
        }
    }
}
