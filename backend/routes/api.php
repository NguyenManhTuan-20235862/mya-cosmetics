<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    $store = \App\Http\Controllers\StorefrontController::class;
    Route::middleware(['throttle:storefront', \App\Http\Middleware\RequireStorefrontSession::class])->group(function () use ($store) {
        Route::get('cart', [$store, 'cart']);
        Route::put('cart/items/{variant}', [$store, 'putCart'])->whereUuid('variant');
        Route::delete('cart/items/{variant}', [$store, 'deleteCart'])->whereUuid('variant');
        Route::post('checkout/quote', [$store, 'quote'])->middleware('throttle:checkout-quote');
        Route::post('checkout', [$store, 'checkout'])->middleware('throttle:checkout-submit');
        Route::get('orders/{id}', [$store, 'order'])->whereUuid('id');
        Route::get('checkout/requests/{key}', [$store, 'checkoutResult'])->whereUuid('key');
        Route::post('contact', [$store, 'contact'])->middleware('throttle:storefront-contact');
        Route::get('customer/me', [$store, 'me']);
        Route::patch('customer/me', [$store, 'updateProfile']);
        Route::post('customer/logout', [$store, 'logout']);
        Route::put('customer/password', [$store, 'password']);
        Route::get('customer/addresses', [$store, 'addresses']);
        Route::post('customer/addresses', [$store, 'saveAddress']);
        Route::put('customer/addresses/{id}', [$store, 'saveAddress'])->whereUuid('id');
        Route::delete('customer/addresses/{id}', [$store, 'deleteAddress'])->whereUuid('id');
        Route::put('customer/addresses/{id}/default', [$store, 'defaultAddress'])->whereUuid('id');
        Route::get('customer/orders', [$store, 'orders']);
        Route::post('customer/orders/{id}/reviews', [$store, 'review'])->whereUuid('id');
        Route::get('customer/wishlist', [$store, 'wishlist']);
        Route::put('customer/wishlist/{id}', [$store, 'putWishlist'])->whereUuid('id');
        Route::delete('customer/wishlist/{id}', [$store, 'deleteWishlist'])->whereUuid('id');
    });
    Route::middleware(['throttle:customer-auth', \App\Http\Middleware\RequireStorefrontSession::class])->group(function () use ($store) {
        foreach (['login', 'register', 'forgot', 'reset'] as $action) {
            Route::post('customer/'.$action, [$store, $action]);
        }
    });
    Route::middleware('throttle:catalog')->group(function () use ($store) {
        Route::get('posts', [$store, 'posts']);
        Route::get('posts/{slug}', [$store, 'postDetail']);
        Route::get('products/{slug}/reviews', [$store, 'reviews']);
    });
    Route::middleware('throttle:catalog')->group(function () {
        Route::get('/storefront', [\App\Http\Controllers\PublicCatalogController::class, 'storefront']);
        Route::get('/navigation', [\App\Http\Controllers\PublicCatalogController::class, 'navigation']);
        Route::get('/categories', [\App\Http\Controllers\PublicCatalogController::class, 'categories']);
        Route::get('/brands', [\App\Http\Controllers\PublicCatalogController::class, 'brands']);
        Route::get('/products', [\App\Http\Controllers\PublicCatalogController::class, 'products']);
        Route::get('/products/{slug}', [\App\Http\Controllers\PublicCatalogController::class, 'detail']);
        Route::post('/catalog/hydrate', [\App\Http\Controllers\PublicCatalogController::class, 'hydrate']);
    });
    Route::get('/health', function () {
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
        $ok = $database === 'ok' && $redis === 'ok';

        return response()->json(['status' => $ok ? 'ok' : 'degraded', 'database' => $database, 'redis' => $redis], $ok ? 200 : 503);
    });
});
