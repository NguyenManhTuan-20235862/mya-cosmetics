<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class RequireStorefrontSession {
    public function handle(Request $request,Closure $next){
        abort_unless($request->hasSession(),400,'Yêu cầu phải đến từ frontend được cấu hình trong Sanctum (Origin/Referer).');
        // Versioned storefront cookies also support customers without a local password.
        if ($user=$request->user()) {
            if (!$user->is_active || $user->role !== 'customer' || $request->session()->get('customer_auth_version') !== (int) $user->auth_version) {
                \Illuminate\Support\Facades\Auth::guard('web')->logoutCurrentDevice();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                abort(401, 'Vui lòng đăng nhập lại.');
            }
        }
        return $next($request);
    }
}
