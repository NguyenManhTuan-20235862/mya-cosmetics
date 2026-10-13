<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class RequireStorefrontSession {
    public function handle(Request $request,Closure $next){
        abort_unless($request->hasSession(),400,'Yêu cầu phải đến từ frontend được cấu hình trong Sanctum (Origin/Referer).');
        // Legacy sessions without Sanctum's password binding must sign in again.
        if ($user=$request->user()) {
            if (!$user->is_active || !$request->session()->has('password_hash_web')) {
                \Illuminate\Support\Facades\Auth::guard('web')->logoutCurrentDevice();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                abort(401, 'Vui lòng đăng nhập lại.');
            }
        }
        return $next($request);
    }
}
