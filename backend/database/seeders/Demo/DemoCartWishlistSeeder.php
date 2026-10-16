<?php
namespace Database\Seeders\Demo;
use App\Models\{Cart,CartItem,User};
use Illuminate\Support\Facades\DB;
class DemoCartWishlistSeeder extends DemoSeeder
{
    public function run(): void
    {
        $c=$this->context();
        foreach(DemoContext::data('carts') as $r){
            $id=DemoContext::uuid($r['key']);
            $owner=$r['customer'] ? ['user_id'=>$c->ref($r['customer'])->id]:['session_id'=>hash('sha256',$c->guest((int)substr($r['key'],5)-8))];
            $c->once($r['key'],Cart::class,function()use($c,$r,$id,$owner){
                $cart=$c->insert(Cart::class,['id'=>$id]+$owner);
                // Fixtures include stopped/over-stock lines deliberately: existing carts may become invalid.
                foreach($r['items'] as $item)$c->insert(CartItem::class,['cart_id'=>$cart->id,'variant_id'=>$c->ref('sku:'.$item['sku'])->id,'quantity'=>$item['quantity']]);
                return $cart;
            },$owner);
        }
        $groups=collect(DemoContext::data('wishlist'))->groupBy('customer');
        foreach($groups as $key=>$rows){
            // Track the one-time pivot operation against its customer; subsequent seeds preserve edits/removals.
            $user=$c->ref($key);
            $c->once('wishlist:'.$key,User::class,function()use($c,$rows,$user){
                $user->wishlistProducts()->syncWithoutDetaching($rows->map(fn($r)=>$c->ref($r['product'])->id)->all());return $user;
            },['id'=>-1],false);
        }
    }
}
