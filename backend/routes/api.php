<?php

use App\Http\Controllers\AddressController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerAuthController;
use App\Http\Controllers\StorefrontReviewController;
use App\Http\Controllers\WishlistController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::middleware(['throttle:storefront', \App\Http\Middleware\RequireStorefrontSession::class])->group(function () {
        Route::get('cart', [CartController::class, 'cart']);
        Route::put('cart/items/{variant}', [CartController::class, 'putCart'])->whereUuid('variant');
        Route::delete('cart/items/{variant}', [CartController::class, 'deleteCart'])->whereUuid('variant');
        Route::get('checkout/areas', [CheckoutController::class, 'areas']);
        Route::post('orders/{id}/cancel', [CheckoutController::class, 'cancel'])->whereUuid('id')->middleware('throttle:checkout-submit');
        Route::post('checkout/quote', [CheckoutController::class, 'quote'])->middleware('throttle:checkout-quote');
        Route::post('checkout', [CheckoutController::class, 'checkout'])->middleware('throttle:checkout-submit');
        Route::get('orders/{id}', [CheckoutController::class, 'order'])->whereUuid('id');
        Route::get('checkout/requests/{key}', [CheckoutController::class, 'checkoutResult'])->whereUuid('key');
        Route::get('customer/me', [CustomerAuthController::class, 'me']);
        Route::patch('customer/me', [CustomerAuthController::class, 'updateProfile']);
        Route::post('customer/logout', [CustomerAuthController::class, 'logout']);
        Route::put('customer/password', [CustomerAuthController::class, 'password']);
        Route::post('customer/email/verification-notification', [CustomerAuthController::class, 'resendVerification'])->middleware('throttle:customer-verification');
        Route::get('customer/addresses', [AddressController::class, 'addresses']);
        Route::post('customer/addresses', [AddressController::class, 'saveAddress']);
        Route::put('customer/addresses/{id}', [AddressController::class, 'saveAddress'])->whereUuid('id');
        Route::delete('customer/addresses/{id}', [AddressController::class, 'deleteAddress'])->whereUuid('id');
        Route::put('customer/addresses/{id}/default', [AddressController::class, 'defaultAddress'])->whereUuid('id');
        Route::get('customer/orders', [CheckoutController::class, 'orders']);
        Route::post('customer/orders/{id}/reviews', [StorefrontReviewController::class, 'review'])->whereUuid('id')->middleware('throttle:review-submit');
        Route::get('customer/products/{product}/reviewable-orders', [StorefrontReviewController::class, 'reviewableOrders'])->whereUuid('product');
        Route::get('customer/wishlist', [WishlistController::class, 'wishlist']);
        Route::put('customer/wishlist/{id}', [WishlistController::class, 'putWishlist'])->whereUuid('id');
        Route::delete('customer/wishlist/{id}', [WishlistController::class, 'deleteWishlist'])->whereUuid('id');
    });
    Route::middleware(['throttle:customer-auth', \App\Http\Middleware\RequireStorefrontSession::class])->group(function () {
        foreach (['login', 'register', 'forgot', 'reset', 'verify'] as $action) {
            Route::post('customer/'.$action, [CustomerAuthController::class, $action]);
        }
    });
    // Public photos of approved reviews: no session, so the response carries no cookie and can be cached.
    Route::get('products/{slug}/reviews/{review}/images/{index}', [StorefrontReviewController::class, 'image'])
        ->whereUuid('review')->whereNumber('index')->middleware('throttle:review-image')
        ->withoutMiddleware(\Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class);
    Route::middleware('throttle:catalog')->group(function () {
        Route::get('products/{slug}/reviews', [StorefrontReviewController::class, 'reviews']);
    });
    Route::middleware('throttle:catalog')->group(function () {
        Route::get('/storefront', [\App\Http\Controllers\PublicCatalogController::class, 'storefront']);
        Route::get('/offers', [\App\Http\Controllers\PublicCatalogController::class, 'offers'])
            ->withoutMiddleware(\Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class);
        Route::get('/navigation', [\App\Http\Controllers\PublicCatalogController::class, 'navigation']);
        Route::get('/categories', [\App\Http\Controllers\PublicCatalogController::class, 'categories']);
        Route::get('/brands', [\App\Http\Controllers\PublicCatalogController::class, 'brands']);
        Route::get('/search/suggest', [\App\Http\Controllers\PublicCatalogController::class, 'suggest']);
        Route::get('/products', [\App\Http\Controllers\PublicCatalogController::class, 'products']);
        Route::get('/products/{slug}', [\App\Http\Controllers\PublicCatalogController::class, 'detail']);
        Route::post('/catalog/hydrate', [\App\Http\Controllers\PublicCatalogController::class, 'hydrate']);
    });
    Route::get('/health', function (\Illuminate\Http\Request $request) {
        $database = $redis = 'ok';
        try {
            DB::select('SELECT 1');
        } catch (\Throwable $e) {
            report($e);
            $database = 'error';
        }
        try {
            Redis::ping();
        } catch (\Throwable $e) {
            report($e);
            $redis = 'error';
        }
        $secret = (string) config('app.storefront_internal_key');
        $proxy = app()->isProduction() && config('app.trusted_proxies') === [] ? 'error' : 'ok';
        $internalKey = app()->isProduction() && strlen($secret) < 32 ? 'error' : 'ok';
        $ok = $database === 'ok' && $redis === 'ok' && $proxy === 'ok' && $internalKey === 'ok';
        // Component details are for the storefront server and operators holding the internal key only.
        $internal = strlen($secret) >= 32 && hash_equals($secret, (string) $request->header('X-Mya-Storefront-Key'));
        $body = ['status' => $ok ? 'ok' : 'degraded'] + ($internal ? [
            'database' => $database,
            'redis' => $redis,
            'trusted_proxy_config' => $proxy,
            'internal_key_config' => $internalKey,
        ] : []);

        return response()->json($body, $ok ? 200 : 503);
    })->middleware('throttle:catalog');
});
