<?php
// Local-only check of storefront anti-abuse limits through the real HTTP kernel (Redis session, CSRF).
// Covers: max quantity per SKU, pending orders per receiver phone (+84/0 forms), IPv6 /64 rate-limit keys.
// DB fixtures are rolled back; quote cache keys created here are removed.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();
if (! app()->environment('local')) {
    throw new RuntimeException('Local only.');
}

use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Cache, DB, RateLimiter};
use Illuminate\Support\Str;

$cookies = [];
$network = '127.'.random_int(1, 250).'.'.random_int(1, 250).'.';
$counter = 1;
$abuseCall = function (string $method, string $path, array $data = []) use (&$cookies, &$counter, $network, $kernel) {
    Auth::forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    $server = ['HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => 'http://localhost:3000', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $network.$counter++];
    if (isset($cookies['MYA-XSRF-TOKEN'])) {
        $server['HTTP_X_XSRF_TOKEN'] = $cookies['MYA-XSRF-TOKEN'];
    }
    $request = Request::create('http://localhost:8080'.$path, $method, [], $cookies, [], $server, json_encode($data));
    $response = $kernel->handle($request);
    foreach ($response->headers->getCookies() as $cookie) {
        $cookies[$cookie->getName()] = $cookie->getValue();
    }
    $kernel->terminate($request, $response);

    return $response;
};
$expect = function ($response, int $status, string $what): array {
    if ($response->getStatusCode() !== $status) {
        throw new RuntimeException("$what: expected $status, got {$response->getStatusCode()}: ".$response->getContent());
    }

    return json_decode($response->getContent(), true) ?? [];
};

// IPv6 addresses in one /64 share a limiter key; IPv4 and other /64s do not.
$limiterKey = function (string $ip): string {
    $request = Request::create('/api/v1/cart', 'GET', [], [], [], ['REMOTE_ADDR' => $ip]);
    $limit = RateLimiter::limiter('storefront')($request);

    return (is_array($limit) ? $limit[0] : $limit)->key;
};
if ($limiterKey('2001:db8:1:2::1') !== $limiterKey('2001:db8:1:2:ffff::9')
    || $limiterKey('2001:db8:1:2::1') === $limiterKey('2001:db8:1:3::1')
    || $limiterKey('192.0.2.1') === $limiterKey('192.0.2.2')) {
    throw new RuntimeException('Rate-limit keys do not group IPv6 by /64.');
}

$maximum = (int) config('shop.max_quantity_per_sku');
$perPhone = (int) config('shop.pending_orders_per_phone');
$quoteIds = [];
DB::beginTransaction();
try {
    $expect($abuseCall('GET', '/sanctum/csrf-cookie'), 204, 'CSRF cookie');
    $admin = \App\Models\User::where('role', 'admin')->where('is_active', true)->firstOrFail();
    $suffix = bin2hex(random_bytes(5));
    $product = \App\Models\Product::create(['name' => 'Abuse limit product', 'slug' => 'abuse-'.$suffix, 'is_active' => true]);
    $variant = $product->variants()->create(['sku' => 'ABUSE-'.$suffix, 'name' => 'Default', 'price' => 100000, 'is_active' => true]);
    app(\App\Services\InventoryService::class)->receive(['variant_id' => $variant->id, 'batch_code' => 'ABUSE-'.$suffix,
        'expiry_date' => now()->addYear()->toDateString()], $maximum + $perPhone + 20, $admin->id);

    // Above the cap is lowered to the cap even with plenty of stock, so stock cannot be probed beyond the cap.
    $entries = $expect($abuseCall('PUT', '/api/v1/cart/items/'.$variant->id, ['quantity' => $maximum + 1]), 200, 'Quantity above cap')['data']['entries'];
    if ($entries[0]['quantity'] !== $maximum) {
        throw new RuntimeException('Quantity above the cap was not lowered to it.');
    }
    // A cart saved before the cap holds more; reading it lowers the row so it can be edited and ordered.
    \App\Models\CartItem::where('variant_id', $variant->id)->update(['quantity' => $maximum + 5]);
    $entries = $expect($abuseCall('GET', '/api/v1/cart'), 200, 'Legacy cart read')['data']['entries'];
    if ($entries[0]['quantity'] !== $maximum || (int) \App\Models\CartItem::where('variant_id', $variant->id)->value('quantity') !== $maximum) {
        throw new RuntimeException('Legacy cart quantity above the cap was not lowered.');
    }
    $expect($abuseCall('PUT', '/api/v1/cart/items/'.$variant->id, ['quantity' => 1000]), 422, 'Absurd quantity');

    $phone = '09'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    $international = '+84'.substr($phone, 1);
    $input = ['receiver_name' => 'Abuse fixture', 'province' => 'Test', 'ward' => 'Test', 'street' => 'Test', 'coupon_code' => null,
        'items' => [['variant_id' => $variant->id, 'quantity' => 1]]];
    for ($i = 0; $i <= $perPhone; $i++) {
        $order = $input + ['receiver_phone' => $i % 2 ? $international : $phone];
        $quote = $expect($abuseCall('POST', '/api/v1/checkout/quote', $order), 200, 'Quote')['data']['quote_id'];
        $quoteIds[] = $quote;
        $response = $abuseCall('POST', '/api/v1/checkout', $order + ['request_key' => (string) Str::uuid(), 'quote_id' => $quote]);
        if ($i < $perPhone) {
            $expect($response, 201, 'Order '.($i + 1).' for one phone');
        } else {
            $errors = $expect($response, 422, 'Order over the per-phone limit')['errors'] ?? [];
            if (! isset($errors['receiver_phone'])) {
                throw new RuntimeException('Per-phone rejection does not name receiver_phone.');
            }
        }
    }
    $other = $input + ['receiver_phone' => '09'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT)];
    $quote = $expect($abuseCall('POST', '/api/v1/checkout/quote', $other), 200, 'Quote other phone')['data']['quote_id'];
    $quoteIds[] = $quote;
    $expect($abuseCall('POST', '/api/v1/checkout', $other + ['request_key' => (string) Str::uuid(), 'quote_id' => $quote]), 201, 'Order for another phone');

    // The shop-wide guest ceiling counts created orders only: rejected requests leave it untouched.
    $ceilingKey = 'guest-checkout-global';
    $attempts = RateLimiter::attempts($ceilingKey);
    $expect($abuseCall('POST', '/api/v1/checkout', []), 422, 'Junk checkout');
    if (RateLimiter::attempts($ceilingKey) !== $attempts) {
        throw new RuntimeException('A rejected checkout consumed the guest ceiling.');
    }
    if ($attempts === 0) {
        RateLimiter::hit($ceilingKey, 3600);
    }
    config(['shop.guest_checkouts_per_hour' => max(1, $attempts)]);
    $full = $input + ['receiver_phone' => '09'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT)];
    $quote = $expect($abuseCall('POST', '/api/v1/checkout/quote', $full), 200, 'Quote at ceiling')['data']['quote_id'];
    $quoteIds[] = $quote;
    $expect($abuseCall('POST', '/api/v1/checkout', $full + ['request_key' => (string) Str::uuid(), 'quote_id' => $quote]), 429, 'Guest order over the ceiling');
    if ($attempts === 0) {
        RateLimiter::clear($ceilingKey);
    }

    // Logging in with a guest cart at the cap plus the same SKU in the account cart caps the sum instead of blocking login.
    $password = Str::random(24);
    $customer = (new \App\Models\User)->forceFill(['name' => 'Abuse merge', 'email' => 'abuse-merge-'.$suffix.'@example.test', 'password' => $password, 'role' => 'customer', 'is_active' => true]);
    $customer->save();
    $accountCart = \App\Models\Cart::create(['user_id' => $customer->id]);
    $accountCart->items()->create(['variant_id' => $variant->id, 'quantity' => 3]);
    $expect($abuseCall('PUT', '/api/v1/cart/items/'.$variant->id, ['quantity' => $maximum]), 200, 'Guest cart at cap');
    $expect($abuseCall('POST', '/api/v1/customer/login', ['email' => $customer->email, 'password' => $password]), 200, 'Login merging over the cap');
    $merged = (int) $accountCart->items()->where('variant_id', $variant->id)->value('quantity');
    if ($merged !== $maximum) {
        throw new RuntimeException("Merged quantity $merged, expected $maximum.");
    }
} finally {
    DB::rollBack();
    Auth::forgetGuards();
    app('session')->driver()->invalidate();
    foreach ($quoteIds as $id) {
        Cache::forget('checkout:quote:'.$id);
    }
}
echo "PASS: quantity above $maximum per SKU lowered to it (cart, legacy cart, login merge); guest ceiling counts created orders only; $perPhone pending orders per phone (+84/0 forms share it), other phones unaffected; IPv6 limited per /64; DB rolled back.\n";
