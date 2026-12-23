<?php

namespace App\Http\Controllers;

use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\PublicCheckout;
use App\Services\StoreIntegration\{StoreCheckout,StoreClient};
use Illuminate\Support\Facades\{DB,Schema};
use App\Services\StorefrontOrderLines;
use App\Services\StorefrontSession;
use Illuminate\Http\Request;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly StorefrontSession $session,
        private readonly PublicCheckout $checkout,
        private readonly StorefrontOrderLines $lines,
        private readonly StoreCheckout $storeCheckout,
    ) {}

    private function orderData(Request $request, Order $order): array
    {
        return (new OrderResource($order, $this->lines))->resolve($request);
    }

    public function quote(Request $r)
    {
        return ['data' => StoreClient::enabled()?$this->storeCheckout->quote($r):$this->checkout->quote($r)];
    }

    public function checkout(Request $r)
    {
        if(StoreClient::enabled())return response()->json(['data'=>$this->storeCheckout->create($r)],201);
        return response()->json(['data' => $this->orderData($r, $this->checkout->create($r))], 201);
    }

    public function checkoutResult(Request $r, string $key)
    {
        if(Schema::hasTable('store_checkout_requests')&&($order=$this->storeCheckout->result($r,$key)))return ['data'=>$order];
        return ['data' => $this->orderData($r, $this->checkout->result($r, $key))];
    }

    public function order(Request $r, string $id)
    {

        if(Schema::hasTable('store_checkout_requests')&&($order=$this->storeCheckout->owned($r,$id)))return ['data'=>$order];
        return ['data' => $this->orderData($r, $this->checkout->owned($r, $id))];
    }

    public function areas(Request $r){
        if(!StoreClient::enabled())return ['data'=>['enabled'=>false]];
        $data=StoreCheckout::areas();return ['data'=>['enabled'=>true,'version'=>$data['version'],'provinces'=>$data['provinces'],'wards'=>$data['wards']]];
    }
    public function cancel(Request $r,string $id){abort_unless(StoreClient::enabled(),503,'Tích hợp đang tạm dừng.');return ['data'=>$this->storeCheckout->cancel($r,$id)];}
    public function orders(Request $r)
    {
        $r->validate(['page' => 'nullable|integer|min:1|max:100000']);
        $user=$this->session->customer($r,true);
        if(Schema::hasTable('store_checkout_requests')){
            $legacy=DB::table('orders')->where('user_id',$user->id)->selectRaw("id::text as id,created_at,'legacy' as source");
            $mapped=DB::table('store_checkout_requests')->where('user_id',$user->id)->where('state','CONFIRMED')->selectRaw("origin_order_id::text as id,created_at,'store' as source");
            $p=DB::query()->fromSub($legacy->unionAll($mapped),'all_orders')->orderByDesc('created_at')->orderBy('id')->paginate(10);
            return ['data'=>$p->getCollection()->map(fn($row)=>$row->source==='store'?$this->storeCheckout->owned($r,$row->id):$this->orderData($r,Order::findOrFail($row->id)))->all(),'meta'=>['page'=>$p->currentPage(),'last_page'=>$p->lastPage(),'total'=>$p->total(),'per_page'=>10]];
        }
        $p = $user->orders()->with(['items', 'statusHistory'])->orderByDesc('created_at')->orderBy('id')->paginate(10);

        return [
            'data' => $p->getCollection()->map(fn (Order $order) => $this->orderData($r, $order))->all(),
            'meta' => [
                'page' => $p->currentPage(),
                'last_page' => $p->lastPage(),
                'total' => $p->total(),
                'per_page' => 10,
            ],
        ];
    }
}
