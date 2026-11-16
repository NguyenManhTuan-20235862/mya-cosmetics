<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

class StorefrontSession
{
    public function customer(Request $r, bool $required = false): ?User
    {
        $u = $r->user();
        if ($u) {
            abort_unless($u->is_active && $u->role === 'customer', 403, 'Chỉ tài khoản khách hàng được dùng chức năng này.');
        }
        if ($required) {
            abort_unless($u, 401, 'Vui lòng đăng nhập.');
        }

        return $u;
    }

    private function existingSecret(Request $r): ?string
    {
        $secret = $r->attributes->get('storefront_secret', $r->cookie('mya_guest'));

        return is_string($secret) && preg_match('/^[a-f0-9]{64}$/D', $secret) ? $secret : null;
    }

    public function secret(Request $r): string
    {
        $secret = $this->existingSecret($r);
        if ($secret === null) {
            // Concurrent first writes share the established CSRF session, even
            // before either response can set the guest cookie in the browser.
            $secret = $r->hasSession()
                ? hash_hmac('sha256', 'storefront-guest:'.$r->session()->getId(), config('app.key'))
                : bin2hex(random_bytes(32));
            Cookie::queue(cookie('mya_guest', $secret, 60 * 24 * 30, '/', config('session.domain'), config('session.secure', false), true, false, 'lax'));
        }
        $r->attributes->set('storefront_secret', $secret);

        return $secret;
    }

    public function principal(Request $r): string
    {
        $u = $this->customer($r);

        return hash('sha256', $u ? 'user:'.$u->id : 'guest:'.$this->secret($r));
    }

    /** Reading an empty cart must not allocate a guest identity or persist a cart. */
    public function findCart(Request $r, bool $lock = false): ?Cart
    {
        $u = $this->customer($r);
        $secret = $u ? null : $this->existingSecret($r);
        if (! $u && $secret === null) {
            return null;
        }
        $hash = $u ? null : hash('sha256', $secret);
        if ($lock) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['cart:'.($u ? 'user:'.$u->id : $hash)]);
        }
        $query = Cart::where($u ? ['user_id' => $u->id] : ['session_id' => $hash]);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    public function cart(Request $r): Cart
    {
        $u = $this->customer($r);
        $hash = $u ? null : hash('sha256', $this->secret($r));
        $key = $u ? ['user_id' => $u->id] : ['session_id' => $hash];
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['cart:'.($u ? 'user:'.$u->id : $hash)]);

        return Cart::firstOrCreate($key, $u ? ['session_id' => null] : ['user_id' => null]);
    }

    public function merge(Request $r, User $u): void
    {
        $secret = $this->existingSecret($r);
        if ($secret === null) {
            return;
        }
        DB::transaction(function () use ($r, $secret) {
            $hash = hash('sha256', $secret);
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['cart:'.$hash]);
            $guest = Cart::where('session_id', $hash)->first();
            if (! $guest) {
                return;
            }
            $target = $this->cart($r);
            $target = Cart::whereKey($target->id)->lockForUpdate()->firstOrFail();
            $guest = Cart::whereKey($guest->id)->lockForUpdate()->first();
            if (! $guest) {
                return;
            }
            $rows = $guest->items()->get();
            $count = $target->items()->count();
            foreach ($rows as $row) {
                $old = $target->items()->where('variant_id', $row->variant_id)->first();
                if (! $old && ++$count > 100) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['cart' => 'Hợp nhất vượt 100 SKU. Giỏ khách vẫn được giữ; hãy giảm giỏ rồi đăng nhập lại.']);
                }
                // Cap instead of rejecting: with a small per-SKU limit, a guest cart plus the account
                // cart often exceed it, and refusing the merge would block the login itself.
                $quantity = min(($old?->quantity ?? 0) + $row->quantity, (int) config('shop.max_quantity_per_sku'));
                CartItem::updateOrCreate(['cart_id' => $target->id, 'variant_id' => $row->variant_id], ['quantity' => $quantity]);
            }
            $guest->items()->delete();
            $guest->delete();
            $target->touch();
        }, 3);
        // The guest cart now belongs to the account; stop linking this device to the old guest key.
        $this->forgetGuest($r);
    }

    public function forgetGuest(Request $r): void
    {
        $r->attributes->remove('storefront_secret');
        Cookie::queue(Cookie::forget('mya_guest', '/', config('session.domain')));
    }
}
