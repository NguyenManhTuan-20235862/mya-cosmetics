<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ContactMessage;
use App\Models\Post;
use App\Models\Review;
use App\Models\User;
use App\Services\PublicCatalog;
use App\Services\PublicCheckout;
use App\Services\StorefrontSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StorefrontController extends Controller
{
    private function session(): StorefrontSession
    {
        return app(StorefrontSession::class);
    }

    private function user(Request $r): User
    {
        return $this->session()->customer($r, true);
    }

    private function profile(User $u): array
    {
        return ['id' => (string) $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone];
    }

    public function me(Request $r)
    {
        $u = $this->session()->customer($r);
        if (! $u) {
            return ['data' => null];
        }
        $u->loadCount(['orders', 'addresses', 'wishlistProducts']);

        return ['data' => $this->profile($u) + ['orders_count' => (int) $u->orders_count, 'addresses_count' => (int) $u->addresses_count, 'wishlist_count' => (int) $u->wishlist_products_count]];
    }

    public function register(Request $r)
    {
        abort_if($r->user(), 409, 'Hãy đăng xuất trước khi tạo tài khoản khác.');
        $v = $r->validate(['name' => 'required|string|max:150', 'email' => 'required|email|max:255|unique:users,email', 'password' => 'required|string|min:12|max:72|confirmed']);
        $u = DB::transaction(function () use ($r, $v) {
            $u = (new User)->forceFill(['name' => trim($v['name']), 'email' => strtolower(trim($v['email'])), 'password' => $v['password'], 'role' => 'customer', 'is_active' => true]);
            $u->save();
            Auth::guard('web')->login($u);
            try {
                $this->session()->merge($r, $u);
            } catch (\Throwable $e) {
                Auth::guard('web')->logout();
                throw $e;
            }

            return $u;
        });
        $r->session()->regenerate();

        return response()->json(['data' => $this->profile($u)], 201);
    }

    public function login(Request $r)
    {
        abort_if($r->user(), 409, 'Bạn đang đăng nhập. Hãy đăng xuất trước khi đổi tài khoản.');
        $v = $r->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:72']);
        $u = User::whereRaw('lower(email)=?', [strtolower(trim($v['email']))])->first();
        if (! $u || ! Hash::check($v['password'], $u->password) || ! $u->is_active || $u->role !== 'customer') {
            throw ValidationException::withMessages(['email' => 'Email hoặc mật khẩu không đúng.']);
        }
        Auth::guard('web')->login($u);
        try {
            $this->session()->merge($r, $u);
        } catch (\Throwable $e) {
            Auth::guard('web')->logout();
            throw $e;
        }
        $r->session()->regenerate();

        return ['data' => $this->profile($u)];
    }

    public function logout(Request $r)
    {
        $this->user($r);
        Auth::guard('web')->logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return response()->noContent();
    }

    public function updateProfile(Request $r)
    {
        $u = $this->user($r);
        $v = $r->validate(['name' => 'required|string|max:150', 'phone' => ['nullable', 'string', 'regex:/^(0[35789][0-9]{8}|\+84[35789][0-9]{8})$/D']]);
        $u->fill($v)->save();

        return ['data' => $this->profile($u)];
    }

    public function password(Request $r)
    {
        $u = $this->user($r);
        $v = $r->validate(['current_password' => 'required|string|max:72', 'password' => 'required|string|min:12|max:72|confirmed']);
        DB::transaction(function () use ($u, $v) {
            $fresh = User::lockForUpdate()->findOrFail($u->id);
            if (! Hash::check($v['current_password'], $fresh->password)) {
                throw ValidationException::withMessages(['current_password' => 'Mật khẩu hiện tại chưa đúng.']);
            }
            $fresh->forceFill(['password' => $v['password'], 'remember_token' => Str::random(60)])->save();
            $fresh->tokens()->delete();
            app(\App\Services\AuditService::class)->record($fresh, 'account.password_changed', $fresh, ['fields' => ['password']]);
            Auth::guard('web')->setUser($fresh);
        });
        $r->session()->regenerate();

        return response()->noContent();
    }

    public function forgot(Request $r)
    {
        $v = $r->validate(['email' => 'required|email|max:255']);
        $u = User::where('email', $v['email'])->where('role', 'customer')->where('is_active', true)->first();
        if ($u) {
            Password::sendResetLink(['email' => $u->email]);
        }

        return ['message' => 'Nếu email thuộc tài khoản hợp lệ, hướng dẫn đặt lại mật khẩu sẽ được gửi.'];
    }

    public function reset(Request $r)
    {
        $v = $r->validate(['token' => 'required|string|max:255', 'email' => 'required|email|max:255', 'password' => 'required|string|min:12|max:72|confirmed']);
        abort_unless(User::where('email', $v['email'])->where('role', 'customer')->where('is_active', true)->exists(), 422, 'Liên kết không hợp lệ.');
        $status = Password::reset($v, function (User $u, string $password) {
            DB::transaction(function () use ($u, $password) {
                $fresh = User::lockForUpdate()->findOrFail($u->id);
                abort_unless($fresh->is_active && $fresh->role === 'customer', 422);
                $fresh->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $fresh->tokens()->delete();
                app(\App\Services\AuditService::class)->record($fresh, 'account.password_reset', $fresh, ['fields' => ['password']]);
            });
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'Liên kết không hợp lệ hoặc đã hết hạn.']);
        }

        return ['message' => 'Đã đặt lại mật khẩu. Vui lòng đăng nhập.'];
    }

    private function address(Address $a): array
    {
        return ['id' => $a->id, 'label' => $a->label ?? '', 'receiver_name' => $a->receiver_name, 'receiver_phone' => $a->phone, 'province' => $a->province, 'district' => $a->district, 'ward' => $a->ward, 'street' => $a->street, 'isDefault' => $a->is_default];
    }

    public function addresses(Request $r)
    {
        return ['data' => $this->user($r)->addresses()->orderByDesc('is_default')->orderBy('id')->get()->map(fn ($a) => $this->address($a))->all()];
    }

    public function saveAddress(Request $r, ?string $id = null)
    {
        $u = $this->user($r);
        $v = $r->validate(['label' => 'nullable|string|max:50', 'receiver_name' => 'required|string|max:150', 'receiver_phone' => ['required', 'string', 'regex:/^(0[35789][0-9]{8}|\+84[35789][0-9]{8})$/D'], 'province' => 'required|string|max:100', 'district' => 'nullable|string|max:100', 'ward' => 'required|string|max:100', 'street' => 'required|string|max:255', 'isDefault' => 'required|boolean']);

        return DB::transaction(function () use ($u, $v, $id) {
            User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $a = $id ? $u->addresses()->findOrFail($id) : new Address;
            if (! $id && $u->addresses()->count() >= 20) {
                throw ValidationException::withMessages(['addresses' => 'Tối đa 20 địa chỉ.']);
            }
            $default = $v['isDefault'] || ! $u->addresses()->exists();
            if ($default) {
                $u->addresses()->where('is_default', true)->update(['is_default' => false]);
            }
            $a->fill(collect($v)->except(['receiver_phone', 'isDefault'])->all() + ['user_id' => $u->id, 'phone' => $v['receiver_phone'], 'is_default' => $default])->save();

            return ['data' => $this->address($a)];
        }, 3);
    }

    public function defaultAddress(Request $r, string $id)
    {
        $u = $this->user($r);
        DB::transaction(function () use ($u, $id) {
            User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $a = $u->addresses()->findOrFail($id);
            $u->addresses()->where('is_default', true)->update(['is_default' => false]);
            $a->update(['is_default' => true]);
        }, 3);

        return $this->addresses($r);
    }

    public function deleteAddress(Request $r, string $id)
    {
        $u = $this->user($r);
        DB::transaction(function () use ($u, $id) {
            User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            $a = $u->addresses()->findOrFail($id);
            $default = $a->is_default;
            $a->delete();
            if ($default) {
                $u->addresses()->orderBy('id')->first()?->update(['is_default' => true]);
            }
        }, 3);

        return response()->noContent();
    }

    private function cartData(?Cart $c, bool $summary = false): array
    {
        if (! $c) {
            return ['entries' => [], 'products' => [], 'detailed' => ! $summary];
        }
        $items = $c->items()->orderBy('id')->get();

        return ['entries' => $items->map(fn ($i) => ['variantId' => $i->variant_id, 'quantity' => $i->quantity])->all(), 'products' => $summary || $items->isEmpty() ? [] : app(PublicCatalog::class)->hydrate($items->pluck('variant_id')->all()), 'detailed' => ! $summary];
    }

    public function cart(Request $r)
    {
        return ['data' => $this->cartData($this->session()->findCart($r), $r->boolean('summary'))];
    }

    public function putCart(Request $r, string $variant)
    {
        $r->validate(['quantity' => 'required|integer|min:1|max:999']);
        Validator::make(['variant' => $variant], ['variant' => 'uuid'])->validate();

        return DB::transaction(function () use ($r, $variant) {
            $c = $this->session()->cart($r);
            $c = Cart::whereKey($c->id)->lockForUpdate()->firstOrFail();
            $old = $c->items()->where('variant_id', $variant)->first();
            $quantity = (int) $r->input('quantity');
            if (! $old || $quantity > $old->quantity) {
                $p = app(PublicCatalog::class)->hydrate([$variant]);
                $v = collect($p)->flatMap(fn ($p) => $p['variants'])->firstWhere('id', $variant);
                if (! $v || $v['sellable_stock'] < $quantity) {
                    throw ValidationException::withMessages(['quantity' => 'SKU ngừng bán hoặc không đủ tồn hiện tại.']);
                }
            }
            if (! $old && $c->items()->count() >= 100) {
                throw ValidationException::withMessages(['cart' => 'Tối đa 100 SKU.']);
            }
            CartItem::updateOrCreate(['cart_id' => $c->id, 'variant_id' => $variant], ['quantity' => $quantity]);
            $c->touch();

            return ['data' => $this->cartData($c, $r->boolean('summary'))];
        }, 3);
    }

    public function deleteCart(Request $r, string $variant)
    {
        return DB::transaction(function () use ($r, $variant) {
            $c = $this->session()->findCart($r, true);
            if (! $c) {
                return ['data' => $this->cartData(null, $r->boolean('summary'))];
            }
            $c->items()->where('variant_id', $variant)->delete();

            return ['data' => $this->cartData($c, $r->boolean('summary'))];
        }, 3);
    }

    public function wishlist(Request $r)
    {
        $u = $this->user($r);
        $r->validate(['summary' => 'sometimes|boolean', 'page' => 'sometimes|integer|min:1|max:100000']);
        $ids = $u->wishlistProducts()->pluck('products.id')->all();
        if ($r->boolean('summary')) {
            return ['data' => ['ids' => $ids, 'products' => []]];
        }
        $catalog = app(PublicCatalog::class);
        $p = $catalog->load($catalog->available()->whereIn('id', $ids), false)->orderBy('id')->paginate(12);

        return ['data' => ['ids' => $ids, 'products' => $p->getCollection()->map(fn ($p) => $catalog->product($p, false))->all()],
            'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total(), 'per_page' => 12]];
    }

    public function putWishlist(Request $r, string $id)
    {
        $u = $this->user($r);
        DB::transaction(function () use ($u, $id) {
            User::whereKey($u->id)->lockForUpdate()->firstOrFail();
            app(PublicCatalog::class)->available()->whereKey($id)->firstOrFail();
            if (! $u->wishlistProducts()->where('products.id', $id)->exists() && $u->wishlistProducts()->count() >= 200) {
                throw ValidationException::withMessages(['wishlist' => 'Tối đa 200 sản phẩm yêu thích.']);
            }
            $u->wishlistProducts()->syncWithoutDetaching([$id]);
        }, 3);

        return $this->wishlist($r);
    }

    public function deleteWishlist(Request $r, string $id)
    {
        $this->user($r)->wishlistProducts()->detach($id);

        return $this->wishlist($r);
    }

    public function quote(Request $r)
    {
        return ['data' => app(PublicCheckout::class)->quote($r)];
    }

    public function checkout(Request $r)
    {
        $s = app(PublicCheckout::class);

        return response()->json(['data' => $s->dto($s->create($r))], 201);
    }

    public function checkoutResult(Request $r, string $key)
    {
        $row = DB::table('checkout_requests')->where('principal_hash', $this->session()->principal($r))->where('request_key', $key)->first();
        abort_unless($row, 404);
        $s = app(PublicCheckout::class);

        return ['data' => $s->dto($s->owned($r, $row->order_id))];
    }

    public function order(Request $r, string $id)
    {
        $s = app(PublicCheckout::class);

        return ['data' => $s->dto($s->owned($r, $id))];
    }

    public function orders(Request $r)
    {
        $r->validate(['page' => 'nullable|integer|min:1|max:100000']);
        $p = $this->user($r)->orders()->with(['items', 'statusHistory'])->orderByDesc('created_at')->orderBy('id')->paginate(10);

        return ['data' => $p->getCollection()->map(fn ($o) => app(PublicCheckout::class)->dto($o))->all(), 'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total(), 'per_page' => 10]];
    }

    private function published()
    {
        return Post::where('is_published', true)->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    private function post(Post $p, bool $full = false): array
    {
        return ['id' => $p->id, 'slug' => $p->slug, 'title' => $p->title, 'excerpt' => $p->excerpt ?? '', 'published_at' => $p->published_at->toIso8601String(), 'thumbnail' => app(PublicCatalog::class)->image($p->thumbnail_path)] + ($full ? ['content' => $p->content] : []);
    }

    public function posts(Request $r)
    {
        $r->validate(['page' => 'nullable|integer|min:1|max:100000']);
        $page = (int) $r->input('page', 1);

        return app(\App\Services\PublicContentCache::class)->remember('posts', ['page' => $page], function () use ($page) {
            $p = $this->published()->select(['id', 'slug', 'title', 'excerpt', 'thumbnail_path', 'published_at'])->orderByDesc('published_at')->orderBy('id')->paginate(12, ['*'], 'page', $page);

            return ['data' => $p->getCollection()->map(fn ($p) => $this->post($p))->all(), 'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total(), 'per_page' => 12]];
        });
    }

    public function postDetail(string $slug)
    {
        return app(\App\Services\PublicContentCache::class)->remember('posts', ['slug' => $slug], fn () => ['data' => $this->post($this->published()->where('slug', $slug)->firstOrFail(), true)]);
    }

    public function contact(Request $r)
    {
        $v = $r->validate(['request_key' => 'required|uuid', 'name' => 'required|string|max:150', 'phone' => ['nullable', 'string', 'regex:/^(0[35789][0-9]{8}|\+84[35789][0-9]{8})$/D'], 'email' => 'nullable|required_without:phone|email|max:255', 'message' => 'required|string|min:10|max:5000']);
        $key = $v['request_key'];
        unset($v['request_key']);
        $principal = $this->session()->principal($r);
        $fp = hash('sha256', json_encode($v));
        DB::transaction(function () use ($v, $key, $principal, $fp) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['contact:'.$principal.':'.$key]);
            $old = DB::table('contact_requests')->where('principal_hash', $principal)->where('request_key', $key)->first();
            if ($old) {
                abort_unless(hash_equals($old->fingerprint, $fp), 409, 'Key đã dùng cho nội dung khác.');

                return;
            }
            $contact = (new ContactMessage)->forceFill($v + ['status' => 'new', 'source' => 'website']);
            $contact->save();
            DB::table('contact_requests')->insert(['principal_hash' => $principal, 'request_key' => $key, 'fingerprint' => $fp, 'contact_id' => $contact->id, 'created_at' => now(), 'updated_at' => now()]);
        });

        return response()->json(['message' => 'Shop đã nhận yêu cầu tư vấn.'], 201);
    }

    public function reviews(Request $r, string $slug)
    {
        $r->validate(['page' => 'nullable|integer|min:1|max:100000']);
        $page = (int) $r->input('page', 1);

        return app(\App\Services\PublicContentCache::class)->remember('catalog', ['reviews' => $slug, 'page' => $page], function () use ($slug, $page) {
            $product = app(PublicCatalog::class)->available()->where('slug', $slug)->firstOrFail();
            $p = $product->reviews()->where('is_approved', true)
                ->select(['id', 'rating', 'content', 'admin_reply', 'created_at'])
                ->orderByDesc('created_at')->orderBy('id')->paginate(10, ['*'], 'page', $page);

            return [
                'data' => $p->getCollection()->map(fn ($v) => [
                    'id' => $v->id, 'rating' => $v->rating, 'content' => $v->content,
                    'admin_reply' => $v->admin_reply,
                    'created_at' => $v->created_at->toIso8601String(), 'author' => 'Khách đã mua hàng',
                ])->all(),
                'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total(), 'per_page' => 10],
            ];
        });
    }

    public function review(Request $r, string $id)
    {
        $u = $this->user($r);
        $v = $r->validate(['product_id' => 'required|uuid', 'rating' => 'required|integer|min:1|max:5', 'content' => 'nullable|string|max:2000']);

        return DB::transaction(function () use ($u, $v, $id) {
            $o = $u->orders()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($o->status === 'delivered', 422, 'Chỉ đánh giá đơn đã giao.');
            abort_unless($o->items()->where('product_id', $v['product_id'])->exists(), 404);
            if (Review::where('user_id', $u->id)->where('order_id', $id)->where('product_id', $v['product_id'])->exists()) {
                throw ValidationException::withMessages(['product_id' => 'Bạn đã đánh giá sản phẩm trong đơn này.']);
            }
            $review = (new Review)->forceFill($v + ['user_id' => $u->id, 'order_id' => $id, 'order_item_id' => $o->items()->where('product_id', $v['product_id'])->orderBy('id')->firstOrFail()->id, 'is_approved' => false]);
            $review->save();

            return response()->json(['message' => 'Đánh giá đã gửi và đang chờ duyệt.'],201);
        }, 3);
    }
}
