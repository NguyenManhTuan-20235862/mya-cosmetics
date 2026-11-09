<?php
use App\Http\Middleware\RequireBackofficeMfa;
use Illuminate\Support\Facades\Route;
Route::get('/admin/report-downloads/{export}', \App\Http\Controllers\ReportDownloadController::class)
    ->whereUuid('export')->middleware(['auth', \App\Http\Middleware\EnsureBackofficeUser::class, RequireBackofficeMfa::class])->name('admin.reports.download');
Route::get('/admin/reviews/{review}/image/{index}', \App\Http\Controllers\ReviewImageController::class)
    ->whereNumber('index')->middleware(['auth', \App\Http\Middleware\EnsureBackofficeUser::class, RequireBackofficeMfa::class])->name('admin.reviews.image');
Route::get('/', fn () => response()->json(['service' => 'Mya API']));
Route::get('/admin/media', \App\Http\Controllers\AdminMediaController::class)->middleware(RequireBackofficeMfa::class)->name('admin.media');
Route::get('/admin/orders/{order}/print', \App\Http\Controllers\OrderPrintController::class)
    ->middleware(['auth', \App\Http\Middleware\EnsureBackofficeUser::class, RequireBackofficeMfa::class])->name('admin.orders.print');
Route::get('/admin/orders/{order}/image/{item}', \App\Http\Controllers\OrderImageController::class)
    ->middleware(['auth', \App\Http\Middleware\EnsureBackofficeUser::class, RequireBackofficeMfa::class])->name('admin.orders.image');
