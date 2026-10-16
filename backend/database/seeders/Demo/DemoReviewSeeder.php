<?php
namespace Database\Seeders\Demo;
use App\Models\Review;
use App\Http\Controllers\StorefrontController;
use App\Services\ReviewService;
use Illuminate\Http\Request;
class DemoReviewSeeder extends DemoSeeder
{
    public function run(): void
    {
        $c=$this->context();
        foreach(DemoContext::data('reviews') as $r){
            $order=$c->ref($r['order']);$product=$c->ref($r['product']);
            $c->once($r['key'],Review::class,fn()=>$c->at($order->delivered_at->toImmutable()->addHours(12),function()use($c,$r,$order,$product){
                $request=Request::create('/api/v1/customer/orders/'.$order->id.'/reviews','POST',['product_id'=>$product->id,'rating'=>$r['rating'],'content'=>$r['content']]);
                $request->setUserResolver(fn()=>$order->user);
                app(StorefrontController::class)->review($request,$order->id);
                $review=Review::where('order_id',$order->id)->where('product_id',$product->id)->firstOrFail();
                return $r['is_approved'] || $r['admin_reply'] ? app(ReviewService::class)->moderate($c->admin,$review->id,['is_approved'=>$r['is_approved'],'admin_reply'=>$r['admin_reply']]):$review;
            }),['order_id'=>$order->id,'product_id'=>$product->id,'user_id'=>$order->user_id]);
        }
    }
}
