<?php
namespace App\Services;
use App\Models\{Cart,CartItem,User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cookie,DB};
class StorefrontSession {
    public function customer(Request $r, bool $required=false): ?User {
        $u=$r->user();
        if($u) abort_unless($u->is_active && $u->role==='customer',403,'Chỉ tài khoản khách hàng được dùng chức năng này.');
        if($required) abort_unless($u,401,'Vui lòng đăng nhập.');
        return $u;
    }
    public function secret(Request $r): string {
        if($r->attributes->has('storefront_secret')) return $r->attributes->get('storefront_secret');
        $secret=$r->cookie('mya_guest');
        if(!is_string($secret) || !preg_match('/^[a-f0-9]{64}$/D',$secret)) {
            $secret=bin2hex(random_bytes(32));
            Cookie::queue(cookie('mya_guest',$secret,60*24*30,'/',config('session.domain'),config('session.secure',false),true,false,'lax'));
        }
        $r->attributes->set('storefront_secret',$secret);return $secret;
    }
    public function principal(Request $r): string { $u=$this->customer($r);return hash('sha256',$u ? 'user:'.$u->id : 'guest:'.$this->secret($r)); }
    public function cart(Request $r): Cart {
        $u=$this->customer($r);$hash=hash('sha256',$this->secret($r));
        $key=$u ? ['user_id'=>$u->id] : ['session_id'=>$hash];
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['cart:'.($u ? 'user:'.$u->id : $hash)]);
        return Cart::firstOrCreate($key,$u ? ['session_id'=>null] : ['user_id'=>null]);
    }
    public function merge(Request $r,User $u): void {
        DB::transaction(function()use($r,$u){
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['cart:'.hash('sha256',$this->secret($r))]);
            $target=$this->cart($r);$target=Cart::whereKey($target->id)->lockForUpdate()->firstOrFail();
            $guest=Cart::where('session_id',hash('sha256',$this->secret($r)))->lockForUpdate()->first();
            if(!$guest)return;
            $rows=$guest->items()->get();$count=$target->items()->count();
            foreach($rows as $row){$old=$target->items()->where('variant_id',$row->variant_id)->first();
                if(!$old && ++$count>100) throw \Illuminate\Validation\ValidationException::withMessages(['cart'=>'Hợp nhất vượt 100 SKU. Giỏ khách vẫn được giữ; hãy giảm giỏ rồi đăng nhập lại.']);
                $quantity=($old?->quantity ?? 0)+$row->quantity;
                if($quantity>999)throw \Illuminate\Validation\ValidationException::withMessages(['cart'=>'Hợp nhất vượt 999 sản phẩm/SKU. Giỏ khách vẫn được giữ.']);
                CartItem::updateOrCreate(['cart_id'=>$target->id,'variant_id'=>$row->variant_id],['quantity'=>$quantity]);
            }
            $guest->items()->delete();$guest->delete();$target->touch();
        },3);
    }
}
