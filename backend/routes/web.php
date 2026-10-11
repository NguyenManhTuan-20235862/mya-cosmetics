<?php
use Illuminate\Support\Facades\Route;
Route::get('/', fn () => response()->json(['service' => 'Mya API']));
Route::get('/admin/media', \App\Http\Controllers\AdminMediaController::class)->name('admin.media');
