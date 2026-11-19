<?php

use App\Http\Controllers\AdminMediaController;
use App\Http\Controllers\OrderImageController;
use App\Http\Controllers\OrderPrintController;
use App\Http\Controllers\ReportDownloadController;
use App\Http\Controllers\ReviewImageController;
use App\Http\Controllers\GoogleLoginController;
use App\Http\Middleware\EnsureBackofficeUser;
use App\Http\Middleware\RequireBackofficeMfa;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json(['service' => 'Mya API']));

// The provider returns a top-level GET without a storefront Origin header.
// Use web sessions here while retaining the storefront cookie via the API prefix.
Route::prefix('api/v1/customer/oauth/google')->middleware(['throttle:customer-auth', \App\Http\Middleware\RequireStorefrontSession::class])->group(function () {
    Route::get('redirect', [GoogleLoginController::class, 'start'])->block();
    Route::get('callback', [GoogleLoginController::class, 'callback'])->block();
});

// Admin routes outside the Filament panel share the panel's session checks:
// AuthenticateSession ends sessions created before a password change.
Route::middleware(['auth', AuthenticateSession::class, EnsureBackofficeUser::class, RequireBackofficeMfa::class])
    ->prefix('admin')->name('admin.')->group(function () {
        Route::get('report-downloads/{export}', ReportDownloadController::class)->whereUuid('export')->name('reports.download');
        Route::get('reviews/{review}/image/{index}', ReviewImageController::class)->whereNumber('index')->name('reviews.image');
        Route::get('media', AdminMediaController::class)->name('media');
        Route::get('orders/{order}/print', OrderPrintController::class)->name('orders.print');
        Route::get('orders/{order}/image/{item}', OrderImageController::class)->name('orders.image');
    });
