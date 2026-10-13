<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class RequireStorefrontSession {
    public function handle(Request $request,Closure $next){
        abort_unless($request->hasSession(),400,'Yêu cầu phải đến từ frontend được cấu hình trong Sanctum (Origin/Referer).');
        return $next($request);
    }
}
