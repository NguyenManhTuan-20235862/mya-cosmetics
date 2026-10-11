<?php
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        $database = $redis = 'ok';
        try { DB::select('SELECT 1'); } catch (\Throwable $e) { report($e); $database = 'error'; }
        try { Redis::ping(); } catch (\Throwable $e) { report($e); $redis = 'error'; }
        $ok = $database === 'ok' && $redis === 'ok';
        return response()->json(['status' => $ok ? 'ok' : 'degraded', 'database' => $database, 'redis' => $redis], $ok ? 200 : 503);
    });
});
